<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\field\FieldConfigInterface;
use Drupal\file\FileInterface;
use Drupal\tinyrex_media\ImageFieldDefaults;
use Drupal\tinyrex_media\UploadedFilenameRegistry;

/**
 * Hook implementations for TinyREX Media.
 */
final class MediaHooks {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ImageFieldDefaults $imageFieldDefaults,
    private readonly UploadedFilenameRegistry $registry,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for field_config.
   *
   * Only on creation: a later save must keep a value changed by hand.
   */
  #[Hook('field_config_presave')]
  public function fieldConfigPresave(FieldConfigInterface $field): void {
    if (!$field->isNew() || $field->isSyncing()) {
      return;
    }
    if (!$this->configFactory->get('tinyrex_media.settings')->get('features.image_field_defaults')) {
      return;
    }
    $this->imageFieldDefaults->apply($field);
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for file.
   *
   * Restores the original name as the label of a file stored with a random
   * name. The URI keeps the random name. The media name, which defaults to
   * the file label, stays readable for editors.
   */
  #[Hook('file_presave')]
  public function filePresave(FileInterface $file): void {
    if (!$file->isNew()) {
      return;
    }
    $original = $this->registry->pull(basename($file->getFileUri()));
    if ($original !== NULL) {
      $file->setFilename($original);
    }
  }

}
