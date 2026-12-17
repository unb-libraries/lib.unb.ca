<?php

namespace Drupal\guides\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\guides\Controller\CoursePrefixesController;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the UniqueDefaultPrefix constraint.
 */
class UniqueDefaultPrefixConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a new UniqueDefaultPrefixConstraintValidator.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate($items, Constraint $constraint) {
    /** @var \Drupal\Core\Field\FieldItemListInterface $items */
    $prefix = trim((string) $items->value);
    if ($prefix === '') {
      return;
    }

    // Only prefix-only links (every other field empty) are defaults.
    $courseLink = $items->getEntity();
    foreach (CoursePrefixesController::NON_PREFIX_FIELDS as $field) {
      if (trim((string) $courseLink->get($field)->value) !== '') {
        return;
      }
    }

    $query = $this->entityTypeManager->getStorage('course_link')->getQuery()
      ->accessCheck(FALSE)
      ->condition('prefix', $prefix);
    foreach (CoursePrefixesController::NON_PREFIX_FIELDS as $field) {
      $query->notExists($field);
    }
    $guideId = $courseLink->get('guide')->target_id;
    if ($guideId) {
      $query->condition('guide', $guideId, '<>');
    }
    if (!$courseLink->isNew()) {
      $query->condition('id', $courseLink->id(), '<>');
    }
    $storage = $this->entityTypeManager->getStorage('course_link');
    foreach ($storage->loadMultiple($query->execute()) as $existing) {
      // Ignore links left behind by a deleted guide.
      $guide = $existing->get('guide')->entity;
      if ($guide) {
        $this->context->addViolation($constraint->duplicate, [
          '%prefix' => strtoupper($prefix),
          '%guide' => $guide->label(),
        ]);
        return;
      }
    }
  }

}
