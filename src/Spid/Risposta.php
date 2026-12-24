<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\symbolon\CodiciFiscali;
use Drupal\symbolon\Tracciatura;

/**
 * Verifica della risposta di autenticazione SPID (Response, HTTP-POST).
 *
 * Segue le Regole tecniche SPID e i casi di prova di spid-saml-check:
 * qualunque elemento mancante, diverso dall'atteso o fuori tempo fa
 * rifiutare la risposta. Si leggono i dati solo dall'unica Assertion, dopo
 * averne verificato la firma con i certificati del gestore presi dal
 * registro AgID.
 */
class Risposta {

  /**
   * Quanto vale una richiesta: dopo, la risposta non si accetta più.
   */
  const VALIDITA_RICHIESTA = 900;

  /**
   * Livelli SPID, in ordine.
   */
  const LIVELLI = ['SpidL1' => 1, 'SpidL2' => 2, 'SpidL3' => 3];

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   La configurazione.
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   EntityID e indirizzi.
   * @param \Drupal\symbolon\Spid\RegistroIdp $registro
   *   I gestori.
   * @param \Drupal\symbolon\Tracciatura $tracciatura
   *   Le richieste fatte.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   L'ora.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected Indirizzi $indirizzi,
    protected RegistroIdp $registro,
    protected Tracciatura $tracciatura,
    protected TimeInterface $time,
  ) {}

  /**
   * Trova la richiesta a cui risponde la risposta, senza verificarla.
   *
   * Serve per registrare nella tracciatura anche le risposte rifiutate.
   *
   * @return array{0: \DOMDocument, 1: array}
   *   Il documento e la riga della tracciatura.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public function richiestaDi(string $xml): array {
    $doc = Saml::carica($xml);
    $radice = $doc->documentElement;
    if ($radice->namespaceURI !== Saml::NS_SAMLP || $radice->localName !== 'Response') {
      throw new RispostaRifiutata('non è una Response SAML');
    }
    $inRisposta = Saml::attributo($radice, 'InResponseTo');
    $richiesta = $this->tracciatura->trova($inRisposta);
    if (!$richiesta || $richiesta['livello'] === 'logout') {
      throw new RispostaRifiutata('InResponseTo non corrisponde a una richiesta del sito');
    }
    return [$doc, $richiesta];
  }

  /**
   * Verifica la risposta e ne restituisce i dati.
   *
   * @param \DOMDocument $doc
   *   La risposta, da richiestaDi().
   * @param array $richiesta
   *   La riga della tracciatura, da richiestaDi().
   * @param string $relayState
   *   Il RelayState ricevuto.
   * @param string $legame
   *   Il valore del cookie del browser.
   *
   * @return array
   *   codice_fiscale, livello, name_id, name_qualifier, session_index,
   *   gestore (entityID), sistema (spid o cie), attributi (nome => valore), destinazione.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public function verifica(\DOMDocument $doc, array $richiesta, string $relayState, string $legame): array {
    $ora = $this->time->getCurrentTime();
    $radice = $doc->documentElement;

    // La richiesta: del sito, recente, mai usata, fatta da questo browser.
    if ($richiesta['ricevuta'] !== NULL) {
      throw new RispostaRifiutata('alla richiesta era già arrivata una risposta');
    }
    if ($ora - (int) $richiesta['creata'] > self::VALIDITA_RICHIESTA) {
      throw new RispostaRifiutata('richiesta scaduta', (string) t('È passato troppo tempo dalla richiesta di accesso: riprova.'));
    }
    if ($legame === '' || !hash_equals($richiesta['legame'], hash('sha256', $legame))) {
      throw new RispostaRifiutata('la risposta arriva da un browser diverso da quello della richiesta');
    }
    if (!hash_equals($richiesta['relay_state'], $relayState)) {
      throw new RispostaRifiutata('RelayState diverso da quello della richiesta');
    }
    $sistema = $richiesta['sistema'];
    $gestore = $this->registro->perEntityId($richiesta['gestore'], $sistema);
    if (!$gestore) {
      throw new RispostaRifiutata('gestore della richiesta non più nel registro');
    }
    $acs = $this->indirizzi->url('acs', $sistema);
    $entityId = $this->indirizzi->entityId($sistema);
    $inizio = (int) $richiesta['creata'] - Saml::TOLLERANZA;
    $fine = $ora + Saml::TOLLERANZA;

    // Response.
    Saml::attributo($radice, 'ID');
    if ($radice->getAttribute('Version') !== '2.0') {
      throw new RispostaRifiutata('Response: Version diversa da 2.0');
    }
    $istante = Saml::istante($radice, 'IssueInstant');
    if ($istante < $inizio || $istante > $fine) {
      throw new RispostaRifiutata('Response: IssueInstant fuori dal tempo della richiesta');
    }
    if (Saml::attributo($radice, 'Destination') !== $acs) {
      throw new RispostaRifiutata('Response: Destination diversa dall\'indirizzo ACS');
    }
    Saml::verificaIssuer($radice, $gestore['entity_id'], FALSE);

    // Nessuna firma fuori posto: solo quella della Response (facoltativa) e
    // quella dell'unica Assertion.
    $firmaResponse = count(Saml::figli($radice, Saml::NS_DS, 'Signature'));
    $asserzioni = $doc->getElementsByTagNameNS(Saml::NS_SAML, 'Assertion');
    $firmeAttese = $firmaResponse;
    foreach ($asserzioni as $a) {
      $firmeAttese += count(Saml::figli($a, Saml::NS_DS, 'Signature'));
    }
    if (Saml::contaFirme($doc) !== $firmeAttese) {
      throw new RispostaRifiutata('firme in posizioni non ammesse');
    }
    if ($firmaResponse) {
      Saml::verificaFirma($radice, $gestore['certificati']);
    }

    // Esito.
    $stato = Saml::unico($radice, Saml::NS_SAMLP, 'Status');
    $codice = Saml::unico($stato, Saml::NS_SAMLP, 'StatusCode');
    $valore = Saml::attributo($codice, 'Value');
    if ($valore !== Saml::SUCCESS) {
      $testo = '';
      foreach (Saml::figli($stato, Saml::NS_SAMLP, 'StatusMessage') as $m) {
        $testo .= ' ' . trim($m->textContent);
      }
      $errore = preg_match('/ErrorCode nr(\d+)/i', $testo, $p) ? (int) $p[1] : 0;
      throw new RispostaRifiutata('esito ' . $valore . ($errore ? ' ErrorCode nr' . $errore : ''), self::messaggioErrore($errore));
    }

    // Assertion: una sola, figlia della Response, firmata dal gestore.
    if ($asserzioni->length !== 1 || $doc->getElementsByTagNameNS(Saml::NS_SAML, 'EncryptedAssertion')->length) {
      throw new RispostaRifiutata('attesa una sola Assertion, trovate ' . $asserzioni->length);
    }
    $asserzione = $asserzioni->item(0);
    if (!$asserzione->parentNode->isSameNode($radice)) {
      throw new RispostaRifiutata('Assertion non figlia della Response');
    }
    Saml::verificaFirma($asserzione, $gestore['certificati']);

    Saml::attributo($asserzione, 'ID');
    if ($asserzione->getAttribute('Version') !== '2.0') {
      throw new RispostaRifiutata('Assertion: Version diversa da 2.0');
    }
    $istante = Saml::istante($asserzione, 'IssueInstant');
    if ($istante < $inizio || $istante > $fine) {
      throw new RispostaRifiutata('Assertion: IssueInstant fuori dal tempo della richiesta');
    }
    // Il Format di Issuer nell'Assertion è obbligatorio per SPID, non per la
    // CIE (spid-sp-test, profilo cie-sp-public, salta le prove 70 e 71).
    Saml::verificaIssuer($asserzione, $gestore['entity_id'], $sistema === 'spid');

    // Subject.
    $soggetto = Saml::unico($asserzione, Saml::NS_SAML, 'Subject');
    $nameId = Saml::unico($soggetto, Saml::NS_SAML, 'NameID');
    if (trim($nameId->textContent) === '') {
      throw new RispostaRifiutata('NameID vuoto');
    }
    if (Saml::attributo($nameId, 'Format') !== Saml::TRANSIENT) {
      throw new RispostaRifiutata('NameID: Format diverso da transient');
    }
    $nameQualifier = Saml::attributo($nameId, 'NameQualifier');
    $conferma = Saml::unico($soggetto, Saml::NS_SAML, 'SubjectConfirmation');
    if (Saml::attributo($conferma, 'Method') !== Saml::BEARER) {
      throw new RispostaRifiutata('SubjectConfirmation: Method diverso da bearer');
    }
    $datiConferma = Saml::unico($conferma, Saml::NS_SAML, 'SubjectConfirmationData');
    if (Saml::attributo($datiConferma, 'Recipient') !== $acs) {
      throw new RispostaRifiutata('SubjectConfirmationData: Recipient diverso dall\'indirizzo ACS');
    }
    if (Saml::attributo($datiConferma, 'InResponseTo') !== $richiesta['richiesta_id']) {
      throw new RispostaRifiutata('SubjectConfirmationData: InResponseTo diverso dalla richiesta');
    }
    if (Saml::istante($datiConferma, 'NotOnOrAfter') <= $ora - Saml::TOLLERANZA) {
      throw new RispostaRifiutata('SubjectConfirmationData: scaduta');
    }

    // Conditions.
    $condizioni = Saml::unico($asserzione, Saml::NS_SAML, 'Conditions');
    if (Saml::istante($condizioni, 'NotBefore') > $fine) {
      throw new RispostaRifiutata('Conditions: NotBefore nel futuro');
    }
    if (Saml::istante($condizioni, 'NotOnOrAfter') <= $ora - Saml::TOLLERANZA) {
      throw new RispostaRifiutata('Conditions: scaduta');
    }
    $restrizione = Saml::unico($condizioni, Saml::NS_SAML, 'AudienceRestriction');
    $pubblico = Saml::unico($restrizione, Saml::NS_SAML, 'Audience');
    if (trim($pubblico->textContent) !== $entityId) {
      throw new RispostaRifiutata('Audience diverso dall\'entityID del sito');
    }

    // Livello.
    $dichiarazione = Saml::unico($asserzione, Saml::NS_SAML, 'AuthnStatement');
    $contesto = Saml::unico($dichiarazione, Saml::NS_SAML, 'AuthnContext');
    $classe = trim(Saml::unico($contesto, Saml::NS_SAML, 'AuthnContextClassRef')->textContent);
    $livello = str_starts_with($classe, 'https://www.spid.gov.it/') ? substr($classe, 24) : '';
    if (!isset(self::LIVELLI[$livello])) {
      throw new RispostaRifiutata('AuthnContextClassRef non previsto');
    }
    if (self::LIVELLI[$livello] < (self::LIVELLI[$richiesta['livello']] ?? 2)) {
      throw new RispostaRifiutata('livello ' . $livello . ' inferiore a quello chiesto', self::messaggioErrore(20));
    }

    // Attributi: solo quelli chiesti, e il codice fiscale deve esserci.
    $attributi = [];
    $chiesti = $this->attributiChiesti($sistema);
    foreach (Saml::figli($asserzione, Saml::NS_SAML, 'AttributeStatement') as $insieme) {
      $voci = Saml::figli($insieme, Saml::NS_SAML, 'Attribute');
      if (!$voci) {
        throw new RispostaRifiutata('AttributeStatement senza attributi');
      }
      foreach ($voci as $voce) {
        $nome = Saml::attributo($voce, 'Name');
        if (!in_array($nome, $chiesti, TRUE)) {
          throw new RispostaRifiutata('attributo non chiesto: ' . $nome);
        }
        $valori = Saml::figli($voce, Saml::NS_SAML, 'AttributeValue');
        $attributi[$nome] = $valori ? trim($valori[0]->textContent) : '';
      }
    }
    if (empty($attributi['fiscalNumber'])) {
      throw new RispostaRifiutata('manca il codice fiscale', (string) t('Il gestore non ha inviato il codice fiscale: l\'accesso non è possibile.'));
    }
    $codiceFiscale = CodiciFiscali::normalizza($attributi['fiscalNumber']);
    if ($codiceFiscale === NULL) {
      throw new RispostaRifiutata('codice fiscale non valido');
    }

    return [
      'codice_fiscale' => $codiceFiscale,
      'livello' => $livello,
      'name_id' => trim($nameId->textContent),
      'name_qualifier' => $nameQualifier,
      'session_index' => trim($dichiarazione->getAttribute('SessionIndex')),
      'gestore' => $gestore['entity_id'],
      'sistema' => $sistema,
      'attributi' => $attributi,
      'destinazione' => $richiesta['destinazione'],
    ];
  }

  /**
   * Gli attributi chiesti nei metadata.
   */
  protected function attributiChiesti(string $sistema): array {
    // Per la CIE i metadata chiedono solo il codice fiscale.
    if ($sistema === 'cie') {
      return ['fiscalNumber'];
    }
    $chiesti = (array) $this->configFactory->get('symbolon.settings')->get('spid.attributi');
    $chiesti[] = 'fiscalNumber';
    return array_values(array_unique($chiesti));
  }

  /**
   * Il messaggio per la persona, secondo il codice di errore SPID.
   *
   * Sono i casi della tabella dei messaggi di anomalia delle Regole
   * tecniche: il sito deve dire alla persona che cosa è successo.
   */
  public static function messaggioErrore(int $codice): string {
    return match ($codice) {
      19 => (string) t('Accesso non riuscito: sono state inserite troppe volte credenziali sbagliate. Riprova più tardi.'),
      20 => (string) t('La tua identità SPID non ha il livello di sicurezza richiesto da questo servizio.'),
      21 => (string) t('Tempo scaduto durante l\'autenticazione: riprova.'),
      22 => (string) t('Non hai dato il consenso all\'invio dei dati: senza consenso l\'accesso non è possibile.'),
      23 => (string) t('La tua identità SPID è sospesa o revocata, oppure le credenziali sono bloccate: rivolgiti al tuo gestore.'),
      25 => (string) t('Hai annullato l\'accesso con SPID.'),
      default => (string) t('L\'accesso con SPID non è riuscito.'),
    };
  }

}
