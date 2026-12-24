<?php

namespace Drupal\symbolon\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;
use Drupal\symbolon\Guida;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * La guida all'adesione a SPID e CIE (ADESIONE.md), dentro Drupal.
 *
 * Si legge il file del modulo installato: la guida corrisponde sempre alla
 * versione in uso e si apre anche senza internet.
 */
class GuidaController extends ControllerBase {

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduli
   *   L'elenco dei moduli, per il percorso di Sýmbolon.
   */
  public function __construct(protected ModuleExtensionList $moduli) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('extension.list.module'));
  }

  /**
   * La pagina della guida.
   */
  public function adesione(): array {
    $file = $this->moduli->getPath('symbolon') . '/ADESIONE.md';
    $testo = is_readable($file) ? (string) file_get_contents($file) : '';
    if ($testo === '') {
      return ['#markup' => $this->t('La guida non si trova nella cartella del modulo (ADESIONE.md).')];
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['symbolon-guida']],
      // Guida::html() fa passare tutto il testo per Html::escape() e aggiunge
      // solo i propri tag: il risultato si può mostrare così com'è.
      'testo' => ['#markup' => Markup::create(Guida::html($testo))],
      '#cache' => ['max-age' => 0],
    ];
  }

}
