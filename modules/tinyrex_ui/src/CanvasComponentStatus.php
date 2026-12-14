<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The only place that enables or disables Canvas components.
 *
 * - Menu components ("block.system_menu_block.<menu>"), when the menu_scope
 *   feature is on: enabled for public menus, disabled for system menus.
 * - Every other component, when the canvas_allowlist feature is on: enabled
 *   for the components of the default theme ("sdc.<theme>.*") and the
 *   components listed in "canvas.allowed_components"; disabled otherwise.
 *
 * A switched-off feature leaves its components untouched.
 */
final class CanvasComponentStatus {

  private const MENU_PREFIX = 'block.system_menu_block.';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly MenuScope $menuScope,
    #[Autowire(service: 'logger.channel.tinyrex_ui')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Brings every Canvas component to its expected status.
   */
  public function sync(): void {
    if (!$this->moduleHandler->moduleExists('canvas') || !$this->entityTypeManager->hasDefinition('component')) {
      return;
    }
    $settings = $this->configFactory->get('tinyrex_ui.settings');
    $manage_menus = (bool) $settings->get('features.menu_scope');
    $manage_others = (bool) $settings->get('features.canvas_allowlist');
    if (!$manage_menus && !$manage_others) {
      return;
    }

    $public_menus = $manage_menus ? $this->menuScope->getPublicMenuIds() : [];
    $allowed = (array) ($settings->get('canvas.allowed_components') ?? []);
    $theme_prefix = 'sdc.' . $this->configFactory->get('system.theme')->get('default') . '.';

    /** @var \Drupal\canvas\Entity\Component $component */
    foreach ($this->entityTypeManager->getStorage('component')->loadMultiple() as $component) {
      $id = (string) $component->id();
      if (str_starts_with($id, self::MENU_PREFIX)) {
        if (!$manage_menus) {
          continue;
        }
        $expected = in_array(substr($id, strlen(self::MENU_PREFIX)), $public_menus, TRUE);
      }
      else {
        if (!$manage_others) {
          continue;
        }
        $expected = str_starts_with($id, $theme_prefix) || in_array($id, $allowed, TRUE);
      }

      if ($component->status() === $expected) {
        continue;
      }
      if ($expected) {
        try {
          $component->getComponentSource()->checkRequirements();
        }
        catch (\Throwable $e) {
          $this->logger->warning('Canvas component %id not enabled: %reason', [
            '%id' => $id,
            '%reason' => $e->getMessage(),
          ]);
          continue;
        }
      }
      $component->setStatus($expected)->save();
      $this->logger->info('Canvas component %id @status.', [
        '%id' => $id,
        '@status' => $expected ? 'enabled' : 'disabled',
      ]);
    }
  }

}
