<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\system\MenuInterface;
use Drupal\tinyrex_ui\CanvasComponentStatus;
use Drupal\tinyrex_ui\MenuScope;
use Drupal\tinyrex_ui\ScopedMenuListBuilder;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Menu scope: public menus only on the public theme.
 */
final class MenuScopeHooks {

  use StringTranslationTrait;

  private const MENU_BLOCK_PREFIX = 'system_menu_block:';

  /**
   * Menus already reported in this request.
   *
   * @var array<string, bool>
   */
  private array $reported = [];

  public function __construct(
    private readonly MenuScope $menuScope,
    private readonly CanvasComponentStatus $canvasComponentStatus,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeManagerInterface $themeManager,
    private readonly AccountInterface $currentUser,
    #[Autowire(service: 'logger.channel.tinyrex_ui')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entity_types): void {
    if (isset($entity_types['menu'])) {
      $entity_types['menu']->setListBuilderClass(ScopedMenuListBuilder::class);
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for menu_form.
   */
  #[Hook('form_menu_form_alter')]
  public function formMenuFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!$this->menuScope->isEnabled()) {
      return;
    }
    $menu = $form_state->getFormObject()->getEntity();
    if (!$menu instanceof MenuInterface) {
      return;
    }
    $form['tinyrex_ui_scope'] = [
      '#type' => 'select',
      '#title' => $this->t('Scope'),
      '#options' => [
        MenuScope::SYSTEM => $this->t('System'),
        MenuScope::PUBLIC => $this->t('Public'),
      ],
      // The saved scope when editing; "system" for a new menu.
      '#default_value' => $this->menuScope->getMenuScope($menu),
      '#description' => $this->t('Public menus can be displayed on the public site. System menus are never displayed by the public theme.'),
      '#access' => $this->currentUser->hasPermission('administer tinyrex menu scope'),
      '#weight' => 5,
    ];
    $form['#entity_builders'][] = [self::class, 'buildMenuScope'];
  }

  /**
   * Entity builder: stores the scope chosen in the menu form.
   *
   * Writes nothing when the field is missing or not accessible, so a user
   * without the permission never changes the scope.
   */
  public static function buildMenuScope(string $entity_type_id, MenuInterface $menu, array &$form, FormStateInterface $form_state): void {
    if (!isset($form['tinyrex_ui_scope']) || $form['tinyrex_ui_scope']['#access'] === FALSE) {
      return;
    }
    $scope = $form_state->getValue('tinyrex_ui_scope');
    if (in_array($scope, [MenuScope::PUBLIC, MenuScope::SYSTEM], TRUE)) {
      $menu->setThirdPartySetting('tinyrex_ui', 'scope', $scope);
    }
  }

  /**
   * Implements hook_plugin_filter_TYPE__CONSUMER_alter() for block, block_ui.
   *
   * Removes the blocks of system menus from the block library of the public
   * theme. The administration theme is left alone.
   */
  #[Hook('plugin_filter_block__block_ui_alter')]
  public function pluginFilterBlockAlter(array &$definitions, array $extra): void {
    if (($extra['theme'] ?? NULL) !== $this->getPublicTheme() || !$this->menuScope->isEnabled()) {
      return;
    }
    foreach (array_keys($definitions) as $plugin_id) {
      if (str_starts_with($plugin_id, self::MENU_BLOCK_PREFIX)
        && !$this->menuScope->isPublic(substr($plugin_id, strlen(self::MENU_BLOCK_PREFIX)))) {
        unset($definitions[$plugin_id]);
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for menu.
   *
   * Safety net: a system menu rendered by the public theme loses its items,
   * whatever placed it there (block, Canvas, Twig).
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    $menu_name = $variables['menu_name'] ?? NULL;
    if (!is_string($menu_name) || $this->themeManager->getActiveTheme()->getName() !== $this->getPublicTheme()) {
      return;
    }
    // The administration sidebar (core Navigation) renders system menus with
    // the "navigation_menu" theme hook, whose base hook is "menu": it reaches
    // this preprocess also on public pages. It is not part of the public
    // theme output, so leave it alone.
    if (str_starts_with((string) ($variables['theme_hook_original'] ?? ''), 'navigation_menu')) {
      return;
    }
    $variables['#cache']['tags'][] = 'config:tinyrex_ui.settings';
    $variables['#cache']['tags'][] = 'config:system.menu.' . $menu_name;
    if (!$this->menuScope->isEnabled() || $this->menuScope->isPublic($menu_name)) {
      return;
    }
    $variables['items'] = [];
    if (!isset($this->reported[$menu_name])) {
      $this->reported[$menu_name] = TRUE;
      $this->logger->warning('System menu %menu was rendered by the public theme and has been emptied. Set its scope to public if it belongs to the site.', ['%menu' => $menu_name]);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for menu.
   */
  #[Hook('menu_insert')]
  public function menuInsert(MenuInterface $menu): void {
    // During a config import the components are imported too: syncing here
    // would save them while the import runs. The cache rebuild that follows
    // the import (drush deploy) syncs them (see rebuild()).
    if ($menu->isSyncing()) {
      return;
    }
    $this->canvasComponentStatus->sync();
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for menu.
   */
  #[Hook('menu_update')]
  public function menuUpdate(MenuInterface $menu): void {
    // During a config import the components are imported too: syncing here
    // would save them while the import runs. The cache rebuild that follows
    // the import (drush deploy) syncs them (see rebuild()).
    if ($menu->isSyncing()) {
      return;
    }
    $this->canvasComponentStatus->sync();
  }

  /**
   * Implements hook_rebuild().
   *
   * After Canvas: Canvas creates the components of new menus on rebuild,
   * disabled. This brings them to their expected status.
   */
  #[Hook('rebuild', order: new OrderAfter(modules: ['canvas']))]
  public function rebuild(): void {
    $this->canvasComponentStatus->sync();
  }

  /**
   * Returns the machine name of the public (default) theme.
   */
  private function getPublicTheme(): string {
    return (string) $this->configFactory->get('system.theme')->get('default');
  }

}
