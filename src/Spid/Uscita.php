<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\symbolon\Certificato;
use Drupal\symbolon\Tracciatura;

/**
 * Uscita (Single Logout) SPID in HTTP-POST.
 *
 * - Uscita dal sito: si manda al gestore una LogoutRequest firmata e il
 *   gestore risponde con una LogoutResponse.
 * - Uscita chiesta dal gestore: arriva una LogoutRequest, si chiudono le
 *   sessioni dell'account e si risponde con una LogoutResponse firmata.
 */
class Uscita {

  /**
   * Costruttore.
   *
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   EntityID e indirizzi.
   * @param \Drupal\symbolon\Certificato $certificato
   *   Certificato e chiave.
   * @param \Drupal\symbolon\Spid\RegistroIdp $registro
   *   I gestori.
   * @param \Drupal\symbolon\Tracciatura $tracciatura
   *   Le richieste fatte.
   * @param \Drupal\Component\Uuid\UuidInterface $uuid
   *   Per gli ID.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   L'ora.
   */
  public function __construct(
    protected Indirizzi $indirizzi,
    protected Certificato $certificato,
    protected RegistroIdp $registro,
    protected Tracciatura $tracciatura,
    protected UuidInterface $uuid,
    protected TimeInterface $time,
  ) {}

  /**
   * La LogoutRequest firmata per uscire dal gestore.
   *
   * @param array $sessione
   *   I dati SPID salvati nella sessione all'accesso.
   *
   * @return array{id: string, xml: string, slo: string}|null
   *   ID, XML e indirizzo del gestore, o NULL se il gestore non è più nel
   *   registro o non ha un indirizzo di uscita.
   */
  public function richiesta(array $sessione): ?array {
    $sistema = $sessione['sistema'] ?? 'spid';
    $gestore = $this->registro->perEntityId($sessione['gestore'] ?? '', $sistema);
    if (!$gestore || $gestore['slo'] === '') {
      return NULL;
    }
    $doc = new \DOMDocument('1.0', 'UTF-8');
    $id = $this->nuovoId();
    $radice = $doc->createElementNS(Saml::NS_SAMLP, 'samlp:LogoutRequest');
    $radice->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml', Saml::NS_SAML);
    $radice->setAttribute('ID', $id);
    $radice->setAttribute('Version', '2.0');
    $radice->setAttribute('IssueInstant', $this->istante());
    $radice->setAttribute('Destination', $gestore['slo']);
    $doc->appendChild($radice);
    $this->issuer($doc, $radice, $sistema);
    $nameId = $doc->createElementNS(Saml::NS_SAML, 'saml:NameID', htmlspecialchars($sessione['name_id'], ENT_XML1));
    $nameId->setAttribute('NameQualifier', $sessione['name_qualifier']);
    $nameId->setAttribute('Format', Saml::TRANSIENT);
    $radice->appendChild($nameId);
    if (($sessione['session_index'] ?? '') !== '') {
      $radice->appendChild($doc->createElementNS(Saml::NS_SAMLP, 'samlp:SessionIndex', htmlspecialchars($sessione['session_index'], ENT_XML1)));
    }
    Saml::firma($radice, $nameId, $this->certificato->chiavePerFirmare(), $this->certificato->pem());
    return [
      'id' => $id,
      'xml' => $doc->saveXML($radice),
      'slo' => $gestore['slo'],
      'gestore' => $gestore['entity_id'],
      'sistema' => $sistema,
    ];
  }

