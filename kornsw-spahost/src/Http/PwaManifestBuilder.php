<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\AppManifest;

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
  public static function build(AppManifest $manifest, string $appBaseUrl, ?string $language): array {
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
    foreach ($pwa['icons'] ?? [] as $icon) {
      $icon['src'] = $appBaseUrl . (RequestPath::normalize($icon['src']) ?? '');
      $icons[] = $icon;
    }
    if (count($icons) === 0 && $manifest->icon !== null) {
      $icons[] = ['src' => $appBaseUrl . (RequestPath::normalize($manifest->icon) ?? '')];
    }
    if (count($icons) > 0) {
      $result['icons'] = $icons;
    }
    return $result;
  }

}
