<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Utility\Html;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invio dei messaggi al gestore (binding HTTP-POST) e cookie di legame.
 */
class Invio {

  /**
   * Nome del cookie che lega la risposta al browser della richiesta.
   */
  const COOKIE = 'symbolon_spid';

  /**
   * Durata del cookie, in secondi.
   */
  const DURATA = 900;

  /**
   * La pagina che manda un messaggio al gestore e si invia da sé.
   *
   * @param string $azione
   *   Indirizzo del gestore.
   * @param string $campo
   *   SAMLRequest o SAMLResponse.
   * @param string $xml
   *   Il messaggio firmato.
   * @param string $relayState
   *   Il RelayState, o vuoto.
   */
  public static function pagina(string $azione, string $campo, string $xml, string $relayState = ''): Response {
    $azione = Html::escape($azione);
    $campo = Html::escape($campo);
    $valore = Html::escape(base64_encode($xml));
    $relay = $relayState !== '' ? '<input type="hidden" name="RelayState" value="' . Html::escape($relayState) . '">' : '';
    $testo = Html::escape((string) t("Collegamento al gestore dell'identità digitale…"));
    $pulsante = Html::escape((string) t('Continua'));
    $html = <<<HTML
<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"><meta name="robots" content="noindex"><title>SPID</title></head>
<body onload="document.forms[0].submit()">
<form method="post" action="{$azione}">
<input type="hidden" name="{$campo}" value="{$valore}">
{$relay}
<p>{$testo}</p>
<noscript><button type="submit">{$pulsante}</button></noscript>
</form>
</body>
</html>
HTML;
    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=UTF-8',
      'Cache-Control' => 'no-store',
      'X-Frame-Options' => 'DENY',
    ]);
  }

  /**
   * Mette nel browser il cookie di legame.
   *
   * La risposta del gestore arriva con un POST da un altro sito: il cookie
   * deve essere SameSite=None (quindi Secure) per tornare indietro.
   */
  public static function lega(Response $risposta, Request $request, string $valore): void {
    $risposta->headers->setCookie(Cookie::create(
      self::COOKIE,
      $valore,
      time() + self::DURATA,
      $request->getBasePath() . '/',
      NULL,
      TRUE,
      TRUE,
      FALSE,
      Cookie::SAMESITE_NONE,
    ));
  }

  /**
   * Toglie il cookie di legame.
   */
  public static function slega(Response $risposta, Request $request): void {
    $risposta->headers->clearCookie(self::COOKIE, $request->getBasePath() . '/', NULL, TRUE, TRUE, Cookie::SAMESITE_NONE);
  }

}
