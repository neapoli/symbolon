<?php

namespace Drupal\symbolon\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\symbolon\Plugin\Validation\Constraint\SymbolonCodiceFiscaleConstraintValidator as CodiceFiscale;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Comandi Drush del modulo Sýmbolon.
 */
class SymbolonCommands extends DrushCommands {

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Le entità.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * Controlla i codici fiscali degli account, senza cambiare nulla.
   *
   * Elenca gli account con il codice mancante, scritto male, con il
   * carattere di controllo sbagliato o uguale a quello di un altro account:
   * con SPID e CIE nessuno di questi potrebbe entrare.
   */
  #[CLI\Command(name: 'symbolon:verifica-codici', aliases: ['symbolon-verifica'])]
  #[CLI\Option(name: 'senza-mancanti', description: 'Non elenca gli account senza codice fiscale (restano nei totali).')]
  #[CLI\FieldLabels(labels: [
    'uid' => 'Uid',
    'utente' => 'Utente',
    'stato' => 'Stato',
    'codice' => 'Codice fiscale',
    'problema' => 'Problema',
  ])]
  #[CLI\Usage(name: 'drush symbolon:verifica-codici', description: 'Elenca gli account da correggere.')]
  #[CLI\Usage(name: 'drush symbolon:verifica-codici --senza-mancanti', description: 'Solo codici sbagliati o doppi.')]
  #[CLI\Usage(name: 'drush symbolon:verifica-codici --format=csv > codici.csv', description: 'Elenco in un file da aprire col foglio di calcolo.')]
  public function verificaCodici(array $options = ['senza-mancanti' => FALSE, 'format' => 'table']): RowsOfFields {
    $storage = $this->entityTypeManager->getStorage('user');
    $uids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', 0, '>')
      ->sort('uid')
      ->execute();

    $account = [];
    $perCodice = [];
    foreach (array_chunk($uids, 200) as $blocco) {
      foreach ($storage->loadMultiple($blocco) as $utente) {
        $codice = $utente->hasField('field_codice_fiscale')
          ? strtoupper(preg_replace('/\s+/', '', (string) $utente->get('field_codice_fiscale')->value))
          : '';
        $account[$utente->id()] = [
          'uid' => $utente->id(),
          'utente' => $utente->getAccountName(),
          'stato' => $utente->isActive() ? 'attivo' : 'bloccato',
          'codice' => $codice,
        ];
        if ($codice !== '') {
          $perCodice[$codice][] = $utente->id();
        }
      }
      $storage->resetCache($blocco);
    }

    [$righe, $conta] = self::analizza($account, $perCodice, (bool) $options['senza-mancanti']);

    $this->logger()->notice(sprintf(
      '%d account: %d senza codice, %d con codice sbagliato, %d con codice uguale a quello di un altro account.',
      count($account), $conta['mancante'], $conta['sbagliato'], $conta['doppio'],
    ));
    if (!$righe) {
      $this->logger()->success('Nessun codice da correggere.');
    }
    return new RowsOfFields($righe);
  }

  /**
   * Trova i problemi dei codici, senza leggere né scrivere il database.
   *
   * @param array $account
   *   Per uid: uid, utente, stato e codice già normalizzato.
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
