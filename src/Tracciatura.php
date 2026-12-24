<?php

namespace Drupal\symbolon;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;

/**
 * Tracciatura delle richieste e delle risposte SPID e CIE.
 *
 * Le Regole tecniche chiedono al fornitore di servizi di conservare per 24
 * mesi richieste e risposte di autenticazione. La tabella serve anche a
 * controllare che ogni risposta corrisponda a una richiesta del sito, fatta
 * da poco e non ancora usata.
 *
 * Contiene dati personali (le risposte dei gestori): si legge solo dal
 * database, non ha pagine, e il cron cancella le righe più vecchie di 24 mesi.
 */
class Tracciatura {

  /**
   * Tabella.
   */
  const TABELLA = 'symbolon_tracciatura';

  /**
   * Conservazione: 24 mesi (in secondi, 730 giorni).
   */
  const CONSERVAZIONE = 730 * 86400;

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   Il database.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   L'ora.
   */
  public function __construct(
    protected Connection $database,
    protected TimeInterface $time,
  ) {}

  /**
   * Registra una richiesta appena creata.
   *
   * @param string $id
   *   ID della AuthnRequest.
   * @param string $sistema
   *   Il sistema: 'spid' o 'cie'.
   * @param string $gestore
   *   entityID del gestore di identità.
   * @param string $livello
   *   Livello chiesto (SpidL1…).
   * @param string $xml
   *   La richiesta firmata.
   * @param string $relayState
   *   Il RelayState mandato con la richiesta.
   * @param string $destinazione
   *   Dove portare la persona dopo l'accesso (percorso interno).
   * @param string $legame
   *   Impronta SHA-256 del valore del cookie che lega la risposta al browser
   *   che ha fatto la richiesta.
   */
  public function richiesta(string $id, string $sistema, string $gestore, string $livello, string $xml, string $relayState, string $destinazione, string $legame): void {
    $this->database->insert(self::TABELLA)->fields([
      'richiesta_id' => $id,
      'sistema' => $sistema,
      'gestore' => $gestore,
      'livello' => $livello,
      'richiesta' => $xml,
      'relay_state' => $relayState,
      'destinazione' => mb_substr($destinazione, 0, 255),
      'legame' => $legame,
      'creata' => $this->time->getRequestTime(),
    ])->execute();
  }

  /**
   * Una richiesta dal suo ID, o NULL.
   */
  public function trova(string $id): ?array {
    $riga = $this->database->select(self::TABELLA, 't')
      ->fields('t')
      ->condition('richiesta_id', $id)
      ->execute()
      ->fetchAssoc();
    return $riga ?: NULL;
  }

  /**
   * Registra la risposta ricevuta e l'esito.
   *
   * @param string $richiestaId
   *   ID della richiesta a cui risponde (InResponseTo).
   * @param string $rispostaId
   *   ID della risposta.
   * @param string $xml
   *   La risposta così come è arrivata.
   * @param string $esito
   *   L'esito: 'accesso', oppure il motivo del rifiuto.
   * @param int|null $uid
   *   L'account in cui la persona è entrata.
   * @param string $nameId
   *   Il NameID dato dal gestore, per riconoscere una sua richiesta di
   *   uscita.
   *
   * @return bool
   *   FALSE se alla richiesta era già stata data una risposta: una risposta
   *   vale una volta sola.
   */
  public function risposta(string $richiestaId, string $rispostaId, string $xml, string $esito, ?int $uid = NULL, string $nameId = ''): bool {
    $aggiornate = $this->database->update(self::TABELLA)
      ->fields([
        'risposta_id' => mb_substr($rispostaId, 0, 128),
        'risposta' => $xml,
        'ricevuta' => $this->time->getRequestTime(),
        'esito' => mb_substr($esito, 0, 255),
        'uid' => $uid,
        'name_id' => $nameId !== '' ? mb_substr($nameId, 0, 255) : NULL,
      ])
      ->condition('richiesta_id', $richiestaId)
      ->isNull('ricevuta')
      ->execute();
    return $aggiornate > 0;
  }

  /**
   * L'account entrato con quel NameID dato da quel gestore, o NULL.
   *
   * Serve quando il gestore chiede l'uscita: indica la persona solo con il
   * NameID (transitorio) dato all'accesso.
   */
  public function accountDi(string $gestore, string $nameId): ?int {
    $uid = $this->database->select(self::TABELLA, 't')
      ->fields('t', ['uid'])
      ->condition('gestore', $gestore)
      ->condition('name_id', $nameId)
      ->isNotNull('uid')
      ->orderBy('id', 'DESC')
      ->range(0, 1)
      ->execute()
      ->fetchField();
    return $uid ? (int) $uid : NULL;
  }

  /**
   * Cancella le righe più vecchie di 24 mesi.
   *
   * @return int
   *   Quante righe sono state cancellate.
   */
  public function pulisci(): int {
    return (int) $this->database->delete(self::TABELLA)
      ->condition('creata', $this->time->getRequestTime() - self::CONSERVAZIONE, '<')
      ->execute();
  }

  /**
   * Definizione della tabella, per hook_schema().
   */
  public static function schema(): array {
    return [
      'description' => 'Sýmbolon: richieste e risposte SPID e CIE, conservate 24 mesi.',
      'fields' => [
        'id' => ['type' => 'serial', 'unsigned' => TRUE, 'not null' => TRUE],
        'richiesta_id' => ['type' => 'varchar_ascii', 'length' => 128, 'not null' => TRUE],
        'sistema' => ['type' => 'varchar_ascii', 'length' => 8, 'not null' => TRUE, 'default' => 'spid'],
        'gestore' => ['type' => 'varchar', 'length' => 255, 'not null' => TRUE, 'default' => ''],
        'livello' => ['type' => 'varchar_ascii', 'length' => 16, 'not null' => TRUE, 'default' => ''],
        'richiesta' => ['type' => 'text', 'size' => 'medium', 'not null' => FALSE],
        'relay_state' => ['type' => 'varchar_ascii', 'length' => 128, 'not null' => TRUE, 'default' => ''],
        'destinazione' => ['type' => 'varchar', 'length' => 255, 'not null' => TRUE, 'default' => ''],
        'legame' => ['type' => 'varchar_ascii', 'length' => 64, 'not null' => TRUE, 'default' => ''],
        'creata' => ['type' => 'int', 'not null' => TRUE, 'default' => 0],
        'risposta_id' => ['type' => 'varchar_ascii', 'length' => 128, 'not null' => FALSE],
        'risposta' => ['type' => 'text', 'size' => 'medium', 'not null' => FALSE],
        'ricevuta' => ['type' => 'int', 'not null' => FALSE],
        'esito' => ['type' => 'varchar', 'length' => 255, 'not null' => FALSE],
        'uid' => ['type' => 'int', 'unsigned' => TRUE, 'not null' => FALSE],
        'name_id' => ['type' => 'varchar', 'length' => 255, 'not null' => FALSE],
      ],
      'primary key' => ['id'],
      'unique keys' => ['richiesta_id' => ['richiesta_id']],
      'indexes' => [
        'creata' => ['creata'],
        'name_id' => ['name_id'],
      ],
    ];
  }

}
