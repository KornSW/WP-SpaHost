<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Apps\HostedApp;

/** App-scoped icon resolution, including compatible raster icons for previously installed bundled demos. */
final class PwaIcons {
  private const DEMOS = ['kornsw-pocket-blocks', 'kornsw-code-breaker', 'kornsw-jule'];
  private const SIZES = [180, 192, 512];

  /** Only supply bundled raster assets for an unchanged bundled SVG, never for unrelated/custom apps. */
  public static function bundledFile(HostedApp $app, string $path): ?string {
    if (!in_array($app->id, self::DEMOS, true) || $app->manifest?->icon !== 'icon.svg'
      || !in_array($path, array_map(static fn(int $size): string => "icon-$size.png", self::SIZES), true)) {
      return null;
    }
    $source = KORNSW_SPAHOST_DIR . 'assets/demos/' . $app->id . '/';
    $local = $app->directory . '/icon.svg';
    if (!is_file($local) || !is_file($source . 'icon.svg') || !is_file($source . $path)) {
      return null;
    }
    $localHash = hash_file('sha256', $local);
    if ($localHash === false || $localHash !== hash_file('sha256', $source . 'icon.svg')) {
      return null;
    }
    // Do not claim a size for an independently supplied file of the same name.
    if (file_exists($app->directory . '/' . $path) && hash_file('sha256', $app->directory . '/' . $path) !== hash_file('sha256', $source . $path)) {
      return null;
    }
    return $source . $path;
  }

  public static function extraIcons(HostedApp $app): array {
    $extra = [];
    $declared = array_column($app->manifest?->pwa['icons'] ?? [], 'src');
    foreach (self::SIZES as $size) {
      $path = "icon-$size.png";
      if (!in_array($path, $declared, true) && self::bundledFile($app, $path) !== null) {
        $extra[] = ['src' => $path, 'sizes' => "$size" . 'x' . "$size", 'type' => 'image/png', 'purpose' => 'any'];
      }
    }
    return $extra;
  }

  public static function appleTouchIcon(HostedApp $app): ?string {
    $manifest = $app->manifest;
    if ($manifest === null) {
      return null;
    }
    $explicit = $manifest->pwa['appleTouchIcon'] ?? null;
    if ($explicit !== null) {
      return $explicit;
    }
    $png = [];
    foreach (array_merge($manifest->pwa['icons'] ?? [], self::extraIcons($app)) as $icon) {
      if (strtolower(pathinfo($icon['src'], PATHINFO_EXTENSION)) !== 'png') {
        continue;
      }
      $size = preg_match('/(?:^|\s)(\d+)x\1(?:\s|$)/', $icon['sizes'] ?? '', $match) ? (int)$match[1] : 0;
      $png[] = ['src' => $icon['src'], 'score' => $size === 180 ? 0 : ($size >= 180 ? $size - 179 : 1000 + abs(180 - $size))];
    }
    usort($png, static fn(array $a, array $b): int => $a['score'] <=> $b['score']);
    return $png[0]['src'] ?? $manifest->icon;
  }

  /** URL encode each path segment, preserving application scope and site subdirectory. */
  public static function pathUrl(string $base, string $path): string {
    return $base . implode('/', array_map('rawurlencode', explode('/', RequestPath::normalize($path) ?? '')));
  }
}
