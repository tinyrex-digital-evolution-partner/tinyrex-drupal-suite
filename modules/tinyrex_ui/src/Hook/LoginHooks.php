<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Look of the user account pages themed by Gin Login.
 *
 * Fixed look, independent of the site theme: these pages belong to the
 * administration, which is light (or dark, see Gin's appearance setting).
 */
final class LoginHooks {

  /**
   * Routes themed by Gin Login.
   *
   * See GinLoginRouteService::getLoginRouteDefinitions().
   */
  private const ROUTES = [
    'user.login',
    'user.pass',
    'user.register',
    'user.reset.form',
  ];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Implements hook_page_attachments().
   *
   * Only with Gin Login, whose markup (body.gin-login, .user-form-page) the
   * CSS targets.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $settings = $this->configFactory->get('tinyrex_ui.settings');
    $attachments['#cache']['tags'][] = 'config:tinyrex_ui.settings';
    $attachments['#cache']['contexts'][] = 'route.name';
    if (!$settings->get('features.login_style')
      || !$this->moduleHandler->moduleExists('gin_login')
      || !in_array($this->routeMatch->getRouteName(), self::ROUTES, TRUE)) {
      return;
    }
    $attachments['#attached']['library'][] = 'tinyrex_ui/login';
  }

}
