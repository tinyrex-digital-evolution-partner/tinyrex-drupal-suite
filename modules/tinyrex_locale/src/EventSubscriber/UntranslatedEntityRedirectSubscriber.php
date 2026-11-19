<?php

declare(strict_types=1);

namespace Drupal\tinyrex_locale\EventSubscriber;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects untranslated pages to the front page of the current language.
 *
 * Without this, "/en/node/5" of an Italian-only node answers 200 with the
 * Italian content inside the English interface. Only canonical routes are
 * affected: edit, translation and Canvas editor routes are left alone. A 302
 * is used because the translation can be added later.
 */
final class UntranslatedEntityRedirectSubscriber implements EventSubscriberInterface {

  /**
   * Canonical routes, keyed by route name, with their entity parameter.
   */
  private const ROUTES = [
    'entity.node.canonical' => 'node',
    'entity.canvas_page.canonical' => 'canvas_page',
  ];

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly PathMatcherInterface $pathMatcher,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After RouterListener (32): the route is matched, parameters are upcast
    // and access is checked, so unpublished translations keep their 403.
    return [KernelEvents::REQUEST => ['onRequest', 30]];
  }

  /**
   * Sends a 302 to the language front page when the entity is untranslated.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest()
      || !$request->isMethodCacheable()
      || !$this->languageManager->isMultilingual()) {
      return;
    }

    $parameter = self::ROUTES[$request->attributes->get('_route')] ?? NULL;
    if ($parameter === NULL) {
      return;
    }
    $entity = $request->attributes->get($parameter);
    if (!$entity instanceof ContentEntityInterface || $entity->language()->isLocked()) {
      return;
    }

    $settings = $this->configFactory->get('tinyrex_locale.settings');
    if (!$settings->get('features.untranslated_redirect')) {
      return;
    }

    $language = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
    // Never redirect the front page itself: it would redirect to itself.
    if ($entity->hasTranslation($language->getId()) || $this->pathMatcher->isFrontPage()) {
      return;
    }

    $url = Url::fromRoute('<front>', [], ['language' => $language])->toString(TRUE);
    $target = $url->getGeneratedUrl();
    if ($target === $request->getBaseUrl() . $request->getPathInfo()) {
      return;
    }

    $response = new LocalRedirectResponse($target, 302);
    $response->addCacheableDependency($url);
    $response->addCacheableDependency($settings);
    // The entity tag lets a new translation invalidate a cached redirect.
    $response->addCacheableDependency($entity);
    $response->addCacheableDependency(
      (new CacheableMetadata())
        ->addCacheTags(['config:system.site'])
        ->addCacheContexts(['url.path', 'languages:' . LanguageInterface::TYPE_CONTENT]),
    );
    $event->setResponse($response);
  }

}
