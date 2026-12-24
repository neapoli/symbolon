<?php

/**
 * @file
 * Prove in più: XSW, messaggi, account sconosciuto, uscita nei due versi.
 */

if (PHP_SAPI !== 'cli') {
  exit;
}

use GuzzleHttp\Client;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
require __DIR__ . "/comune.php";

$caso = $suite['cases']['1'];
$credenziali = $idp['credentials'][0];
function valori($id, $issuer, $base) {
  $ora = time();
  return ['Issuer' => $issuer, 'AuthnRequestID' => $id, 'ResponseID' => uuid(), 'IssueInstant' => istante($ora), 'AssertionID' => uuid(), 'NameID' => uuid(), 'NameIDNameQualifier' => $issuer, 'AuthnIstant' => istante($ora), 'NotOnOrAfter' => istante($ora + 300), 'SessionIndex' => uuid(), 'AuthnContextClassRef' => 'https://www.spid.gov.it/SpidL2', 'AssertionConsumerURL' => $base . '/symbolon/' . sistema() . '/acs', 'Audience' => $base . '/symbolon/' . sistema() . '/metadata'];
}
function prova($nome, $entrato, $deve) {
  printf("%-3s %s: %s\n", $entrato === $deve ? 'ok' : 'NO', $nome, $entrato ? 'ACCETTATA' : 'rifiutata');
}

// X1: codice fiscale cambiato dopo la firma.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$xml = firma(firma(risposta($caso, $cartella, valori($id, $issuer, $base), $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
[$e] = invia($c, str_replace('GDASDV00A01H501J', 'RSSMRA80A01H501U', $xml), $relay);
prova('X1 codice fiscale cambiato dopo la firma', $e, FALSE);

