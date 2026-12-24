<?php

namespace Drupal\symbolon;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;

/**
 * Trasforma in HTML le guide del modulo, scritte in Markdown.
 *
 * Capisce solo quello che le guide usano: titoli (## e ###), paragrafi,
 * elenchi puntati e numerati con righe di continuazione, blocchi di codice
 * tra ```, e dentro il testo `codice`, **grassetto**, *corsivo*,
 * [testo](indirizzo) e gli indirizzi https scritti per intero. Il testo viene
 * sempre fatto passare per Html::escape(): il risultato contiene solo i tag
 * prodotti qui.
 */
class Guida {

  /**
   * L'HTML di un testo Markdown.
   *
   * Il titolo principale (# …) si salta: lo dà la pagina.
   */
  public static function html(string $markdown): string {
    $righe = preg_split('/\R/', $markdown);
    $html = [];
    $paragrafo = [];
    // Elenco aperto: 'ul' o 'ol', con le voci (ognuna un array di righe).
    $elenco = NULL;
    $voci = [];
    $codice = NULL;

    $chiudiParagrafo = function () use (&$paragrafo, &$html) {
      if ($paragrafo) {
        $html[] = '<p>' . self::inline(implode(' ', $paragrafo)) . '</p>';
        $paragrafo = [];
      }
    };
    $chiudiElenco = function () use (&$elenco, &$voci, &$html) {
      if ($elenco) {
        $html[] = "<$elenco>";
        foreach ($voci as $voce) {
          $html[] = '<li>' . self::inline(implode(' ', $voce)) . '</li>';
        }
        $html[] = "</$elenco>";
      }
      $elenco = NULL;
      $voci = [];
    };

    foreach ($righe as $riga) {
      if ($codice !== NULL) {
        if (str_starts_with(trim($riga), '```')) {
          $html[] = '<pre><code>' . Html::escape(implode("\n", $codice)) . '</code></pre>';
          $codice = NULL;
        }
        else {
          $codice[] = $riga;
        }
        continue;
      }
      if (str_starts_with(trim($riga), '```')) {
        $chiudiParagrafo();
        $chiudiElenco();
        $codice = [];
        continue;
      }
      if (trim($riga) === '') {
        $chiudiParagrafo();
        // Una riga vuota chiude l'elenco solo se non segue una voce.
        continue;
      }
      if (preg_match('/^(#{1,3}) (.+)$/', $riga, $m)) {
        $chiudiParagrafo();
        $chiudiElenco();
        if (strlen($m[1]) > 1) {
          $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
          $html[] = "<$tag>" . self::inline($m[2]) . "</$tag>";
        }
        continue;
      }
      if (preg_match('/^(-|\d+\.) (.+)$/', $riga, $m)) {
        $chiudiParagrafo();
        $tipo = $m[1] === '-' ? 'ul' : 'ol';
        if ($elenco !== $tipo) {
          $chiudiElenco();
          $elenco = $tipo;
        }
        $voci[] = [$m[2]];
        continue;
      }
      if ($elenco && preg_match('/^\s+\S/', $riga)) {
        $voci[count($voci) - 1][] = trim($riga);
        continue;
      }
      $chiudiElenco();
      $paragrafo[] = trim($riga);
    }
    if ($codice !== NULL) {
      $html[] = '<pre><code>' . Html::escape(implode("\n", $codice)) . '</code></pre>';
    }
    $chiudiParagrafo();
    $chiudiElenco();
    return implode("\n", $html);
  }

  /**
   * Il testo di una riga: codice, grassetto e collegamenti.
   */
  protected static function inline(string $testo): string {
    // Prima i pezzi di codice, che restano come sono.
    $parti = preg_split('/(`[^`]+`)/', $testo, -1, PREG_SPLIT_DELIM_CAPTURE);
    $risultato = '';
    foreach ($parti as $parte) {
      if (preg_match('/^`([^`]+)`$/', $parte, $m)) {
        $risultato .= '<code>' . Html::escape($m[1]) . '</code>';
        continue;
      }
      $parte = Html::escape($parte);
      $parte = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $parte);
      $parte = preg_replace('/(?<![\w*])\*([^*\s][^*]*?)\*(?![\w*])/u', '<em>$1</em>', $parte);
      // [testo](https://…) e poi gli indirizzi https scritti per intero.
      $parte = preg_replace_callback('/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/', fn($m) => self::collegamento($m[2], $m[1]), $parte);
      $parte = preg_replace_callback('/(?<![">])(https:\/\/[^\s<]+[^\s<.,;:)»])/', fn($m) => self::collegamento($m[1], $m[1]), $parte);
      $risultato .= $parte;
    }
    return $risultato;
  }

  /**
   * Un collegamento esterno, che si apre in un'altra scheda.
   */
  protected static function collegamento(string $indirizzo, string $testo): string {
    $indirizzo = html_entity_decode($indirizzo, ENT_QUOTES);
    if (!UrlHelper::isValid($indirizzo, TRUE)) {
      return $testo;
    }
    return '<a href="' . Html::escape($indirizzo) . '" target="_blank" rel="noopener">' . $testo . '</a>';
  }

}
