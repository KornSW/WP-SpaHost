<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Http\AppUrls;
use KornSW\SpaHost\Settings;

/**
 * Implementation of the host contract 'IApplicationHost' (ALPHA 0.1.0) for WordPress. Every operation is scoped to
 * the app the request was routed to and to the current WordPress session; ids sent by the app never establish
 * authorization. Returns UJMW response wrappers ('return' / 'fault').
 *
 * Extension points (see doc/api.md): 'kornsw_spahost_resolve_endpoint', 'kornsw_spahost_token_available',
 * 'kornsw_spahost_access_token', 'kornsw_spahost_extension_operations', action 'kornsw_spahost_app_ready'.
 */
final class HostService {

  public const CONTRACT_VERSION = '0.1.0';

  private const CORE_OPERATIONS = [
    'GetContext',
    'NotifyReady',
    'GetCurrentUser',
    'GetAuthenticationContext',
    'GetAccessToken',
    'RequestLogin',
    'RequestLogout',
    'ResolveEndpoint',
  ];

  private const SETTINGS_OPERATIONS = ['GetSetting', 'GetSettings', 'SetSetting', 'RemoveSetting'];

  public function __construct(
    private readonly Settings $settings,
    private readonly AppUrls $urls,
    private readonly UserSettingsStore $userSettings
  ) {
  }

  /**
   * Operations the current visitor may invoke for the app (the explicit allowlist of the contract, section 1).
   *
   * @return list<string>
   */
  public function getAllowedOperations(HostedApp $app): array {
    $operations = self::CORE_OPERATIONS;
    if (is_user_logged_in()) {
      $operations = array_merge($operations, self::SETTINGS_OPERATIONS);
    }
    foreach (array_keys($this->getExtensionOperations($app)) as $operation) {
      $operations[] = (string)$operation;
    }
    return array_values(array_unique($operations));
  }

  /**
   * Capability ids advertised in GetContext.
   *
   * @return list<string>
   */
  public function getCapabilities(HostedApp $app): array {
    $capabilities = ['lifecycle', 'identity', 'authentication', 'endpoints'];
    if (is_user_logged_in()) {
      $capabilities[] = 'settings';
    }
    $filtered = apply_filters('kornsw_spahost_capabilities', $capabilities, $app->id);
    if (!is_array($filtered)) {
      return $capabilities;
    }
    return array_values(array_filter($filtered, 'is_string'));
  }

  /**
   * True if the operation is offered to the current visitor.
   */
  public function isAllowed(HostedApp $app, string $operation): bool {
    return in_array($operation, $this->getAllowedOperations($app), true);
  }

  /**
   * Executes an allowed operation. The request is the decoded UJMW request wrapper (named arguments).
   *
   * @param array<string, mixed> $request
   * @return array<string, mixed> UJMW response wrapper.
   */
  public function invoke(HostedApp $app, string $operation, array $request): array {
    switch ($operation) {
      case 'GetContext':
        return self::success($this->getContext($app));
      case 'NotifyReady':
        do_action('kornsw_spahost_app_ready', $app->id, get_current_user_id());
        return self::successVoid();
      case 'GetCurrentUser':
        return self::success($this->getCurrentUser());
      case 'GetAuthenticationContext':
        return $this->getAuthenticationContext($app, $request);
      case 'GetAccessToken':
        return $this->getAccessToken($app, $request);
      case 'RequestLogin':
      case 'RequestLogout':
        // The adapter navigates itself; a direct call is accepted as no-op (navigation is not guaranteed).
        return self::successVoid();
      case 'ResolveEndpoint':
        return $this->resolveEndpoint($app, $request);
      case 'GetSetting':
        return $this->getSetting($app, $request);
      case 'GetSettings':
        return $this->getSettings($app, $request);
      case 'SetSetting':
        return $this->setSetting($app, $request);
      case 'RemoveSetting':
        return $this->removeSetting($app, $request);
    }
    $extensions = $this->getExtensionOperations($app);
    if (isset($extensions[$operation]) && is_callable($extensions[$operation])) {
      $response = call_user_func($extensions[$operation], $app->id, $request, wp_get_current_user());
      if (is_array($response)) {
        return $response;
      }
      return self::fault('Extension operation ' . $operation . ' returned no UJMW response.');
    }
    return self::fault('Unknown operation ' . $operation . '.');
  }

  /**
   * @return array<string, mixed>
   */
  private function getContext(HostedApp $app): array {
    $version = null;
    if ($app->manifest !== null) {
      $version = $app->manifest->version;
    }
    return [
      'contractVersion' => self::CONTRACT_VERSION,
      'hostType' => 'wordpress',
      'hostVersion' => (string)KORNSW_SPAHOST_VERSION,
      'appId' => $app->id,
      'appVersion' => $version,
      'baseUrl' => $this->urls->getAppPath($app->id),
      'homeUrl' => $this->urls->getHomePath(),
      'locale' => str_replace('_', '-', get_user_locale()),
      'isAuthenticated' => is_user_logged_in(),
      'capabilities' => $this->getCapabilities($app),
    ];
  }

