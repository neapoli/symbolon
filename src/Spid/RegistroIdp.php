<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Elenco dei gestori di identità SPID, dal registro di AgID.
 *
 * Si scarica il file unico dei metadata dei gestori e si accetta solo se la
 * firma è di AgID: il certificato di firma deve avere l'impronta SHA-256
 * scritta qui. Da questo elenco vengono gli indirizzi a cui mandare le
 * richieste e i certificati con cui verificare le risposte: mai dalla
 * risposta stessa.
 *
 * Se lo scaricamento o la verifica non riescono si tiene l'elenco
 * precedente.
 */
class RegistroIdp {

  /**
   * File unico dei metadata dei gestori, firmato da AgID.
   */
  const URL = 'https://registry.spid.gov.it/metadata/idp/spid-entities-idps.xml';

  /**
   * Impronte SHA-256 dei certificati con cui AgID firma il registro.
   *
   * Certificato «AgID», organizationIdentifier VATIT-97735020584, valido dal
   * 25/06/2024 al 24/06/2034 (visto il 24/12/2026). Se AgID lo cambia, la
   * firma non viene più accettata e si tiene l'elenco precedente: va
   * aggiunta qui l'impronta nuova, dopo averla controllata.
   */
  const IMPRONTE_AGID = [
    'A67454A260795BEA0C8415BDD9603A6E5B10B8BBEC69D5DD183498099EA79E5F',
  ];

  /**
   * Chiave dello stato con l'elenco.
   */
  const STATO = 'symbolon.registro_idp';

  /**
   * Ogni quanto si aggiorna (secondi).
   */
  const DURATA = 86400;

  /**
   * Il nodo eIDAS di AgID: non è un gestore SPID, non va nel pulsante.
   */
  const EIDAS = 'https://sp-proxy.eid.gov.it/spproxy/idpit';

  /**
   * Il gestore della CIE (Ministero dell'Interno), nei due ambienti.
   *
   * Dai metadata pubblicati dal Ministero
   * (https://idserver.servizicie.interno.gov.it/idp/shibboleth?Metadata):
   * il certificato di firma è lo stesso nei due ambienti e scade nel 2038.
   */
  const CIE = [
    'produzione' => 'https://idserver.servizicie.interno.gov.it',
    'preproduzione' => 'https://preproduzione.idserver.servizicie.interno.gov.it',
  ];

  /**
   * Certificato di firma del gestore CIE (base64 del DER).
   */
  const CIE_CERTIFICATO =
    'MIIDdTCCAl2gAwIBAgIUU79XEfveueyClDtLkqUlSPZ2o8owDQYJKoZIhvcNAQEL'
    . 'BQAwLTErMCkGA1UEAwwiaWRzZXJ2ZXIuc2Vydml6aWNpZS5pbnRlcm5vLmdvdi5p'
    . 'dDAeFw0xODEwMTkwODM1MDVaFw0zODEwMTkwODM1MDVaMC0xKzApBgNVBAMMImlk'
    . 'c2VydmVyLnNlcnZpemljaWUuaW50ZXJuby5nb3YuaXQwggEiMA0GCSqGSIb3DQEB'
    . 'AQUAA4IBDwAwggEKAoIBAQDHraj3iOTCIILTlOzicSEuFt03kKvQDqGWRd5o7s1W'
    . '7SP2EtcTmg3xron/sbrLEL/eMUQV/Biz6J4pEGoFpMZQHGxOVypmO7Nc8pkFot7y'
    . 'UTApr6Ikuy4cUtbx0g5fkQLNb3upIg0Vg1jSnRXEvUCygr/9EeKCUOi/2ptmOVSL'
    . 'ad+dT7TiRsZTwY3FvRWcleDfyYwcIMgz5dLSNLMZqwzQZK1DzvWeD6aGtBKCYPRf'
    . 'tacHoESD+6bhukHZ6w95foRMJLOaBpkp+XfugFQioYvrM0AB1YQZ5DCQRhhc8jej'
    . 'wdY+bOB3eZ1lJY7Oannfu6XPW2fcknelyPt7PGf22rNfAgMBAAGjgYwwgYkwHQYD'
    . 'VR0OBBYEFK3Ah+Do3/zB9XjZ66i4biDpUEbAMGgGA1UdEQRhMF+CImlkc2VydmVy'
    . 'LnNlcnZpemljaWUuaW50ZXJuby5nb3YuaXSGOWh0dHBzOi8vaWRzZXJ2ZXIuc2Vy'
    . 'dml6aWNpZS5pbnRlcm5vLmdvdi5pdC9pZHAvc2hpYmJvbGV0aDANBgkqhkiG9w0B'
    . 'AQsFAAOCAQEAVtpn/s+lYVf42pAtdgJnGTaSIy8KxHeZobKNYNFEY/XTaZEt9QeV'
    . '5efUMBVVhxKTTHN0046DR96WFYXs4PJ9Fpyq6Hmy3k/oUdmHJ1c2bwWF/nZ82CwO'
    . 'O081Yg0GBcfPEmKLUGOBK8T55ncW+RSZadvWTyhTtQhLUtLKcWyzKB5aS3kEE5LS'
    . 'zR8sw3owln9P41Mz+QtL3WeNESRHW0qoQkFotYXXW6Rvh69+GyzJLxvq2qd7D1qo'
    . 'JgOMrarshBKKPk+ABaLYoEf/cru4e0RDIp2mD0jkGOGDkn9XUl+3ddALq/osTki6'
    . 'CEawkhiZEo6ABEAjEWNkH9W3/ZzvJnWo6Q==';

