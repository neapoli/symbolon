<?php

/**
 * @file
 * I casi di risposta di spid-saml-check (test-suite-1) contro l'ACS locale.
 *
 * Stessi modelli, stesse chiavi di prova e stessi valori predefiniti del
 * validatore; CASO=n per un caso solo.
 */

if (PHP_SAPI !== 'cli') {
  exit;
}

use GuzzleHttp\Client;

require __DIR__ . '/comune.php';

$giusti = 0;
$sbagliati = [];
foreach ($suite['cases'] as $k => $caso) {
  if ($soloCaso !== NULL && (string) $k !== $soloCaso) {
    continue;
  }
  [$client, $jar, $id, $relay] = avvia($base, $chiaveGestore);
  $ora = time();
  $valori = [
    'Issuer' => $issuer,
    'AuthnRequestID' => $id,
    'ResponseID' => uuid(),
    'IssueInstant' => istante($ora),
    'IssueInstantMillis' => gmdate('Y-m-d\TH:i:s', $ora) . '.123Z',
    'AssertionID' => uuid(),
    'NameID' => uuid(),
    'NameIDNameQualifier' => $issuer,
    'AuthnIstant' => istante($ora),
    'NotBefore' => istante($ora),
    'NotOnOrAfter' => istante($ora + 300),
    'SessionIndex' => uuid(),
    'AuthnContextClassRef' => 'https://www.spid.gov.it/SpidL2',
    'AssertionConsumerURL' => $base . '/symbolon/' . sistema() . '/acs',
    'Audience' => $base . '/symbolon/' . sistema() . '/metadata',
  ];
  $xml = risposta($caso, $cartella, $valori, $chiesti);
  $credenziali = $caso['sign_credentials'] ?? $idp['credentials'][0];
  if ($caso['sign_assertion']) {
    $xml = firma($xml, 'Assertion', $credenziali);
  }
  if ($caso['sign_response']) {
    $xml = firma($xml, 'Response', $credenziali);
  }
  [$entrato, $http] = invia($client, $xml, $relay);
  $deve = atteso((string) $k, $caso);
  // CIE: il Format di Issuer nell'Assertion può mancare (come in spid-sp-test,
  // profilo cie-sp-public, che salta le prove 70 e 71).
  if (sistema() === 'cie' && (string) $k === '71') {
    $deve = TRUE;
  }
  $ok = $entrato === $deve;
  $ok ? $giusti++ : $sbagliati[] = $k;
  printf("%-5s %-3s atteso %-2s ottenuto %-2s  %s | %s\n", $k, $ok ? 'ok' : 'NO', $deve ? 'OK' : 'KO', $entrato ? 'OK' : 'KO', mb_substr($caso['name'], 0, 55), esito($id));

  // Dopo una risposta accettata: la stessa risposta non deve valere due
  // volte, né da un altro browser.
  if ((string) $k === '1' && $entrato) {
    [$di, $http2] = invia($client, $xml, $relay);
    printf("R1    %-3s ripetuta nello stesso browser: %s\n", $di ? 'NO' : 'ok', $di ? 'ACCETTATA' : 'rifiutata');
    [$client2, , $id2, $relay2] = avvia($base, $chiaveGestore);
    $altro = new Client(['base_uri' => $base, 'verify' => FALSE, 'allow_redirects' => FALSE, 'http_errors' => FALSE]);
    $valori['AuthnRequestID'] = $id2;
    $xml2 = firma(firma(risposta($caso, $cartella, array_merge($valori, ['ResponseID' => uuid(), 'AssertionID' => uuid()]), $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
    [$di2] = invia($altro, $xml2, $relay2);
    printf("R2    %-3s da un browser senza il cookie della richiesta: %s\n", $di2 ? 'NO' : 'ok', $di2 ? 'ACCETTATA' : 'rifiutata');
    [$di3] = invia($client2, $xml2, 'altro');
    printf("R3    %-3s RelayState diverso: %s\n", $di3 ? 'NO' : 'ok', $di3 ? 'ACCETTATA' : 'rifiutata');
  }
}
printf("\n%d casi come atteso su %d%s\n", $giusti, $giusti + count($sbagliati), $sbagliati ? '; diversi: ' . implode(', ', $sbagliati) : '');
