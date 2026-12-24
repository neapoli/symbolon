<?php

namespace Drupal\symbolon\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Il valore deve essere un codice fiscale italiano valido e non già usato.
 *
 * Sýmbolon lo aggiunge al campo field_codice_fiscale degli utenti: con SPID e
 * CIE la persona si riconosce dal codice, quindi due account con lo stesso
 * codice non si possono distinguere.
 */
#[Constraint(
  id: 'SymbolonCodiceFiscale',
  label: new TranslatableMarkup('Codice fiscale', [], ['context' => 'Validation'])
)]
class SymbolonCodiceFiscaleConstraint extends SymfonyConstraint {

  /**
   * Messaggio se il formato è sbagliato.
   *
   * @var string
   */
  public $formato = '«%value» non è un codice fiscale: servono 16 lettere e cifre.';

  /**
   * Messaggio se il carattere di controllo non torna.
   *
   * @var string
   */
  public $controllo = 'Il codice fiscale «%value» non è valido: l\'ultimo carattere non corrisponde agli altri. Controlla di averlo scritto bene.';

  /**
   * Messaggio se un altro account ha già lo stesso codice.
   *
   * @var string
   */
  public $doppio = 'Il codice fiscale «%value» è già scritto nell\'account «%account»: ogni persona deve avere un solo account, e con SPID e CIE due account con lo stesso codice non si possono distinguere.';

}
