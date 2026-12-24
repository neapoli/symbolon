<?php

namespace Drupal\symbolon\Spid;

/**
 * Un messaggio di un gestore che non si accetta.
 *
 * Il motivo (in getMessage()) è tecnico: va nella tracciatura e nel
 * registro del sito, non alla persona. Alla persona si mostra il messaggio,
 * che per i codici di errore SPID è quello previsto dalle Regole.
 */
class RispostaRifiutata extends \RuntimeException {

  /**
   * Costruttore.
   *
   * @param string $motivo
   *   Il motivo tecnico.
   * @param string $messaggio
   *   Il messaggio per la persona; vuoto per quello generico.
   */
  public function __construct(string $motivo, public readonly string $messaggio = '') {
    parent::__construct($motivo);
  }

}
