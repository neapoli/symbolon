<?php

namespace Drupal\symbolon\Spid;

use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Indirizzi del fornitore di servizi SPID: metadata, ACS, logout, entityID.
 *
 * Due serie di indirizzi: quelli di Sýmbolon, per le scuole che aderiscono
 * da zero, e quelli di microspid, per le scuole già accreditate con
 * microspid, che così non devono cambiare i metadata registrati presso AgID.
 */
class Indirizzi {

  /**
   * Percorsi per serie.
   */
  const PERCORSI = [
    'symbolon' => [
      'metadata' => '/symbolon/spid/metadata',
      'acs' => '/symbolon/spid/acs',
      'logout' => '/symbolon/spid/logout',
    ],
    'microspid' => [
      'metadata' => '/microspid_metadata',
      'acs' => '/microspid_acs',
      'logout' => '/microspid_logout',
    ],
  ];

  /**
   * Indirizzi della CIE: una serie sola (microspid non aveva la CIE).
   */
  const PERCORSI_CIE = [
    'metadata' => '/symbolon/cie/metadata',
    'acs' => '/symbolon/cie/acs',
    'logout' => '/symbolon/cie/logout',
  ];

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   La configurazione.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   La richiesta, per il dominio del sito.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
  ) {}

  /**
   * La serie scelta nelle impostazioni.
   */
  public function serie(): string {
    $serie = (string) $this->configFactory->get('symbolon.settings')->get('spid.percorsi');
    return isset(self::PERCORSI[$serie]) ? $serie : 'symbolon';
  }

  /**
   * Il percorso di un indirizzo (metadata, acs, logout).
   *
   * @param string $tipo
   *   Il tipo: metadata, acs o logout.
   * @param string $sistema
   *   Il sistema: spid (serie scelta nelle impostazioni) o cie.
   */
  public function percorso(string $tipo, string $sistema = 'spid'): string {
    return $sistema === 'cie' ? self::PERCORSI_CIE[$tipo] : self::PERCORSI[$this->serie()][$tipo];
  }

  /**
   * L'indirizzo completo, con il dominio da cui si visita il sito.
   *
   * I gestori SPID mandano la persona solo agli indirizzi registrati presso
   * AgID: il sito deve rispondere su quel dominio.
   */
  public function url(string $tipo, string $sistema = 'spid'): string {
    return $this->base() . $this->percorso($tipo, $sistema);
  }

  /**
   * L'entityID: quello delle impostazioni o, se vuoto, l'indirizzo dei metadata.
   */
  public function entityId(string $sistema = 'spid'): string {
    $chiave = $sistema === 'cie' ? 'cie.entity_id' : 'spid.entity_id';
    $impostato = trim((string) $this->configFactory->get('symbolon.settings')->get($chiave));
    return $impostato !== '' ? $impostato : $this->url('metadata', $sistema);
  }

  /**
   * Protocollo, dominio e cartella del sito, senza barra finale.
   */
  public function base(): string {
    $richiesta = $this->requestStack->getCurrentRequest();
    return $richiesta ? $richiesta->getSchemeAndHttpHost() . $richiesta->getBasePath() : '';
  }

}
