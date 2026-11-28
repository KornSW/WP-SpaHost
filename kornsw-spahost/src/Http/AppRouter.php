<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\AppRepository;
use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Security\AccessGuard;
use KornSW\SpaHost\Security\AccessPolicy;
use KornSW\SpaHost\Settings;

/**
 * Intercepts requests below '<home>/<route base>/<app id>/' before WordPress parses them (filter 'do_parse_request')
 * and serves the app theme-free. No rewrite rules are involved, so nothing has to be flushed when apps or the route
 * base change; pretty permalinks (any structure) are required so that the web server passes these URLs to WordPress.
 * Unknown or disabled apps fall through to WordPress (normal 404 page).
 */
final class AppRouter {

  public function __construct(
    private readonly Settings $settings,
    private readonly AppRepository $repository,
    private readonly AccessGuard $accessGuard,
    private readonly AppUrls $urls,
    private readonly AppResponder $responder
  ) {
  }

  /**
   * Registers the request interception.
   */
  public function register(): void {
    add_filter('do_parse_request', [$this, 'interceptRequest'], 1, 3);
  }

  /**
   * Filter callback: serves the app and exits, or returns $doParseRequest unchanged for every other URL.
   *
   * @param mixed $extraQueryVars
   */
  public function interceptRequest(bool $doParseRequest, mixed $wp = null, mixed $extraQueryVars = null): bool {
    if (!$doParseRequest) {
      return $doParseRequest;
    }
    $requestUri = '';
    if (isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])) {
      // WordPress slashes $_SERVER (wp_magic_quotes).
      $requestUri = wp_unslash($_SERVER['REQUEST_URI']);
    }
    $route = self::matchRoute($requestUri, $this->urls->getHomePath(), $this->settings->getRouteBase());
    if ($route === null) {
      return $doParseRequest;
    }
    $app = $this->repository->find($route['appId']);
    if ($route['rest'] === OfflineDelivery::ACCESS) {
      (new OfflineDelivery($this->urls))->serveAccess($app);
      exit;
    }
    if ($route['rest'] === OfflineDelivery::WORKER) {
      $this->responder->serveOfflineWorker($app, $route['appId']);
      exit;
    }
    if ($app === null || !$app->isServable()) {
      return $doParseRequest;
    }
    $this->handle($app, $route['rest'], $requestUri);
    exit;
  }

  /**
   * Splits a request URI into app id and the raw rest below the app ('' = app root, null = no trailing slash).
   * Static and WordPress-free, so it can be tested standalone.
   *
   * @return array{appId: string, rest: ?string}|null
   */
  public static function matchRoute(string $requestUri, string $homePath, string $routeBase): ?array {
    $path = $requestUri;
    $queryPosition = strpos($path, '?');
    if ($queryPosition !== false) {
      $path = substr($path, 0, $queryPosition);
    }
    $prefix = rtrim($homePath, '/') . '/' . $routeBase . '/';
    if (!str_starts_with($path, $prefix)) {
      return null;
    }
    $remainder = substr($path, strlen($prefix));
    $slashPosition = strpos($remainder, '/');
    if ($slashPosition === false) {
      $appId = $remainder;
      $rest = null;
    } else {
      $appId = substr($remainder, 0, $slashPosition);
      $rest = substr($remainder, $slashPosition + 1);
    }
    if (preg_match(AppManifest::ID_PATTERN, $appId) !== 1) {
      return null;
    }
    return ['appId' => $appId, 'rest' => $rest];
  }

  private function handle(HostedApp $app, ?string $rest, string $requestUri): void {
    $appUrl = $this->urls->getAppUrl($app->id);
    if ($rest === null) {
      // '/apps/x' -> '/apps/x/': relative asset URLs of the app only resolve below the trailing slash.
      $query = '';
      $queryPosition = strpos($requestUri, '?');
      if ($queryPosition !== false) {
        $query = substr($requestUri, $queryPosition);
      }
      nocache_headers();
      wp_safe_redirect($appUrl . $query, 302, 'KornSW SpaHost');
      return;
    }

    $decision = $this->accessGuard->decide($app);
    if ($decision === AccessPolicy::LOGIN_REQUIRED) {
      nocache_headers();
      wp_safe_redirect(wp_login_url($this->currentUrl($appUrl, $rest, $requestUri)), 302, 'KornSW SpaHost');
      return;
    }
    if ($decision !== AccessPolicy::ALLOW) {
      $this->responder->sendErrorPage(403, __('Access denied', 'kornsw-spahost'), __('Your account is not permitted to open this application.', 'kornsw-spahost'), $app);
      return;
    }

    $relativePath = RequestPath::fromUrlPath($rest);
    if ($relativePath === null) {
      $this->responder->sendErrorPage(404, __('Not found', 'kornsw-spahost'), __('The requested file does not exist.', 'kornsw-spahost'), $app);
      return;
    }
    $this->responder->serve($app, $relativePath);
  }

  /**
   * URL of the current request inside the app (login return target). Only paths below the app are used.
   */
  private function currentUrl(string $appUrl, string $rest, string $requestUri): string {
    $url = $appUrl . $rest;
    $queryPosition = strpos($requestUri, '?');
    if ($queryPosition !== false) {
      $url .= substr($requestUri, $queryPosition);
    }
    return $url;
  }

}
