<?php

declare(strict_types=1);

namespace Drupal\tinyrex_locale\EventSubscriber;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects the unprefixed front page to the default language front page.
 *
 * When every language uses a URL prefix, "/" would otherwise serve the same
 * content as "/<default language>". A 301 keeps a single canonical front page.
 */
final class FrontPageLanguageRedirectSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Before RouterListener (32): "/" needs no routing or access check. The
    // request context is already set (router.request_context is built from
    // the request stack), so URL generation works here.
    return [KernelEvents::REQUEST => ['onRequest', 300]];
  }

  /**
   * Sends a 301 from "/" to the default language front page.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest()
      || !$request->isMethodCacheable()
      || $request->getPathInfo() !== '/'
      || !$this->languageManager->isMultilingual()) {
      return;
    }

    $settings = $this->configFactory->get('tinyrex_locale.settings');
    if (!$settings->get('features.front_page_redirect')) {
      return;
    }

    $url = Url::fromRoute('<front>', [], [
      'language' => $this->languageManager->getDefaultLanguage(),
      'query' => $request->query->all(),
    ])->toString(TRUE);
    $target = $url->getGeneratedUrl();

    // No prefix configured for the default language: nothing to redirect.
    if (parse_url($target, PHP_URL_PATH) === $request->getBasePath() . '/') {
      return;
    }

    $response = new LocalRedirectResponse($target, 301);
    $response->addCacheableDependency($url);
    $response->addCacheableDependency($settings);
    $response->addCacheableDependency(
      (new CacheableMetadata())
        ->addCacheTags(['config:language.negotiation', 'config:system.site'])
        ->addCacheContexts(['url.query_args']),
    );
    $event->setResponse($response);
  }

}
