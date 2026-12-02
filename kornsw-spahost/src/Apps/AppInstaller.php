<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

use ZipArchive;

/**
 * Installs an application from an uploaded ZIP into the applications folder and removes applications.
 * The ZIP is extracted into a hidden temporary folder first and swapped in afterwards, so a broken upload never
 * replaces a working app and visitors never see a half-written folder.
 */
final class AppInstaller {

  public const MAX_UNCOMPRESSED_BYTES = 524288000;

  public function __construct(
    private readonly AppDirectory $directory
  ) {
  }

  /**
   * Installs the ZIP. Returns ['appId' => string|null, 'errors' => list<string>].
   *
   * @return array{appId: ?string, errors: list<string>}
   */
  public function installFromZip(string $zipFile, string $originalFileName, bool $overwrite, ?string $expectedId = null, ?string $expectedVersion = null, ?AppManifest $previous = null): array {
    if (!class_exists(ZipArchive::class)) {
      return self::failure('The PHP extension "zip" is not available on this server. Upload the app folder via FTP/SFTP instead (see Deployment tab).');
    }
    if (!$this->directory->ensureExists()) {
      return self::failure('The applications folder cannot be created: ' . $this->directory->getPath());
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
      return self::failure('The file is not a readable ZIP archive.');
    }
    try {
      return $this->install($zip, $originalFileName, $overwrite, $expectedId, $expectedVersion, $previous);
    } finally {
      $zip->close();
    }
  }

  /**
   * Deletes an installed application folder. Returns null on success, otherwise the reason.
   */
  public function delete(string $appId): ?string {
    if (preg_match(AppManifest::ID_PATTERN, $appId) !== 1) {
      return 'Invalid application id.';
    }
    $target = $this->directory->getPath() . '/' . $appId;
    if (!is_dir($target)) {
      return 'The application folder does not exist.';
    }
    $trash = $this->directory->getPath() . '/.trash-' . $appId . '-' . wp_generate_password(8, false, false);
    if (!rename($target, $trash)) {
      return 'The application folder cannot be removed (file permissions).';
    }
    self::deleteRecursively($trash);
    return null;
  }

  /**
   * @return array{appId: ?string, errors: list<string>}
   */
  private function install(ZipArchive $zip, string $originalFileName, bool $overwrite): array {
    $entryNames = [];
    $totalBytes = 0;
    for ($index = 0; $index < $zip->numFiles; $index++) {
      $stat = $zip->statIndex($index);
      if ($stat === false) {
        return self::failure('The ZIP archive is damaged.');
      }
      $entryNames[] = (string)$stat['name'];
      $totalBytes += (int)$stat['size'];
    }
    if ($totalBytes > self::MAX_UNCOMPRESSED_BYTES) {
      return self::failure('The ZIP content exceeds ' . (int)(self::MAX_UNCOMPRESSED_BYTES / 1048576) . ' MB.');
    }

    $layoutErrors = [];
    $layout = PackageLayout::analyze($entryNames, $layoutErrors);
    if ($layout === null) {
      return ['appId' => null, 'errors' => $layoutErrors];
    }

    $manifestName = $this->findEntryName($entryNames, $layout['root'] . 'app.json');
    $manifestJson = $zip->getFromName((string)$manifestName);
    if (!is_string($manifestJson)) {
      return self::failure('app.json cannot be read from the ZIP.');
    }
    if (str_starts_with($manifestJson, "\xEF\xBB\xBF")) {
      $manifestJson = substr($manifestJson, 3);
    }
    $manifestData = json_decode($manifestJson, true);
    $appId = $this->determineAppId($manifestData, $layout['root'], $originalFileName);
    if ($appId === null) {
      return self::failure('No valid application id: set "id" in app.json (a-z, 0-9, "-").');
    }
    if ($expectedId !== null && ($appId !== $expectedId || ($manifestData['id'] ?? null) !== $expectedId || ($manifestData['version'] ?? null) !== $expectedVersion)) return self::failure('AU_ID_VERSION: Update package identity/version mismatch.');
    $manifestErrors = [];
    $manifest = AppManifest::parse($manifestData, $appId, $manifestErrors);
    if ($manifest === null) {
      return ['appId' => $appId, 'errors' => $manifestErrors];
    }
    if ($previous !== null && ($manifest->access !== $previous->access || $manifest->roles !== $previous->roles || $manifest->capability !== $previous->capability || $manifest->catalog !== $previous->catalog)) {
      return self::failure('AU_POLICY_CHANGE: Update changes manifest access or catalog defaults; review via manual installation.', $appId);
    }
    if (!in_array($manifest->entry, $layout['files'], true)) {
      return self::failure('The entry file "' . $manifest->entry . '" is missing in the ZIP.', $appId);
    }

    $appsPath = $this->directory->getPath();
    $target = $appsPath . '/' . $appId;
    if (is_dir($target) && !$overwrite) {
      return self::failure('The application "' . $appId . '" already exists. Tick "Replace existing application" to update it.', $appId);
    }

    $staging = $appsPath . '/.upload-' . $appId . '-' . wp_generate_password(8, false, false);
    if (!wp_mkdir_p($staging)) {
      return self::failure('The temporary folder cannot be created (file permissions).', $appId);
    }
    foreach ($layout['files'] as $entryName => $relativePath) {
      $error = $this->extractEntry($zip, $entryName, $staging . '/' . $relativePath);
      if ($error !== null) {
        self::deleteRecursively($staging);
        return self::failure($error, $appId);
      }
    }

    $trash = null;
    if (is_dir($target)) {
      $trash = $appsPath . '/.trash-' . $appId . '-' . wp_generate_password(8, false, false);
      if (!rename($target, $trash)) {
        self::deleteRecursively($staging);
        return self::failure('The existing application cannot be replaced (file permissions).', $appId);
      }
    }
    if (!rename($staging, $target)) {
      if ($trash !== null) {
        rename($trash, $target);
      }
      self::deleteRecursively($staging);
      return self::failure('The application folder cannot be created (file permissions).', $appId);
    }
    if ($trash !== null) {
      self::deleteRecursively($trash);
    }
    return ['appId' => $appId, 'errors' => []];
  }

