<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * The files of the referenced media items have one of the given extensions.
 *
 * For a media reference field that accepts a file-based media type (e.g.
 * "Document") but, on this field only, fewer formats than the media type
 * (e.g. PDF only). Media items without a source file (remote videos) pass.
 * Added to a field in code, with hook_entity_bundle_field_info_alter().
 */
#[Constraint(
  id: 'TinyrexMediaFileExtension',
  label: new TranslatableMarkup('Media file extension', [], ['context' => 'Validation']),
)]
final class MediaFileExtensionConstraint extends SymfonyConstraint {

  /**
   * Allowed extensions, separated by spaces (e.g. "pdf").
   */
  public string $extensions = '';

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    ?string $extensions = NULL,
    public string $message = '%name: only files with the following extensions are allowed: %extensions.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
    $this->extensions = $extensions ?? $this->extensions;
  }

}
