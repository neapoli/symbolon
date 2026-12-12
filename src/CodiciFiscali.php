<?php

namespace Drupal\symbolon;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\symbolon\Plugin\Validation\Constraint\SymbolonCodiceFiscaleConstraintValidator as CodiceFiscale;

/**
 * Codici fiscali del personale: lettura dal ricevuto e controllo degli account.
 *
 * Il codice si salva nel campo field_codice_fiscale di Chrístes senza
 * prefisso: solo le 16 lettere e cifre, in maiuscolo.
 */
class CodiciFiscali {

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Le entità.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * Il codice fiscale ricevuto da SPID o CIE, pronto per il confronto.
   *
   * Toglie il prefisso eIDAS «TINIT-» se c'è, gli spazi e porta in
   * maiuscolo. Restituisce NULL se il prefisso è di un altro Paese o se il
   * resto non è un codice fiscale valido.
   */
  public static function normalizza(string $ricevuto): ?string {
    $codice = strtoupper(preg_replace('/\s+/', '', $ricevuto));
    if (str_starts_with($codice, 'TINIT-')) {
      $codice = substr($codice, 6);
    }
    elseif (str_starts_with($codice, 'TIN')) {
      return NULL;
    }
    return CodiceFiscale::formatoValido($codice) && CodiceFiscale::controlloValido($codice) ? $codice : NULL;
  }

  /**
   * Controlla i codici di tutti gli account, senza cambiare nulla.
   *
   * @param bool $senzaMancanti
   *   Se TRUE non elenca gli account senza codice (restano nei totali).
   *
   * @return array
   *   'righe': gli account con un problema, per uid; 'conta': i totali per
   *   tipo di problema; 'totale': quanti account ci sono.
   */
  public function verifica(bool $senzaMancanti = FALSE): array {
    $storage = $this->entityTypeManager->getStorage('user');
    $uids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', 0, '>')
      ->sort('uid')
      ->execute();

    $account = [];
    $perCodice = [];
    foreach (array_chunk($uids, 200) as $blocco) {
      /** @var \Drupal\user\UserInterface $utente */
      foreach ($storage->loadMultiple($blocco) as $utente) {
        $codice = $utente->hasField('field_codice_fiscale')
          ? strtoupper(preg_replace('/\s+/', '', (string) $utente->get('field_codice_fiscale')->value))
          : '';
        $account[$utente->id()] = [
          'uid' => $utente->id(),
          'utente' => $utente->getAccountName(),
          'nome' => $utente->getDisplayName(),
          'stato' => $utente->isActive() ? 'attivo' : 'bloccato',
          'codice' => $codice,
        ];
        if ($codice !== '') {
          $perCodice[$codice][] = $utente->id();
        }
      }
      $storage->resetCache($blocco);
    }

    [$righe, $conta] = self::analizza($account, $perCodice, $senzaMancanti);
    return ['righe' => $righe, 'conta' => $conta, 'totale' => count($account)];
  }

  /**
   * Trova i problemi dei codici, senza leggere né scrivere il database.
   *
   * @param array $account
   *   Per uid: uid, utente, nome, stato e codice già normalizzato.
   * @param array $perCodice
   *   Per codice: gli uid che lo hanno.
   * @param bool $senzaMancanti
   *   Se TRUE non elenca gli account senza codice.
   *
   * @return array
   *   Le righe da mostrare e i totali per tipo di problema.
   */
  public static function analizza(array $account, array $perCodice, bool $senzaMancanti): array {
    $righe = [];
    $conta = ['mancante' => 0, 'sbagliato' => 0, 'doppio' => 0];
    foreach ($account as $uid => $riga) {
      $codice = $riga['codice'];
      if ($codice === '') {
        $conta['mancante']++;
        if ($senzaMancanti) {
          continue;
        }
        $riga['problema'] = 'manca';
      }
      elseif (!CodiceFiscale::formatoValido($codice)) {
        $conta['sbagliato']++;
        $riga['problema'] = 'non è un codice fiscale';
      }
      elseif (!CodiceFiscale::controlloValido($codice)) {
        $conta['sbagliato']++;
        $riga['problema'] = "l'ultimo carattere non torna";
      }
      else {
        $riga['problema'] = '';
      }
      if ($codice !== '' && count($perCodice[$codice]) > 1) {
        $conta['doppio']++;
        $altri = array_diff($perCodice[$codice], [$uid]);
        $doppio = 'uguale a uid ' . implode(', ', $altri);
        $riga['problema'] = $riga['problema'] === '' ? $doppio : $riga['problema'] . '; ' . $doppio;
      }
      if ($riga['problema'] !== '') {
        $righe[$uid] = $riga;
      }
    }

    return [$righe, $conta];
  }

}
