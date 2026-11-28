<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

/**
 * One discovered application: its folder, the parsed app.json (null if invalid) and the effective configuration
 * after applying the admin override.
 */
final class HostedApp {

  /**
   * @param list<string> $errors Validation errors (app.json, entry file); an app with errors is not served.
   * @param list<string> $roles Effective roles for 'restricted'.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $directory,
    public readonly ?AppManifest $manifest,
    public readonly array $errors,
    public readonly bool $enabled,
    public readonly string $access,
    public readonly array $roles,
    public readonly ?string $capability,
    public readonly string $catalog,
    public readonly bool $offlineRequested = false
  ) {
  }

  /**
   * True if the app can be served (valid and enabled).
   */
  public function isServable(): bool {
    return $this->manifest !== null && count($this->errors) === 0 && $this->enabled;
  }

  /**
   * Display name (from app.json, the folder name for invalid apps).
   */
  public function getName(): string {
    if ($this->manifest !== null) {
      return $this->manifest->name;
    }
    return $this->id;
  }

}
