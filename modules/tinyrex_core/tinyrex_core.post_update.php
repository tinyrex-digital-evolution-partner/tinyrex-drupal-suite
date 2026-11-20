<?php

/**
 * @file
 * Post update functions for TinyREX Core.
 */

declare(strict_types=1);

use Drupal\taxonomy\Entity\Vocabulary;

/**
 * Replaces the term page 404 with the term feed 404.
 *
 * Term pages are now handled by Rabbit Hole, per vocabulary. The switch
 * "taxonomy_term_404" becomes "taxonomy_term_feed_404" (enabled), and the
 * "public_pages" setting is removed from vocabularies.
 */
function tinyrex_core_post_update_term_feed_404(): string {
  $config = \Drupal::configFactory()->getEditable('tinyrex_core.settings');
  $config->clear('features.taxonomy_term_404')
    ->set('features.taxonomy_term_feed_404', TRUE)
    ->save();

  $cleaned = 0;
  if (\Drupal::moduleHandler()->moduleExists('taxonomy')) {
    foreach (Vocabulary::loadMultiple() as $vocabulary) {
      if ($vocabulary->getThirdPartySettings('tinyrex_core')) {
        $vocabulary->unsetThirdPartySetting('tinyrex_core', 'public_pages')->save();
        $cleaned++;
      }
    }
  }
  return (string) t('Term page 404 replaced by term feed 404. Vocabularies cleaned: @count.', ['@count' => $cleaned]);
}

/**
 * Adds the "login_redirect" switch (enabled).
 */
function tinyrex_core_post_update_login_redirect(): void {
  \Drupal::configFactory()->getEditable('tinyrex_core.settings')
    ->set('features.login_redirect', TRUE)
    ->save();
}
