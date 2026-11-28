<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Http\AppResponder;
use KornSW\SpaHost\Http\AppUrls;
use KornSW\SpaHost\Http\HtmlInjector;

/**
 * Builds the markup injected at the start of an app's HTML head: the host contract transport adapter
 * ('globalThis.appHost', bootstrap 0.1.0) and the PWA links (manifest, Apple touch icon, theme color) unless the app
 * declares them itself. The adapter is inline, so it exists before any app script runs (contract section 1).
 */
final class HostBootstrap {

  public const BOOTSTRAP_VERSION = '0.1.0';

  public function __construct(
    private readonly AppUrls $urls,
    private readonly HostService $hostService
  ) {
  }

  /**
   * Markup for the document head of the given app (may be empty).
   */
  public function buildHeadMarkup(HostedApp $app, string $html): string {
    $manifest = $app->manifest;
    if ($manifest === null) {
      return '';
    }
    $markup = '';
    if ($manifest->hostContract) {
      $markup .= $this->buildAdapterScript($app);
    }
    if ($manifest->pwa['enabled'] === true) {
      $markup .= $this->buildPwaMarkup($app, $html);
    }
    return $markup;
  }

  private function buildAdapterScript(HostedApp $app): string {
    $configJson = (string)wp_json_encode($this->buildSessionConfig($app), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    $adapter = (string)file_get_contents(KORNSW_SPAHOST_DIR . 'assets/js/app-host.js');
    return '<script>/* KornSW SpaHost: host contract adapter */window.kornswSpaHostConfig=' . $configJson . ";\n" . $adapter . "</script>\n";
  }

  /** Live, request-specific configuration. Never put this response into an offline cache. */
  public function buildSessionConfig(HostedApp $app): array {
    $appUrl = $this->urls->getAppUrl($app->id);
    $isLoggedIn = is_user_logged_in();
    $config = [
      'bootstrapVersion' => self::BOOTSTRAP_VERSION,
      'appId' => $app->id,
      'serviceUrl' => $this->urls->getHostServiceUrl($app->id),
      'operations' => $this->hostService->getAllowedOperations($app),
      'loginUrl' => wp_login_url($appUrl),
      'logoutUrl' => null,
      'restNonce' => null,
      'nonceRefreshUrl' => null,
    ];
    if ($isLoggedIn) {
      $config['logoutUrl'] = wp_logout_url($appUrl);
      $config['restNonce'] = wp_create_nonce('wp_rest');
      $config['nonceRefreshUrl'] = admin_url('admin-ajax.php?action=rest-nonce');
    }
    return $config;
  }

  private function buildPwaMarkup(HostedApp $app, string $html): string {
    $manifest = $app->manifest;
    $appPath = $this->urls->getAppPath($app->id);
    $markup = '';
    if (!HtmlInjector::hasLinkRel($html, 'manifest')) {
      $markup .= '<link rel="manifest" href="' . esc_attr($appPath . AppResponder::GENERATED_MANIFEST_NAME) . '">' . "\n";
    }
    $appleTouchIcon = $manifest->pwa['appleTouchIcon'] ?? null;
    if ($appleTouchIcon === null) {
      $appleTouchIcon = $manifest->icon;
    }
    if ($appleTouchIcon !== null && !HtmlInjector::hasLinkRel($html, 'apple-touch-icon')) {
      $markup .= '<link rel="apple-touch-icon" href="' . esc_attr($appPath . $appleTouchIcon) . '">' . "\n";
    }
    $themeColor = $manifest->pwa['themeColor'] ?? null;
    if ($themeColor !== null && !HtmlInjector::hasMetaName($html, 'theme-color')) {
      $markup .= '<meta name="theme-color" content="' . esc_attr($themeColor) . '">' . "\n";
    }
    if (!HtmlInjector::hasMetaName($html, 'mobile-web-app-capable')) {
      $markup .= '<meta name="mobile-web-app-capable" content="yes">' . "\n";
    }
    if (!HtmlInjector::hasMetaName($html, 'apple-mobile-web-app-capable')) {
      $markup .= '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
    }
    if (!HtmlInjector::hasMetaName($html, 'apple-mobile-web-app-title')) {
      $markup .= '<meta name="apple-mobile-web-app-title" content="' . esc_attr((string)($manifest->pwa['shortName'] ?? $manifest->name)) . '">' . "\n";
    }
    return $markup;
  }

}
