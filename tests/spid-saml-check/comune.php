<?php

/**
 * @file
 * Parte comune delle prove con spid-saml-check (vedi README.md).
 */

if (PHP_SAPI !== 'cli') {
  exit;
}

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

$cartella = __DIR__;
$base = getenv('SYMBOLON_BASE') ?: 'https://sviluppo.ddev.site';
$idp = json_decode(file_get_contents("$cartella/idp.json"), TRUE);
$suite = json_decode(file_get_contents("$cartella/test.json"), TRUE)['test-suite-1'];
$issuer = getenv('SYMBOLON_VALIDATORE') ?: 'https://sviluppo.ddev.site:8443';
$chiaveGestore = \Drupal\symbolon\Spid\RegistroIdp::chiave($issuer);
// SISTEMA=cie prova gli indirizzi della CIE (il gestore di prova va messo in
// cie.prova_metadata).
function sistema(): string {
  return getenv('SISTEMA') === 'cie' ? 'cie' : 'spid';
}
$sistema = sistema();
$chiesti = $sistema === 'cie' ? ['fiscalNumber'] : array_unique(array_merge(['fiscalNumber'], (array) \Drupal::config('symbolon.settings')->get('spid.attributi')));
$soloCaso = getenv('CASO') ?: NULL;

function uuid() {
  return '_' . bin2hex(random_bytes(16));
}

function istante($t) {
  return gmdate('Y-m-d\TH:i:s\Z', $t);
}

function pemChiave($b64) {
  return "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($b64, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
}

function pemCert($b64) {
  return "-----BEGIN CERTIFICATE-----\n" . chunk_split($b64, 64, "\n") . "-----END CERTIFICATE-----\n";
}

/**
 * Firma il primo elemento con quel nome, come il Signer del validatore.
 */
function firma(string $xml, string $nome, array $credenziali): string {
  $doc = new DOMDocument();
  $doc->preserveWhiteSpace = TRUE;
  $doc->loadXML($xml);
  $xp = new DOMXPath($doc);
  $el = $xp->query("//*[local-name(.)='$nome']")->item(0);
  if (!$el) {
    return $xml;
  }
  $issuer = $xp->query("./*[local-name(.)='Issuer']", $el)->item(0);
  $dsig = new XMLSecurityDSig('ds');
  $dsig->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
  $dsig->addReference($el, XMLSecurityDSig::SHA256, ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N], ['id_name' => $el->hasAttribute('ID') && $el->getAttribute('ID') !== '' ? 'ID' : 'Id', 'overwrite' => FALSE]);
  $k = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
  $k->loadKey(pemChiave($credenziali['privateKey']));
  $dsig->sign($k);
  $dsig->add509Cert(pemCert($credenziali['certificate']));
  $dopo = $issuer ? $issuer->nextSibling : $el->firstChild;
  $dsig->insertSignature($el, $dopo);
  return $doc->saveXML($doc->documentElement);
}

/**
 * Avvia l'accesso e restituisce [client, cookie, id richiesta, relay].
 */
function avvia(string $base, string $chiave): array {
  \Drupal::database()->delete('flood')->condition('event', 'symbolon.spid_login')->execute();
  $jar = new CookieJar();
  $client = new Client(['base_uri' => $base, 'verify' => FALSE, 'cookies' => $jar, 'allow_redirects' => FALSE, 'http_errors' => FALSE]);
  $avvio = sistema() === 'cie' ? '/symbolon/cie/login' : "/symbolon/spid/login/$chiave";
  $r = $client->get("$avvio?destination=/user");
  $html = (string) $r->getBody();
  preg_match('/name="SAMLRequest" value="([^"]+)"/', $html, $m1);
  preg_match('/name="RelayState" value="([^"]+)"/', $html, $m2);
  if (!$m1) {
    throw new \RuntimeException('avvio non riuscito: ' . $r->getStatusCode());
  }
  $req = new DOMDocument();
  $req->loadXML(base64_decode(html_entity_decode($m1[1])));
  return [$client, $jar, $req->documentElement->getAttribute('ID'), html_entity_decode($m2[1]), $req->documentElement->getAttribute('IssueInstant')];
}

function invia(Client $client, string $xml, string $relay): array {
  $r = $client->post('/symbolon/' . sistema() . '/acs', ['form_params' => ['SAMLResponse' => base64_encode($xml), 'RelayState' => $relay]]);
  $dove = $r->getHeaderLine('Location');
  $entrato = $r->getStatusCode() === 303 && !str_contains($dove, '/user/login');
  $GLOBALS['ultima_pagina'] = (string) $r->getBody();
  return [$entrato, $r->getStatusCode() . ' ' . parse_url($dove, PHP_URL_PATH)];
}

function esito(string $id): string {
  return (string) \Drupal::database()->select('symbolon_tracciatura', 't')->fields('t', ['esito'])->condition('richiesta_id', $id)->execute()->fetchField();
}

function risposta(array $caso, string $cartella, array $valori, array $chiesti): string {
  $xml = file_get_contents("$cartella/" . $caso['path']);
  $parametri = $valori;
  foreach (($caso['response'] ?? []) as $k => $v) {
    if ($k !== 'Attributes' && $v !== '' && $v !== NULL) {
      $parametri[$k] = $v;
    }
  }
  $attributi = '';
  foreach (($caso['response']['Attributes'] ?? []) as $nome => $valore) {
    if (in_array($nome, $chiesti, TRUE) && $valore !== NULL) {
      $tipo = in_array($nome, ['dateOfBirth', 'expirationDate']) ? 'xs:date' : 'xs:string';
      $attributi .= '<saml:Attribute Name="' . $nome . '" NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:basic"><saml:AttributeValue xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="' . $tipo . '">' . htmlspecialchars($valore, ENT_XML1) . '</saml:AttributeValue></saml:Attribute>';
    }
  }
  $xml = str_replace('{{Attributes}}', $attributi !== '' ? "<saml:AttributeStatement>$attributi</saml:AttributeStatement>" : '', $xml);
  $xml = str_replace('{{GrantTokens}}', '', $xml);
  return preg_replace_callback('/{{\s*([\w.]+)\s*}}/', fn($m) => htmlspecialchars((string) ($parametri[$m[1]] ?? ''), ENT_XML1), $xml);
}

function atteso(string $k, array $caso): bool {
  if (in_array($k, ['94', '103', '112', '113'], TRUE)) {
    // 94: SpidL1 a una richiesta SpidL2; 103: manca il codice fiscale;
    // 112-113: firme in posizioni non ammesse.
    return FALSE;
  }
  if (in_array($k, ['95', '96'], TRUE)) {
    return TRUE;
  }
  return (bool) preg_match('/Risultato atteso:\s*ok/i', $caso['description']);
}