// X2: seconda Assertion non firmata, prima di quella firmata (XSW classico).
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, $issuer, $base);
$xml = firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali);
$d = new DOMDocument(); $d->loadXML($xml);
$a = $d->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Assertion')->item(0);
$falsa = $a->cloneNode(TRUE);
foreach (iterator_to_array($falsa->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Signature')) as $s) { $s->parentNode->removeChild($s); }
$falsa->setAttribute('ID', uuid());
$d->documentElement->insertBefore($falsa, $a);
[$e] = invia($c, $d->saveXML($d->documentElement), $relay);
prova('X2 Assertion falsa accanto a quella firmata', $e, FALSE);

// X3: Assertion firmata spostata dentro un'altra, Assertion falsa al suo posto.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$xml = firma(risposta($caso, $cartella, valori($id, $issuer, $base), $chiesti), 'Assertion', $credenziali);
$d = new DOMDocument(); $d->loadXML($xml);
$a = $d->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Assertion')->item(0);
$falsa = $a->cloneNode(TRUE);
foreach (iterator_to_array($falsa->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Signature')) as $s) { $s->parentNode->removeChild($s); }
$falsa->setAttribute('ID', uuid());
$d->documentElement->replaceChild($falsa, $a);
$est = $d->createElementNS('urn:oasis:names:tc:SAML:2.0:protocol', 'samlp:Extensions');
$est->appendChild($a);
$d->documentElement->insertBefore($est, $falsa);
[$e] = invia($c, $d->saveXML($d->documentElement), $relay);
prova('X3 Assertion firmata nascosta in Extensions', $e, FALSE);

// X4: stessa firma, ID dell'Assertion duplicato su un altro elemento.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, $issuer, $base);
$xml = firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali);
$xml = str_replace('<samlp:Status>', '<samlp:Extensions ID="' . $v['AssertionID'] . '"/><samlp:Status>', $xml);
[$e] = invia($c, $xml, $relay);
prova('X4 ID dell\'Assertion ripetuto', $e, FALSE);

// X5: risposta firmata con DOCTYPE.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$xml = firma(risposta($caso, $cartella, valori($id, $issuer, $base), $chiesti), 'Assertion', $credenziali);
[$e] = invia($c, '<!DOCTYPE r [<!ENTITY x "y">]>' . $xml, $relay);
prova('X5 DOCTYPE', $e, FALSE);

// X6: risposta del gestore demo a una richiesta fatta al validatore.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, 'https://sviluppo.ddev.site:8443/demo', $base);
$xml = firma(firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
[$e] = invia($c, $xml, $relay);
prova('X6 risposta di un altro gestore', $e, FALSE);

// Messaggio mostrato per un codice di errore (nr22).
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$xml = firma(risposta($suite['cases']['107'], $cartella, valori($id, $issuer, $base), $chiesti), 'Response', $credenziali);
invia($c, $xml, $relay);
$pagina = $GLOBALS['ultima_pagina'];
preg_match('/consenso[^<]*/', $pagina, $m);
echo "M1  messaggio per nr22: ", $m[0] ?? '(non trovato)', "\n";

// Account non trovato.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$x = $caso; $x['response']['Attributes']['fiscalNumber'] = 'TINIT-RSSMRA80A01H501U';
$xml = firma(firma(risposta($x, $cartella, valori($id, $issuer, $base), $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
[$e] = invia($c, $xml, $relay);
$pagina = $GLOBALS['ultima_pagina'];
preg_match('/non corrisponde[^<]*/', $pagina, $m);
prova('A1 codice fiscale di nessun account', $e, FALSE);
echo "M2  messaggio: ", $m[0] ?? '(non trovato)', "\n";

// Uscita dal sito: LogoutRequest verso il gestore.
[$c, $jar, $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, $issuer, $base);
$xml = firma(firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
[$e] = invia($c, $xml, $relay);
prova('U0 accesso', $e, TRUE);
$dentroC = fn($cl) => str_contains((string) $cl->get('/user/logout/confirm')->getBody(), 'form_token');
echo "U1  dentro dopo l'accesso: ", $dentroC($c) ? 'sì' : 'no', "\n";
$form = (string) $c->get('/user/logout/confirm')->getBody();
preg_match('/name="form_build_id" value="([^"]+)"/', $form, $fb);
preg_match('/name="form_token" value="([^"]+)"/', $form, $ft);
preg_match('/name="form_id" value="([^"]+)"/', $form, $fi);
preg_match('/<input[^>]+type="submit"[^>]+value="([^"]+)"/', $form, $op);
$r = $c->post('/user/logout/confirm', ['form_params' => ['form_build_id' => $fb[1] ?? '', 'form_token' => $ft[1] ?? '', 'form_id' => $fi[1] ?? 'user_logout_confirm', 'op' => html_entity_decode($op[1] ?? 'Esci')]]);
$html = (string) $r->getBody();
preg_match('/action="([^"]+)"/', $html, $az);
preg_match('/name="SAMLRequest" value="([^"]+)"/', $html, $sr);
preg_match('/name="RelayState" value="([^"]+)"/', $html, $rs);
echo "U2  dopo «Esci»: ", $r->getStatusCode(), " verso ", $az[1] ?? '(nessun invio)', "\n";
if ($sr) {
  $lr = new DOMDocument(); $lr->loadXML(base64_decode(html_entity_decode($sr[1])));
  $dsig = new XMLSecurityDSig(); $dsig->idKeys = ['ID']; $dsig->locateSignature($lr); $dsig->canonicalizeSignedInfo(); $dsig->validateReference();
  $k = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'public']); $k->loadKey(\Drupal::service('symbolon.certificato')->pem(), FALSE, TRUE);
  echo "U3  LogoutRequest firmata: ", $dsig->verify($k) === 1 ? 'valida' : 'NON valida', "; NameID uguale all'accesso: ", trim($lr->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'NameID')->item(0)->textContent) === $v['NameID'] ? 'sì' : 'no', "\n";
  echo "U4  ancora dentro il sito? ", $dentroC($c) ? 'sì' : 'no', "\n";
  $ora = time();
  $risp = '<samlp:LogoutResponse xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="' . uuid() . '" Version="2.0" IssueInstant="' . istante($ora) . '" Destination="' . $base . '/symbolon/' . $sistema . '/logout" InResponseTo="' . $lr->documentElement->getAttribute('ID') . '"><saml:Issuer Format="urn:oasis:names:tc:SAML:2.0:nameid-format:entity">' . $issuer . '</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status></samlp:LogoutResponse>';
  $r = $c->post('/symbolon/' . $sistema . '/logout', ['form_params' => ['SAMLResponse' => base64_encode(firma($risp, 'LogoutResponse', $credenziali)), 'RelayState' => html_entity_decode($rs[1])]]);
  echo "U5  LogoutResponse firmata: ", $r->getStatusCode(), ' ', parse_url($r->getHeaderLine('Location'), PHP_URL_PATH), ' | ', esito($lr->documentElement->getAttribute('ID')), "\n";
  $r = $c->post('/symbolon/' . $sistema . '/logout', ['form_params' => ['SAMLResponse' => base64_encode($risp)]]);
  echo "U6  LogoutResponse non firmata: ", $r->getStatusCode(), " (rifiutata, persona comunque già fuori dal sito)\n";
}

// Uscita chiesta dal gestore.
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, $issuer, $base);
$xml = firma(firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
invia($c, $xml, $relay);
$dentro = fn() => str_contains((string) $c->get('/user/logout/confirm')->getBody(), 'form_token');
echo "G0  dentro dopo l'accesso: ", $dentro() ? 'sì' : 'no', "\n";
$altro = new Client(['base_uri' => $base, 'verify' => FALSE, 'allow_redirects' => FALSE, 'http_errors' => FALSE]);
$lreq = '<samlp:LogoutRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="' . uuid() . '" Version="2.0" IssueInstant="' . istante(time()) . '" Destination="' . $base . '/symbolon/' . $sistema . '/logout"><saml:Issuer Format="urn:oasis:names:tc:SAML:2.0:nameid-format:entity">' . $issuer . '</saml:Issuer><saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:transient" NameQualifier="' . $issuer . '">' . $v['NameID'] . '</saml:NameID><samlp:SessionIndex>' . $v['SessionIndex'] . '</samlp:SessionIndex></samlp:LogoutRequest>';
$r = $altro->post('/symbolon/' . $sistema . '/logout', ['form_params' => ['SAMLRequest' => base64_encode($lreq)]]);
echo "G1  LogoutRequest non firmata: ", $r->getStatusCode(), "; ancora dentro: ", $dentro() ? 'sì' : 'no', "\n";
$r = $altro->post('/symbolon/' . $sistema . '/logout', ['form_params' => ['SAMLRequest' => base64_encode(firma($lreq, 'LogoutRequest', $credenziali)), 'RelayState' => 'abc']]);
$html = (string) $r->getBody();
preg_match('/action="([^"]+)"/', $html, $az);
preg_match('/name="SAMLResponse" value="([^"]+)"/', $html, $sr);
$ok = FALSE;
if ($sr) {
  $lr = new DOMDocument(); $lr->loadXML(base64_decode(html_entity_decode($sr[1])));
  $dsig = new XMLSecurityDSig(); $dsig->idKeys = ['ID']; $dsig->locateSignature($lr); $dsig->canonicalizeSignedInfo(); $dsig->validateReference();
  $k = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'public']); $k->loadKey(\Drupal::service('symbolon.certificato')->pem(), FALSE, TRUE);
  $ok = $dsig->verify($k) === 1;
}
echo "G2  LogoutRequest firmata: ", $r->getStatusCode(), " LogoutResponse verso ", $az[1] ?? '-', ", firma ", $ok ? 'valida' : 'NON valida', "; ancora dentro: ", $dentro() ? 'sì' : 'no', "\n";

// Una risposta valida mandata all'indirizzo dell'altro sistema (SPID ↔ CIE).
[$c, , $id, $relay] = avvia($base, $chiaveGestore);
$v = valori($id, $issuer, $base);
$xml = firma(firma(risposta($caso, $cartella, $v, $chiesti), 'Assertion', $credenziali), 'Response', $credenziali);
$altroSistema = $sistema === 'cie' ? 'spid' : 'cie';
$r = $c->post('/symbolon/' . $altroSistema . '/acs', ['form_params' => ['SAMLResponse' => base64_encode($xml), 'RelayState' => $relay]]);
$e = $r->getStatusCode() === 303 && !str_contains($r->getHeaderLine('Location'), '/user/login');
prova('S1 risposta ' . strtoupper($sistema) . " all'indirizzo " . strtoupper($altroSistema), $e, FALSE);
