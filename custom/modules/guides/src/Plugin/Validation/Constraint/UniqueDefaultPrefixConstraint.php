<?php

namespace Drupal\guides\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that a prefix-only course link prefix is used by only one guide.
 *
 * @Constraint(
 *   id = "UniqueDefaultPrefix",
 *   label = @Translation("Unique default prefix", context = "Validation"),
 *   type = "string"
 * )
 */
class UniqueDefaultPrefixConstraint extends Constraint {

  /**
   * Duplicate prefix message.
   *
   * @var string
   */
  public $duplicate = '%prefix is already the default D2L prefix for the guide %guide. Remove it from that guide first.';

}
