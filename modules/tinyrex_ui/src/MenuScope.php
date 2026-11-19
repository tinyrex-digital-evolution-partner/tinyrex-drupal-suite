<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\system\MenuInterface;

/**
 * Reads the scope of menus: public (used by the site) or system.
 *
 * The scope is stored as the third-party setting "tinyrex_ui.scope" on the
 * menu config entity. A menu without the setting is a system menu.
 */
final class MenuScope {

  public const PUBLIC = 'public';
  public const SYSTEM = 'system';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Whether the menu scope feature is switched on.
   */
  public function isEnabled(): bool {
    return (bool) $this->configFactory->get('tinyrex_ui.settings')->get('features.menu_scope');
  }

  /**
   * Returns the scope of a menu entity.
   */
  public function getMenuScope(MenuInterface $menu): string {
    return $menu->getThirdPartySetting('tinyrex_ui', 'scope') === self::PUBLIC ? self::PUBLIC : self::SYSTEM;
  }

  /**
   * Returns the scope of a menu by ID.
   */
  public function getScope(string $menu_id): string {
    $menu = $this->entityTypeManager->getStorage('menu')->load($menu_id);
    return $menu instanceof MenuInterface ? $this->getMenuScope($menu) : self::SYSTEM;
  }

  /**
   * Whether the menu is public.
   */
  public function isPublic(string $menu_id): bool {
    return $this->getScope($menu_id) === self::PUBLIC;
  }

  /**
   * Returns the IDs of the public menus.
   *
   * @return string[]
   *   Menu IDs.
   */
  public function getPublicMenuIds(): array {
    $ids = [];
    foreach ($this->entityTypeManager->getStorage('menu')->loadMultiple() as $menu) {
      if ($menu instanceof MenuInterface && $this->getMenuScope($menu) === self::PUBLIC) {
        $ids[] = $menu->id();
      }
    }
    return $ids;
  }

}
