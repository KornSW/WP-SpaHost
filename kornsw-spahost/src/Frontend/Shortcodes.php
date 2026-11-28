<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Frontend;

use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\AppRepository;
use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Http\AppUrls;
use KornSW\SpaHost\Http\RequestPath;
use KornSW\SpaHost\Security\AccessGuard;
use KornSW\SpaHost\Security\AccessPolicy;

/**
 * Shortcodes for the normal WordPress website:
 *  [kornsw_spahost_catalog]                        cards of the apps visible to the visitor
 *  [kornsw_spahost_launch app="id" label="Start"]  start button (login link when required)
 * Catalog visibility is separate from access: 'listed' = shown to visitors who may open it, 'teaser' = shown to
 * everybody (with login hint), 'hidden' = never listed.
 */
final class Shortcodes {

  public function __construct(
    private readonly AppRepository $repository,
    private readonly AccessGuard $accessGuard,
    private readonly AppUrls $urls
  ) {
  }

  /**
   * Registers the shortcodes.
   */
  public function register(): void {
    add_shortcode('kornsw_spahost_catalog', [$this, 'renderCatalog']);
    add_shortcode('kornsw_spahost_gallery', [$this, 'renderCatalog']);
    add_shortcode('kornsw_spahost_launch', [$this, 'renderLaunch']);
  }

  /**
   * @param array<string, string>|string $attributes
   */
  public function renderCatalog(array|string $attributes = []): string {
    // Visibility depends on the current visitor. Never share a rendered member gallery via page cache.
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
    if (!headers_sent()) { nocache_headers(); }
    $cards = '';
    foreach ($this->repository->all() as $app) {
      if (!$app->isServable() || $app->catalog === AppManifest::CATALOG_HIDDEN) {
        continue;
      }
      $decision = $this->accessGuard->decide($app);
      if ($decision !== AccessPolicy::ALLOW && $app->catalog !== AppManifest::CATALOG_TEASER) {
        continue;
      }
      $cards .= '<li class="kornsw-spahost-card">' . ($decision === AccessPolicy::ALLOW ? $this->renderIcon($app) : '')
        . '<div class="kornsw-spahost-card-body"><strong class="kornsw-spahost-card-title">' . esc_html($app->getName()) . '</strong>';
      if ($app->manifest !== null && $app->manifest->description !== '') {
        $cards .= '<p class="kornsw-spahost-card-description">' . esc_html($app->manifest->description) . '</p>';
      }
      $cards .= $this->renderButton($app, $decision, '') . '</div></li>';
    }
    if ($cards === '') {
      return '<p class="kornsw-spahost-catalog-empty">' . esc_html__('No applications available.', 'kornsw-spahost') . '</p>';
    }
    return $this->styles() . '<ul class="kornsw-spahost-catalog">' . $cards . '</ul>';
  }

  /**
   * @param array<string, string>|string $attributes
   */
  public function renderLaunch(array|string $attributes = []): string {
    if (!is_array($attributes)) {
      $attributes = [];
    }
    $attributes = shortcode_atts(['app' => '', 'label' => ''], $attributes, 'kornsw_spahost_launch');
    $app = $this->repository->find(sanitize_key((string)$attributes['app']));
    if ($app === null || !$app->isServable()) {
      return '';
    }
    $decision = $this->accessGuard->decide($app);
    if ($decision === AccessPolicy::FORBIDDEN) {
      return '';
    }
    return $this->styles() . $this->renderButton($app, $decision, (string)$attributes['label']);
  }

  private function renderButton(HostedApp $app, string $decision, string $label): string {
    $appUrl = $this->urls->getAppUrl($app->id);
    if ($decision === AccessPolicy::ALLOW) {
      if ($label === '') {
        $label = __('Open', 'kornsw-spahost');
      }
      return '<a class="kornsw-spahost-button" href="' . esc_url($appUrl) . '">' . esc_html($label) . '</a>';
    }
    if ($decision === AccessPolicy::LOGIN_REQUIRED) {
      return '<a class="kornsw-spahost-button kornsw-spahost-button-login" href="' . esc_url(wp_login_url($appUrl)) . '">' . esc_html__('Log in to open', 'kornsw-spahost') . '</a>';
    }
    return '<span class="kornsw-spahost-note">' . esc_html__('Not available for your account.', 'kornsw-spahost') . '</span>';
  }

  private function renderIcon(HostedApp $app): string {
    if ($app->manifest === null || $app->manifest->icon === null) {
      return '';
    }
    $iconPath = RequestPath::normalize($app->manifest->icon);
    if ($iconPath === null || $iconPath === '') {
      return '';
    }
    // The icon is served by the host as well; for protected apps it is only visible to permitted visitors.
    return '<img class="kornsw-spahost-card-icon" src="' . esc_url($this->urls->getAppUrl($app->id) . $iconPath) . '" alt="" width="64" height="64" loading="lazy">';
  }

  private function styles(): string {
    static $printed = false;
    if ($printed) {
      return '';
    }
    $printed = true;
    return '<style>.kornsw-spahost-catalog{list-style:none;margin:0;padding:0;display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,16rem),1fr))}'
      . '.kornsw-spahost-card{display:flex;gap:1rem;align-items:flex-start;padding:1rem;border:1px solid rgba(0,0,0,.12);border-radius:.75rem}'
      . '.kornsw-spahost-card-icon{flex:0 0 auto;border-radius:.75rem}.kornsw-spahost-card-title{display:block;margin-bottom:.25rem}'
      . '.kornsw-spahost-card-description{margin:0 0 .75rem;font-size:.9em}'
      . '.kornsw-spahost-button{display:inline-block;padding:.45rem 1rem;border-radius:.5rem;background:#1d3f8f;color:#fff !important;text-decoration:none}'
      . '.kornsw-spahost-button-login{background:#555}.kornsw-spahost-note{font-size:.9em;opacity:.75}</style>';
  }

}
