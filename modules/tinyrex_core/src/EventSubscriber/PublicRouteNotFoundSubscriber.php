<?php

declare(strict_types=1);

namespace Drupal\tinyrex_core\EventSubscriber;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Http\Exception\CacheableNotFoundHttpException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Returns 404 on default Drupal pages that a public website does not use.
 *
 * - The RSS feed of taxonomy terms (core view "taxonomy_term", display
 *   "feed_1"). Term pages themselves are left to Rabbit Hole, configured per
 *   vocabulary.
 * - The text format tips pages (deprecated in Drupal 11.4, removed in 12).
 */
final class PublicRouteNotFoundSubscriber implements EventSubscriberInterface {

  /**
   * Feature switch => routes that return 404 when the switch is on.
   */
  private const ROUTES = [
    'taxonomy_term_feed_404' => [
      'view.taxonomy_term.feed_1',
    ],
    'filter_tips_404' => [
      'filter.tips_all',
      'filter.tips',
    ],
  ];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After RouterListener (32): the route is matched.
    return [KernelEvents::REQUEST => ['onRequest', 30]];
  }

  /**
   * Throws a cacheable 404 when the current route must not be public.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $route_name = $event->getRequest()->attributes->get('_route');
    if (!is_string($route_name)) {
      return;
    }

    $settings = $this->configFactory->get('tinyrex_core.settings');
    foreach (self::ROUTES as $feature => $routes) {
      if (in_array($route_name, $routes, TRUE) && $settings->get("features.$feature")) {
        throw new CacheableNotFoundHttpException((new CacheableMetadata())->addCacheableDependency($settings));
      }
    }
  }

}
