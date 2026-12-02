<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\HostContract\HostBootstrap;

/**
 * Sends the files of an authorized app request: HTML entry documents with the host bootstrap (never cached),
 * static files with validators (ETag / Last-Modified, revalidated on every use), the generated web app manifest,
 * and small theme-free error pages.
 */
final class AppResponder {

  public const GENERATED_MANIFEST_NAME = 'manifest.webmanifest';

  public function __construct(
    private readonly AppUrls $urls,
    private readonly HostBootstrap $bootstrap
  ) {
  }

  /**
   * Serves the normalized relative path of an app (already authorized).
   */
  public function serve(HostedApp $app, string $relativePath): void {
    $manifest = $app->manifest;
    if ($manifest === null) {
      $this->sendErrorPage(404, __('Not found', 'kornsw-spahost'), __('The application is not available.', 'kornsw-spahost'), $app);
      return;
    }
    if ($relativePath === OfflineDelivery::HOST_CONFIG) {
      // Authorized by AppRouter. Never precached, even for a public app.
      if (!$manifest->hostContract) {
        $this->sendErrorPage(404, 'Not found', 'Host adapter disabled.', $app);
        return;
      }
      if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
      status_header(200);
      nocache_headers();
      header('Cache-Control: private, no-store, max-age=0');
      header('Content-Type: application/json; charset=utf-8');
      header('X-Content-Type-Options: nosniff');
      if (!$this->isHeadRequest()) {
        echo wp_json_encode($this->bootstrap->buildSessionConfig($app));
      }
      return;
    }
    if (OfflineDelivery::isReserved($relativePath)) {
      (new OfflineDelivery($this->urls))->serveResource($app, $relativePath);
      return;
    }
    if ($relativePath === '') {
      $relativePath = $manifest->entry;
    }

    if (\KornSW\SpaHost\Apps\ResourcePackages::isMounted($app, $relativePath)) {
      $found = \KornSW\SpaHost\Apps\ResourcePackages::locate($app, $relativePath);
      if ($found === null) { $this->sendErrorPage(404, 'Not found', 'Undeclared resource.', $app); return; }
      try {
        $file = \KornSW\SpaHost\Apps\ResourcePackages::resolve($app, $found);
        $this->sendStaticFile($app, $file);
      } catch (\Throwable $e) {
        $code=\KornSW\SpaHost\Apps\ResourcePackages::errorCode($e);
        header('X-KornSW-Resource-Error: '.$code);
        $this->sendErrorPage(503, 'Resources not ready', 'Resource preparation failed ('.$code.'). Open SPA Host > Applications > Resource diagnostics.', $app);
      }
      return;
    }

    $fileName = $this->resolveFile($app, $relativePath) ?? PwaIcons::bundledFile($app, $relativePath);
    if ($fileName === null && $relativePath === self::GENERATED_MANIFEST_NAME && $manifest->pwa['enabled'] === true) {
      $this->sendGeneratedManifest($app);
      return;
    }
    if ($fileName === null && $manifest->spaFallback && !RequestPath::hasFileExtension($relativePath)) {
      // SPA deep link ('/apps/x/settings/profile'): the entry document renders the route on the client.
      $fileName = $this->resolveFile($app, $manifest->entry);
    }
    if ($fileName === null) {
      $this->sendErrorPage(404, __('Not found', 'kornsw-spahost'), __('The requested file does not exist.', 'kornsw-spahost'), $app);
      return;
    }

    if (MimeTypes::isHtml($fileName)) {
      $this->sendHtml($app, $fileName);
      return;
    }
    $this->sendStaticFile($app, $fileName);
  }

  /**
   * Sends a minimal theme-free error page (status 403 / 404).
   */
  public function sendErrorPage(int $status, string $title, string $message, ?HostedApp $app): void {
    status_header($status);
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    $links = '<a href="' . esc_url(home_url('/')) . '">' . esc_html__('Back to the website', 'kornsw-spahost') . '</a>';
    if (is_user_logged_in()) {
      $returnUrl = home_url('/');
      if ($app !== null) {
        $returnUrl = $this->urls->getAppUrl($app->id);
      }
      $links .= ' &middot; <a href="' . esc_url(wp_logout_url(wp_login_url($returnUrl))) . '">' . esc_html__('Log in with another account', 'kornsw-spahost') . '</a>';
    }
    if ($this->isHeadRequest()) {
      return;
    }
    echo '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8">'
      . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html($title) . '</title>'
      . '<style>body{font-family:system-ui,sans-serif;max-width:36rem;margin:15vh auto;padding:0 1rem;color:#1d2327}'
      . 'h1{font-size:1.5rem}a{color:#2271b1}</style></head><body>'
      . '<h1>' . esc_html($title) . '</h1><p>' . esc_html($message) . '</p><p>' . $links . '</p></body></html>';
  }

