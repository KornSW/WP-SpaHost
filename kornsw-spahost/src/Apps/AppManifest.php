<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Apps;

use KornSW\SpaHost\Http\RequestPath;

/**
 * Validated content of an application's 'app.json' (schema version 1, see doc/app-manifest.md).
 * WordPress-free, so it can be tested standalone.
 */
final class AppManifest {

  public const ACCESS_PUBLIC = 'public';

  public const ACCESS_MEMBER = 'member';

  public const ACCESS_RESTRICTED = 'restricted';

  public const ACCESS_ADMIN = 'admin';

  public const ACCESS_LEVELS = [self::ACCESS_PUBLIC, self::ACCESS_MEMBER, self::ACCESS_RESTRICTED, self::ACCESS_ADMIN];

  public const CATALOG_LISTED = 'listed';

  public const CATALOG_TEASER = 'teaser';

  public const CATALOG_HIDDEN = 'hidden';

  public const CATALOG_MODES = [self::CATALOG_LISTED, self::CATALOG_TEASER, self::CATALOG_HIDDEN];

  /**
   * Pattern of an application id (= folder name and URL segment).
   */
  public const ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

  /**
   * @param list<string> $roles
   * @param array<string, mixed> $pwa Normalized PWA block (see 'parsePwa').
   */
  public function __construct(
    public readonly string $id,
    public readonly string $name,
    public readonly string $description,
    public readonly ?string $version,
    public readonly string $entry,
    public readonly string $access,
    public readonly array $roles,
    public readonly ?string $capability,
    public readonly string $catalog,
    public readonly bool $spaFallback,
    public readonly bool $hostContract,
    public readonly ?string $icon,
    public readonly array $pwa,
    public readonly array $resourcePackages = []
  ) {
  }

  /**
   * Parses the decoded JSON of an 'app.json'. Unknown properties are ignored (forward compatibility).
   *
   * @param mixed $data Decoded JSON (associative arrays).
   * @param string $folderName Name of the application folder; it is the application id.
   * @param list<string> $errors Receives the validation errors; the manifest is only returned without errors.
   */
  public static function parse(mixed $data, string $folderName, array &$errors): ?AppManifest {
    $errors = [];
    if (preg_match(self::ID_PATTERN, $folderName) !== 1) {
      $errors[] = 'Folder name "' . $folderName . '" is not a valid application id (a-z, 0-9, "-", max. 64 characters).';
    }
    if (!is_array($data) || array_is_list($data) && count($data) > 0) {
      $errors[] = 'app.json must contain a JSON object.';
      return null;
    }

    $schemaVersion = $data['schemaVersion'] ?? 1;
    if ($schemaVersion !== 1) {
      $errors[] = 'Unsupported schemaVersion (supported: 1).';
    }

    $id = $data['id'] ?? $folderName;
    if (!is_string($id) || $id !== $folderName) {
      $errors[] = 'Property "id" must be equal to the folder name "' . $folderName . '" (or be omitted).';
    }

    $name = self::readString($data, 'name', $folderName, $errors);
    $description = self::readString($data, 'description', '', $errors);
    $version = self::readNullableString($data, 'version', $errors);
    $entry = self::readString($data, 'entry', 'index.html', $errors);
    if (RequestPath::normalize($entry) === null || !str_ends_with(strtolower($entry), '.html')) {
      $errors[] = 'Property "entry" must be a relative path to an .html file inside the application folder.';
    }

    $access = self::readString($data, 'access', self::ACCESS_MEMBER, $errors);
    if (!in_array($access, self::ACCESS_LEVELS, true)) {
      $errors[] = 'Property "access" must be one of: ' . implode(', ', self::ACCESS_LEVELS) . '.';
    }
    $roles = self::readStringList($data, 'roles', $errors);
    $capability = self::readNullableString($data, 'capability', $errors);

    $catalog = self::readString($data, 'catalog', self::CATALOG_LISTED, $errors);
    if (!in_array($catalog, self::CATALOG_MODES, true)) {
      $errors[] = 'Property "catalog" must be one of: ' . implode(', ', self::CATALOG_MODES) . '.';
    }

    $spaFallback = self::readBool($data, 'spaFallback', true, $errors);
    $hostContract = self::readBool($data, 'hostContract', true, $errors);
    $icon = self::readNullableString($data, 'icon', $errors);
    if ($icon !== null && RequestPath::normalize($icon) === null) {
      $errors[] = 'Property "icon" must be a relative path inside the application folder.';
    }

    $pwa = self::parsePwa($data['pwa'] ?? null, $name, $errors);

    $resourcePackages = ResourcePackages::parse($data['resourcePackages'] ?? null, $errors);
    if ($resourcePackages && $access === self::ACCESS_PUBLIC) $errors[] = 'External private packages require non-public access.';
    if (count($errors) > 0) {
      return null;
    }
    return new AppManifest($folderName, $name, $description, $version, $entry, $access, $roles, $capability, $catalog, $spaFallback, $hostContract, $icon, $pwa, $resourcePackages);
  }

