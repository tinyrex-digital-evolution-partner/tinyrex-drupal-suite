<?php

declare(strict_types=1);

namespace Drupal\tinyrex_core\Controller;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Redirects the short path /login to the user login form.
 */
final class LoginRedirectController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Redirects to user.login in the current language, keeping the query.
   */
  public function redirect(Request $request): RedirectResponse {
    if (!$this->configFactory->get('tinyrex_core.settings')->get('features.login_redirect')) {
      throw new NotFoundHttpException();
    }

    $query = $request->query->all();
    // Core's RedirectResponseSubscriber replaces the target of any redirect
    // with the "destination" query parameter, which would skip the login
    // form. Hand it to the login form instead, and drop it from this request.
    $request->query->remove('destination');

    $url = Url::fromRoute('user.login', [], ['query' => $query])->toString();
    // 302: a short-cut that can be switched off; browsers must not cache it.
    // A plain (non cacheable) response, so the page cache never stores it.
    return new RedirectResponse($url, 302);
  }

}
