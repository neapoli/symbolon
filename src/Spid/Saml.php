<?php

namespace Drupal\symbolon\Spid;

use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Strumenti comuni per leggere e verificare i messaggi SAML dei gestori.
 *
 * La verifica della firma è fatta per evitare gli attacchi di «signature
 * wrapping» (XSW): la firma deve essere figlia diretta dell'elemento che si
 * legge, deve riferirsi al suo ID (unico nel documento) e il nodo che
 * xmlseclibs ha davvero verificato deve essere proprio quell'elemento.
 * Algoritmi e trasformazioni ammessi sono fissi.
 */
class Saml {

  const NS_SAMLP = 'urn:oasis:names:tc:SAML:2.0:protocol';
  const NS_SAML = 'urn:oasis:names:tc:SAML:2.0:assertion';
  const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';

  const ENTITY = 'urn:oasis:names:tc:SAML:2.0:nameid-format:entity';
  const TRANSIENT = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';
  const SUCCESS = 'urn:oasis:names:tc:SAML:2.0:status:Success';
  const BEARER = 'urn:oasis:names:tc:SAML:2.0:cm:bearer';

  /**
   * Algoritmi di firma ammessi (le Regole tecniche SPID chiedono RSA-SHA2).
   */
  const FIRME = [
    XMLSecurityKey::RSA_SHA256,
    XMLSecurityKey::RSA_SHA384,
    XMLSecurityKey::RSA_SHA512,
  ];

  /**
   * Algoritmi di impronta ammessi.
   */
  const IMPRONTE = [
    XMLSecurityDSig::SHA256,
    XMLSecurityDSig::SHA384,
    XMLSecurityDSig::SHA512,
  ];

  /**
   * Trasformazioni ammesse nella firma.
   */
  const TRASFORMAZIONI = [
    'http://www.w3.org/2000/09/xmldsig#enveloped-signature',
    XMLSecurityDSig::EXC_C14N,
  ];

  /**
   * Tolleranza sugli orologi, in secondi.
   */
  const TOLLERANZA = 180;

  /**
   * Legge un messaggio senza DTD, entità esterne né accesso alla rete.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public static function carica(string $xml): \DOMDocument {
    if ($xml === '' || strlen($xml) > 1048576 || stripos($xml, '<!DOCTYPE') !== FALSE || stripos($xml, '<!ENTITY') !== FALSE) {
      throw new RispostaRifiutata('messaggio vuoto, troppo grande o con DTD');
    }
    $doc = new \DOMDocument();
    $precedente = libxml_use_internal_errors(TRUE);
    $letto = $doc->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($precedente);
    if (!$letto || $doc->doctype !== NULL || !$doc->documentElement) {
      throw new RispostaRifiutata('XML non leggibile');
    }
    return $doc;
  }

  /**
   * I figli diretti di un elemento con quel namespace e nome.
   *
   * @return \DOMElement[]
   *   Gli elementi, in ordine.
   */
  public static function figli(\DOMElement $genitore, string $ns, string $nome): array {
    $trovati = [];
    foreach ($genitore->childNodes as $figlio) {
      if ($figlio instanceof \DOMElement && $figlio->namespaceURI === $ns && $figlio->localName === $nome) {
        $trovati[] = $figlio;
      }
    }
    return $trovati;
  }

  /**
   * L'unico figlio diretto con quel nome, o un rifiuto.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public static function unico(\DOMElement $genitore, string $ns, string $nome): \DOMElement {
    $trovati = self::figli($genitore, $ns, $nome);
    if (count($trovati) !== 1) {
      throw new RispostaRifiutata(sprintf('%s: atteso un elemento %s, trovati %d', $genitore->localName, $nome, count($trovati)));
    }
    return $trovati[0];
  }

  /**
   * Un attributo che deve esserci e non essere vuoto.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public static function attributo(\DOMElement $elemento, string $nome): string {
    $valore = $elemento->hasAttribute($nome) ? trim($elemento->getAttribute($nome)) : '';
    if ($valore === '') {
      throw new RispostaRifiutata(sprintf('%s: manca l\'attributo %s', $elemento->localName, $nome));
    }
    return $valore;
  }

  /**
   * Un istante SAML (UTC, «Z», millisecondi ammessi) in secondi.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public static function istante(\DOMElement $elemento, string $nome): int {
    $valore = self::attributo($elemento, $nome);
    if (!preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(\.\d{1,9})?Z$/', $valore, $parti)) {
      throw new RispostaRifiutata(sprintf('%s: %s in formato non corretto', $elemento->localName, $nome));
    }
    $data = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $parti[1], new \DateTimeZone('UTC'));
    $errori = \DateTimeImmutable::getLastErrors();
    if (!$data || ($errori && ($errori['warning_count'] || $errori['error_count']))) {
      throw new RispostaRifiutata(sprintf('%s: %s non è una data valida', $elemento->localName, $nome));
    }
    return $data->getTimestamp();
  }

  /**
   * Issuer di un messaggio: deve essere il gestore.
   *
   * @param \DOMElement $genitore
   *   Response, Assertion o messaggio di logout.
   * @param string $entityId
   *   L'entityID atteso.
   * @param bool $formatoObbligatorio
   *   Se Format deve esserci (nell'Assertion), altrimenti può mancare.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  public static function verificaIssuer(\DOMElement $genitore, string $entityId, bool $formatoObbligatorio): void {
    $issuer = self::unico($genitore, self::NS_SAML, 'Issuer');
    if (trim($issuer->textContent) !== $entityId) {
      throw new RispostaRifiutata($genitore->localName . ': Issuer diverso dal gestore');
    }
    if ($issuer->hasAttribute('Format') || $formatoObbligatorio) {
      if ($issuer->getAttribute('Format') !== self::ENTITY) {
        throw new RispostaRifiutata($genitore->localName . ': Format di Issuer non corretto');
      }
    }
  }

  /**
   * Quante firme ci sono nel documento.
   */
  public static function contaFirme(\DOMDocument $doc): int {
    return $doc->getElementsByTagNameNS(self::NS_DS, 'Signature')->length;
  }