  /**
   * Verifica la LogoutResponse del gestore a una nostra LogoutRequest.
   *
   * @return array
   *   La riga della tracciatura della richiesta.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public function verificaRisposta(\DOMDocument $doc): array {
    $radice = $doc->documentElement;
    $richiesta = $this->tracciatura->trova(Saml::attributo($radice, 'InResponseTo'));
    if (!$richiesta || $richiesta['livello'] !== 'logout' || $richiesta['ricevuta'] !== NULL) {
      throw new RispostaRifiutata('LogoutResponse: InResponseTo non corrisponde a una richiesta di uscita');
    }
    $gestore = $this->registro->perEntityId($richiesta['gestore'], $richiesta['sistema']);
    if (!$gestore) {
      throw new RispostaRifiutata('LogoutResponse: gestore non più nel registro');
    }
    $this->verificaMessaggio($doc, $gestore, (int) $richiesta['creata']);
    $codice = Saml::unico(Saml::unico($radice, Saml::NS_SAMLP, 'Status'), Saml::NS_SAMLP, 'StatusCode');
    if (Saml::attributo($codice, 'Value') !== Saml::SUCCESS) {
      throw new RispostaRifiutata('LogoutResponse: esito ' . $codice->getAttribute('Value'));
    }
    return $richiesta;
  }

  /**
   * Verifica una LogoutRequest mandata dal gestore.
   *
   * @return array
   *   id, gestore (dati del registro), name_id, session_index.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public function verificaRichiesta(\DOMDocument $doc, string $sistema = 'spid'): array {
    $radice = $doc->documentElement;
    $issuer = Saml::unico($radice, Saml::NS_SAML, 'Issuer');
    $gestore = $this->registro->perEntityId(trim($issuer->textContent), $sistema);
    if (!$gestore) {
      throw new RispostaRifiutata('LogoutRequest: gestore sconosciuto');
    }
    $this->verificaMessaggio($doc, $gestore, NULL);
    $nameId = Saml::unico($radice, Saml::NS_SAML, 'NameID');
    $indici = Saml::figli($radice, Saml::NS_SAMLP, 'SessionIndex');
    return [
      'id' => Saml::attributo($radice, 'ID'),
      'gestore' => $gestore,
      'name_id' => trim($nameId->textContent),
      'session_index' => $indici ? trim($indici[0]->textContent) : '',
    ];
  }

  /**
   * La LogoutResponse firmata a una LogoutRequest del gestore.
   *
   * @return array{xml: string, slo: string}
   *   XML e indirizzo a cui mandarla.
   */
  public function risposta(array $richiesta, bool $riuscita): array {
    $gestore = $richiesta['gestore'];
    $doc = new \DOMDocument('1.0', 'UTF-8');
    $radice = $doc->createElementNS(Saml::NS_SAMLP, 'samlp:LogoutResponse');
    $radice->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml', Saml::NS_SAML);
    $radice->setAttribute('ID', $this->nuovoId());
    $radice->setAttribute('Version', '2.0');
    $radice->setAttribute('IssueInstant', $this->istante());
    $radice->setAttribute('Destination', $gestore['slo']);
    $radice->setAttribute('InResponseTo', $richiesta['id']);
    $doc->appendChild($radice);
    $this->issuer($doc, $radice, $gestore['sistema'] ?? 'spid');
    $stato = $doc->createElementNS(Saml::NS_SAMLP, 'samlp:Status');
    $codice = $doc->createElementNS(Saml::NS_SAMLP, 'samlp:StatusCode');
    $codice->setAttribute('Value', $riuscita ? Saml::SUCCESS : 'urn:oasis:names:tc:SAML:2.0:status:Responder');
    $stato->appendChild($codice);
    $radice->appendChild($stato);
    Saml::firma($radice, $stato, $this->certificato->chiavePerFirmare(), $this->certificato->pem());
    return ['xml' => $doc->saveXML($radice), 'slo' => $gestore['slo']];
  }

  /**
   * Controlli comuni ai messaggi di uscita del gestore: firma obbligatoria.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  protected function verificaMessaggio(\DOMDocument $doc, array $gestore, ?int $creata): void {
    $radice = $doc->documentElement;
    $nome = $radice->localName;
    Saml::attributo($radice, 'ID');
    if ($radice->getAttribute('Version') !== '2.0') {
      throw new RispostaRifiutata($nome . ': Version diversa da 2.0');
    }
    $istante = Saml::istante($radice, 'IssueInstant');
    $ora = $this->time->getCurrentTime();
    if ($istante > $ora + Saml::TOLLERANZA || $istante < ($creata ?? $ora - 600) - Saml::TOLLERANZA) {
      throw new RispostaRifiutata($nome . ': IssueInstant fuori tempo');
    }
    if (Saml::attributo($radice, 'Destination') !== $this->indirizzi->url('logout', $gestore['sistema'] ?? 'spid')) {
      throw new RispostaRifiutata($nome . ': Destination diversa dall\'indirizzo di uscita');
    }
    Saml::verificaIssuer($radice, $gestore['entity_id'], FALSE);
    if (Saml::contaFirme($doc) !== 1) {
      throw new RispostaRifiutata($nome . ': firme in posizioni non ammesse');
    }
    Saml::verificaFirma($radice, $gestore['certificati']);
  }

  /**
   * Issuer del sito.
   */
  protected function issuer(\DOMDocument $doc, \DOMElement $radice, string $sistema): void {
    $entityId = $this->indirizzi->entityId($sistema);
    $issuer = $doc->createElementNS(Saml::NS_SAML, 'saml:Issuer', htmlspecialchars($entityId, ENT_XML1));
    $issuer->setAttribute('NameQualifier', $entityId);
    $issuer->setAttribute('Format', Saml::ENTITY);
    $radice->appendChild($issuer);
  }

  /**
   * Un ID nuovo (xs:ID: inizia con «_»).
   */
  protected function nuovoId(): string {
    return '_' . str_replace('-', '', $this->uuid->generate());
  }

  /**
   * L'istante di adesso in UTC.
   */
  protected function istante(): string {
    return gmdate('Y-m-d\TH:i:s\Z', $this->time->getCurrentTime());
  }

}
