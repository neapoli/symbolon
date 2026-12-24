<?php

namespace Drupal\symbolon\Controller;

use Drupal\Component\Utility\Crypt;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Render\MainContent\MainContentRendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\SessionManagerInterface;
use Drupal\Core\Url;
use Drupal\symbolon\Spid\Indirizzi;
use Drupal\symbolon\Spid\Invio;
use Drupal\symbolon\Spid\Metadata;
use Drupal\symbolon\Spid\RegistroIdp;
use Drupal\symbolon\Spid\Richiesta;
use Drupal\symbolon\Spid\Risposta;
use Drupal\symbolon\Spid\RispostaRifiutata;
use Drupal\symbolon\Spid\Saml;
use Drupal\symbolon\Spid\Uscita;
use Drupal\symbolon\Tracciatura;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Indirizzi pubblici di SPID: metadata, accesso, risposta e uscita.
 */
class SpidController extends ControllerBase {

  /**
   * Chiave della sessione con i dati SPID dell'accesso.
   */
  const SESSIONE = 'symbolon_spid';

  /**
   * Tentativi di accesso ammessi per indirizzo IP in un'ora.
   */
  const TENTATIVI = 30;

  /**
   * Costruttore.
   *
   * @param \Drupal\symbolon\Spid\Indirizzi $indirizzi
   *   EntityID e indirizzi.
   * @param \Drupal\symbolon\Spid\Metadata $metadata
   *   I metadata.
   * @param \Psr\Log\LoggerInterface $logger
   *   Il canale di registro symbolon.
   * @param \Drupal\symbolon\Spid\RegistroIdp $registro
   *   I gestori di identità.
   * @param \Drupal\symbolon\Spid\Richiesta $richiesta
   *   La richiesta di autenticazione.
   * @param \Drupal\symbolon\Spid\Risposta $risposta
   *   La verifica della risposta.
   * @param \Drupal\symbolon\Spid\Uscita $uscita
   *   L'uscita.
   * @param \Drupal\symbolon\Tracciatura $tracciatura
   *   La tracciatura.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Il limite di tentativi.
   * @param \Drupal\Core\Session\SessionManagerInterface $sessionManager
   *   Per chiudere le sessioni quando il gestore chiede l'uscita.
   * @param \Drupal\Core\Render\MainContent\MainContentRendererInterface $mainContentRenderer
   *   Per la pagina di errore con il tema del sito.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   La rotta.
   */
  public function __construct(
    protected Indirizzi $indirizzi,
    protected Metadata $metadata,
    protected LoggerInterface $logger,
    protected RegistroIdp $registro,
    protected Richiesta $richiesta,
    protected Risposta $risposta,
    protected Uscita $uscita,
    protected Tracciatura $tracciatura,
    protected FloodInterface $flood,
    protected SessionManagerInterface $sessionManager,
    protected MainContentRendererInterface $mainContentRenderer,
    protected RouteMatchInterface $routeMatch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('symbolon.spid.indirizzi'),
      $container->get('symbolon.spid.metadata'),
      $container->get('logger.channel.symbolon'),
      $container->get('symbolon.spid.registro'),
      $container->get('symbolon.spid.richiesta'),
      $container->get('symbolon.spid.risposta'),
      $container->get('symbolon.spid.uscita'),
      $container->get('symbolon.tracciatura'),
      $container->get('flood'),
      $container->get('session_manager'),
      $container->get('main_content_renderer.html'),
      $container->get('current_route_match'),
    );
  }

  /**
   * I metadata firmati, all'indirizzo della serie scelta.
   *
   * @param string $serie
   *   La serie di indirizzi della rotta (symbolon o microspid): l'altra
   *   risponde «non trovato».
   * @param string $sistema
   *   Il sistema: spid o cie.
   */
  public function metadata(string $serie, string $sistema): Response {
    $this->controllaSerie($serie, $sistema);
    try {
      $xml = $this->metadata->xml($sistema);
    }
    catch (\RuntimeException $e) {
      $this->logger->error('Metadata @sistema non disponibili: @errore', [
        '@sistema' => self::nome($sistema),
        '@errore' => $e->getMessage(),
      ]);
      return new Response('Metadata ' . self::nome($sistema) . ' non disponibili.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
    return new Response($xml, 200, [
      'Content-Type' => 'application/xml; charset=UTF-8',
      'Content-Disposition' => 'inline; filename="metadata.xml"',
      'Cache-Control' => 'no-store',
    ]);
  }

  /**
   * Avvia l'accesso: richiesta firmata mandata al gestore in HTTP-POST.
   *
   * Si registra la richiesta nella tracciatura e si mette nel browser un
   * cookie casuale che la risposta dovrà riportare: così una risposta non
   * può essere usata da un altro browser.
   *
   * @param string $gestore
   *   Chiave del gestore (RegistroIdp::chiave()).
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   La richiesta, per la destinazione dopo l'accesso.
   */
  public function login(string $gestore, Request $request): Response {
    $this->controllaAttivo('spid');
    $datiGestore = $this->registro->gestore($gestore);
    if ($datiGestore === NULL) {
      throw new NotFoundHttpException();
    }
    return $this->avvia($datiGestore, $request);
  }

  /**
   * Avvia l'accesso con la CIE: il gestore è uno solo, quello del Ministero.
   */
  public function loginCie(Request $request): Response {
    $this->controllaAttivo('cie');
    $datiGestore = $this->registro->gestoreCie();
    if ($datiGestore === NULL) {
      throw new NotFoundHttpException();
    }
    return $this->avvia($datiGestore, $request);
  }

  /**
   * Richiesta firmata al gestore (SPID o CIE), tracciata e legata al browser.
   */
  protected function avvia(array $datiGestore, Request $request): Response {
    $sistema = $datiGestore['sistema'] ?? 'spid';
    if (!$this->flood->isAllowed('symbolon.spid_login', self::TENTATIVI, 3600)) {
      throw new AccessDeniedHttpException('Troppi tentativi di accesso: riprovare più tardi.');
    }
    $this->flood->register('symbolon.spid_login', 3600);

    $destinazione = (string) $request->query->get('destination', '');
    if ($destinazione === '' || UrlHelper::isExternal($destinazione) || !str_starts_with($destinazione, '/') || str_starts_with($destinazione, '//')) {
      $destinazione = '/user';
    }

    try {
      $richiesta = $this->richiesta->crea($datiGestore);
    }
    catch (\RuntimeException $e) {
      $this->logger->error('Accesso @sistema non avviato: @errore', [
        '@sistema' => self::nome($sistema),
        '@errore' => $e->getMessage(),
      ]);
      return new Response('Accesso con ' . self::nome($sistema) . ' non disponibile in questo momento.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    $relayState = Crypt::randomBytesBase64(24);
    $legame = Crypt::randomBytesBase64(32);
    $this->tracciatura->richiesta(
      $richiesta['id'],
      $sistema,
      $datiGestore['entity_id'],
      $richiesta['livello'],
      $richiesta['xml'],
      $relayState,
      $destinazione,
      hash('sha256', $legame),
    );
    $risposta = Invio::pagina($datiGestore['sso'], 'SAMLRequest', $richiesta['xml'], $relayState);
    Invio::lega($risposta, $request, $legame);
    return $risposta;
  }

  /**
   * Riceve la risposta del gestore (AssertionConsumerService).
   *
   * Se la risposta è valida e il codice fiscale è quello di un solo account
   * attivo, la persona entra in quell'account. Non si creano account.
   *
   * @param string $serie
   *   La serie di indirizzi della rotta.
   * @param string $sistema
   *   Il sistema: spid o cie.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   La richiesta POST del gestore.
   */
  public function acs(string $serie, string $sistema, Request $request): Response {
    $this->controllaSerie($serie, $sistema);
    $this->controllaAttivo($sistema);
    $nome = self::nome($sistema);
    $legame = (string) $request->cookies->get(Invio::COOKIE, '');
    $xml = base64_decode((string) $request->request->get('SAMLResponse', ''), TRUE);
    $richiesta = NULL;
    $doc = NULL;
    try {
      if ($xml === FALSE || $xml === '') {
        throw new RispostaRifiutata('SAMLResponse mancante o non in base64');
      }
      [$doc, $richiesta] = $this->risposta->richiestaDi($xml);
      if ($richiesta['sistema'] !== $sistema) {
        throw new RispostaRifiutata('risposta arrivata all\'indirizzo di un altro sistema');
      }
      $dati = $this->risposta->verifica($doc, $richiesta, (string) $request->request->get('RelayState', ''), $legame);
      $account = $this->account($dati['codice_fiscale'], $nome);
      $registrata = $this->tracciatura->risposta(
        $richiesta['richiesta_id'],
        $doc->documentElement->getAttribute('ID'),
        $xml,
        'accesso ' . $dati['livello'],
        (int) $account->id(),
        $dati['name_id'],
      );
      if (!$registrata) {
        throw new RispostaRifiutata('alla richiesta era già arrivata una risposta');
      }
    }
    catch (RispostaRifiutata $e) {
      $this->logger->warning('Accesso @sistema rifiutato: @motivo', [
        '@sistema' => $nome,
        '@motivo' => $e->getMessage(),
      ]);
      // La risposta rifiutata chiude la richiesta solo se arriva dal browser
      // che l'ha fatta: altrimenti chiunque potrebbe annullare l'accesso di
      // un altro.
      if ($richiesta && $richiesta['ricevuta'] === NULL && $legame !== '' && hash_equals($richiesta['legame'], hash('sha256', $legame))) {
        $this->tracciatura->risposta($richiesta['richiesta_id'], $doc ? $doc->documentElement->getAttribute('ID') : '', (string) $xml, 'rifiutata: ' . $e->getMessage());
      }
      $risposta = $this->paginaErrore($e->messaggio !== '' ? $e->messaggio : (string) $this->t("L'accesso con @sistema non è riuscito.", ['@sistema' => $nome]), $request, $nome);
      Invio::slega($risposta, $request);
      return $risposta;
    }

    user_login_finalize($account);
    $request->getSession()->set(self::SESSIONE, [
      'gestore' => $dati['gestore'],
      'sistema' => $sistema,
      'name_id' => $dati['name_id'],
      'name_qualifier' => $dati['name_qualifier'],
      'session_index' => $dati['session_index'],
      'livello' => $dati['livello'],
    ]);
    $this->logger->info("Accesso con @sistema (@livello) nell'account @uid.", [
      '@sistema' => $nome,
      '@livello' => $dati['livello'],
      '@uid' => $account->id(),
    ]);
    $risposta = new RedirectResponse(Url::fromUserInput($dati['destinazione'])->toString(), 303);
    Invio::slega($risposta, $request);
    return $risposta;
  }

  /**
   * Uscita: risposta del gestore alla nostra uscita, o sua richiesta.
   *
   * @param string $serie
   *   La serie di indirizzi della rotta.
   * @param string $sistema
   *   Il sistema: spid o cie.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   La richiesta POST del gestore.
   */
  public function logout(string $serie, string $sistema, Request $request): Response {
    $this->controllaSerie($serie, $sistema);
    $this->controllaAttivo($sistema);
    $nome = self::nome($sistema);
    $relayState = (string) $request->request->get('RelayState', '');

    // Risposta a un'uscita partita dal sito: la persona è già uscita dal sito.
    if ($request->request->has('SAMLResponse')) {
      $xml = base64_decode((string) $request->request->get('SAMLResponse'), TRUE);
      try {
        if ($xml === FALSE || $xml === '') {
          throw new RispostaRifiutata('SAMLResponse mancante o non in base64');
        }
        $doc = Saml::carica($xml);
        if ($doc->documentElement->namespaceURI !== Saml::NS_SAMLP || $doc->documentElement->localName !== 'LogoutResponse') {
          throw new RispostaRifiutata('non è una LogoutResponse');
        }
        $richiesta = $this->uscita->verificaRisposta($doc);
        if ($richiesta['sistema'] !== $sistema) {
          throw new RispostaRifiutata('risposta arrivata all\'indirizzo di un altro sistema');
        }
        $this->tracciatura->risposta($richiesta['richiesta_id'], $doc->documentElement->getAttribute('ID'), $xml, 'uscita');
        $this->messenger()->addStatus($this->t('Sei uscito dal sito e da @sistema.', ['@sistema' => $nome]));
      }
      catch (RispostaRifiutata $e) {
        $this->logger->warning('Uscita @sistema: risposta rifiutata: @motivo', [
          '@sistema' => $nome,
          '@motivo' => $e->getMessage(),
        ]);
        $this->messenger()->addWarning($this->t("Sei uscito dal sito. L'uscita da @sistema non è stata confermata: chiudi il browser per essere sicuro.", ['@sistema' => $nome]));
      }
      $risposta = new RedirectResponse(Url::fromRoute('<front>')->toString(), 303);
      Invio::slega($risposta, $request);
      return $risposta;
    }

    // Uscita chiesta dal gestore.
    $xml = base64_decode((string) $request->request->get('SAMLRequest', ''), TRUE);
    try {
      if ($xml === FALSE || $xml === '') {
        throw new RispostaRifiutata('SAMLRequest mancante o non in base64');
      }
      $doc = Saml::carica($xml);
      if ($doc->documentElement->namespaceURI !== Saml::NS_SAMLP || $doc->documentElement->localName !== 'LogoutRequest') {
        throw new RispostaRifiutata('non è una LogoutRequest');
      }
      $richiesta = $this->uscita->verificaRichiesta($doc, $sistema);
    }
    catch (RispostaRifiutata $e) {
      $this->logger->warning('Uscita chiesta dal gestore rifiutata: @motivo', ['@motivo' => $e->getMessage()]);
      throw new AccessDeniedHttpException();
    }
    $uid = $this->tracciatura->accountDi($richiesta['gestore']['entity_id'], $richiesta['name_id']);
    if ($uid) {
      if ((int) $this->currentUser()->id() === $uid) {
        user_logout();
      }
      $this->sessionManager->delete($uid);
      $this->logger->info("Uscita chiesta dal gestore @sistema: chiuse le sessioni dell'account @uid.", [
        '@sistema' => $nome,
        '@uid' => $uid,
      ]);
    }
    $messaggio = $this->uscita->risposta($richiesta, TRUE);
    return Invio::pagina($messaggio['slo'], 'SAMLResponse', $messaggio['xml'], $relayState);
  }

  /**
   * La pagina che spiega perché l'accesso non è riuscito (HTTP 403).
   *
   * Le Regole chiedono di mostrare alla persona una schermata di errore;
   * il codice 403 dice anche agli strumenti di prova che la risposta è
   * stata rifiutata.
   */
  protected function paginaErrore(string $messaggio, Request $request, string $nome = 'SPID'): Response {
    $pagina = [
      '#title' => $this->t('Accesso con @sistema non riuscito', ['@sistema' => $nome]),
      'messaggio' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $messaggio,
      ],
      'ritorno' => [
        '#type' => 'link',
        '#title' => $this->t("Torna alla pagina di accesso"),
        '#url' => Url::fromRoute('user.login'),
        '#attributes' => ['class' => ['btn', 'btn-primary']],
      ],
      '#cache' => ['max-age' => 0],
    ];
    $risposta = $this->mainContentRenderer->renderResponse($pagina, $request, $this->routeMatch);
    $risposta->setStatusCode(403);
    $risposta->headers->set('Cache-Control', 'no-store');
    return $risposta;
  }

  /**
   * L'account con quel codice fiscale: uno solo e attivo.
   *
   * @throws \Drupal\symbolon\Spid\RispostaRifiutata
   */
  protected function account(string $codiceFiscale, string $nome): UserInterface {
    $storage = $this->entityTypeManager()->getStorage('user');
    $uids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('field_codice_fiscale', $codiceFiscale)
      ->condition('uid', 0, '>')
      ->range(0, 2)
      ->execute();
    $messaggio = (string) $this->t("La tua identità @sistema non corrisponde a nessun account del sito. L'accesso è riservato al personale della scuola: se ne fai parte, chiedi alla segreteria di controllare il codice fiscale del tuo account.", ['@sistema' => $nome]);
    if (count($uids) !== 1) {
      throw new RispostaRifiutata(count($uids) ? 'codice fiscale in più account' : 'nessun account con quel codice fiscale', $messaggio);
    }
    /** @var \Drupal\user\UserInterface $account */
    $account = $storage->load(reset($uids));
    if (!$account || $account->isBlocked()) {
      throw new RispostaRifiutata('account bloccato', (string) $this->t("L'account collegato alla tua identità @sistema è bloccato: rivolgiti alla segreteria.", ['@sistema' => $nome]));
    }
    return $account;
  }

  /**
   * «Non trovato» se l'accesso con SPID o con la CIE è spento.
   */
  protected function controllaAttivo(string $sistema): void {
    $config = $this->config('symbolon.settings');
    if (!$config->get('attivo') || !$config->get($sistema . '.attivo')) {
      throw new NotFoundHttpException();
    }
  }

  /**
   * «Non trovato» per gli indirizzi SPID della serie non scelta.
   */
  protected function controllaSerie(string $serie, string $sistema): void {
    if ($sistema === 'spid' && $this->indirizzi->serie() !== $serie) {
      throw new NotFoundHttpException();
    }
  }

  /**
   * Il nome del sistema da mostrare.
   */
  protected static function nome(string $sistema): string {
    return $sistema === 'cie' ? 'CIE' : 'SPID';
  }

}