  /**
   * Verifica la firma di un elemento con uno dei certificati del gestore.
   *
   * @param \DOMElement $elemento
   *   L'elemento firmato (Response, Assertion, LogoutRequest…).
   * @param string[] $certificati
   *   Certificati PEM del gestore, dai metadata.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   *   Se la firma manca, non copre esattamente l'elemento o non è valida.
   */
  public static function verificaFirma(\DOMElement $elemento, array $certificati): void {
    $nome = $elemento->localName;
    $firme = self::figli($elemento, self::NS_DS, 'Signature');
    if (count($firme) !== 1) {
      throw new RispostaRifiutata($nome . ': firma mancante o ripetuta');
    }
    $firma = $firme[0];
    $id = self::attributo($elemento, 'ID');

    // L'ID deve essere unico nel documento: altrimenti la firma potrebbe
    // riferirsi a un altro elemento con lo stesso ID.
    $xpath = new \DOMXPath($elemento->ownerDocument);
    $uguali = 0;
    foreach ($xpath->query('//*[@ID]') as $conId) {
      if ($conId->getAttribute('ID') === $id) {
        $uguali++;
      }
    }
    if ($uguali !== 1) {
      throw new RispostaRifiutata($nome . ': ID ripetuto nel documento');
    }

    // Struttura della firma con algoritmi fissi.
    $info = self::unico($firma, self::NS_DS, 'SignedInfo');
    $c14n = self::unico($info, self::NS_DS, 'CanonicalizationMethod')->getAttribute('Algorithm');
    $metodo = self::unico($info, self::NS_DS, 'SignatureMethod')->getAttribute('Algorithm');
    $riferimento = self::unico($info, self::NS_DS, 'Reference');
    if ($c14n !== XMLSecurityDSig::EXC_C14N) {
      throw new RispostaRifiutata($nome . ': canonicalizzazione non ammessa');
    }
    if (!in_array($metodo, self::FIRME, TRUE)) {
      throw new RispostaRifiutata($nome . ': algoritmo di firma non ammesso');
    }
    if ($riferimento->getAttribute('URI') !== '#' . $id) {
      throw new RispostaRifiutata($nome . ': la firma non si riferisce all\'elemento');
    }
    if (!in_array(self::unico($riferimento, self::NS_DS, 'DigestMethod')->getAttribute('Algorithm'), self::IMPRONTE, TRUE)) {
      throw new RispostaRifiutata($nome . ': algoritmo di impronta non ammesso');
    }
    foreach (self::figli($riferimento, self::NS_DS, 'Transforms') as $trasformazioni) {
      foreach ($trasformazioni->childNodes as $t) {
        if ($t instanceof \DOMElement && (!in_array($t->getAttribute('Algorithm'), self::TRASFORMAZIONI, TRUE) || $t->hasChildNodes())) {
          throw new RispostaRifiutata($nome . ': trasformazione non ammessa');
        }
      }
    }

    try {
      $dsig = new XMLSecurityDSig();
      $dsig->idKeys = ['ID'];
      $trovata = $dsig->locateSignature($elemento);
      if (!$trovata || !$trovata->isSameNode($firma)) {
        throw new RispostaRifiutata($nome . ': firma non riconosciuta');
      }
      $dsig->canonicalizeSignedInfo();
      $dsig->validateReference();
      $verificati = $dsig->getValidatedNodes();
      if (!is_array($verificati) || count($verificati) !== 1 || !reset($verificati)->isSameNode($elemento)) {
        throw new RispostaRifiutata($nome . ': la firma non copre l\'elemento letto');
      }
      foreach ($certificati as $certificato) {
        $chiave = new XMLSecurityKey($metodo, ['type' => 'public']);
        $chiave->loadKey($certificato, FALSE, TRUE);
        try {
          if ($dsig->verify($chiave) === 1) {
            return;
          }
        }
        catch (\Exception $e) {
          // Si prova il certificato successivo.
        }
      }
    }
    catch (RispostaRifiutata $e) {
      throw $e;
    }
    catch (\Exception $e) {
      throw new RispostaRifiutata($nome . ': firma non valida (' . $e->getMessage() . ')');
    }
    throw new RispostaRifiutata($nome . ': firma non valida con i certificati del gestore');
  }

  /**
   * Firma un elemento (enveloped, Exclusive C14N, RSA-SHA256).
   *
   * @param \DOMElement $elemento
   *   L'elemento, con l'attributo ID.
   * @param \DOMElement|null $prima
   *   L'elemento prima del quale va la firma (lo schema SAML la vuole subito
   *   dopo Issuer).
   * @param string $chiave
   *   Percorso del file della chiave privata.
   * @param string $certificato
   *   Certificato PEM.
   */
  public static function firma(\DOMElement $elemento, ?\DOMElement $prima, string $chiave, string $certificato): void {
    $firma = new XMLSecurityDSig('ds');
    $firma->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
    $firma->addReference(
      $elemento,
      XMLSecurityDSig::SHA256,
      self::TRASFORMAZIONI,
      ['id_name' => 'ID', 'overwrite' => FALSE],
    );
    $chiavePrivata = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
    $chiavePrivata->loadKey($chiave, TRUE);
    $firma->sign($chiavePrivata);
    $firma->add509Cert($certificato, TRUE);
    $firma->insertSignature($elemento, $prima);
  }

}
