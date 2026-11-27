<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

/**
 * Normalizes and validates paths inside an application folder (URL paths and paths from manifests or ZIP files).
 * WordPress-free, so it can be tested standalone.
 */
final class RequestPath {

  /**
   * File extensions that are never served or accepted in uploads (server-side code and server configuration).
   */
  private const FORBIDDEN_EXTENSION_PATTERN = '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|asp|aspx|jsp|sh)$/i';

  /**
   * File names that are never served or accepted in uploads.
   */
  private const FORBIDDEN_FILE_NAMES = ['web.config', '.htaccess', '.htpasswd', '.user.ini', 'php.ini'];

  /**
   * Returns the normalized relative path ('a/b.js', '' for the root) or null if the path is not acceptable:
   * parent segments, absolute paths, drive letters, control characters, hidden segments (starting with '.'),
   * server-side code and server configuration files.
   */
  public static function normalize(string $path): ?string {
    if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
      return null;
    }
    $path = str_replace('\\', '/', $path);
    if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
      return null;
    }
    $segments = [];
    foreach (explode('/', $path) as $segment) {
      if ($segment === '' || $segment === '.') {
        continue;
      }
      if ($segment === '..' || str_starts_with($segment, '.')) {
        return null;
      }
      $segments[] = $segment;
    }
    $normalized = implode('/', $segments);
    if ($normalized === '') {
      return '';
    }
    $fileName = strtolower($segments[count($segments) - 1]);
    if (in_array($fileName, self::FORBIDDEN_FILE_NAMES, true) || preg_match(self::FORBIDDEN_EXTENSION_PATTERN, $fileName) === 1) {
      return null;
    }
    return $normalized;
  }

  /**
   * Decodes the path part of a request URL below the application base ('assets/app%20x.js' -> 'assets/app x.js')
   * and normalizes it. Returns null for unacceptable paths.
   */
  public static function fromUrlPath(string $urlPath): ?string {
    $decoded = rawurldecode($urlPath);
    return self::normalize($decoded);
  }

  /**
   * True if the last segment of the path has a file extension ('assets/app.js'); SPA deep links usually have none.
   */
  public static function hasFileExtension(string $normalizedPath): bool {
    $lastSlash = strrpos($normalizedPath, '/');
    $fileName = $normalizedPath;
    if ($lastSlash !== false) {
      $fileName = substr($normalizedPath, $lastSlash + 1);
    }
    return str_contains($fileName, '.');
  }

}
