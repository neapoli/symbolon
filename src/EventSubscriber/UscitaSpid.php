<?php

namespace Drupal\symbolon\EventSubscriber;

use Drupal\Component\Utility\Crypt;
use Drupal\symbolon\Spid\Invio;
use Drupal\symbolon\Spid\Uscita;
use Drupal\symbolon\Tracciatura;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Dopo l'uscita dal sito, manda la persona a uscire anche dal gestore SPID.
 *
 * Symbolon_user_logout() mette nella richiesta i dati SPID della sessione
 * che si sta chiudendo; qui, al posto del solito rinvio alla home, si manda
 * al gestore la LogoutRequest firmata. Il gestore risponde all'indirizzo di
 * uscita del sito.
 */
class UscitaSpid implements EventSubscriberInterface {

  /**
   * Attributo della richiesta con i dati SPID della sessione chiusa.
   */
  const ATTRIBUTO = '_symbolon_spid_uscita';

  /**
   * Costruttore.
   *
   * @param \Drupal\symbolon\Spid\Uscita $uscita
   *   L'uscita SPID.
   * @param \Drupal\symbolon\Tracciatura $tracciatura
   *   La tracciatura.
   * @param \Psr\Log\LoggerInterface $logger
   *   Il canale di registro symbolon.
   */
  public function __construct(
    protected Uscita $uscita,
    protected Tracciatura $tracciatura,
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => ['dopoUscita', -100]];
  }

  /**
   * Sostituisce il rinvio dopo l'uscita con l'invio al gestore.
   */
  public function dopoUscita(ResponseEvent $event): void {
    $request = $event->getRequest();
    $sessione = $request->attributes->get(self::ATTRIBUTO);
    if (!$event->isMainRequest() || !is_array($sessione) || !$event->getResponse() instanceof RedirectResponse) {
      return;
    }
    $request->attributes->remove(self::ATTRIBUTO);
    try {
      $messaggio = $this->uscita->richiesta($sessione);
    }
    catch (\RuntimeException $e) {
      $this->logger->error('Uscita SPID non avviata: @errore', ['@errore' => $e->getMessage()]);
      return;
    }
    if (!$messaggio) {
      return;
    }
    $legame = Crypt::randomBytesBase64(32);
    $relayState = Crypt::randomBytesBase64(24);
    $this->tracciatura->richiesta($messaggio['id'], $messaggio['sistema'], $messaggio['gestore'], 'logout', $messaggio['xml'], $relayState, '/', hash('sha256', $legame));
    $risposta = Invio::pagina($messaggio['slo'], 'SAMLRequest', $messaggio['xml'], $relayState);
    // I cookie già impostati (la sessione chiusa) restano.
    foreach ($event->getResponse()->headers->getCookies() as $cookie) {
      $risposta->headers->setCookie($cookie);
    }
    Invio::lega($risposta, $request, $legame);
    $event->setResponse($risposta);
  }

}
