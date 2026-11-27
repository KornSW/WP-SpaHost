<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

use KornSW\SpaHost\Http\RequestPath;

/**
 * Analyzes the entry names of an uploaded application ZIP: finds the folder that holds app.json (the ZIP root or
 * exactly one top-level folder) and validates every entry against the path rules of RequestPath.
 * WordPress-free, so it can be tested standalone.
 */
final class PackageLayout {

  public const MAX_ENTRIES = 20000;

  /**
   * @param list<string> $entryNames Names as stored in the ZIP (folders end with '/').
   * @param list<string> $errors Receives the validation errors.
   * @return array{root: string, files: array<string, string>}|null 'root' = prefix inside the ZIP ('' or 'folder/'),
   *         'files' = ZIP entry name => normalized target path. Null if the package is not acceptable.
   */
  public static function analyze(array $entryNames, array &$errors): ?array {
    $errors = [];
    if (count($entryNames) > self::MAX_ENTRIES) {
      $errors[] = 'The ZIP contains more than ' . self::MAX_ENTRIES . ' entries.';
      return null;
    }

    $root = self::findRoot($entryNames);
    if ($root === null) {
      $errors[] = 'No app.json found: it must be in the ZIP root or in exactly one top-level folder.';
      return null;
    }

    $files = [];
    foreach ($entryNames as $entryName) {
      $name = str_replace('\\', '/', $entryName);
      if (str_ends_with($name, '/')) {
        continue;
      }
      if (self::isIgnoredMetadata($name)) {
        continue;
      }
      if ($root !== '' && !str_starts_with($name, $root)) {
        $errors[] = 'Entry "' . $entryName . '" lies outside the application folder "' . rtrim($root, '/') . '".';
        continue;
      }
      $relativeName = substr($name, strlen($root));
      $normalized = RequestPath::normalize($relativeName);
      if ($normalized === null || $normalized === '') {
        $errors[] = 'Entry "' . $entryName . '" is not allowed (hidden file, parent path, server-side code or server configuration).';
        continue;
      }
      $files[$entryName] = $normalized;
    }
    if (count($errors) > 0) {
      return null;
    }
    return ['root' => $root, 'files' => $files];
  }

  /**
   * Returns '' if app.json is in the ZIP root, 'folder/' if it is in the only top-level folder, otherwise null.
   *
   * @param list<string> $entryNames
   */
  private static function findRoot(array $entryNames): ?string {
    $topLevelFolders = [];
    $manifestFolders = [];
    foreach ($entryNames as $entryName) {
      $name = str_replace('\\', '/', $entryName);
      if (self::isIgnoredMetadata($name)) {
        continue;
      }
      if ($name === 'app.json') {
        return '';
      }
      $slashPosition = strpos($name, '/');
      if ($slashPosition !== false) {
        $topLevelFolders[substr($name, 0, $slashPosition + 1)] = true;
      }
      if (preg_match('#^([^/]+/)app\.json$#', $name, $match) === 1) {
        $manifestFolders[] = $match[1];
      }
    }
    if (count($manifestFolders) === 1 && count($topLevelFolders) === 1) {
      return $manifestFolders[0];
    }
    return null;
  }

  /**
   * Metadata some ZIP tools add (macOS resource forks, Windows thumbnails) - skipped silently.
   */
  private static function isIgnoredMetadata(string $name): bool {
    if (str_starts_with($name, '__MACOSX/') || str_contains($name, '/__MACOSX/')) {
      return true;
    }
    $baseName = strtolower(basename($name));
    return $baseName === '.ds_store' || $baseName === 'thumbs.db' || $baseName === 'desktop.ini';
  }

}
