<?php

/**
 * @file
 * Post update functions for TinyREX Media.
 */

declare(strict_types=1);

use Drupal\field\Entity\FieldConfig;
use Drupal\tinyrex_media\ImageFieldDefaults;

/**
 * Adds the WebP conversion of original images (switch and quality).
 */
function tinyrex_media_post_update_webp_originals(): void {
  $config = \Drupal::configFactory()->getEditable('tinyrex_media.settings');
  if ($config->get('features.webp_originals') === NULL) {
    $config->set('features.webp_originals', TRUE);
  }
  if ($config->get('webp_quality') === NULL) {
    $config->set('webp_quality', 85);
  }
  $config->save();
}

/**
 * Sets the label of stored images to their random name.
 */
function tinyrex_media_post_update_image_labels(): void {
  $storage = \Drupal::entityTypeManager()->getStorage('file');
  $ids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('filemime', 'image/', 'STARTS_WITH')
    ->execute();
  foreach ($storage->loadMultiple($ids) as $file) {
    $name = basename($file->getFileUri());
    if (preg_match('/^[0-9a-f]{16}(_\d+)?(\.[a-z0-9]+)?$/', $name) && $file->getFilename() !== $name) {
      $file->setFilename($name);
      $file->save();
    }
  }
}

/**
 * Adds WebP to the allowed extensions of the existing image fields.
 */
function tinyrex_media_post_update_image_fields_webp(): void {
  $defaults = \Drupal::service(ImageFieldDefaults::class);
  foreach (FieldConfig::loadMultiple() as $field) {
    if ($defaults->apply($field)) {
      $field->save();
    }
  }
}

/**
 * Removes the field maximum resolution set by this module.
 *
 * The module now scales images itself, in the same write as the WebP
 * conversion: core no longer scales and saves the JPEG first.
 */
function tinyrex_media_post_update_scale_in_module(): void {
  $defaults = \Drupal::service(ImageFieldDefaults::class);
  foreach (FieldConfig::loadMultiple() as $field) {
    if ($defaults->apply($field)) {
      $field->save();
    }
  }
}

/**
 * Adds the switch of the focal_position Twig filter.
 */
function tinyrex_media_post_update_focal_position(): void {
  $config = \Drupal::configFactory()->getEditable('tinyrex_media.settings');
  if ($config->get('features.focal_position') === NULL) {
    $config->set('features.focal_position', TRUE)->save();
  }
}
