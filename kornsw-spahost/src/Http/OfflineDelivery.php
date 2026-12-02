<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\HostContract\HostBootstrap;
use KornSW\SpaHost\Security\AccessGuard;
use KornSW\SpaHost\Security\AccessPolicy;

/**
 * Opt-in authorized static offline delivery. No personalized HTML, API or credential responses are cached.
 * The reserved endpoints never read arbitrary paths from a request.
 */
final class OfflineDelivery {
  public const WORKER = 'kornsw-offline-worker.js';
  public const BOOT = 'kornsw-offline-bootstrap.js';
  public const SHELL = 'kornsw-offline-shell.html';
  public const INVENTORY = 'kornsw-offline-inventory.json';
  public const HOST_CONFIG = 'kornsw-host-session.json';
  public const ACCESS = 'kornsw-offline-access.json';
  private const MAX_BYTES = 104857600;
  private const MAX_FILES = 3000;

  public function __construct(private readonly AppUrls $urls) {}

  public static function isReserved(string $path): bool {
    return in_array($path, [self::WORKER, self::BOOT, self::SHELL, self::INVENTORY, self::HOST_CONFIG, self::ACCESS], true);
  }

  public static function eligibility(HostedApp $app): ?string {
    if (!$app->isServable()) {
      return 'Offline startup requires an enabled application.';
    }
    foreach ([self::WORKER, self::BOOT, self::SHELL, self::INVENTORY, self::HOST_CONFIG, self::ACCESS] as $name) {
      if (file_exists($app->directory . '/' . $name)) {
        return 'Reserved offline endpoint conflicts with a package file.';
      }
    }
    return null;
  }

  public function bootstrapMarkup(HostedApp $app): string {
    return '<script defer src="' . esc_attr($this->urls->getAppPath($app->id) . self::BOOT) . '"></script>' . "\n";
  }

