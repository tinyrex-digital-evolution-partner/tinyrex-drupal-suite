<?php

/**
 * @file
 * Post update functions for TinyREX UI.
 */

declare(strict_types=1);

use Drupal\Core\Config\FileStorage;

/**
 * Adds the "login_style" switch (enabled).
 */
function tinyrex_ui_post_update_login_style(): void {
  \Drupal::configFactory()->getEditable('tinyrex_ui.settings')
    ->set('features.login_style', TRUE)
    ->save();
}

/**
 * Adds the "tools_admin_only" switch (enabled).
 */
function tinyrex_ui_post_update_tools_admin_only(): void {
  \Drupal::configFactory()->getEditable('tinyrex_ui.settings')
    ->set('features.tools_admin_only', TRUE)
    ->save();
}

/**
 * Adds the "media_preview" switch (enabled) and its image style.
 */
function tinyrex_ui_post_update_media_preview(): void {
  \Drupal::configFactory()->getEditable('tinyrex_ui.settings')
    ->set('features.media_preview', TRUE)
    ->save();

  $name = 'image.style.tinyrex_media_preview';
  if (\Drupal::moduleHandler()->moduleExists('image') && !\Drupal::service('config.storage')->exists($name)) {
    $path = \Drupal::service('extension.list.module')->getPath('tinyrex_ui') . '/config/optional';
    $data = (new FileStorage($path))->read($name);
    \Drupal::entityTypeManager()->getStorage('image_style')->createFromStorageRecord($data)->save();
  }
}
