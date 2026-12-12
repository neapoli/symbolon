<?php

namespace Drupal\symbolon\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\symbolon\CodiciFiscali;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pagina Persone → Codici fiscali: gli account che non potrebbero entrare.
 *
 * Non cambia nulla: elenca i codici mancanti, sbagliati o doppi, con il
 * collegamento alla scheda dell'utente per correggerli. La vede chi ha il
 * permesso «Amministrare gli utenti».
 */
class CodiciFiscaliController extends ControllerBase {

  /**
   * Costruttore.
   *
   * @param \Drupal\symbolon\CodiciFiscali $codiciFiscali
   *   Il controllo dei codici fiscali.
   */
  public function __construct(protected CodiciFiscali $codiciFiscali) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('symbolon.codici_fiscali'));
  }

  /**
   * La pagina.
   */
  public function pagina(Request $request): array {
    $mancanti = (bool) $request->query->get('mancanti');
    $esito = $this->codiciFiscali->verifica(!$mancanti);
    $conta = $esito['conta'];

    $build['#cache']['max-age'] = 0;

    $build['spiegazione'] = [
      '#markup' => '<p>' . $this->t("Con SPID e CIE una persona entra solo se il codice fiscale scritto nel suo account è giusto e non è uguale a quello di un altro account. Qui sotto ci sono gli account da correggere: «Modifica» apre la scheda, dopo il salvataggio si torna a questa pagina.") . '</p>',
    ];

    $build['riepilogo'] = [
      '#theme' => 'item_list',
      '#title' => $this->formatPlural($esito['totale'], '1 account', '@count account'),
      '#items' => [
        $this->formatPlural($conta['mancante'], '1 senza codice fiscale', '@count senza codice fiscale'),
        $this->formatPlural($conta['sbagliato'], '1 con il codice sbagliato', '@count con il codice sbagliato'),
        $this->formatPlural($conta['doppio'], '1 con un codice uguale a quello di un altro account', '@count con un codice uguale a quello di un altro account'),
      ],
    ];

    $build['mostra'] = [
      '#type' => 'link',
      '#title' => $mancanti
        ? $this->t('Nascondi gli account senza codice fiscale')
        : $this->t('Mostra anche gli account senza codice fiscale'),
      '#url' => Url::fromRoute('symbolon.codici_fiscali', [], $mancanti ? [] : ['query' => ['mancanti' => 1]]),
      '#attributes' => ['class' => ['button', 'button--small']],
    ];

    $ritorno = Url::fromRoute('symbolon.codici_fiscali', [], $mancanti ? ['query' => ['mancanti' => 1]] : [])->toString();
    $righe = [];
    foreach ($esito['righe'] as $uid => $riga) {
      $righe[] = [
        $riga['nome'],
        $riga['utente'],
        $riga['stato'],
        $riga['codice'],
        $riga['problema'],
        Link::fromTextAndUrl($this->t('Modifica'), Url::fromRoute('entity.user.edit_form', ['user' => $uid], [
          'query' => ['destination' => $ritorno],
        ])),
      ];
    }

    $build['tabella'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Nome'),
        $this->t('Nome utente'),
        $this->t('Stato'),
        $this->t('Codice fiscale'),
        $this->t('Problema'),
        $this->t('Operazioni'),
      ],
      '#rows' => $righe,
      '#empty' => $this->t('Nessun codice da correggere.'),
      '#sticky' => TRUE,
    ];

    return $build;
  }

}
