<?php

namespace Drupal\symbolon;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;

/**
 * Certificato e chiave privata della scuola come fornitore di servizi SPID.
 *
 * Stanno nella cartella privata dei file, con gli stessi nomi usati da
 * microspid, così una scuola che arriva da microspid copia i due file da un
 * sito all'altro sul server:
 * - private://symbolon/cert/spid-sp.crt (certificato, pubblico: è anche nei
 *   metadata);
 * - private://symbolon/cert/spid-sp.pem (chiave privata: non si mostra, non
 *   si carica dal browser e non esce mai dal server).
 */
class Certificato {

  /**
   * Cartella del certificato.
   */
  const CARTELLA = 'private://symbolon/cert';

  /**
   * Nome del file del certificato.
   */
  const FILE_CERTIFICATO = 'spid-sp.crt';

  /**
   * Nome del file della chiave privata.
   */
  const FILE_CHIAVE = 'spid-sp.pem';

  /**
   * OID di organizationIdentifier, richiesto dall'Avviso SPID n. 29.
   */
  const OID_ORGANIZZAZIONE = '2.5.4.97';

  /**
   * OID della policy SPID per i fornitori di servizi pubblici.
   */
  const OID_POLICY_PUBBLICA = '1.3.76.16.4.2.1';

  /**
   * OID dell'attributo uri del SubjectDN (l'entityID).
   */
  const OID_URI = '2.5.4.83';

  /**
   * Lunghezza della chiave RSA dei certificati creati qui.
   */
  const BIT = 3072;

  /**
   * Configurazione openssl dei certificati SPID per i soggetti pubblici.
   *
   * È la stessa del generatore ufficiale di AgID (spid-compliant-certificates):
   * policy AgIDroot, agIDcert e cert_SP_Pub, keyUsage critico con
   * digitalSignature e nonRepudiation, CA:FALSE, identificativi della chiave.
   */
  const CONFIGURAZIONE = <<<'CNF'
oid_section = oid_spid
[ oid_spid ]
uri = 2.5.4.83
agIDroot = 1.3.76.16
agIDcert = 1.3.76.16.6
spidPubSP = 1.3.76.16.4.2.1
[ req ]
distinguished_name = dn
[ dn ]
[ spid_ext ]
basicConstraints = CA:FALSE
keyUsage = critical, digitalSignature, nonRepudiation
certificatePolicies = @pol_root, @pol_agid, @pol_spid
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always, issuer:always
[ pol_root ]
policyIdentifier = agIDroot
userNotice.1 = @n_root
[ n_root ]
explicitText = "AgIDroot"
[ pol_agid ]
policyIdentifier = agIDcert
userNotice.1 = @n_agid
[ n_agid ]
explicitText = "agIDcert"
[ pol_spid ]
policyIdentifier = spidPubSP
userNotice.1 = @n_spid
[ n_spid ]
explicitText = "cert_SP_Pub"
CNF;

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   Il file system.
   * @param \Drupal\Core\StreamWrapper\StreamWrapperManagerInterface $streamWrappers
   *   Gli schemi dei file, per sapere se la cartella privata c'è.
   */
  public function __construct(
    protected FileSystemInterface $fileSystem,
    protected StreamWrapperManagerInterface $streamWrappers,
  ) {}

