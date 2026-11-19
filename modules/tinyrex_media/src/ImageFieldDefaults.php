<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\field\FieldConfigInterface;

/**
 * Applies the TinyREX defaults to image fields.
 *
 * - Maximum resolution on every image field.
 * - Required alternative text only where the alt field is enabled: requiring
 *   it on a field without alt text would block every upload.
 */
final class ImageFieldDefaults {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Whether the field is an image field.
   */
  public function applies(FieldConfigInterface $field): bool {
    return $field->getType() === 'image';
  }

  /**
   * Sets the defaults on the field, without saving it.
   *
   * @return bool
   *   TRUE if a setting changed.
   */
  public function apply(FieldConfigInterface $field): bool {
    if (!$this->applies($field)) {
      return FALSE;
    }
    $settings = $this->configFactory->get('tinyrex_media.settings');
    $changed = FALSE;

    $max_resolution = (string) $settings->get('max_resolution');
    if ($max_resolution !== '' && $field->getSetting('max_resolution') !== $max_resolution) {
      $field->setSetting('max_resolution', $max_resolution);
      $changed = TRUE;
    }

    $alt_required = (bool) $settings->get('alt_required');
    if ($field->getSetting('alt_field') && (bool) $field->getSetting('alt_field_required') !== $alt_required) {
      $field->setSetting('alt_field_required', $alt_required);
      $changed = TRUE;
    }

    return $changed;
  }

}
