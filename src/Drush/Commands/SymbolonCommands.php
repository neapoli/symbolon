<?php

namespace Drupal\symbolon\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\symbolon\CodiciFiscali;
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
   * @param \Drupal\symbolon\CodiciFiscali $codiciFiscali
   *   Il controllo dei codici fiscali.
   */
  public function __construct(protected CodiciFiscali $codiciFiscali) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static($container->get('symbolon.codici_fiscali'));
  }

  /**
   * Controlla i codici fiscali degli account, senza cambiare nulla.
   *
   * Elenca gli account con il codice mancante, scritto male, con il
   * carattere di controllo sbagliato o uguale a quello di un altro account:
   * con SPID e CIE nessuno di questi potrebbe entrare. Lo stesso elenco è
   * nella pagina Persone → Codici fiscali.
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
    $esito = $this->codiciFiscali->verifica((bool) $options['senza-mancanti']);
    $conta = $esito['conta'];
    $this->logger()->notice(sprintf(
      '%d account: %d senza codice, %d con codice sbagliato, %d con codice uguale a quello di un altro account.',
      $esito['totale'], $conta['mancante'], $conta['sbagliato'], $conta['doppio'],
    ));
    if (!$esito['righe']) {
      $this->logger()->success('Nessun codice da correggere.');
    }
    $campi = ['uid', 'utente', 'stato', 'codice', 'problema'];
    return new RowsOfFields(array_map(
      fn(array $riga) => array_intersect_key($riga, array_flip($campi)),
      $esito['righe'],
    ));
  }

}
