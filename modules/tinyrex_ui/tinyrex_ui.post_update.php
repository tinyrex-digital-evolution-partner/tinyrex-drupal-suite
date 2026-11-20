<?php

/**
 * @file
 * Post update functions for TinyREX UI.
 */

declare(strict_types=1);

/**
 * Adds the "login_style" switch (enabled).
 */
function tinyrex_ui_post_update_login_style(): void {
  \Drupal::configFactory()->getEditable('tinyrex_ui.settings')
    ->set('features.login_style', TRUE)
    ->save();
}