  const NS_MD = 'urn:oasis:names:tc:SAML:2.0:metadata';
  const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
  const POST = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST';

  /**
   * Nome e logo dei gestori, per il pulsante.
   *
   * I loghi sono quelli del pulsante ufficiale (assets/spid-sp-access-button);
   * per i gestori non elencati si usa il nome dei metadata, senza logo.
   */
  const ASPETTO = [
    'https://loginspid.aruba.it' => ['ArubaPEC S.p.A.', 'spid-idp-arubaid.svg'],
    'https://id.eht.eu' => ['EtnaHitech S.C.p.A.', 'spid-idp-etnaid.svg'],
    'https://loginspid.infocamere.it' => ['InfoCamere S.C.p.A.', 'spid-idp-infocamereid.svg'],
    'https://identity.infocert.it' => ['InfoCert S.p.A.', 'spid-idp-infocertid.svg'],
    'https://idp.intesigroup.com' => ['Intesi Group S.p.A.', 'spid-idp-intesigroupspid.svg'],
    'https://spid.intesa.it' => ['IN.TE.S.A. S.p.A.', 'spid-idp-intesaid.svg'],
    'https://id.lepida.it/idp/shibboleth' => ['Lepida S.p.A.', 'spid-idp-lepidaid.svg'],
    'https://idp.namirialtsp.com/idp' => ['Namirial', 'spid-idp-namirialid.svg'],
    'https://posteid.poste.it' => ['Poste Italiane SpA', 'spid-idp-posteid.svg'],
    'https://identity.sieltecloud.it' => ['Sielte S.p.A.', 'spid-idp-sielteid.svg'],
    'https://spid.register.it' => ['Register.it S.p.A.', 'spid-idp-spiditalia.svg'],
    'https://spid.teamsystem.com/idp' => ['TeamSystem S.p.A.', 'spid-idp-teamsystemid.svg'],
    'https://login.id.tim.it/affwebservices/public/saml2sso' => ['TI Trust Technologies srl', 'spid-idp-timid.svg'],
  ];

