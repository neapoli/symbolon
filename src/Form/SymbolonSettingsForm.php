<?php

namespace Drupal\symbolon\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\symbolon\Certificato;
use Drupal\symbolon\Spid\Indirizzi;
use Drupal\symbolon\Spid\Metadata;
use Drupal\symbolon\Spid\RegistroIdp;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Impostazioni di Sýmbolon: dati dell'ente, SPID, CIE.
 *
 * I dati dell'ente finiscono nei metadata mandati ad AgID e al Ministero
 * dell'Interno: devono coincidere con quelli dell'adesione.
 */
class SymbolonSettingsForm extends ConfigFormBase {

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   La configurazione.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   La configurazione tipizzata.
   * @param \Drupal\symbolon\Certificato $certificato
   *   Certificato e chiave.
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   Indirizzi ed entityID.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Per le date del certificato.
   * @param \Drupal\symbolon\Spid\RegistroIdp $registro
   *   I gestori di identità.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected Certificato $certificato,
    protected Indirizzi $indirizzi,
    protected DateFormatterInterface $dateFormatter,
    protected RegistroIdp $registro,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('symbolon.certificato'),
      $container->get('symbolon.spid.indirizzi'),
      $container->get('date.formatter'),
      $container->get('symbolon.spid.registro'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'symbolon_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['symbolon.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['guida'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Per aderire a SPID e CIE, o passare da microspid a Sýmbolon, segui la <a href=":url">guida all’adesione</a>.', [
        ':url' => Url::fromRoute('symbolon.guida')->toString(),
      ]),
      '#weight' => -100,
    ];
    $form['attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Accesso con SPID e CIE attivo'),
      '#description' => $this->t("Finché è spento, i pulsanti SPID e CIE non compaiono e si entra solo con nome utente e password."),
      '#config_target' => 'symbolon.settings:attivo',
    ];

    $form['ente'] = [
      '#type' => 'details',
      '#title' => $this->t("Dati dell'ente"),
      '#description' => $this->t("Gli stessi dichiarati nell'adesione a SPID (AgID) e a CIE (Ministero dell'Interno)."),
      '#open' => TRUE,
    ];
    $form['ente']['nome'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nome della scuola'),
      '#config_target' => 'symbolon.settings:ente.nome',
    ];
    $form['ente']['codice_ipa'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Codice IPA'),
      '#description' => $this->t("Si legge su indicepa.gov.it, ad esempio «istsc_miic8ab00c»."),
      '#size' => 20,
      '#config_target' => 'symbolon.settings:ente.codice_ipa',
    ];
    $form['ente']['comune'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Comune della sede'),
      '#description' => $this->t('Va nel certificato SPID (localityName), ad esempio «Turbigo».'),
      '#size' => 30,
      '#config_target' => 'symbolon.settings:ente.comune',
    ];
    $form['ente']['provincia'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sigla della provincia'),
      '#description' => $this->t('Va nei metadata CIE (Province), ad esempio «MI».'),
      '#size' => 4,
      '#maxlength' => 2,
      '#config_target' => 'symbolon.settings:ente.provincia',
    ];
    $form['ente']['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email di contatto'),
      '#config_target' => 'symbolon.settings:ente.email',
    ];
    $form['ente']['telefono'] = [
      '#type' => 'tel',
      '#title' => $this->t('Telefono di contatto'),
      '#description' => $this->t('Con il prefisso internazionale, ad esempio +390612345678.'),
      '#size' => 20,
      '#config_target' => 'symbolon.settings:ente.telefono',
    ];

    $form['spid'] = [
      '#type' => 'details',
      '#title' => $this->t('SPID'),
      '#open' => TRUE,
    ];
    $form['spid']['spid_attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Mostra il pulsante «Entra con SPID»'),
      '#config_target' => 'symbolon.settings:spid.attivo',
    ];
    $form['spid']['livello'] = [
      '#type' => 'select',
      '#title' => $this->t('Livello di sicurezza'),
      '#options' => [
        'SpidL1' => $this->t('Livello 1: solo nome utente e password'),
        'SpidL2' => $this->t('Livello 2: anche un codice temporaneo o l’app (consigliato)'),
        'SpidL3' => $this->t('Livello 3: dispositivo fisico'),
      ],
      '#config_target' => 'symbolon.settings:spid.livello',
    ];

    $form['spid']['percorsi'] = [
      '#type' => 'radios',
      '#title' => $this->t('Indirizzi'),
      '#options' => [
        'symbolon' => $this->t('Sýmbolon (@m, @a, @l): per le scuole che aderiscono da zero', [
          '@m' => Indirizzi::PERCORSI['symbolon']['metadata'],
          '@a' => Indirizzi::PERCORSI['symbolon']['acs'],
          '@l' => Indirizzi::PERCORSI['symbolon']['logout'],
        ]),
        'microspid' => $this->t('Compatibili con microspid (@m, @a, @l): per le scuole già accreditate con microspid, che così non cambiano i metadata registrati presso AgID', [
          '@m' => Indirizzi::PERCORSI['microspid']['metadata'],
          '@a' => Indirizzi::PERCORSI['microspid']['acs'],
          '@l' => Indirizzi::PERCORSI['microspid']['logout'],
        ]),
      ],
      '#config_target' => 'symbolon.settings:spid.percorsi',
    ];
    $form['spid']['entity_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('entityID'),
      '#description' => $this->t("L'identificativo della scuola come fornitore di servizi. Vuoto: l'indirizzo dei metadata (@url). Per una scuola già accreditata va copiato <strong>identico</strong> dai metadata registrati (con microspid: impostazione «entityid»).", ['@url' => $this->indirizzi->url('metadata')]),
      '#maxlength' => 512,
      '#config_target' => 'symbolon.settings:spid.entity_id',
    ];
    $form['spid']['attributi'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Attributi richiesti'),
      '#description' => $this->t("Sýmbolon usa solo il codice fiscale: per le scuole nuove basta quello (si chiede il minimo, come vogliono AgID e il GDPR). Per una scuola già accreditata si spuntano gli attributi registrati; gli altri dati ricevuti non vengono salvati."),
      '#options' => Metadata::ATTRIBUTI,
      '#config_target' => new ConfigTarget(
        'symbolon.settings',
        'spid.attributi',
        fromConfig: fn($valori) => array_combine((array) $valori, (array) $valori),
        toConfig: fn($valori) => array_values(array_intersect(array_keys(Metadata::ATTRIBUTI), array_filter((array) $valori))),
      ),
    ];
    $form['spid']['attributi']['fiscalNumber']['#disabled'] = TRUE;
    $form['spid']['avanzate'] = [
      '#type' => 'details',
      '#title' => $this->t('Servizio nei metadata'),
    ];
    $form['spid']['avanzate']['indice'] = [
      '#type' => 'number',
      '#title' => $this->t('Indice'),
      '#description' => $this->t("Indice di AssertionConsumerService e AttributeConsumingService: 0, salvo diversa indicazione nei metadata registrati."),
      '#min' => 0,
      '#max' => 99,
      '#config_target' => 'symbolon.settings:spid.indice',
    ];
    $form['spid']['avanzate']['servizio_nome'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nome del servizio'),
      '#config_target' => 'symbolon.settings:spid.servizio_nome',
    ];
    $form['spid']['avanzate']['servizio_descrizione'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Descrizione del servizio'),
      '#maxlength' => 255,
      '#config_target' => 'symbolon.settings:spid.servizio_descrizione',
    ];

    $form['spid']['certificato'] = $this->statoCertificato();
    $form['spid']['registro'] = $this->statoRegistro();

    $form['cie'] = [
      '#type' => 'details',
      '#title' => $this->t('CIE'),
      '#open' => TRUE,
    ];
    $form['cie']['cie_attivo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Mostra il pulsante «Entra con CIE»'),
      '#config_target' => 'symbolon.settings:cie.attivo',
    ];
    $form['cie']['adesione'] = [
      '#type' => 'item',
      '#title' => $this->t('Adesione'),
      '#markup' => $this->t("La scuola aderisce dal portale dei fornitori di servizi del Ministero dell'Interno, con i metadata a questo indirizzo: <a href=\":url\">@url</a>. Si prova prima nell'ambiente di preproduzione; il pulsante si accende solo dopo l'approvazione in produzione.", [
        ':url' => $this->indirizzi->url('metadata', 'cie'),
        '@url' => $this->indirizzi->url('metadata', 'cie'),
      ]),
    ];
    $form['cie']['cie_ambiente'] = [
      '#type' => 'radios',
      '#title' => $this->t('Gestore CIE'),
      '#options' => [
        'produzione' => $this->t('Produzione (@url)', ['@url' => RegistroIdp::CIE['produzione']]),
        'preproduzione' => $this->t('Preproduzione, per le prove di adesione (@url)', ['@url' => RegistroIdp::CIE['preproduzione']]),
      ],
      '#config_target' => 'symbolon.settings:cie.ambiente',
    ];
    $form['cie']['cie_livello'] = [
      '#type' => 'select',
      '#title' => $this->t('Livello di sicurezza'),
      '#options' => [
        'SpidL1' => $this->t('Livello 1: nome utente e password delle credenziali CIE'),
        'SpidL2' => $this->t('Livello 2: anche un codice temporaneo o l’app CieID (consigliato)'),
        'SpidL3' => $this->t('Livello 3: la carta letta dal telefono o dal lettore'),
      ],
      '#config_target' => 'symbolon.settings:cie.livello',
    ];
    $form['cie']['cie_entity_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('entityID per la CIE'),
      '#description' => $this->t("Vuoto: l'indirizzo dei metadata CIE (@url). Se la scuola ha già aderito alla CIE con un altro entityID, va copiato identico.", ['@url' => $this->indirizzi->url('metadata', 'cie')]),
      '#maxlength' => 512,
      '#config_target' => 'symbolon.settings:cie.entity_id',
    ];
    $form['cie']['avanzate'] = [
      '#type' => 'details',
      '#title' => $this->t('Avanzate'),
    ];
    $form['cie']['avanzate']['cie_indice'] = [
      '#type' => 'number',
      '#title' => $this->t('Indice'),
      '#description' => $this->t('Indice di AssertionConsumerService e AttributeConsumingService nei metadata CIE: 0, salvo diversa indicazione.'),
      '#min' => 0,
      '#max' => 99,
      '#config_target' => 'symbolon.settings:cie.indice',
    ];
    $form['cie']['avanzate']['cie_prova_metadata'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Metadata di un gestore CIE di prova'),
      '#description' => $this->t('Solo per le prove (ad esempio spid-saml-check): il percorso sul server del file dei metadata. Vuoto per il gestore vero.'),
      '#maxlength' => 512,
      '#config_target' => 'symbolon.settings:cie.prova_metadata',
    ];
    if ($this->config('symbolon.settings')->get('cie.prova_metadata')) {
      $form['cie']['avanzate']['#open'] = TRUE;
      $this->messenger()->addWarning($this->t('CIE: è impostato un gestore di prova al posto di quello del Ministero.'));
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * Il codice fiscale resta sempre tra gli attributi richiesti.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $attributi = (array) $form_state->getValue('attributi');
    $attributi['fiscalNumber'] = 'fiscalNumber';
    $form_state->setValue('attributi', $attributi);
    parent::validateForm($form, $form_state);
  }

  /**
   * Lo stato dell'elenco dei gestori e il gestore di prova.
   */
  protected function statoRegistro(): array {
    $stato = $this->registro->stato();
    $righe = [
      [
        $this->t('Ultimo aggiornamento'),
        $stato['aggiornato'] ? $this->dateFormatter->format($stato['aggiornato'], 'custom', 'd/m/Y H:i') : $this->t('mai'),
      ],
      [$this->t('Gestori nel registro'), $stato['gestori']],
    ];
    if ($stato['errore']) {
      $righe[] = [$this->t('Ultimo errore'), $stato['errore']];
    }
    $elemento = [
      '#type' => 'details',
      '#title' => $this->t('Gestori di identità'),
      '#open' => TRUE,
      'spiegazione' => [
        '#type' => 'item',
        '#markup' => $this->t("L'elenco viene dal registro di AgID e si accetta solo con la firma di AgID; il cron lo aggiorna una volta al giorno. Da qui vengono gli indirizzi a cui mandare le persone e i certificati con cui si verificano le risposte."),
      ],
      'stato' => ['#type' => 'table', '#rows' => $righe],
      'aggiorna' => [
        '#type' => 'submit',
        '#value' => $this->t('Aggiorna ora l\'elenco'),
        '#submit' => ['::aggiornaRegistro'],
        '#limit_validation_errors' => [],
      ],
    ];
    $elemento['prova_metadata'] = [
      '#type' => 'textarea',
      '#rows' => 2,
      '#title' => $this->t('Gestori di prova: file dei metadata sul server'),
      '#description' => $this->t("Solo per le prove, ad esempio con spid-saml-check: percorso completo dei file XML con i metadata dei gestori di prova, uno per riga; compaiono nel pulsante con «(PROVA)». I suoi metadata non sono firmati da AgID: lasciare vuoto sui siti in uso."),
      '#config_target' => 'symbolon.settings:spid.prova_metadata',
    ];
    if ($stato['prova']) {
      $this->messenger()->addWarning($this->t('È impostato un gestore SPID di prova: va tolto prima di usare il sito con le persone vere.'));
    }
    return $elemento;
  }

  /**
   * Aggiorna subito l'elenco dei gestori.
   */
  public function aggiornaRegistro(array &$form, FormStateInterface $form_state) {
    if ($this->registro->aggiorna()) {
      \Drupal::service('cache_tags.invalidator')->invalidateTags(['symbolon_registro_idp']);
      $this->messenger()->addStatus($this->t('Elenco dei gestori aggiornato: @n gestori.', ['@n' => $this->registro->stato()['gestori']]));
    }
    else {
      $this->messenger()->addError($this->t("Elenco non aggiornato: @errore. Resta quello precedente.", ['@errore' => $this->registro->stato()['errore']]));
    }
  }

  /**
   * Lo stato del certificato, solo con dati pubblici.
   */
  protected function statoCertificato(): array {
    $stato = $this->certificato->stato();
    $si = $this->t('sì');
    $no = $this->t('no');
    $righe = [
      [$this->t('Cartella sul server'), $stato['cartella'] ?? $this->t('cartella privata non configurata')],
      [$this->t('Certificato (@file)', ['@file' => Certificato::FILE_CERTIFICATO]), $stato['certificato'] ? $si : $no],
      [$this->t('Chiave privata (@file)', ['@file' => Certificato::FILE_CHIAVE]), $stato['chiave'] ? $si : $no],
    ];
    if ($stato['certificato']) {
      $righe[] = [$this->t('Intestatario'), $stato['intestatario']];
      $righe[] = [$this->t('Emesso da'), $stato['emittente']];
      $righe[] = [$this->t('Valido'), $this->t('dal @dal al @al@scaduto', [
        '@dal' => $stato['dal'] ? $this->dateFormatter->format($stato['dal'], 'custom', 'd/m/Y') : '?',
        '@al' => $stato['al'] ? $this->dateFormatter->format($stato['al'], 'custom', 'd/m/Y') : '?',
        '@scaduto' => $stato['scaduto'] ? ' (' . $this->t('NON valido oggi') . ')' : '',
      ])];
      $righe[] = [
        $this->t('Secondo le regole attuali (Avviso SPID n. 29)'),
        $stato['nuovo_stile'] ? $si : $this->t('no: va bene per le adesioni già fatte, non per una nuova adesione'),
      ];
    }
    if ($stato['corrispondono'] !== NULL) {
      $righe[] = [
        $this->t('La chiave è quella del certificato'),
        $stato['corrispondono'] ? $si : $this->t('NO: i due file non vanno insieme'),
      ];
    }

    $elemento = [
      '#type' => 'details',
      '#title' => $this->t('Certificato'),
      '#open' => TRUE,
      'stato' => [
        '#type' => 'table',
        '#rows' => $righe,
      ],
      'spiegazione' => [
        '#type' => 'item',
        '#markup' => $this->t("Certificato e chiave privata della scuola vanno copiati <strong>sul server</strong> nella cartella indicata, con i nomi @crt e @pem. La chiave non si carica da questa pagina e non deve passare da email o chat. Per una scuola che arriva da microspid sono i due file della cartella private://microspid/cert del vecchio sito.", [
          '@crt' => Certificato::FILE_CERTIFICATO,
          '@pem' => Certificato::FILE_CHIAVE,
        ]),
      ],
    ];
    if ($stato['certificato'] && $stato['uri'] !== '' && $stato['uri'] !== $this->indirizzi->entityId()) {
      $this->messenger()->addWarning($this->t("L'entityID del certificato (@cert) è diverso da quello del sito (@sito).", [
        '@cert' => $stato['uri'],
        '@sito' => $this->indirizzi->entityId(),
      ]));
    }
    if (!$stato['certificato'] && !$stato['chiave'] && $stato['cartella']) {
      $elemento['crea'] = $this->creaCertificato();
    }
    if ($stato['certificato'] && $stato['corrispondono']) {
      $url = Url::fromUserInput($this->indirizzi->percorso('metadata'))->setAbsolute();
      $elemento['metadata'] = [
        '#type' => 'item',
        '#title' => $this->t('Metadata'),
        '#markup' => $this->t('<a href=":url">@url</a> (salvare prima le impostazioni, se sono cambiati gli indirizzi)', [
          ':url' => $url->toString(),
          '@url' => $url->toString(),
        ]),
      ];
    }
    return $elemento;
  }

  /**
   * La sezione per creare il certificato, quando non c'è.
   */
  protected function creaCertificato(): array {
    $ente = $this->config('symbolon.settings')->get('ente');
    $dati = $this->certificato->datiNuovo($ente['nome'] ?? '', $ente['codice_ipa'] ?? '', $ente['comune'] ?? '', $this->indirizzi->entityId());
    $righe = [];
    foreach ($dati['dn'] as $campo => $valore) {
      $righe[] = [$campo, $valore];
    }
    $sezione = [
      '#type' => 'details',
      '#title' => $this->t('Crea il certificato (scuole che aderiscono da zero)'),
      '#open' => TRUE,
      'spiegazione' => [
        '#type' => 'item',
        '#markup' => $this->t("Crea sul server chiave privata e certificato autofirmato secondo l'Avviso SPID n. 29, come il generatore ufficiale di AgID. La chiave resta nella cartella privata e non si mostra. I dati vengono dalle impostazioni <strong>salvate</strong> e dall'indirizzo da cui si visita la pagina, che deve essere quello definitivo del sito: dopo l'adesione certificato ed entityID non si cambiano senza rifare i metadata presso AgID. Una scuola che arriva da microspid non lo crea: copia i suoi due file."),
      ],
      'dati' => [
        '#type' => 'table',
        '#header' => [$this->t('Campo'), $this->t('Valore')],
        '#rows' => $righe,
      ],
    ];
    if ($dati['problemi']) {
      $sezione['problemi'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Prima di crearlo'),
        '#items' => $dati['problemi'],
      ];
      return $sezione;
    }
    $sezione['certificato_anni'] = [
      '#type' => 'select',
      '#title' => $this->t('Durata'),
      '#options' => [
        2 => $this->t('2 anni'),
        5 => $this->t('5 anni'),
        10 => $this->t('10 anni'),
      ],
      '#default_value' => 10,
      '#description' => $this->t('Alla scadenza serve un certificato nuovo e i metadata vanno aggiornati presso AgID.'),
    ];
    $sezione['certificato_conferma'] = [
      '#type' => 'checkbox',
      '#title' => $this->t("I dati sono giusti e l'indirizzo è quello definitivo del sito."),
    ];
    $sezione['certificato_crea'] = [
      '#type' => 'submit',
      '#value' => $this->t('Crea il certificato'),
      '#submit' => ['::creaCertificatoInvio'],
      '#limit_validation_errors' => [['certificato_anni'], ['certificato_conferma']],
    ];
    return $sezione;
  }

  /**
   * Crea il certificato.
   */
  public function creaCertificatoInvio(array &$form, FormStateInterface $form_state) {
    if (!$form_state->getValue('certificato_conferma')) {
      $this->messenger()->addError($this->t('Per creare il certificato bisogna confermare i dati.'));
      return;
    }
    $ente = $this->config('symbolon.settings')->get('ente');
    $dati = $this->certificato->datiNuovo($ente['nome'] ?? '', $ente['codice_ipa'] ?? '', $ente['comune'] ?? '', $this->indirizzi->entityId());
    if ($dati['problemi']) {
      $this->messenger()->addError(implode('; ', $dati['problemi']));
      return;
    }
    try {
      $this->certificato->crea($dati['dn'], (int) $form_state->getValue('certificato_anni'));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($this->t('Certificato non creato: @errore.', ['@errore' => $e->getMessage()]));
      return;
    }
    $this->logger('symbolon')->notice('Creato il certificato SPID della scuola (@uri).', ['@uri' => $dati['dn']['uri']]);
    $this->messenger()->addStatus($this->t('Certificato creato. I metadata sono pronti per l\'adesione presso AgID.'));
  }

}
