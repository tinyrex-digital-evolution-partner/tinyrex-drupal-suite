<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\Plugin\Validation\Constraint;

use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the TinyrexMediaFileExtension constraint.
 */
final class MediaFileExtensionConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof MediaFileExtensionConstraint);
    $allowed = array_filter(explode(' ', strtolower($constraint->extensions)));
    if (!$allowed || !is_iterable($value)) {
      return;
    }
    foreach ($value as $delta => $item) {
      $media = $item->entity ?? NULL;
      if (!$media instanceof MediaInterface) {
        continue;
      }
      $source = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
      $file = $source && $media->hasField($source) ? $media->get($source)->entity : NULL;
      if (!$file instanceof FileInterface) {
        continue;
      }
      $extension = strtolower(pathinfo($file->getFileUri(), PATHINFO_EXTENSION));
      if (!in_array($extension, $allowed, TRUE)) {
        $this->context->buildViolation($constraint->message)
          ->setParameter('%name', $media->label())
          ->setParameter('%extensions', implode(', ', $allowed))
          ->atPath((string) $delta)
          ->addViolation();
      }
    }
  }

}
