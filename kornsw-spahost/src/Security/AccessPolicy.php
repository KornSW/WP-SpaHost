<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Security;

use KornSW\SpaHost\Apps\AppManifest;

/**
 * Decides whether a visitor may open an application. WordPress-free: the caller passes the visitor's state,
 * so the rules can be tested standalone. Providers can refine the decision via the filter
 * 'kornsw_spahost_user_can_access' (see AccessGuard).
 */
final class AccessPolicy {

  public const ALLOW = 'allow';

  public const LOGIN_REQUIRED = 'login';

  public const FORBIDDEN = 'forbidden';

  /**
   * @param string $access One of the AppManifest::ACCESS_* levels.
   * @param list<string> $requiredRoles Roles of which the visitor needs at least one ('restricted').
   * @param string|null $requiredCapability Capability that grants access as well ('restricted').
   * @param bool $isLoggedIn True for an authenticated WordPress user.
   * @param list<string> $userRoles Roles of the visitor.
   * @param callable(string): bool $userCan Capability check of the visitor.
   */
  public static function decide(
    string $access,
    array $requiredRoles,
    ?string $requiredCapability,
    bool $isLoggedIn,
    array $userRoles,
    callable $userCan
  ): string {
    if ($access === AppManifest::ACCESS_PUBLIC) {
      return self::ALLOW;
    }
    if (!$isLoggedIn) {
      return self::LOGIN_REQUIRED;
    }
    if ($userCan('manage_options')) {
      return self::ALLOW;
    }
    if ($access === AppManifest::ACCESS_MEMBER) {
      return self::ALLOW;
    }
    if ($access === AppManifest::ACCESS_RESTRICTED) {
      if (count(array_intersect($requiredRoles, $userRoles)) > 0) {
        return self::ALLOW;
      }
      if ($requiredCapability !== null && $requiredCapability !== '' && $userCan($requiredCapability)) {
        return self::ALLOW;
      }
      // Restricted without any role or capability configured: administrators only (safe default).
      return self::FORBIDDEN;
    }
    // 'admin' and every unknown level: administrators only.
    return self::FORBIDDEN;
  }

}
