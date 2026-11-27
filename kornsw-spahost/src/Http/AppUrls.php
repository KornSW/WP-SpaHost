<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Http;

use KornSW\SpaHost\Settings;

/**
 * Builds the stable URLs of the hosted applications: <home>/<route base>/<app id>/.
 */
final class AppUrls {

  public function __construct(
    private readonly Settings $settings
  ) {
  }

  /**
   * Absolute URL of the app with trailing slash (the trailing slash makes relative asset paths of the app work).
   */
  public function getAppUrl(string $appId): string {
    return home_url('/' . $this->settings->getRouteBase() . '/' . $appId . '/');
  }

  /**
   * Root-relative path of the app with trailing slash, e.g. '/apps/bg-boerse/' (or '/blog/apps/bg-boerse/' when
   * WordPress lives in a sub-folder).
   */
  public function getAppPath(string $appId): string {
    return $this->getHomePath() . $this->settings->getRouteBase() . '/' . $appId . '/';
  }

  /**
   * Root-relative path of the site's home with trailing slash.
   */
  public function getHomePath(): string {
    $path = wp_parse_url(home_url('/'), PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
      return '/';
    }
    return rtrim($path, '/') . '/';
  }

  /**
   * Base URL of the UJMW host contract service of an app (operations are appended: <base>GetContext).
   */
  public function getHostServiceUrl(string $appId): string {
    return rest_url('kornsw-spahost/v1/host/' . $appId . '/');
  }

}