  /**
   * Crea la cartella del certificato, se la cartella privata esiste.
   *
   * La cartella privata di Drupal ha già il suo .htaccess che nega l'accesso
   * dal web; le sottocartelle lo ereditano.
   */
  public function preparaCartella(): bool {
    if (!$this->streamWrappers->isValidScheme('private')) {
      return FALSE;
    }
    $cartella = self::CARTELLA;
    return $this->fileSystem->prepareDirectory($cartella, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
  }

  /**
   * Percorso reale della cartella, o NULL se la cartella privata non c'è.
   */
  public function cartella(): ?string {
    if (!$this->streamWrappers->isValidScheme('private')) {
      return NULL;
    }
    $reale = $this->fileSystem->realpath(self::CARTELLA);
    if ($reale) {
      return $reale;
    }
    $privata = $this->fileSystem->realpath('private://');
    return $privata ? $privata . '/symbolon/cert' : NULL;
  }

  /**
   * Percorso reale del certificato.
   */
  public function percorsoCertificato(): ?string {
    $cartella = $this->cartella();
    return $cartella ? $cartella . '/' . self::FILE_CERTIFICATO : NULL;
  }

  /**
   * Percorso reale della chiave privata.
   */
  public function percorsoChiave(): ?string {
    $cartella = $this->cartella();
    return $cartella ? $cartella . '/' . self::FILE_CHIAVE : NULL;
  }

  /**
   * Il certificato in formato PEM, o NULL se manca o non è valido.
   */
  public function pem(): ?string {
    $percorso = $this->percorsoCertificato();
    if (!$percorso || !is_readable($percorso)) {
      return NULL;
    }
    $pem = (string) file_get_contents($percorso);
    return openssl_x509_read($pem) ? $pem : NULL;
  }

  /**
   * Il certificato in base64 senza intestazioni, come va nei metadata.
   */
  public function base64(): ?string {
    $pem = $this->pem();
    if ($pem === NULL || !openssl_x509_export($pem, $esportato)) {
      return NULL;
    }
    return preg_replace('/-----[^-]+-----|\s+/', '', $esportato);
  }

  /**
   * La chiave privata c'è e si legge?
   */
  public function chiavePresente(): bool {
    $percorso = $this->percorsoChiave();
    return $percorso && is_readable($percorso);
  }

  /**
   * Stato del certificato, solo con dati pubblici.
   *
   * @return array
   *   - certificato: TRUE se c'è un certificato leggibile;
   *   - chiave: TRUE se c'è il file della chiave;
   *   - corrispondono: TRUE se la chiave è quella del certificato, FALSE se
   *     no, NULL se manca uno dei due;
   *   - intestatario, emittente: i nomi distinti, in testo;
   *   - dal, al: inizio e fine della validità (timestamp);
   *   - scaduto: TRUE se oggi è fuori dalla validità;
   *   - nuovo_stile: TRUE se ha organizationIdentifier e la policy SPID
   *     (Avviso SPID n. 29); i certificati precedenti restano validi per le
   *     adesioni già fatte;
   *   - cartella: dove vanno i due file.
   */
  public function stato(): array {
    $stato = [
      'certificato' => FALSE,
      'chiave' => $this->chiavePresente(),
      'corrispondono' => NULL,
      'intestatario' => '',
      'emittente' => '',
      'dal' => NULL,
      'al' => NULL,
      'scaduto' => FALSE,
      'nuovo_stile' => FALSE,
      'uri' => '',
      'cartella' => $this->cartella(),
    ];
    $pem = $this->pem();
    if ($pem === NULL) {
      return $stato;
    }
    $dati = openssl_x509_parse($pem, FALSE);
    $stato['certificato'] = TRUE;
    $stato['intestatario'] = $this->nome($dati['subject'] ?? []);
    $stato['emittente'] = $this->nome($dati['issuer'] ?? []);
    $stato['dal'] = $dati['validFrom_time_t'] ?? NULL;
    $stato['al'] = $dati['validTo_time_t'] ?? NULL;
    $adesso = time();
    $stato['scaduto'] = ($stato['dal'] && $adesso < $stato['dal']) || ($stato['al'] && $adesso > $stato['al']);
    $policy = (string) ($dati['extensions']['certificatePolicies'] ?? '');
    $stato['nuovo_stile'] = isset($dati['subject']['organizationIdentifier']) || isset($dati['subject'][self::OID_ORGANIZZAZIONE])
      // Dopo crea(), nello stesso processo openssl conosce il nome dato
      // all'OID nella configurazione e scrive quello.
      ? (str_contains($policy, self::OID_POLICY_PUBBLICA) || str_contains($policy, 'spidPubSP'))
      : FALSE;
    $stato['uri'] = (string) ($dati['subject'][self::OID_URI] ?? $dati['subject']['uri'] ?? '');
    if ($stato['chiave']) {
      $chiave = openssl_pkey_get_private('file://' . $this->percorsoChiave());
      $stato['corrispondono'] = $chiave !== FALSE && openssl_x509_check_private_key($pem, $chiave);
    }
    return $stato;
  }

  /**
   * Il percorso della chiave da passare a xmlseclibs per firmare.
   *
   * @throws \RuntimeException
   *   Se certificato e chiave mancano o non corrispondono.
   */
  public function chiavePerFirmare(): string {
    $stato = $this->stato();
    if (!$stato['certificato'] || !$stato['chiave'] || !$stato['corrispondono']) {
      throw new \RuntimeException('Certificato o chiave di SPID mancanti o non corrispondenti.');
    }
    return $this->percorsoChiave();
  }

  /**
   * I dati che andranno nel certificato, con gli eventuali problemi.
   *
   * @param string $nome
   *   Nome della scuola (commonName e organizationName).
   * @param string $codiceIpa
   *   Codice IPA (organizationIdentifier «PA:IT-codice»).
   * @param string $comune
   *   Comune della sede (localityName).
   * @param string $entityId
   *   L'entityID (uri).
   *
   * @return array{dn: array, problemi: string[]}
   *   Il nome distinto e i problemi che impediscono di creare il certificato.
   */
  public function datiNuovo(string $nome, string $codiceIpa, string $comune, string $entityId): array {
    $problemi = [];
    $nome = trim($nome);
    $codiceIpa = trim($codiceIpa);
    $comune = trim($comune);
    if ($nome === '') {
      $problemi[] = 'manca il nome della scuola';
    }
    if (!preg_match('/^\S{1,16}$/', $codiceIpa)) {
      $problemi[] = 'il codice IPA manca o non è valido (fino a 16 caratteri, senza spazi)';
    }
    if ($comune === '') {
      $problemi[] = 'manca il comune della sede';
    }
    $host = (string) parse_url($entityId, PHP_URL_HOST);
    if (!str_starts_with($entityId, 'https://') || $host === '' || $host === 'default' || str_contains($host, 'localhost')) {
      $problemi[] = "l'entityID deve essere un indirizzo https del sito (da Drush serve --uri)";
    }
    if ($this->pem() !== NULL || $this->chiavePresente() || (($c = $this->percorsoCertificato()) && file_exists($c))) {
      $problemi[] = 'certificato o chiave ci sono già: non si sovrascrivono';
    }
    if (!$this->streamWrappers->isValidScheme('private')) {
      $problemi[] = 'la cartella privata dei file non è configurata';
    }
    return [
      'dn' => [
        'commonName' => $nome,
        'organizationName' => $nome,
        'organizationIdentifier' => 'PA:IT-' . $codiceIpa,
        'uri' => $entityId,
        'countryName' => 'IT',
        'localityName' => $comune,
      ],
      'problemi' => $problemi,
    ];
  }

  /**
   * Crea chiave privata e certificato autofirmato secondo l'Avviso SPID n. 29.
   *
   * La chiave (RSA 3072) nasce sul server, si scrive con permessi 600 e non
   * si mostra. Non si sovrascrive mai un certificato o una chiave che c'è
   * già.
   *
   * @param array $dn
   *   Il nome distinto, da datiNuovo().
   * @param int $anni
   *   Durata in anni.
   *
   * @throws \RuntimeException
   *   Se non si può creare.
   */
  public function crea(array $dn, int $anni): void {
    if ($anni < 1 || $anni > 20) {
      throw new \RuntimeException('durata non valida');
    }
    if (!$this->preparaCartella()) {
      throw new \RuntimeException('cartella del certificato non disponibile');
    }
    $percorsoChiave = $this->percorsoChiave();
    $percorsoCertificato = $this->percorsoCertificato();
    if (file_exists($percorsoChiave) || file_exists($percorsoCertificato)) {
      throw new \RuntimeException('certificato o chiave ci sono già: non si sovrascrivono');
    }

    $configurazione = $this->fileSystem->tempnam('temporary://', 'symbolon');
    $reale = $configurazione ? $this->fileSystem->realpath($configurazione) : FALSE;
    if (!$reale || file_put_contents($reale, self::CONFIGURAZIONE) === FALSE) {
      throw new \RuntimeException('file temporaneo non scrivibile');
    }
    $opzioni = [
      'config' => $reale,
      'digest_alg' => 'sha256',
      'private_key_bits' => self::BIT,
      'private_key_type' => OPENSSL_KEYTYPE_RSA,
      'x509_extensions' => 'spid_ext',
      'encrypt_key' => FALSE,
    ];
    try {
      $chiave = openssl_pkey_new($opzioni);
      $richiesta = $chiave ? openssl_csr_new($dn, $chiave, $opzioni) : FALSE;
      $certificato = $richiesta ? openssl_csr_sign($richiesta, NULL, $chiave, $anni * 365, $opzioni, random_int(1, PHP_INT_MAX)) : FALSE;
      if (!$certificato || !openssl_x509_export($certificato, $pemCertificato) || !openssl_pkey_export($chiave, $pemChiave, NULL, $opzioni)) {
        throw new \RuntimeException('openssl non ha creato il certificato');
      }
    }
    finally {
      @unlink($reale);
      // Avvisi di openssl senza conseguenze (ad esempio il file RANDFILE).
      while (openssl_error_string() !== FALSE);
    }

    // La chiave: file nuovo, permessi 600 prima di scriverci.
    $file = @fopen($percorsoChiave, 'x');
    if (!$file) {
      throw new \RuntimeException('file della chiave non creabile');
    }
    chmod($percorsoChiave, 0600);
    $scritti = fwrite($file, $pemChiave);
    fclose($file);
    if ($scritti !== strlen($pemChiave) || file_put_contents($percorsoCertificato, $pemCertificato, LOCK_EX) === FALSE) {
      @unlink($percorsoChiave);
      @unlink($percorsoCertificato);
      throw new \RuntimeException('certificato o chiave non scritti');
    }
    chmod($percorsoCertificato, 0644);
  }

  /**
   * Un nome distinto (subject o issuer) in testo leggibile.
   */
  protected function nome(array $parti): string {
    $testo = [];
    foreach ($parti as $chiave => $valore) {
      foreach ((array) $valore as $uno) {
        $testo[] = $chiave . '=' . $uno;
      }
    }
    return implode(', ', $testo);
  }

}
