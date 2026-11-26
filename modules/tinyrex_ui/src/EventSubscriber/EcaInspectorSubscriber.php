<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Routing\AdminContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Removes the ECA inspector from public pages ("tools_admin_only").
 *
 * The ECA UI module appends its inspector to every HTML response of users
 * who may view ECA models (EcaEventCollector, priority -1024), public pages
 * included. This runs right after it and removes the markup when the current
 * route is not an administration route. Its library is removed by
 * InterfaceHooks::pageAttachmentsAlter().
 */
final class EcaInspectorSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    #[Autowire(service: 'router.admin_context')]
    private readonly AdminContext $adminContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => ['onResponse', -1100]];
  }

  /**
   * Removes the inspector markup from public HTML pages.
   */
  public function onResponse(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$event->isMainRequest() || !$response instanceof HtmlResponse) {
      return;
    }
    if (!$this->configFactory->get('tinyrex_ui.settings')->get('features.tools_admin_only') || $this->adminContext->isAdminRoute()) {
      return;
    }
    $content = $response->getContent();
    if (!is_string($content) || !str_contains($content, 'id="eca-inspector-applied-events"')) {
      return;
    }
    $response->setContent(preg_replace('#<div id="eca-inspector-applied-events">.*?</ul></div></div>(?=</body>)#s', '', $content) ?? $content);
  }

}
