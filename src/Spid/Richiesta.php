<?php

namespace Drupal\symbolon\Spid;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\symbolon\Certificato;
use RobRichards\XMLSecLibs\XMLSecurityDSig;

/**
 * Richiesta di autenticazione SPID (AuthnRequest), firmata, per HTTP-POST.
 *
 * Secondo le Regole tecniche SPID:
 * - Destination è l'entityID del gestore;
 * - ForceAuthn="true" per i livelli 2 e 3;
 * - gli indici di AssertionConsumerService e AttributeConsumingService sono
 *   quelli dei metadata registrati;
 * - Issuer con Format entity e NameQualifier uguale all'entityID;
 * - NameIDPolicy transient, RequestedAuthnContext con il livello e
 *   Comparison="minimum";
 * - la firma (RSA-SHA256, Exclusive C14N) è subito dopo Issuer, con il
 *   certificato della scuola.
 */
class Richiesta {

  const NS_SAMLP = 'urn:oasis:names:tc:SAML:2.0:protocol';
  const NS_SAML = 'urn:oasis:names:tc:SAML:2.0:assertion';

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   La configurazione.
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   EntityID e indirizzi.
   * @param \Drupal\symbolon\Certificato $certificato
   *   Certificato e chiave.
   * @param \Drupal\Component\Uuid\UuidInterface $uuid
   *   Per l'ID.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   L'ora.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected Indirizzi $indirizzi,
    protected Certificato $certificato,
    protected UuidInterface $uuid,
    protected TimeInterface $time,
  ) {}

  /**
   * Crea la richiesta firmata per un gestore.
   *
   * @param array $gestore
   *   Il gestore, come in RegistroIdp::gestori().
   *
   * @return array{id: string, livello: string, xml: string}
   *   ID, livello e XML firmato.
   *
   * @throws \RuntimeException
   *   Se mancano libreria, certificato o chiave.
   */
  public function crea(array $gestore): array {
    if (!class_exists(XMLSecurityDSig::class)) {
      throw new \RuntimeException('Manca la libreria robrichards/xmlseclibs.');
    }
    $chiave = $this->certificato->chiavePerFirmare();
    $config = $this->configFactory->get('symbolon.settings');
    // SPID e CIE: stessa richiesta, con livello, indice ed entityID propri.
    $sistema = $gestore['sistema'] ?? 'spid';
    $livello = (string) $config->get($sistema . '.livello') ?: 'SpidL2';
    $indice = (string) (int) $config->get($sistema . '.indice');
    $entityId = $this->indirizzi->entityId($sistema);
    // L'ID deve iniziare con una lettera o «_» (xs:ID).
    $id = '_' . str_replace('-', '', $this->uuid->generate());

    $doc = new \DOMDocument('1.0', 'UTF-8');
    $richiesta = $doc->createElementNS(self::NS_SAMLP, 'samlp:AuthnRequest');
    $richiesta->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml', self::NS_SAML);
    $richiesta->setAttribute('ID', $id);
    $richiesta->setAttribute('Version', '2.0');
    $richiesta->setAttribute('IssueInstant', gmdate('Y-m-d\TH:i:s\Z', $this->time->getCurrentTime()));
    $richiesta->setAttribute('Destination', $gestore['entity_id']);
    if ($livello !== 'SpidL1') {
      $richiesta->setAttribute('ForceAuthn', 'true');
    }
    $richiesta->setAttribute('AssertionConsumerServiceIndex', $indice);
    $richiesta->setAttribute('AttributeConsumingServiceIndex', $indice);
    $doc->appendChild($richiesta);

    $issuer = $doc->createElementNS(self::NS_SAML, 'saml:Issuer', htmlspecialchars($entityId, ENT_XML1));
    $issuer->setAttribute('NameQualifier', $entityId);
    $issuer->setAttribute('Format', 'urn:oasis:names:tc:SAML:2.0:nameid-format:entity');
    $richiesta->appendChild($issuer);

    $politica = $doc->createElementNS(self::NS_SAMLP, 'samlp:NameIDPolicy');
    $politica->setAttribute('Format', 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient');
    $richiesta->appendChild($politica);

    $contesto = $doc->createElementNS(self::NS_SAMLP, 'samlp:RequestedAuthnContext');
    $contesto->setAttribute('Comparison', 'minimum');
    $contesto->appendChild($doc->createElementNS(self::NS_SAML, 'saml:AuthnContextClassRef', 'https://www.spid.gov.it/' . $livello));
    $richiesta->appendChild($contesto);

    // Schema SAML: la firma va subito dopo Issuer.
    Saml::firma($richiesta, $politica, $chiave, $this->certificato->pem());

    return ['id' => $id, 'livello' => $livello, 'xml' => $doc->saveXML($richiesta)];
  }

}
