<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

/**
 * Content types of the files a SPA usually consists of. WordPress' own list misses several of them
 * (webmanifest, mjs, wasm, map, woff2 on older installations).
 */
final class MimeTypes {

  private const TYPES = [
    'html' => 'text/html; charset=utf-8',
    'htm' => 'text/html; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8',
    'mjs' => 'text/javascript; charset=utf-8',
    'css' => 'text/css; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'map' => 'application/json; charset=utf-8',
    'webmanifest' => 'application/manifest+json; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8',
    'md' => 'text/markdown; charset=utf-8',
    'csv' => 'text/csv; charset=utf-8',
    'xml' => 'application/xml; charset=utf-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'ico' => 'image/x-icon',
    'bmp' => 'image/bmp',
    'woff' => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf' => 'font/ttf',
    'otf' => 'font/otf',
    'eot' => 'application/vnd.ms-fontobject',
    'wasm' => 'application/wasm',
    'mp3' => 'audio/mpeg',
    'ogg' => 'audio/ogg',
    'wav' => 'audio/wav',
    'mp4' => 'video/mp4',
    'webm' => 'video/webm',
    'pdf' => 'application/pdf',
    'zip' => 'application/zip',
  ];

  /**
   * Returns the content type for a file name; unknown extensions are sent as binary download type.
   */
  public static function forFileName(string $fileName): string {
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if (isset(self::TYPES[$extension])) {
      return self::TYPES[$extension];
    }
    return 'application/octet-stream';
  }

  /**
   * True for HTML documents (they get the host bootstrap and are never cached).
   */
  public static function isHtml(string $fileName): bool {
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    return $extension === 'html' || $extension === 'htm';
  }

}
