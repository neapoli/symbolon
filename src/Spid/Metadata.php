<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\symbolon\Certificato;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Metadata SAML2 del fornitore di servizi SPID, firmati.
 *
 * Struttura secondo le Regole tecniche SPID: SPSSODescriptor con richieste
 * firmate e asserzioni firmate, chiave di firma, un servizio di logout e uno
 * di ricezione delle risposte (HTTP-POST), il servizio degli attributi,
 * l'organizzazione e il contatto con il codice IPA (ente pubblico).
 *
 * I gestori SPID non leggono questi metadata dal sito ma dal registro di
 * AgID: servono per l'adesione e per gli aggiornamenti, e devono coincidere
 * con quelli registrati in entityID, certificato e indirizzi.
 */
class Metadata {

  const NS_MD = 'urn:oasis:names:tc:SAML:2.0:metadata';
  const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
  const NS_CIE = 'https://www.cartaidentita.interno.gov.it/saml-extensions';
  const NS_SPID = 'https://spid.gov.it/saml-extensions';
  const PROTOCOLLO = 'urn:oasis:names:tc:SAML:2.0:protocol';
  const POST = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST';
  const TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';
  const BASIC = 'urn:oasis:names:tc:SAML:2.0:attrname-format:basic';

  /**
   * Attributi SPID, nell'ordine delle Regole tecniche.
   */
  const ATTRIBUTI = [
    'spidCode' => 'Codice identificativo SPID',
    'name' => 'Nome',
    'familyName' => 'Cognome',
    'placeOfBirth' => 'Luogo di nascita',
    'countyOfBirth' => 'Provincia di nascita',
    'dateOfBirth' => 'Data di nascita',
    'gender' => 'Sesso',
    'companyName' => 'Ragione sociale',
    'registeredOffice' => 'Sede legale',
    'fiscalNumber' => 'Codice fiscale',
    'ivaCode' => 'Partita IVA',
    'idCard' => "Documento d'identità",
    'mobilePhone' => 'Numero di cellulare',
    'email' => 'Email',
    'address' => 'Domicilio fisico',
    'expirationDate' => "Data di scadenza dell'identità",
    'digitalAddress' => 'Domicilio digitale (PEC)',
  ];

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   La configurazione.
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   Indirizzi ed entityID.
   * @param \Drupal\symbolon\Certificato $certificato
   *   Certificato e chiave.
   * @param \Drupal\Component\Uuid\UuidInterface $uuid
   *   Per l'ID del documento.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected Indirizzi $indirizzi,
    protected Certificato $certificato,
    protected UuidInterface $uuid,
  ) {}

  /**
   * I metadata firmati, in XML.
   *
   * @throws \RuntimeException
   *   Se manca la libreria, il certificato o la chiave.
   */
  public function xml(string $sistema = 'spid'): string {
    if (!class_exists(XMLSecurityDSig::class)) {
      throw new \RuntimeException('Manca la libreria robrichards/xmlseclibs.');
    }
    $chiave = $this->certificato->chiavePerFirmare();
    $doc = $this->documento($sistema);

    $firma = new XMLSecurityDSig('ds');
    $firma->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
    $firma->addReference(
      $doc->documentElement,
      XMLSecurityDSig::SHA256,
      ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N],
      ['id_name' => 'ID', 'overwrite' => FALSE],
    );
    $chiavePrivata = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
    $chiavePrivata->loadKey($chiave, TRUE);
    $firma->sign($chiavePrivata);
    $firma->add509Cert($this->certificato->pem(), TRUE);
    // La firma va come primo figlio di EntityDescriptor (schema SAML).
    $firma->insertSignature($doc->documentElement, $doc->documentElement->firstChild);

    return $doc->saveXML();
  }

  /**
   * Il documento dei metadata, senza firma.
   *
   * @throws \RuntimeException
   *   Se manca il certificato.
   */
  public function documento(string $sistema = 'spid'): \DOMDocument {
    $cie = $sistema === 'cie';
    $config = $this->configFactory->get('symbolon.settings');
    $certificato = $this->certificato->base64();
    if ($certificato === NULL) {
      throw new \RuntimeException('Manca il certificato di SPID.');
    }

    $doc = new \DOMDocument('1.0', 'UTF-8');
    $radice = $doc->createElementNS(self::NS_MD, 'md:EntityDescriptor');
    $radice->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', self::NS_DS);
    $radice->setAttributeNS('http://www.w3.org/2000/xmlns/', $cie ? 'xmlns:cie' : 'xmlns:spid', $cie ? self::NS_CIE : self::NS_SPID);
    $radice->setAttribute('entityID', $this->indirizzi->entityId($sistema));
    $radice->setAttribute('ID', '_' . $this->uuid->generate());
    $doc->appendChild($radice);

    $sp = $this->elemento($doc, $radice, 'md:SPSSODescriptor', [
      'protocolSupportEnumeration' => self::PROTOCOLLO,
      'AuthnRequestsSigned' => 'true',
      'WantAssertionsSigned' => 'true',
    ]);
    $chiave = $this->elemento($doc, $sp, 'md:KeyDescriptor', ['use' => 'signing']);
    $info = $doc->createElementNS(self::NS_DS, 'ds:KeyInfo');
    $chiave->appendChild($info);
    $x509 = $doc->createElementNS(self::NS_DS, 'ds:X509Data');
    $info->appendChild($x509);
    $x509->appendChild($doc->createElementNS(self::NS_DS, 'ds:X509Certificate', $certificato));

    $this->elemento($doc, $sp, 'md:SingleLogoutService', [
      'Binding' => self::POST,
      'Location' => $this->indirizzi->url('logout', $sistema),
    ]);
    $this->elemento($doc, $sp, 'md:NameIDFormat', [], self::TRANSIENT);
    $indice = (string) (int) $config->get($cie ? 'cie.indice' : 'spid.indice');
    $this->elemento($doc, $sp, 'md:AssertionConsumerService', [
      'Binding' => self::POST,
      'Location' => $this->indirizzi->url('acs', $sistema),
      'index' => $indice,
      'isDefault' => 'true',
    ]);
    $servizio = $this->elemento($doc, $sp, 'md:AttributeConsumingService', ['index' => $indice]);
    $nome = $this->elemento($doc, $servizio, 'md:ServiceName', [], (string) $config->get('spid.servizio_nome'));
    $nome->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', 'it');
    $descrizione = (string) $config->get('spid.servizio_descrizione');
    if ($descrizione !== '') {
      $d = $this->elemento($doc, $servizio, 'md:ServiceDescription', [], $descrizione);
      $d->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', 'it');
    }
    // Per la CIE solo il codice fiscale: è l'unico che Sýmbolon usa.
    foreach ($cie ? ['fiscalNumber'] : $this->attributi() as $attributo) {
      $this->elemento($doc, $servizio, 'md:RequestedAttribute', [
        'Name' => $attributo,
        'NameFormat' => self::BASIC,
      ]);
    }

    $ente = (string) $config->get('ente.nome');
    $organizzazione = $this->elemento($doc, $radice, 'md:Organization');
    $voci = [
      'md:OrganizationName' => $ente,
      'md:OrganizationDisplayName' => $ente,
      'md:OrganizationURL' => $this->indirizzi->base(),
    ];
    foreach ($voci as $tag => $valore) {
      $e = $this->elemento($doc, $organizzazione, $tag, [], $valore);
      $e->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', 'it');
    }

    if ($cie) {
      // CIE: contatto amministrativo con le estensioni del Ministero e
      // Company (schema saml-schema-metadata-sp-cie.xsd).
      $contatto = $this->elemento($doc, $radice, 'md:ContactPerson', ['contactType' => 'administrative']);
      $estensioni = $this->elemento($doc, $contatto, 'md:Extensions');
      $estensioni->appendChild($doc->createElementNS(self::NS_CIE, 'cie:Public'));
      $estensioni->appendChild($doc->createElementNS(self::NS_CIE, 'cie:IPACode', (string) $config->get('ente.codice_ipa')));
      $estensioni->appendChild($doc->createElementNS(self::NS_CIE, 'cie:Municipality', (string) $config->get('ente.comune')));
      $provincia = strtoupper(trim((string) $config->get('ente.provincia')));
      if ($provincia !== '') {
        $estensioni->appendChild($doc->createElementNS(self::NS_CIE, 'cie:Province', $provincia));
      }
      $estensioni->appendChild($doc->createElementNS(self::NS_CIE, 'cie:Country', 'IT'));
      $this->elemento($doc, $contatto, 'md:Company', [], $ente);
      $this->elemento($doc, $contatto, 'md:EmailAddress', [], (string) $config->get('ente.email'));
      $telefono = (string) $config->get('ente.telefono');
      if ($telefono !== '') {
        $this->elemento($doc, $contatto, 'md:TelephoneNumber', [], $telefono);
      }
      return $doc;
    }

    $contatto = $this->elemento($doc, $radice, 'md:ContactPerson', ['contactType' => 'other']);
    $estensioni = $this->elemento($doc, $contatto, 'md:Extensions');
    $estensioni->appendChild($doc->createElementNS(self::NS_SPID, 'spid:IPACode', (string) $config->get('ente.codice_ipa')));
    $estensioni->appendChild($doc->createElementNS(self::NS_SPID, 'spid:Public'));
    $this->elemento($doc, $contatto, 'md:EmailAddress', [], (string) $config->get('ente.email'));
    $telefono = (string) $config->get('ente.telefono');
    if ($telefono !== '') {
      $this->elemento($doc, $contatto, 'md:TelephoneNumber', [], $telefono);
    }

    return $doc;
  }

  /**
   * Gli attributi richiesti, nell'ordine delle Regole tecniche.
   *
   * Il codice fiscale c'è sempre: è l'unico che Sýmbolon usa.
   *
   * @return string[]
   *   I nomi SPID degli attributi.
   */
  public function attributi(): array {
    $scelti = (array) $this->configFactory->get('symbolon.settings')->get('spid.attributi');
    $scelti[] = 'fiscalNumber';
    return array_values(array_intersect(array_keys(self::ATTRIBUTI), $scelti));
  }

  /**
   * Aggiunge un elemento del namespace metadata.
   */
  protected function elemento(\DOMDocument $doc, \DOMNode $genitore, string $nome, array $attributi = [], ?string $testo = NULL): \DOMElement {
    $elemento = $doc->createElementNS(self::NS_MD, $nome);
    if ($testo !== NULL) {
      $elemento->appendChild($doc->createTextNode($testo));
    }
    foreach ($attributi as $chiave => $valore) {
      $elemento->setAttribute($chiave, $valore);
    }
    $genitore->appendChild($elemento);
    return $elemento;
  }

}
