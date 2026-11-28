<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\HostedApp;

/**
 * Builds the Web App Manifest of an application from the "pwa" block of its app.json. Each app gets its own
 * identity: id, start_url and scope are the app's stable base URL, so several apps of one site can be
 * installed side by side. WordPress-free, so it can be tested standalone.
 */
final class PwaManifestBuilder {

  /**
   * @param string $appBaseUrl Absolute path of the app with trailing slash, e.g. '/apps/bg-boerse/'.
   * @return array<string, mixed>
   */
  public static function buildForApp(HostedApp $app, string $appBaseUrl, ?string $language): array {
    return self::build($app->manifest, $appBaseUrl, $language, PwaIcons::extraIcons($app));
  }

  public static function build(AppManifest $manifest, string $appBaseUrl, ?string $language, array $extraIcons = []): array {
    $pwa = $manifest->pwa;
    $result = [
      'id' => $appBaseUrl,
      'name' => $pwa['name'] ?? $manifest->name,
      'short_name' => $pwa['shortName'] ?? $manifest->name,
      'start_url' => $appBaseUrl,
      'scope' => $appBaseUrl,
      'display' => $pwa['display'] ?? 'standalone',
    ];
    if ($manifest->description !== '') {
      $result['description'] = $manifest->description;
    }
    if ($language !== null && $language !== '') {
      $result['lang'] = $language;
    }
    if (($pwa['orientation'] ?? null) !== null) {
      $result['orientation'] = $pwa['orientation'];
    }
    if (($pwa['themeColor'] ?? null) !== null) {
      $result['theme_color'] = $pwa['themeColor'];
    }
    if (($pwa['backgroundColor'] ?? null) !== null) {
      $result['background_color'] = $pwa['backgroundColor'];
    }
    $icons = [];
    foreach (array_merge($pwa['icons'] ?? [], $extraIcons) as $icon) {
      $icon['src'] = PwaIcons::pathUrl($appBaseUrl, $icon['src']);
      $icons[] = $icon;
    }
    if (count($icons) === 0 && $manifest->icon !== null) {
      $icons[] = ['src' => PwaIcons::pathUrl($appBaseUrl, $manifest->icon)];
    }
    if (count($icons) > 0) {
      $result['icons'] = $icons;
    }
    return $result;
  }

}