  /**
   * Maps a normalized relative path to an existing regular file inside the app folder (symlinks may not leave it).
   * Folders map to their index.html.
   */
  private function resolveFile(HostedApp $app, string $relativePath): ?string {
    $appRoot = realpath($app->directory);
    if ($appRoot === false) {
      return null;
    }
    $candidate = $appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_dir($candidate)) {
      $candidate = rtrim($candidate, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index.html';
    }
    $resolved = realpath($candidate);
    if ($resolved === false || !is_file($resolved)) {
      return null;
    }
    if (!str_starts_with($resolved, rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
      return null;
    }
    return $resolved;
  }

  private function sendHtml(HostedApp $app, string $fileName): void {
    $html = (string)file_get_contents($fileName);
    $html = HtmlInjector::injectIntoHead($html, $this->bootstrap->buildHeadMarkup($app, $html));
    if ($app->offlineRequested && OfflineDelivery::eligibility($app) === null) {
      $html = HtmlInjector::injectIntoHead($html, (new OfflineDelivery($this->urls))->bootstrapMarkup($app));
    }

    // Authenticated HTML must never land in a shared cache; it also carries a per-user REST nonce.
    if (!defined('DONOTCACHEPAGE')) {
      define('DONOTCACHEPAGE', true);
    }
    status_header(200);
    nocache_headers();
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    if ($app->access !== 'public') {
      header('X-Robots-Tag: noindex, nofollow');
    }
    header('Content-Length: ' . strlen($html));
    if ($this->isHeadRequest()) {
      return;
    }
    echo $html;
  }

  private function sendStaticFile(HostedApp $app, string $fileName): void {
    $size = (int)filesize($fileName);
    $modified = (int)filemtime($fileName);
    $etag = '"' . md5($fileName . '|' . $size . '|' . $modified) . '"';
    $cacheScope = 'private';
    if ($app->access === 'public' && !has_filter(\KornSW\SpaHost\Security\AccessGuard::DECISION_FILTER)) {
      $cacheScope = 'public';
    }

    $this->discardOutputBuffers();
    // Files of an app are revalidated on every use (cheap 304), so a new deployment is visible at once even
    // though SPA bundles do not always carry content hashes in their file names.
    header('Cache-Control: ' . $cacheScope . ', no-cache');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
    header('X-Content-Type-Options: nosniff');
    if ($app->access !== 'public') {
      header('X-Robots-Tag: noindex, nofollow');
    }
    if ($this->isNotModified($etag, $modified)) {
      status_header(304);
      return;
    }
    status_header(200);
    header('Content-Type: ' . MimeTypes::forFileName($fileName));
    header('Content-Length: ' . $size);
    if ($this->isHeadRequest()) {
      return;
    }
    readfile($fileName);
  }

  public function serveOfflineWorker(?HostedApp $app, string $appId): void {
    (new OfflineDelivery($this->urls))->serveWorker($app, $appId);
  }

  private function sendGeneratedManifest(HostedApp $app): void {
    $language = str_replace('_', '-', get_bloginfo('language'));
    $manifest = PwaManifestBuilder::buildForApp($app, $this->urls->getAppPath($app->id), $language);
    $json = (string)wp_json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    status_header(200);
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: private, no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($json));
    if ($this->isHeadRequest()) {
      return;
    }
    echo $json;
  }

  private function isNotModified(string $etag, int $modified): bool {
    // WordPress slashes $_SERVER (wp_magic_quotes): unslash, otherwise the quoted ETag never matches.
    $ifNoneMatch = self::serverValue('HTTP_IF_NONE_MATCH');
    if (is_string($ifNoneMatch) && $ifNoneMatch !== '') {
      foreach (explode(',', $ifNoneMatch) as $candidate) {
        $candidate = trim($candidate);
        if (str_starts_with($candidate, 'W/')) {
          $candidate = substr($candidate, 2);
        }
        if ($candidate === $etag || $candidate === '*') {
          return true;
        }
      }
      return false;
    }
    $ifModifiedSince = self::serverValue('HTTP_IF_MODIFIED_SINCE');
    if (is_string($ifModifiedSince) && $ifModifiedSince !== '') {
      $since = strtotime($ifModifiedSince);
      return $since !== false && $since >= $modified;
    }
    return false;
  }

  /**
   * Unslashed request header value from $_SERVER or null.
   */
  private static function serverValue(string $name): ?string {
    $value = $_SERVER[$name] ?? null;
    if (!is_string($value)) {
      return null;
    }
    return wp_unslash($value);
  }

  private function isHeadRequest(): bool {
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD';
  }

  private function discardOutputBuffers(): void {
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
  }

}