  /**
   * @return array<string, string>|null
   */
  private function getCurrentUser(): ?array {
    $user = wp_get_current_user();
    if (!$user->exists()) {
      return null;
    }
    return [
      'id' => (string)$user->ID,
      'username' => (string)$user->user_login,
      'displayName' => (string)$user->display_name,
    ];
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function getAuthenticationContext(HostedApp $app, array $request): array {
    $endpointType = self::readString($request, 'endpointType');
    if ($endpointType === null) {
      return self::fault('Argument endpointType is required.');
    }
    $tokenAvailable = (bool)apply_filters('kornsw_spahost_token_available', false, $app->id, $endpointType, wp_get_current_user());
    return self::success([
      'scheme' => 'wordpress-session',
      'tokenAvailable' => $tokenAvailable,
      'audience' => null,
    ]);
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function getAccessToken(HostedApp $app, array $request): array {
    $endpointType = self::readString($request, 'endpointType');
    if ($endpointType === null) {
      return self::fault('Argument endpointType is required.');
    }
    $forceRenewal = ($request['forceRenewal'] ?? false) === true;
    // Tokens are only issued by an explicit provider (e.g. WP-AuthTokenHandling integration); never logged.
    $token = apply_filters('kornsw_spahost_access_token', null, $app->id, $endpointType, $forceRenewal, wp_get_current_user());
    if (!is_array($token) || !is_string($token['token'] ?? null) || $token['token'] === '') {
      return self::success(null);
    }
    $expiresAtUtc = null;
    if (is_string($token['expiresAtUtc'] ?? null)) {
      $expiresAtUtc = $token['expiresAtUtc'];
    }
    return self::success([
      'token' => $token['token'],
      'tokenType' => (string)($token['tokenType'] ?? 'Bearer'),
      'expiresAtUtc' => $expiresAtUtc,
    ]);
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function resolveEndpoint(HostedApp $app, array $request): array {
    $endpointType = self::readString($request, 'endpointType');
    if ($endpointType === null) {
      return self::fault('Argument endpointType is required.');
    }
    $zone = self::readString($request, 'infrastructureZone');
    if ($zone === null) {
      $zone = '/';
    }
    $provided = apply_filters('kornsw_spahost_resolve_endpoint', null, $app->id, $endpointType, $zone, wp_get_current_user());
    if (is_array($provided) && is_string($provided['status'] ?? null) && is_array($provided['endpoints'] ?? null)) {
      return self::success(['status' => $provided['status'], 'endpoints' => array_values($provided['endpoints'])]);
    }
    return self::success(EndpointMappings::resolve(
      $this->settings->getEndpointMappings(),
      $app->id,
      $endpointType,
      $zone,
      $this->settings->getUnresolvedEndpointStatus()
    ));
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function getSetting(HostedApp $app, array $request): array {
    $key = self::readString($request, 'key');
    if ($key === null) {
      return self::fault('Argument key is required.');
    }
    $error = SettingKeyPolicy::validateKey($key, $app->id);
    if ($error !== null) {
      return self::fault($error);
    }
    $entries = $this->userSettings->load(get_current_user_id());
    if (!array_key_exists($key, $entries)) {
      return self::success(['key' => $key, 'exists' => false, 'valueJson' => null]);
    }
    return self::success(['key' => $key, 'exists' => true, 'valueJson' => $entries[$key]]);
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function getSettings(HostedApp $app, array $request): array {
    $prefix = $request['prefix'] ?? '';
    if (!is_string($prefix)) {
      return self::fault('Argument prefix must be a string.');
    }
    $visible = SettingKeyPolicy::filterVisible($this->userSettings->load(get_current_user_id()), $app->id, $prefix);
    $result = [];
    foreach ($visible as $key => $valueJson) {
      $result[] = ['key' => $key, 'exists' => true, 'valueJson' => $valueJson];
    }
    return self::success($result);
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function setSetting(HostedApp $app, array $request): array {
    $key = self::readString($request, 'key');
    $valueJson = $request['valueJson'] ?? null;
    if ($key === null || !is_string($valueJson)) {
      return self::fault('Arguments key and valueJson (JSON text as string) are required.');
    }
    $error = SettingKeyPolicy::validateKey($key, $app->id);
    if ($error === null) {
      $error = SettingKeyPolicy::validateValueJson($valueJson);
    }
    if ($error === null) {
      $error = $this->userSettings->set(get_current_user_id(), $key, $valueJson);
    }
    if ($error !== null) {
      return self::fault($error);
    }
    return self::successVoid();
  }

  /**
   * @param array<string, mixed> $request
   * @return array<string, mixed>
   */
  private function removeSetting(HostedApp $app, array $request): array {
    $key = self::readString($request, 'key');
    if ($key === null) {
      return self::fault('Argument key is required.');
    }
    $error = SettingKeyPolicy::validateKey($key, $app->id);
    if ($error !== null) {
      return self::fault($error);
    }
    $this->userSettings->remove(get_current_user_id(), $key);
    return self::successVoid();
  }

  /**
   * Additional operations registered by providers: operation name => callable(string $appId, array $request, \WP_User $user): array.
   *
   * @return array<string, callable>
   */
  private function getExtensionOperations(HostedApp $app): array {
    $operations = apply_filters('kornsw_spahost_extension_operations', [], $app->id);
    if (!is_array($operations)) {
      return [];
    }
    $result = [];
    foreach ($operations as $name => $handler) {
      if (is_string($name) && preg_match('/^[A-Z][A-Za-z0-9]{0,63}$/', $name) === 1 && is_callable($handler)) {
        $result[$name] = $handler;
      }
    }
    return $result;
  }

  /**
   * @param array<string, mixed> $request
   */
  private static function readString(array $request, string $name): ?string {
    $value = $request[$name] ?? null;
    if (!is_string($value) || $value === '') {
      return null;
    }
    return $value;
  }

  /**
   * @return array<string, mixed>
   */
  public static function success(mixed $value): array {
    return ['return' => $value, 'fault' => null];
  }

  /**
   * @return array<string, mixed>
   */
  public static function successVoid(): array {
    return ['fault' => null];
  }

  /**
   * @return array<string, mixed>
   */
  public static function fault(string $message): array {
    return ['fault' => $message];
  }

}
