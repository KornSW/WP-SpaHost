<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Admin;

use KornSW\SpaHost\Apps\AppDirectory;

/**
 * Self-test: is the applications folder really blocked for direct HTTP access? Writes a probe file and requests
 * it through its public URL (loopback request). The result is cached for 12 hours.
 */
final class ProtectionCheck {

  public const STATUS_PROTECTED = 'protected';

  public const STATUS_OUTSIDE_WEBROOT = 'outside-webroot';

  public const STATUS_EXPOSED = 'exposed';

  public const STATUS_UNKNOWN = 'unknown';

  private const TRANSIENT_NAME = 'kornsw_spahost_protection';

  public function __construct(
    private readonly AppDirectory $directory
  ) {
  }

  /**
   * Cached result: ['status' => STATUS_*, 'detail' => string, 'checkedUtc' => string].
   *
   * @return array{status: string, detail: string, checkedUtc: string}
   */
  public function getResult(bool $forceRecheck): array {
    if (!$forceRecheck) {
      $cached = get_transient(self::TRANSIENT_NAME);
      if (is_array($cached) && isset($cached['status'], $cached['detail'], $cached['checkedUtc'])) {
        return $cached;
      }
    }
    $result = $this->run();
    set_transient(self::TRANSIENT_NAME, $result, 12 * HOUR_IN_SECONDS);
    return $result;
  }

  /**
   * @return array{status: string, detail: string, checkedUtc: string}
   */
  private function run(): array {
    $checkedUtc = gmdate('Y-m-d H:i:s') . ' UTC';
    $probeUrl = $this->directory->getDirectUrl(AppDirectory::PROBE_FILE_NAME);
    if ($probeUrl === null) {
      return ['status' => self::STATUS_OUTSIDE_WEBROOT, 'detail' => 'The applications folder lies outside the web root.', 'checkedUtc' => $checkedUtc];
    }
    if (!$this->directory->ensureExists()) {
      return ['status' => self::STATUS_UNKNOWN, 'detail' => 'The applications folder does not exist and cannot be created.', 'checkedUtc' => $checkedUtc];
    }
    $token = $this->directory->writeProbe();
    if ($token === null) {
      return ['status' => self::STATUS_UNKNOWN, 'detail' => 'The probe file cannot be written.', 'checkedUtc' => $checkedUtc];
    }
    $response = wp_remote_get($probeUrl, ['timeout' => 8, 'redirection' => 0, 'sslverify' => false]);
    if (is_wp_error($response)) {
      return ['status' => self::STATUS_UNKNOWN, 'detail' => 'Loopback request failed: ' . $response->get_error_message(), 'checkedUtc' => $checkedUtc];
    }
    $code = (int)wp_remote_retrieve_response_code($response);
    $body = trim((string)wp_remote_retrieve_body($response));
    if ($code === 200 && $body === $token) {
      return ['status' => self::STATUS_EXPOSED, 'detail' => $probeUrl . ' is publicly readable (HTTP 200).', 'checkedUtc' => $checkedUtc];
    }
    return ['status' => self::STATUS_PROTECTED, 'detail' => 'Direct request answered with HTTP ' . $code . '.', 'checkedUtc' => $checkedUtc];
  }

}
