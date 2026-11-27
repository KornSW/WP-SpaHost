<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Security;

use KornSW\SpaHost\Apps\HostedApp;

/**
 * Applies the AccessPolicy to the current WordPress visitor. Extension point for providers (e.g. licensing):
 * filter 'kornsw_spahost_access_decision' (string $decision, string $appId, \WP_User $user) may return
 * 'allow', 'login' or 'forbidden'.
 */
final class AccessGuard {

  public const DECISION_FILTER = 'kornsw_spahost_access_decision';

  /**
   * Decision for the current visitor: AccessPolicy::ALLOW, ::LOGIN_REQUIRED or ::FORBIDDEN.
   */
  public function decide(HostedApp $app): string {
    $user = wp_get_current_user();
    $isLoggedIn = $user->exists();
    $userRoles = [];
    if ($isLoggedIn) {
      $userRoles = array_values(array_map('strval', (array)$user->roles));
    }
    $decision = AccessPolicy::decide(
      $app->access,
      $app->roles,
      $app->capability,
      $isLoggedIn,
      $userRoles,
      static function (string $capability) use ($user): bool {
        return $user->exists() && $user->has_cap($capability);
      }
    );
    $filtered = apply_filters(self::DECISION_FILTER, $decision, $app->id, $user);
    if (in_array($filtered, [AccessPolicy::ALLOW, AccessPolicy::LOGIN_REQUIRED, AccessPolicy::FORBIDDEN], true)) {
      return $filtered;
    }
    return $decision;
  }

  /**
   * True if the current visitor may open the app.
   */
  public function canAccess(HostedApp $app): bool {
    return $this->decide($app) === AccessPolicy::ALLOW;
  }

}
