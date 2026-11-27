<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

/**
 * Per-user settings of the host contract, stored as one user meta entry (key => valueJson) per WordPress user.
 * Not a store for secrets or business records (contract section 6).
 */
final class UserSettingsStore {

  public const META_KEY = 'kornsw_spahost_user_settings';

  /**
   * All stored entries of a user.
   *
   * @return array<string, string>
   */
  public function load(int $userId): array {
    $stored = get_user_meta($userId, self::META_KEY, true);
    if (!is_array($stored)) {
      return [];
    }
    $entries = [];
    foreach ($stored as $key => $valueJson) {
      if (is_string($valueJson)) {
        $entries[(string)$key] = $valueJson;
      }
    }
    return $entries;
  }

  /**
   * Stores one entry (last writer wins). Returns null on success, otherwise the reason (quota).
   */
  public function set(int $userId, string $key, string $valueJson): ?string {
    $entries = $this->load($userId);
    $entries[$key] = $valueJson;
    $limit = (int)apply_filters('kornsw_spahost_user_settings_quota', SettingKeyPolicy::MAX_TOTAL_BYTES, $userId);
    if (SettingKeyPolicy::totalBytes($entries) > $limit) {
      return 'The settings quota of ' . $limit . ' bytes per user is exhausted.';
    }
    // update_metadata() unslashes its value: slash first, otherwise backslashes inside JSON values get lost.
    update_user_meta($userId, self::META_KEY, wp_slash($entries));
    return null;
  }

  /**
   * Removes one entry (idempotent).
   */
  public function remove(int $userId, string $key): void {
    $entries = $this->load($userId);
    if (!array_key_exists($key, $entries)) {
      return;
    }
    unset($entries[$key]);
    // update_metadata() unslashes its value: slash first, otherwise backslashes inside JSON values get lost.
    update_user_meta($userId, self::META_KEY, wp_slash($entries));
  }

}
