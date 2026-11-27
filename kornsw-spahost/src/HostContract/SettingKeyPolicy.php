<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

/**
 * Rules of the host contract settings capability (ALPHA 0.1.0, section 6): case-sensitive, dot-separated keys;
 * the first segment is the app id (app-private), 'global' (current-user-wide) or 'shared' (explicitly shared).
 * An app can only reach its own namespace plus 'global' and 'shared'. WordPress-free, so it can be tested standalone.
 */
final class SettingKeyPolicy {

  public const MAX_KEY_LENGTH = 200;

  public const MAX_VALUE_BYTES = 65536;

  public const MAX_TOTAL_BYTES = 1048576;

  private const KEY_PATTERN = '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/';

  /**
   * Returns null if the key is valid and permitted for the app, otherwise the reason (sent as UJMW fault).
   */
  public static function validateKey(string $key, string $appId): ?string {
    if ($key === '' || strlen($key) > self::MAX_KEY_LENGTH || preg_match(self::KEY_PATTERN, $key) !== 1) {
      return 'Invalid setting key: use dot-separated segments of A-Z, a-z, 0-9, "_" and "-" (max. ' . self::MAX_KEY_LENGTH . ' characters).';
    }
    if (!self::isPermittedNamespace($key, $appId)) {
      return 'Setting key "' . $key . '" is outside the namespaces permitted for this app ("' . $appId . '.", "global.", "shared.").';
    }
    return null;
  }

  /**
   * True if the key belongs to the app's own namespace, 'global' or 'shared'. A key must have at least two
   * segments (namespace + name).
   */
  public static function isPermittedNamespace(string $key, string $appId): bool {
    $dotPosition = strpos($key, '.');
    if ($dotPosition === false) {
      return false;
    }
    $namespace = substr($key, 0, $dotPosition);
    return $namespace === $appId || $namespace === 'global' || $namespace === 'shared';
  }

  /**
   * Returns null if 'valueJson' is a valid JSON text within the size limit, otherwise the reason.
   */
  public static function validateValueJson(string $valueJson): ?string {
    if (strlen($valueJson) > self::MAX_VALUE_BYTES) {
      return 'Setting value exceeds ' . self::MAX_VALUE_BYTES . ' bytes.';
    }
    if (!json_validate($valueJson)) {
      return 'Setting value is not valid JSON (valueJson must contain a JSON text, e.g. "\"dark\"" or "42").';
    }
    return null;
  }

  /**
   * Filters the stored entries (key => valueJson) to those visible to the app whose key starts with the literal prefix.
   *
   * @param array<string, string> $entries
   * @return array<string, string>
   */
  public static function filterVisible(array $entries, string $appId, string $prefix): array {
    $result = [];
    foreach ($entries as $key => $valueJson) {
      $key = (string)$key;
      if (!self::isPermittedNamespace($key, $appId)) {
        continue;
      }
      if ($prefix !== '' && !str_starts_with($key, $prefix)) {
        continue;
      }
      $result[$key] = $valueJson;
    }
    ksort($result, SORT_STRING);
    return $result;
  }

  /**
   * Total size of all stored entries in bytes (keys + values).
   *
   * @param array<string, string> $entries
   */
  public static function totalBytes(array $entries): int {
    $total = 0;
    foreach ($entries as $key => $valueJson) {
      $total += strlen((string)$key) + strlen($valueJson);
    }
    return $total;
  }

}
