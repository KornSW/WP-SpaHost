<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

use KornSW\SpaHost\Settings;

/**
 * Discovers the applications in the applications folder and merges app.json with the admin overrides.
 * Discovery runs at most once per request.
 */
final class AppRepository {

  private const MAX_MANIFEST_BYTES = 262144;

  /** @var array<string, HostedApp>|null */
  private ?array $apps = null;

  public function __construct(
    private readonly AppDirectory $directory,
    private readonly Settings $settings
  ) {
  }

  /**
   * All discovered applications (valid and invalid), sorted by id.
   *
   * @return array<string, HostedApp>
   */
  public function all(): array {
    if ($this->apps === null) {
      $this->apps = [];
      foreach ($this->directory->listAppFolders() as $folderName) {
        $this->apps[$folderName] = $this->load($folderName);
      }
    }
    return $this->apps;
  }

  /**
   * The application with the given id or null. Only ids of existing folders are accepted, so the id can
   * safely be taken from a URL.
   */
  public function find(string $appId): ?HostedApp {
    if (preg_match(AppManifest::ID_PATTERN, $appId) !== 1) {
      return null;
    }
    $apps = $this->all();
    if (isset($apps[$appId])) {
      return $apps[$appId];
    }
    return null;
  }

  /**
   * Forgets the discovery result (after an upload or a settings change within the same request).
   */
  public function reset(): void {
    $this->apps = null;
  }

  private function load(string $folderName): HostedApp {
    $appDirectory = $this->directory->getPath() . '/' . $folderName;
    $errors = [];
    $manifest = null;
    $manifestFile = $appDirectory . '/app.json';
    if (!is_file($manifestFile)) {
      $errors[] = 'app.json is missing.';
    } elseif (filesize($manifestFile) > self::MAX_MANIFEST_BYTES) {
      $errors[] = 'app.json is larger than ' . self::MAX_MANIFEST_BYTES . ' bytes.';
    } else {
      $json = (string)file_get_contents($manifestFile);
      // Tolerate a UTF-8 BOM (some editors on Windows write one).
      if (str_starts_with($json, "\xEF\xBB\xBF")) {
        $json = substr($json, 3);
      }
      $data = json_decode($json, true);
      if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
        $errors[] = 'app.json is not valid JSON: ' . json_last_error_msg() . '.';
      } else {
        $manifestErrors = [];
        $manifest = AppManifest::parse($data, $folderName, $manifestErrors);
        $errors = array_merge($errors, $manifestErrors);
      }
    }
    if ($manifest !== null && !is_file($appDirectory . '/' . $manifest->entry)) {
      $errors[] = 'Entry file "' . $manifest->entry . '" is missing.';
    }

    $override = $this->settings->getAppOverride($folderName);
    $access = AppManifest::ACCESS_ADMIN;
    $roles = [];
    $capability = null;
    $catalog = AppManifest::CATALOG_HIDDEN;
    if ($manifest !== null) {
      $access = $manifest->access;
      $roles = $manifest->roles;
      $capability = $manifest->capability;
      $catalog = $manifest->catalog;
    }
    if (is_string($override['access'])) {
      $access = $override['access'];
    }
    if (is_array($override['roles'])) {
      $roles = array_values(array_filter($override['roles'], 'is_string'));
    }
    if (is_string($override['capability'])) {
      $capability = $override['capability'];
      if ($capability === '') {
        $capability = null;
      }
    }
    if (is_string($override['catalog'])) {
      $catalog = $override['catalog'];
    }
    return new HostedApp($folderName, $appDirectory, $manifest, $errors, (bool)$override['enabled'], $access, $roles, $capability, $catalog, ($override['offline'] ?? false) === true);
  }

}