  /** Build bounded inventory of explicitly distributed static package files; no links, hidden files or executable code. */
  public static function inventory(string $directory): array {
    $root = realpath($directory);
    if ($root === false) {
      throw new \RuntimeException('Application directory missing.');
    }
    $files = [];
    $bytes = 0;
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
      $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
      if ($file->isLink() || !$file->isFile() || RequestPath::normalize($path) !== $path || self::isReserved($path)) {
        continue;
      }
      // HTML is only cached via the dedicated clean shell. Other documents must stay network-only.
      if (MimeTypes::isHtml($path) || $path === 'app.json') {
        continue;
      }
      $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
      if (!in_array($extension, ['js','mjs','css','json','webmanifest','svg','png','jpg','jpeg','gif','webp','avif','ico','bmp','woff','woff2','ttf','otf','eot','wasm','mp3','ogg','wav','mp4','webm','txt','csv','xml','pdf','bin','data','blicense','license'], true)
        && !str_starts_with($path, 'licenses/')) {
        continue;
      }
      $bytes += $file->getSize();
      if ($bytes > self::MAX_BYTES || count($files) >= self::MAX_FILES) {
        throw new \RuntimeException('Offline package exceeds 100 MiB or 3000 files.');
      }
      $hash = hash_file('sha256', $file->getPathname());
      if ($hash === false) {
        throw new \RuntimeException('Cannot hash offline resource.');
      }
      $files[$path] = $hash;
    }
    ksort($files, SORT_STRING);
    return $files;
  }

  private function shell(HostedApp $app): string {
    $root = realpath($app->directory);
    $path = $app->directory . '/' . $app->manifest->entry;
    $resolved = realpath($path);
    if ($root === false || $resolved === false || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
      throw new \RuntimeException('Offline entry is outside the application directory.');
    }
    if (is_link($path) || !is_file($path) || filesize($path) > 4194304) {
      throw new \RuntimeException('Offline entry must be a regular HTML file smaller than 4 MiB.');
    }
    $html = file_get_contents($path);
    if ($html === false || preg_match('/<base\b/i', $html) === 1) {
      throw new \RuntimeException('Offline entry cannot be read or defines its own base URL.');
    }
    // Scope relative URLs to the app root even on deep-link navigations.
    $markup = '<base href="' . esc_attr($this->urls->getAppPath($app->id)) . '">' . "\n";
    if ($app->manifest->pwa['enabled']) {
      $markup .= HostBootstrap::buildPwaMarkup($app, $html, $this->urls->getAppPath($app->id));
    }
    if ($app->manifest->hostContract) {
      // Only a stable endpoint URL is embedded; all user-specific configuration stays network-only.
      $config = json_encode(['bootstrapVersion' => '0.1.0', 'deferredConfigUrl' => $this->urls->getAppPath($app->id) . self::HOST_CONFIG], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
      $adapter = (string)file_get_contents(KORNSW_SPAHOST_DIR . 'assets/js/app-host.js');
      $markup .= '<script>window.kornswSpaHostConfig=' . $config . ";\n" . $adapter . "</script>\n";
    }
    return HtmlInjector::injectIntoHead($html, $markup . $this->bootstrapMarkup($app));
  }

  private function bootstrap(): string {
    return (string)file_get_contents(KORNSW_SPAHOST_DIR . 'assets/js/offline-bootstrap.js');
  }

  private function configuration(HostedApp $app): array {
    $files = self::inventory($app->directory);
    $external = \KornSW\SpaHost\Apps\ResourcePackages::inventory($app);
    if ($external && $app->access === 'public') throw new \RuntimeException('Resource packages require protected access.');
    foreach ($external as $path => $hash) {
      if (isset($files[$path])) throw new \RuntimeException('Resource collision.');
      $files[$path] = $hash;
    }
    if (count($files) > self::MAX_FILES) throw new \RuntimeException('Offline resource inventory too large.');
    foreach (PwaIcons::extraIcons($app) as $icon) {
      $file = PwaIcons::bundledFile($app, $icon['src']);
      if ($file !== null && !isset($files[$icon['src']])) {
        $files[$icon['src']] = hash_file('sha256', $file);
      }
    }
    $files[self::SHELL] = hash('sha256', $this->shell($app));
    $files[self::BOOT] = hash('sha256', $this->bootstrap());
    // Generated manifest is deterministic per site language and path.
    if ($app->manifest->pwa['enabled'] && !isset($files[AppResponder::GENERATED_MANIFEST_NAME])) {
      $files[AppResponder::GENERATED_MANIFEST_NAME] = hash('sha256', $this->manifest($app));
    }
    ksort($files, SORT_STRING);
    $worker = (string)file_get_contents(KORNSW_SPAHOST_DIR . 'assets/js/offline-worker.js');
    return ['version' => hash('sha256', json_encode([$files, $app->manifest->entry, $app->manifest->spaFallback], JSON_THROW_ON_ERROR) . $worker),
      'files' => $files, 'spaFallback' => $app->manifest->spaFallback,
      'entry' => $app->manifest->entry, 'enabled' => true];
  }

  private function manifest(HostedApp $app): string {
    return (string)wp_json_encode(PwaManifestBuilder::buildForApp($app, $this->urls->getAppPath($app->id), str_replace('_', '-', get_bloginfo('language'))), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
  }

  public function serveWorker(?HostedApp $app, string $appId): void {
    // Only administrative removal retires the worker. A denied visitor must not receive the inventory.
    $config = ['enabled' => false];
    if ($app !== null && $app->offlineRequested && $app->enabled) {
      if (self::eligibility($app) !== null) {
        $this->send(503, 'text/javascript; charset=utf-8', '// Offline configuration temporarily unavailable.');
        return;
      }
      if ((new AccessGuard())->decide($app) !== AccessPolicy::ALLOW) {
        $this->send(403, 'text/plain; charset=utf-8', 'Offline access denied.');
        return;
      }
      try {
        $config = $this->configuration($app);
      } catch (\Throwable $e) {
        // Do not retire a working release on a transient build failure.
        $this->send(503, 'text/javascript; charset=utf-8', '// Offline package preparation failed.');
        return;
      }
    }
    $source = (string)file_get_contents(KORNSW_SPAHOST_DIR . 'assets/js/offline-worker.js');
    $this->send(200, 'text/javascript; charset=utf-8', 'const CONFIG = ' . json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) . ";\n" . $source);
  }

  /** Authoritative online probe. Never redirect to login or return identity/credentials.
   * Only this explicit protocol is interpreted by clients as an access decision.
   */
  public function serveAccess(?HostedApp $app): void {
    $state = self::accessState($app, static fn (HostedApp $candidate): bool =>
      (new AccessGuard())->decide($candidate) === AccessPolicy::ALLOW);
    $status = match ($state) { 'allowed' => 200, 'unknown' => 503, default => 403 };
    $this->send($status, 'application/json; charset=utf-8',
      json_encode(['protocol' => 'kornsw-offline-access/1', 'allowed' => $state === 'allowed', 'state' => $state], JSON_THROW_ON_ERROR));
  }

  /** Pure classification of admin removal vs ordinary user denial; testable without WordPress. */
  public static function accessState(?HostedApp $app, callable $isAllowed): string {
    if ($app === null || !$app->offlineRequested || !$app->enabled) {
      return 'retired';
    }
    if (self::eligibility($app) !== null) {
      return 'unknown';
    }
    return $isAllowed($app) ? 'allowed' : 'denied';
  }

  public function serveResource(HostedApp $app, string $path): void {
    if (!$app->offlineRequested || self::eligibility($app) !== null) {
      $this->send(404, 'text/plain', 'Offline delivery not enabled.');
      return;
    }
    try {
      if ($path === self::BOOT) {
        $this->send(200, 'text/javascript; charset=utf-8', $this->bootstrap());
      } elseif ($path === self::SHELL) {
        $this->send(200, 'text/html; charset=utf-8', $this->shell($app));
      } elseif ($path === self::INVENTORY) {
        $this->send(200, 'application/json', json_encode($this->configuration($app), JSON_THROW_ON_ERROR));
      } else {
        $this->send(404, 'text/plain', 'Unknown offline endpoint.');
      }
    } catch (\Throwable $e) {
      $this->send(503, 'text/plain', 'Offline package preparation failed.');
    }
  }

  private function send(int $status, string $type, string $body): void {
    if (!defined('DONOTCACHEPAGE')) {
      define('DONOTCACHEPAGE', true);
    }
    status_header($status);
    nocache_headers();
    header('Content-Type: ' . $type);
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
      echo $body;
    }
  }
}
