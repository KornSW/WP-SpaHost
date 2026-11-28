<?php

declare(strict_types=1);

namespace KornSW\SpaHost;

use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\HostContract\EndpointMappings;

/**
 * Plugin settings, stored in one array option (not autoloaded on every request beyond what WordPress caches).
 * Per-app overrides (set in the admin) take precedence over the app's own app.json.
 */
final class Settings {

  public const OPTION_NAME = 'kornsw_spahost_settings';

  public const DEFAULT_ROUTE_BASE = 'apps';

  private const ROUTE_BASE_PATTERN = '#^[a-z0-9][a-z0-9-]{0,31}(/[a-z0-9][a-z0-9-]{0,31}){0,2}$#';

  /** @var array<string, mixed>|null */
  private ?array $values = null;

  /**
   * Default values of all settings.
   *
   * @return array<string, mixed>
   */
  public static function getDefaults(): array {
    return [
      'routeBase' => self::DEFAULT_ROUTE_BASE,
      'unresolvedEndpointStatus' => EndpointMappings::STATUS_DELEGATE,
      'endpointMappings' => [],
      'appOverrides' => [],
    ];
  }

  /**
   * True if the route base is acceptable ('apps', 'spa/apps', lower case, no leading or trailing slash).
   */
  public static function isValidRouteBase(string $routeBase): bool {
    return preg_match(self::ROUTE_BASE_PATTERN, $routeBase) === 1;
  }

  /**
   * URL path segment(s) below the site's home URL under which the apps are served.
   */
  public function getRouteBase(): string {
    $routeBase = $this->read()['routeBase'];
    if (!is_string($routeBase) || !self::isValidRouteBase($routeBase)) {
      return self::DEFAULT_ROUTE_BASE;
    }
    return $routeBase;
  }

  /**
   * Status returned by ResolveEndpoint when no mapping matches ('delegate' or 'notFound').
   */
  public function getUnresolvedEndpointStatus(): string {
    if ($this->read()['unresolvedEndpointStatus'] === EndpointMappings::STATUS_NOT_FOUND) {
      return EndpointMappings::STATUS_NOT_FOUND;
    }
    return EndpointMappings::STATUS_DELEGATE;
  }

  /**
   * @return list<array<string, mixed>>
   */
  public function getEndpointMappings(): array {
    $mappings = $this->read()['endpointMappings'];
    if (!is_array($mappings)) {
      return [];
    }
    return array_values($mappings);
  }

  /**
   * Admin override of one app: keys 'enabled' (bool), 'access', 'roles', 'capability', 'catalog' (null = from app.json).
   *
   * @return array<string, mixed>
   */
  public function getAppOverride(string $appId): array {
    $overrides = $this->read()['appOverrides'];
    $override = [];
    if (is_array($overrides) && isset($overrides[$appId]) && is_array($overrides[$appId])) {
      $override = $overrides[$appId];
    }
    return array_merge(['enabled' => true, 'access' => null, 'roles' => null, 'capability' => null, 'catalog' => null, 'offline' => false], $override);
  }

  /**
   * Saves the general settings (already validated by the caller).
   *
   * @param list<array<string, mixed>> $endpointMappings
   */
  public function saveGeneral(string $routeBase, string $unresolvedEndpointStatus, array $endpointMappings): void {
    $values = $this->read();
    $values['routeBase'] = $routeBase;
    $values['unresolvedEndpointStatus'] = $unresolvedEndpointStatus;
    $values['endpointMappings'] = $endpointMappings;
    $this->write($values);
  }

  /**
   * Saves the admin override of one app. Invalid access levels or catalog modes are stored as null (= app.json).
   *
   * @param list<string>|null $roles
   */
  public function saveAppOverride(string $appId, bool $enabled, ?string $access, ?array $roles, ?string $capability, ?string $catalog, bool $offline = false): void {
    if ($access !== null && !in_array($access, AppManifest::ACCESS_LEVELS, true)) {
      $access = null;
    }
    if ($catalog !== null && !in_array($catalog, AppManifest::CATALOG_MODES, true)) {
      $catalog = null;
    }
    $values = $this->read();
    if (!is_array($values['appOverrides'])) {
      $values['appOverrides'] = [];
    }
    $values['appOverrides'][$appId] = [
      'enabled' => $enabled,
      'access' => $access,
      'roles' => $roles,
      'capability' => $capability,
      'catalog' => $catalog,
      'offline' => $offline,
    ];
    $this->write($values);
  }

  /**
   * @return array<string, mixed>
   */
  private function read(): array {
    if ($this->values === null) {
      $stored = get_option(self::OPTION_NAME, []);
      if (!is_array($stored)) {
        $stored = [];
      }
      $this->values = array_merge(self::getDefaults(), $stored);
    }
    return $this->values;
  }

  /**
   * @param array<string, mixed> $values
   */
  private function write(array $values): void {
    update_option(self::OPTION_NAME, $values, false);
    $this->values = $values;
  }

}
