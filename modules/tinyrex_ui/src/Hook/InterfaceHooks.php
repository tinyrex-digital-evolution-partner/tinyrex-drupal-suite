<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Small administration interface changes.
 */
final class InterfaceHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * Implements hook_entity_form_display_alter().
   *
   * Removes "Promoted to front page" and "Sticky at top of lists" from node
   * forms: they only serve the /node listing, which public sites disable.
   */
  #[Hook('entity_form_display_alter')]
  public function entityFormDisplayAlter(EntityFormDisplayInterface $form_display, array $context): void {
    if ($context['entity_type'] !== 'node' || !$this->isEnabled('node_form_cleanup')) {
      return;
    }
    $form_display->removeComponent('promote');
    $form_display->removeComponent('sticky');
  }

  /**
   * Implements hook_page_top().
   *
   * Shows the environment name in a small badge. The environment comes from
   * $settings['tinyrex_environment'] in settings.php, or "local" on DDEV.
   */
  #[Hook('page_top')]
  public function pageTop(array &$page_top): void {
    $cacheability = [
      'contexts' => ['user.permissions'],
      'tags' => ['config:tinyrex_ui.settings'],
    ];
    $page_top['tinyrex_environment'] = ['#cache' => $cacheability];
    if (!$this->isEnabled('environment_indicator') || !$this->currentUser->hasPermission('view tinyrex environment indicator')) {
      return;
    }
    $environment = Settings::get('tinyrex_environment') ?? (getenv('IS_DDEV_PROJECT') === 'true' ? 'local' : NULL);
    if (!is_string($environment) || $environment === '') {
      return;
    }
    $labels = [
      'local' => $this->t('Local'),
      'development' => $this->t('Development'),
      'staging' => $this->t('Staging'),
      'production' => $this->t('Production'),
    ];
    $page_top['tinyrex_environment'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $labels[$environment] ?? $environment,
      '#attributes' => [
        'class' => [
          'tinyrex-environment',
          'tinyrex-environment--' . preg_replace('/[^a-z0-9-]/', '-', strtolower($environment)),
        ],
      ],
      '#attached' => ['library' => ['tinyrex_ui/environment_indicator']],
      '#cache' => $cacheability,
    ];
  }

  /**
   * Whether a feature of this module is switched on.
   */
  private function isEnabled(string $feature): bool {
    return (bool) $this->configFactory->get('tinyrex_ui.settings')->get('features.' . $feature);
  }

}
