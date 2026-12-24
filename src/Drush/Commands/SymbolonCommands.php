<?php

namespace Drupal\symbolon\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\symbolon\Certificato;
use Drupal\symbolon\CodiciFiscali;
use Drupal\symbolon\Spid\Indirizzi;
use Drupal\symbolon\Spid\RegistroIdp;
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
   * @param \Drupal\symbolon\Spid\RegistroIdp $registro
   *   I gestori di identità SPID.
   * @param \Drupal\symbolon\Certificato $certificato
   *   Certificato e chiave.
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   EntityID e indirizzi.
   */
  public function __construct(
    protected CodiciFiscali $codiciFiscali,
    protected RegistroIdp $registro,
    protected Certificato $certificato,
    protected Indirizzi $indirizzi,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('symbolon.codici_fiscali'),
      $container->get('symbolon.spid.registro'),
      $container->get('symbolon.certificato'),
      $container->get('symbolon.spid.indirizzi'),
    );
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

  /**
   * Aggiorna l'elenco dei gestori SPID dal registro AgID e lo mostra.
   *
   * Il registro si accetta solo con la firma di AgID; se non riesce resta
   * l'elenco precedente.
   */
  #[CLI\Command(name: 'symbolon:registro', aliases: ['symbolon-registro'])]
  #[CLI\Option(name: 'senza-aggiornare', description: 'Mostra l\'elenco attuale senza scaricarlo.')]
  #[CLI\FieldLabels(labels: [
    'chiave' => 'Chiave',
    'nome' => 'Gestore',
    'entity_id' => 'entityID',
    'certificati' => 'Certificati',
  ])]
  #[CLI\Usage(name: 'drush symbolon:registro', description: 'Aggiorna e mostra i gestori.')]
  public function registro(array $options = ['senza-aggiornare' => FALSE, 'format' => 'table']): RowsOfFields {
    if (!$options['senza-aggiornare']) {
      if ($this->registro->aggiorna()) {
        \Drupal::service('cache_tags.invalidator')->invalidateTags(['symbolon_registro_idp']);
        $this->logger()->success('Registro AgID scaricato e firma verificata.');
      }
      else {
        $this->logger()->error('Registro non aggiornato: ' . $this->registro->stato()['errore'] . '. Resta l\'elenco precedente.');
      }
    }
    $righe = [];
    foreach ($this->registro->gestori() as $chiave => $gestore) {
      $righe[] = [
        'chiave' => $chiave,
        'nome' => $gestore['nome'],
        'entity_id' => $gestore['entity_id'],
        'certificati' => count($gestore['certificati']),
      ];
    }
    return new RowsOfFields($righe);
  }

  /**
   * Crea chiave e certificato SPID della scuola (Avviso SPID n. 29).
   *
   * Solo se non ci sono già. I dati vengono dalle impostazioni salvate;
   * l'entityID dall'indirizzo del sito, che va dato con --uri.
   */
  #[CLI\Command(name: 'symbolon:certificato', aliases: ['symbolon-certificato'])]
  #[CLI\Option(name: 'anni', description: 'Durata in anni (da 1 a 20).')]
  #[CLI\Option(name: 'prova', description: 'Mostra i dati senza creare nulla.')]
  #[CLI\Usage(name: 'drush --uri=https://www.scuola.edu.it symbolon:certificato --prova', description: 'Controlla i dati.')]
  #[CLI\Usage(name: 'drush --uri=https://www.scuola.edu.it symbolon:certificato --anni=10', description: 'Crea il certificato.')]
  public function certificato(array $options = ['anni' => 10, 'prova' => FALSE]): void {
    $ente = \Drupal::config('symbolon.settings')->get('ente');
    $dati = $this->certificato->datiNuovo($ente['nome'] ?? '', $ente['codice_ipa'] ?? '', $ente['comune'] ?? '', $this->indirizzi->entityId());
    foreach ($dati['dn'] as $campo => $valore) {
      $this->output()->writeln(sprintf('  %-24s %s', $campo, $valore));
    }
    if ($dati['problemi']) {
      throw new \RuntimeException('Certificato non creato: ' . implode('; ', $dati['problemi']) . '.');
    }
    if ($options['prova']) {
      $this->logger()->success('Dati pronti: senza --prova il certificato viene creato.');
      return;
    }
    if (!$this->io()->confirm(sprintf('Creare il certificato per %d anni con questi dati?', (int) $options['anni']), FALSE)) {
      return;
    }
    $this->certificato->crea($dati['dn'], (int) $options['anni']);
    $this->logger()->success('Certificato creato in ' . $this->certificato->cartella() . '.');
  }

}
