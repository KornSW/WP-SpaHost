<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

/**
 * Bundled (out-of-the-box) demo games shipped in assets/demos/<id>/ and their state compared to an installed copy.
 * WordPress-free so it can be unit-tested standalone.
 */
final class BundledDemos {

  /** Allowlisted demo ids and display names. */
  public const DEMOS = [
    'kornsw-pocket-blocks' => 'Pocket Blocks',
    'kornsw-code-breaker' => 'Code Breaker',
    'kornsw-jule' => 'Jule',
  ];

  public const STATUS_NOT_INSTALLED = 'not-installed';
  public const STATUS_UPDATE = 'update';      // bundled version is newer
  public const STATUS_REPAIR = 'repair';      // same version, but bundled files are missing or different
  public const STATUS_CURRENT = 'current';
  public const STATUS_NEWER = 'newer';        // installed copy is newer than the bundled one – never downgrade

  public static function isDemo(string $id): bool {
    return array_key_exists($id, self::DEMOS);
  }

  public static function sourceDirectory(string $id): string {
    return KORNSW_SPAHOST_DIR . 'assets/demos/' . $id;
  }

  /**
   * Relative paths (forward slashes) of all regular files of a folder; hidden entries and links are skipped.
   *
   * @return string[]
   */
  public static function files(string $directory): array {
    $files = [];
    if (!is_dir($directory)) {
      return $files;
    }
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
      $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
      if ($file->isFile() && !$file->isLink() && !preg_match('#(^|/)\.#', $relative)) {
        $files[] = $relative;
      }
    }
    sort($files);
    return $files;
  }

  /** Version from a folder's app.json, or null. */
  public static function version(string $directory): ?string {
    $file = $directory . '/app.json';
    if (!is_file($file)) {
      return null;
    }
    $json = (string)file_get_contents($file);
    if (str_starts_with($json, "\xEF\xBB\xBF")) {
      $json = substr($json, 3);
    }
    $data = json_decode($json, true);
    return is_array($data) && isset($data['version']) && is_string($data['version']) ? $data['version'] : null;
  }

  /**
   * Compares the bundled package with an installed copy.
   *
   * @return array{status: string, bundledVersion: ?string, installedVersion: ?string, changedFiles: list<string>}
   */
  public static function compare(string $bundledDirectory, string $installedDirectory): array {
    $bundledVersion = self::version($bundledDirectory);
    if (!is_dir($installedDirectory)) {
      return ['status' => self::STATUS_NOT_INSTALLED, 'bundledVersion' => $bundledVersion, 'installedVersion' => null, 'changedFiles' => []];
    }
    $installedVersion = self::version($installedDirectory);
    $changed = [];
    foreach (self::files($bundledDirectory) as $relative) {
      $installedFile = $installedDirectory . '/' . $relative;
      if (!is_file($installedFile) || hash_file('sha256', $installedFile) !== hash_file('sha256', $bundledDirectory . '/' . $relative)) {
        $changed[] = $relative;
      }
    }
    if ($installedVersion !== null && $bundledVersion !== null && version_compare($installedVersion, $bundledVersion, '>')) {
      $status = self::STATUS_NEWER;
    } elseif ($installedVersion === null || ($bundledVersion !== null && version_compare($bundledVersion, $installedVersion, '>'))) {
      $status = self::STATUS_UPDATE;
    } elseif (count($changed) > 0) {
      $status = self::STATUS_REPAIR;
    } else {
      $status = self::STATUS_CURRENT;
    }
    return ['status' => $status, 'bundledVersion' => $bundledVersion, 'installedVersion' => $installedVersion, 'changedFiles' => $changed];
  }

  /** Whether installing over an existing copy is allowed for this status. */
  public static function canReplace(string $status): bool {
    return $status === self::STATUS_UPDATE || $status === self::STATUS_REPAIR;
  }
}
