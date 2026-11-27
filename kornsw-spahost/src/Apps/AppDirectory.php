<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

/**
 * The update-independent folder that holds the applications (one sub-folder per app id).
 * Default: wp-content/applications. Can be moved outside the web root with the constant KORNSW_SPAHOST_APPS_DIR
 * in wp-config.php. The folder is protected against direct access, because every file must pass the host's
 * access control (see doc/deployment.md).
 */
final class AppDirectory {

  /**
   * Name of the probe file used by the protection self-test (ProtectionCheck).
   */
  public const PROBE_FILE_NAME = 'spahost-protection-probe.txt';

  /**
   * Absolute path of the applications folder without trailing slash.
   */
  public function getPath(): string {
    if (defined('KORNSW_SPAHOST_APPS_DIR') && is_string(KORNSW_SPAHOST_APPS_DIR) && KORNSW_SPAHOST_APPS_DIR !== '') {
      return rtrim(str_replace('\\', '/', KORNSW_SPAHOST_APPS_DIR), '/');
    }
    return rtrim(str_replace('\\', '/', WP_CONTENT_DIR), '/') . '/applications';
  }

  /**
   * Public URL of a file inside the applications folder if the folder lies below wp-content or the WordPress root,
   * otherwise null (folder outside the web root = protected by construction).
   */
  public function getDirectUrl(string $fileName): ?string {
    $path = $this->getPath();
    $contentDir = rtrim(str_replace('\\', '/', WP_CONTENT_DIR), '/');
    $rootDir = rtrim(str_replace('\\', '/', ABSPATH), '/');
    if (str_starts_with($path . '/', $contentDir . '/')) {
      return content_url(ltrim(substr($path, strlen($contentDir)) . '/' . $fileName, '/'));
    }
    if (str_starts_with($path . '/', $rootDir . '/')) {
      return site_url(ltrim(substr($path, strlen($rootDir)) . '/' . $fileName, '/'));
    }
    return null;
  }

  /**
   * Creates the folder and its protection files if missing. Existing files are never overwritten.
   * Returns false if the folder cannot be created.
   */
  public function ensureExists(): bool {
    $path = $this->getPath();
    if (!is_dir($path) && !wp_mkdir_p($path)) {
      return false;
    }
    $this->writeIfMissing($path . '/.htaccess', implode("\n", [
      '# KornSW SpaHost: applications are served only through WordPress (access control).',
      '<IfModule mod_authz_core.c>',
      '  Require all denied',
      '</IfModule>',
      '<IfModule !mod_authz_core.c>',
      '  Order deny,allow',
      '  Deny from all',
      '</IfModule>',
      '',
    ]));
    $this->writeIfMissing($path . '/web.config', implode("\n", [
      '<?xml version="1.0" encoding="UTF-8"?>',
      '<!-- KornSW SpaHost: applications are served only through WordPress (access control). -->',
      '<configuration>',
      '  <system.webServer>',
      '    <authorization>',
      '      <deny users="*" />',
      '    </authorization>',
      '  </system.webServer>',
      '</configuration>',
      '',
    ]));
    $this->writeIfMissing($path . '/index.php', "<?php\n// Silence is golden.\n");
    return true;
  }

  /**
   * Writes the probe file of the protection self-test and returns its content token.
   */
  public function writeProbe(): ?string {
    $token = wp_generate_password(24, false, false);
    $written = file_put_contents($this->getPath() . '/' . self::PROBE_FILE_NAME, $token);
    if ($written === false) {
      return null;
    }
    return $token;
  }

  /**
   * Names of all sub-folders that may be applications (hidden folders and temporary upload folders excluded).
   *
   * @return list<string>
   */
  public function listAppFolders(): array {
    $path = $this->getPath();
    if (!is_dir($path)) {
      return [];
    }
    $names = [];
    $items = scandir($path);
    if ($items === false) {
      return [];
    }
    foreach ($items as $item) {
      if ($item === '' || str_starts_with($item, '.')) {
        continue;
      }
      if (is_dir($path . '/' . $item)) {
        $names[] = $item;
      }
    }
    sort($names, SORT_STRING);
    return $names;
  }

  private function writeIfMissing(string $fileName, string $content): void {
    if (!file_exists($fileName)) {
      file_put_contents($fileName, $content);
    }
  }

}