  /**
   * Normalizes the optional "pwa" block. Missing block = no installation metadata.
   *
   * @param list<string> $errors
   * @return array<string, mixed>
   */
  private static function parsePwa(mixed $value, string $appName, array &$errors): array {
    if ($value === null || $value === false) {
      return ['enabled' => false];
    }
    if (!is_array($value)) {
      $errors[] = 'Property "pwa" must be an object.';
      return ['enabled' => false];
    }
    $pwa = [
      'enabled' => self::readBool($value, 'enabled', true, $errors),
      'name' => self::readString($value, 'name', $appName, $errors),
      'shortName' => self::readString($value, 'shortName', mb_substr($appName, 0, 12), $errors),
      'display' => self::readString($value, 'display', 'standalone', $errors),
      'orientation' => self::readNullableString($value, 'orientation', $errors),
      'themeColor' => self::readNullableString($value, 'themeColor', $errors),
      'backgroundColor' => self::readNullableString($value, 'backgroundColor', $errors),
      'appleTouchIcon' => self::readNullableString($value, 'appleTouchIcon', $errors),
      'icons' => [],
    ];
    if (!in_array($pwa['display'], ['fullscreen', 'standalone', 'minimal-ui', 'browser'], true)) {
      $errors[] = 'Property "pwa.display" must be fullscreen, standalone, minimal-ui or browser.';
    }
    foreach (['themeColor', 'backgroundColor'] as $colorName) {
      if ($pwa[$colorName] !== null && preg_match('/^#[0-9a-fA-F]{3,8}$/', $pwa[$colorName]) !== 1) {
        $errors[] = 'Property "pwa.' . $colorName . '" must be a hex color like #1d3f8f.';
      }
    }
    if ($pwa['appleTouchIcon'] !== null && RequestPath::normalize($pwa['appleTouchIcon']) === null) {
      $errors[] = 'Property "pwa.appleTouchIcon" must be a relative path inside the application folder.';
    }
    $icons = $value['icons'] ?? [];
    if (!is_array($icons) || !array_is_list($icons)) {
      $errors[] = 'Property "pwa.icons" must be an array.';
      $icons = [];
    }
    foreach ($icons as $index => $icon) {
      if (!is_array($icon) || !is_string($icon['src'] ?? null) || RequestPath::normalize($icon['src']) === null) {
        $errors[] = 'Entry ' . $index . ' of "pwa.icons" needs a relative "src" inside the application folder.';
        continue;
      }
      $normalizedIcon = ['src' => $icon['src']];
      foreach (['sizes', 'type', 'purpose'] as $optionalName) {
        if (isset($icon[$optionalName]) && is_string($icon[$optionalName])) {
          $normalizedIcon[$optionalName] = $icon[$optionalName];
        }
      }
      $pwa['icons'][] = $normalizedIcon;
    }
    return $pwa;
  }

  /**
   * @param array<string, mixed> $data
   * @param list<string> $errors
   */
  private static function readString(array $data, string $name, string $default, array &$errors): string {
    if (!array_key_exists($name, $data) || $data[$name] === null) {
      return $default;
    }
    if (!is_string($data[$name])) {
      $errors[] = 'Property "' . $name . '" must be a string.';
      return $default;
    }
    return trim($data[$name]);
  }

  /**
   * @param array<string, mixed> $data
   * @param list<string> $errors
   */
  private static function readNullableString(array $data, string $name, array &$errors): ?string {
    if (!array_key_exists($name, $data) || $data[$name] === null || $data[$name] === '') {
      return null;
    }
    if (!is_string($data[$name])) {
      $errors[] = 'Property "' . $name . '" must be a string.';
      return null;
    }
    return trim($data[$name]);
  }

  /**
   * @param array<string, mixed> $data
   * @param list<string> $errors
   */
  private static function readBool(array $data, string $name, bool $default, array &$errors): bool {
    if (!array_key_exists($name, $data) || $data[$name] === null) {
      return $default;
    }
    if (!is_bool($data[$name])) {
      $errors[] = 'Property "' . $name . '" must be true or false.';
      return $default;
    }
    return $data[$name];
  }

  /**
   * @param array<string, mixed> $data
   * @param list<string> $errors
   * @return list<string>
   */
  private static function readStringList(array $data, string $name, array &$errors): array {
    if (!array_key_exists($name, $data) || $data[$name] === null) {
      return [];
    }
    $value = $data[$name];
    if (!is_array($value) || !array_is_list($value)) {
      $errors[] = 'Property "' . $name . '" must be an array of strings.';
      return [];
    }
    $result = [];
    foreach ($value as $item) {
      if (!is_string($item) || trim($item) === '') {
        $errors[] = 'Property "' . $name . '" must only contain non-empty strings.';
        return [];
      }
      $result[] = trim($item);
    }
    return $result;
  }

}