  private function extractEntry(ZipArchive $zip, string $entryName, string $targetFile): ?string {
    $targetFolder = dirname($targetFile);
    if (!is_dir($targetFolder) && !wp_mkdir_p($targetFolder)) {
      return 'Folder for "' . $entryName . '" cannot be created.';
    }
    $source = $zip->getStream($entryName);
    if ($source === false) {
      return 'Entry "' . $entryName . '" cannot be read from the ZIP.';
    }
    $destination = fopen($targetFile, 'wb');
    if ($destination === false) {
      fclose($source);
      return 'File "' . $entryName . '" cannot be written.';
    }
    $copied = stream_copy_to_stream($source, $destination);
    fclose($source);
    fclose($destination);
    if ($copied === false) {
      return 'File "' . $entryName . '" cannot be extracted.';
    }
    return null;
  }

  /**
   * Application id: "id" of app.json, otherwise the ZIP's top-level folder, otherwise the ZIP file name.
   */
  private function determineAppId(mixed $manifestData, string $root, string $originalFileName): ?string {
    $candidates = [];
    if (is_array($manifestData) && is_string($manifestData['id'] ?? null)) {
      $candidates[] = $manifestData['id'];
    } else {
      if ($root !== '') {
        $candidates[] = strtolower(rtrim($root, '/'));
      }
      $baseName = strtolower(pathinfo($originalFileName, PATHINFO_FILENAME));
      $candidates[] = trim((string)preg_replace('/[^a-z0-9-]+/', '-', $baseName), '-');
    }
    foreach ($candidates as $candidate) {
      if (preg_match(AppManifest::ID_PATTERN, $candidate) === 1) {
        return $candidate;
      }
    }
    return null;
  }

  /**
   * Original entry name for a normalized name (ZIPs created on Windows may use backslashes).
   *
   * @param list<string> $entryNames
   */
  private function findEntryName(array $entryNames, string $normalizedName): ?string {
    foreach ($entryNames as $entryName) {
      if (str_replace('\\', '/', $entryName) === $normalizedName) {
        return $entryName;
      }
    }
    return null;
  }

  /**
   * Deletes a folder below the applications folder including its content; symbolic links are removed, not followed.
   */
  private static function deleteRecursively(string $path): void {
    if (is_link($path) || is_file($path)) {
      unlink($path);
      return;
    }
    if (!is_dir($path)) {
      return;
    }
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
      $itemPath = $item->getPathname();
      if ($item->isDir() && !$item->isLink()) {
        rmdir($itemPath);
      } else {
        unlink($itemPath);
      }
    }
    rmdir($path);
  }

  /**
   * @return array{appId: ?string, errors: list<string>}
   */
  private static function failure(string $message, ?string $appId = null): array {
    return ['appId' => $appId, 'errors' => [$message]];
  }

}