  /**
   * Costruttore.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   Il client HTTP.
   * @param \Drupal\Core\State\StateInterface $state
   *   Dove si tiene l'elenco.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   La configurazione, per il gestore di prova.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   L'ora.
   * @param \Psr\Log\LoggerInterface $logger
   *   Il canale di registro symbolon.
   */
  public function __construct(
    protected ClientInterface $httpClient,
    protected StateInterface $state,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * I gestori da mostrare nel pulsante, in ordine di nome.
   *
   * Comprende il gestore di prova, se è impostato.
   *
   * @return array<string, array>
   *   Per chiave (impronta breve dell'entityID) i dati del gestore.
   */
  public function gestori(): array {
    $gestori = [];
    foreach ($this->tutti() as $chiave => $gestore) {
      if ($gestore['entity_id'] !== self::EIDAS) {
        $gestori[$chiave] = $gestore;
      }
    }
    uasort($gestori, fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
    return $gestori;
  }

  /**
   * Un gestore dalla sua chiave, o NULL.
   */
  public function gestore(string $chiave): ?array {
    return $this->tutti()[$chiave] ?? NULL;
  }

  /**
   * Un gestore dal suo entityID, o NULL.
   *
   * @param string $entityId
   *   L'entityID del gestore.
   * @param string $sistema
   *   Il sistema, spid o cie: un gestore SPID non vale per la CIE e viceversa.
   */
  public function perEntityId(string $entityId, string $sistema = 'spid'): ?array {
    if ($sistema === 'cie') {
      $cie = $this->gestoreCie();
      return $cie && $cie['entity_id'] === $entityId ? $cie : NULL;
    }
    return $this->tutti()[self::chiave($entityId)] ?? NULL;
  }

  /**
   * Il gestore della CIE, secondo l'ambiente scelto, o quello di prova.
   *
   * Con un file in «cie.prova_metadata» si usa il gestore di quel file (solo
   * per le prove, ad esempio spid-saml-check).
   */
  public function gestoreCie(): ?array {
    $config = $this->configFactory->get('symbolon.settings');
    $file = trim((string) $config->get('cie.prova_metadata'));
    if ($file !== '') {
      if (!is_readable($file)) {
        return NULL;
      }
      try {
        $letti = $this->leggi($this->carica((string) file_get_contents($file)));
      }
      catch (\RuntimeException $e) {
        return NULL;
      }
      $gestore = reset($letti);
      if (!$gestore) {
        return NULL;
      }
      return ['nome' => 'CIE (PROVA)', 'prova' => TRUE, 'sistema' => 'cie'] + $gestore;
    }
    $base = self::CIE[(string) $config->get('cie.ambiente')] ?? self::CIE['produzione'];
    return [
      'entity_id' => $base . '/idp/profile/SAML2/POST/SSO',
      'nome' => 'CIE',
      'logo' => NULL,
      'sso' => $base . '/idp/profile/SAML2/POST/SSO',
      'slo' => $base . '/idp/profile/SAML2/POST/SLO',
      'certificati' => [self::pem(self::CIE_CERTIFICATO)],
      'prova' => FALSE,
      'sistema' => 'cie',
    ];
  }

  /**
   * La chiave breve di un entityID, da usare negli indirizzi.
   */
  public static function chiave(string $entityId): string {
    return substr(hash('sha256', $entityId), 0, 12);
  }

  /**
   * Stato dell'elenco: quando è stato aggiornato e quanti gestori ha.
   */
  public function stato(): array {
    $dati = $this->state->get(self::STATO, []);
    return [
      'aggiornato' => $dati['aggiornato'] ?? NULL,
      'gestori' => count($dati['gestori'] ?? []),
      'errore' => $dati['errore'] ?? NULL,
      'prova' => (bool) $this->gestoriProva(),
    ];
  }

  /**
   * Aggiorna l'elenco se è più vecchio di un giorno (per il cron).
   */
  public function aggiornaSeServe(): void {
    $dati = $this->state->get(self::STATO, []);
    if (empty($dati['aggiornato']) || $this->time->getRequestTime() - $dati['aggiornato'] > self::DURATA) {
      $this->aggiorna();
    }
  }

  /**
   * Scarica il registro, ne verifica la firma e salva l'elenco.
   *
   * @return bool
   *   TRUE se l'elenco è stato aggiornato.
   */
  public function aggiorna(): bool {
    $dati = $this->state->get(self::STATO, []);
    try {
      $xml = (string) $this->httpClient->request('GET', self::URL, ['timeout' => 30])->getBody();
      $doc = $this->carica($xml);
      $this->verificaFirmaAgid($doc);
      $gestori = $this->leggi($doc);
      if (!$gestori) {
        throw new \RuntimeException('nessun gestore nel registro');
      }
    }
    catch (GuzzleException | \RuntimeException $e) {
      $errore = $e instanceof GuzzleException ? 'registro non raggiungibile' : $e->getMessage();
      $this->logger->error('Registro SPID di AgID non aggiornato: @errore. Resta l\'elenco precedente.', ['@errore' => $errore]);
      $dati['errore'] = $errore;
      $dati['tentativo'] = $this->time->getRequestTime();
      $this->state->set(self::STATO, $dati);
      return FALSE;
    }
    $this->state->set(self::STATO, [
      'aggiornato' => $this->time->getRequestTime(),
      'tentativo' => $this->time->getRequestTime(),
      'gestori' => $gestori,
      'errore' => NULL,
    ]);
    return TRUE;
  }

  /**
   * Tutti i gestori: registro più l'eventuale gestore di prova.
   */
  protected function tutti(): array {
    $dati = $this->state->get(self::STATO, []);
    // Senza elenco si prova a scaricarlo, ma non più di una volta l'ora:
    // la pagina di accesso non deve aspettare il registro a ogni visita.
    if (empty($dati['gestori']) && $this->time->getRequestTime() - ($dati['tentativo'] ?? 0) > 3600) {
      $this->aggiorna();
      $dati = $this->state->get(self::STATO, []);
    }
    $tutti = $dati['gestori'] ?? [];
    return $this->gestoriProva() + $tutti;
  }

  /**
   * I gestori di prova dalle impostazioni (un file per riga).
   *
   * Solo per le prove (ad esempio spid-saml-check): i loro metadata non
   * sono firmati da AgID e si leggono dai file indicati, sul server.
   *
   * @return array<string, array>
   *   Per chiave i dati dei gestori.
   */
  protected function gestoriProva(): array {
    $righe = preg_split('/\R/', (string) $this->configFactory->get('symbolon.settings')->get('spid.prova_metadata'));
    $gestori = [];
    foreach (array_filter(array_map('trim', $righe)) as $file) {
      if (!is_readable($file)) {
        continue;
      }
      try {
        $letti = $this->leggi($this->carica((string) file_get_contents($file)));
      }
      catch (\RuntimeException $e) {
        continue;
      }
      foreach ($letti as $chiave => $gestore) {
        $gestore['nome'] .= ' (PROVA)';
        $gestore['prova'] = TRUE;
        $gestori[$chiave] = $gestore;
      }
    }
    return $gestori;
  }

  /**
   * Legge un XML senza entità esterne né accesso alla rete.
   */
  protected function carica(string $xml): \DOMDocument {
    $doc = new \DOMDocument();
    $precedente = libxml_use_internal_errors(TRUE);
    $ok = $xml !== '' && $doc->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($precedente);
    if (!$ok || !$doc->documentElement) {
      throw new \RuntimeException('XML non leggibile');
    }
    foreach ($doc->childNodes as $nodo) {
      if ($nodo->nodeType === XML_DOCUMENT_TYPE_NODE) {
        throw new \RuntimeException('XML con DOCTYPE');
      }
    }
    return $doc;
  }

  /**
   * Verifica che la radice del registro sia firmata da AgID.
   *
   * @throws \RuntimeException
   */
  protected function verificaFirmaAgid(\DOMDocument $doc): void {
    $radice = $doc->documentElement;
    $id = $radice->getAttribute('ID');
    $xpath = new \DOMXPath($doc);
    $xpath->registerNamespace('ds', self::NS_DS);
    $firme = $xpath->query('./ds:Signature', $radice);
    if ($id === '' || $firme->length !== 1) {
      throw new \RuntimeException('registro senza una firma sulla radice');
    }
    $firma = $firme->item(0);
    $riferimenti = $xpath->query('./ds:SignedInfo/ds:Reference', $firma);
    if ($riferimenti->length !== 1 || $riferimenti->item(0)->getAttribute('URI') !== '#' . $id) {
      throw new \RuntimeException('la firma del registro non riguarda tutto il registro');
    }
    $certificati = $xpath->query('./ds:KeyInfo/ds:X509Data/ds:X509Certificate', $firma);
    if ($certificati->length !== 1) {
      throw new \RuntimeException('firma del registro senza certificato');
    }
    $base64 = preg_replace('/\s+/', '', $certificati->item(0)->textContent);
    $impronta = strtoupper(hash('sha256', (string) base64_decode($base64, TRUE)));
    if (!in_array($impronta, self::IMPRONTE_AGID, TRUE)) {
      throw new \RuntimeException('registro firmato con un certificato che non è quello di AgID (' . $impronta . ')');
    }

    if ($xpath->query('//*[@ID="' . $id . '"]')->length !== 1) {
      throw new \RuntimeException('ID della radice ripetuto nel registro');
    }

    try {
      $dsig = new XMLSecurityDSig();
      $dsig->sigNode = $firma;
      $dsig->idKeys = ['ID'];
      $dsig->canonicalizeSignedInfo();
      $dsig->validateReference();
      $validati = $dsig->getValidatedNodes() ?? [];
      if (count($validati) !== 1 || !reset($validati)->isSameNode($radice)) {
        throw new \RuntimeException('la firma del registro non riguarda la radice');
      }
      $chiave = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'public']);
      $chiave->loadKey(self::pem($base64), FALSE, TRUE);
      $verificata = $dsig->verify($chiave) === 1;
    }
    catch (\RuntimeException $e) {
      throw $e;
    }
    catch (\Exception $e) {
      throw new \RuntimeException('firma del registro non valida (' . $e->getMessage() . ')');
    }
    if (!$verificata) {
      throw new \RuntimeException('firma del registro non valida');
    }
  }

  /**
   * I gestori del documento: indirizzi e certificati.
   *
   * @return array<string, array>
   *   Per chiave: entity_id, nome, logo, sso (HTTP-POST), slo (HTTP-POST),
   *   certificati (PEM), prova.
   */
  protected function leggi(\DOMDocument $doc): array {
    $xpath = new \DOMXPath($doc);
    $xpath->registerNamespace('md', self::NS_MD);
    $xpath->registerNamespace('ds', self::NS_DS);
    $entita = $doc->documentElement->localName === 'EntityDescriptor'
      ? [$doc->documentElement]
      : iterator_to_array($xpath->query('./md:EntityDescriptor', $doc->documentElement));

    $gestori = [];
    foreach ($entita as $e) {
      $entityId = $e->getAttribute('entityID');
      $idp = $xpath->query('./md:IDPSSODescriptor', $e)->item(0);
      if ($entityId === '' || !$idp) {
        continue;
      }
      $sso = '';
      foreach ($xpath->query('./md:SingleSignOnService', $idp) as $s) {
        if ($s->getAttribute('Binding') === self::POST) {
          $sso = $s->getAttribute('Location');
        }
      }
      $slo = '';
      foreach ($xpath->query('./md:SingleLogoutService', $idp) as $s) {
        if ($s->getAttribute('Binding') === self::POST) {
          $slo = $s->getAttribute('Location');
        }
      }
      $certificati = [];
      foreach ($xpath->query('./md:KeyDescriptor', $idp) as $k) {
        if (!in_array($k->getAttribute('use'), ['', 'signing'], TRUE)) {
          continue;
        }
        foreach ($xpath->query('./ds:KeyInfo/ds:X509Data/ds:X509Certificate', $k) as $c) {
          $certificati[] = self::pem(preg_replace('/\s+/', '', $c->textContent));
        }
      }
      if ($sso === '' || !$certificati || !str_starts_with($sso, 'https://')) {
        continue;
      }
      $nomeMetadata = $xpath->query('./md:Organization/md:OrganizationDisplayName', $e)->item(0);
      [$nome, $logo] = self::ASPETTO[$entityId] ?? [$nomeMetadata ? trim($nomeMetadata->textContent) : $entityId, NULL];
      $gestori[self::chiave($entityId)] = [
        'entity_id' => $entityId,
        'nome' => $nome,
        'logo' => $logo,
        'sso' => $sso,
        'slo' => $slo,
        'certificati' => array_values(array_unique($certificati)),
        'prova' => FALSE,
        'sistema' => 'spid',
      ];
    }
    return $gestori;
  }

  /**
   * Un certificato base64 in formato PEM.
   */
  public static function pem(string $base64): string {
    return "-----BEGIN CERTIFICATE-----\n" . chunk_split($base64, 64, "\n") . "-----END CERTIFICATE-----\n";
  }

}
