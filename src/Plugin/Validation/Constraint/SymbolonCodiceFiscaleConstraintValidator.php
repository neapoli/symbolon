<?php

namespace Drupal\symbolon\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Controlla formato, carattere di controllo e unicità del codice fiscale.
 *
 * Accetta anche i codici con omocodia (cifre sostituite da lettere).
 * Non controlla i codici numerici di 11 cifre: sono di enti e società,
 * mentre SPID e CIE qui servono a persone fisiche.
 */
class SymbolonCodiceFiscaleConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Costruttore.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Per cercare altri account con lo stesso codice.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * Valori dei caratteri in posizione dispari (1ª, 3ª, … 15ª).
   */
  private const DISPARI = [
    '0' => 1,
    '1' => 0,
    '2' => 5,
    '3' => 7,
    '4' => 9,
    '5' => 13,
    '6' => 15,
    '7' => 17,
    '8' => 19,
    '9' => 21,
    'A' => 1,
    'B' => 0,
    'C' => 5,
    'D' => 7,
    'E' => 9,
    'F' => 13,
    'G' => 15,
    'H' => 17,
    'I' => 19,
    'J' => 21,
    'K' => 2,
    'L' => 4,
    'M' => 18,
    'N' => 20,
    'O' => 11,
    'P' => 3,
    'Q' => 6,
    'R' => 8,
    'S' => 12,
    'T' => 14,
    'U' => 16,
    'V' => 10,
    'W' => 22,
    'X' => 25,
    'Y' => 24,
    'Z' => 23,
  ];

  /**
   * {@inheritdoc}
   */
  public function validate($value, Constraint $constraint) {
    foreach ($value ?? [] as $item) {
      $codice = strtoupper(preg_replace('/\s+/', '', (string) $item->value));
      if ($codice === '') {
        continue;
      }
      if (!self::formatoValido($codice)) {
        $this->context->addViolation($constraint->formato, ['%value' => $codice]);
      }
      elseif (!self::controlloValido($codice)) {
        $this->context->addViolation($constraint->controllo, ['%value' => $codice]);
      }
      elseif ($altro = $this->altroAccount($item->getEntity(), $item->getFieldDefinition()->getName(), $codice)) {
        $this->context->addViolation($constraint->doppio, ['%value' => $codice, '%account' => $altro]);
      }
    }
  }

  /**
   * Il nome di un altro account con lo stesso codice, o NULL.
   *
   * Il confronto nel database non distingue maiuscole e minuscole (collation
   * del sito), quindi trova anche i codici salvati in minuscolo.
   */
  protected function altroAccount($entity, string $campo, string $codice): ?string {
    $storage = $this->entityTypeManager->getStorage($entity->getEntityTypeId());
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition($campo, $codice)
      ->range(0, 1);
    if (!$entity->isNew()) {
      $query->condition($entity->getEntityType()->getKey('id'), $entity->id(), '<>');
    }
    $ids = $query->execute();
    if (!$ids) {
      return NULL;
    }
    $altro = $storage->load(reset($ids));
    return $altro ? (string) $altro->label() : NULL;
  }

  /**
   * Il codice ha la forma di un codice fiscale di persona fisica?
   */
  public static function formatoValido(string $codice): bool {
    $n = '[0-9LMNPQRSTUV]';
    return (bool) preg_match("/^[A-Z]{6}$n{2}[ABCDEHLMPRST]$n{2}[A-Z]$n{3}[A-Z]$/", $codice);
  }

  /**
   * L'ultimo carattere corrisponde ai primi quindici?
   */
  public static function controlloValido(string $codice): bool {
    $somma = 0;
    for ($i = 0; $i < 15; $i++) {
      $c = $codice[$i];
      // $i parte da 0: le posizioni pari di $i sono le dispari del codice.
      $somma += $i % 2 === 0
        ? self::DISPARI[$c]
        : (ctype_digit($c) ? (int) $c : ord($c) - ord('A'));
    }
    return chr(ord('A') + $somma % 26) === $codice[15];
  }

}
