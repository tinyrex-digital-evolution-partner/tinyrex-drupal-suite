<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\field\FieldConfigInterface;

/**
 * Applies the TinyREX defaults to image fields.
 *
 * - No field maximum resolution: the module scales images itself.
 * - WebP among the allowed extensions of fields that accept JPEG or PNG,
 *   when originals are converted to WebP.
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

    // The module scales images itself (FileNormalizer), in the same write as
    // the WebP conversion. A field maximum resolution would make core scale
    // first and save the JPEG at system.image.gd:jpeg_quality: two
    // compressions. The value this module used to set is removed; a
    // different value set on purpose on a field is kept.
    $max_resolution = (string) $settings->get('max_resolution');
    if ($max_resolution !== '' && $field->getSetting('max_resolution') === $max_resolution) {
      $field->setSetting('max_resolution', '');
      $changed = TRUE;
    }

    // Converted originals are WebP: a field that accepts JPEG or PNG must
    // accept WebP too. Other fields (SVG only) are left alone.
    if ($settings->get('features.webp_originals')) {
      $extensions = array_filter(explode(' ', strtolower((string) $field->getSetting('file_extensions'))));
      if (array_intersect(['jpg', 'jpeg', 'png'], $extensions) !== [] && !in_array('webp', $extensions, TRUE)) {
        $extensions[] = 'webp';
        $field->setSetting('file_extensions', implode(' ', $extensions));
        $changed = TRUE;
      }
    }

    $alt_required = (bool) $settings->get('alt_required');
    if ($field->getSetting('alt_field') && (bool) $field->getSetting('alt_field_required') !== $alt_required) {
      $field->setSetting('alt_field_required', $alt_required);
      $changed = TRUE;
    }

    return $changed;
  }

}
