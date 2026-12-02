<?php

declare(strict_types=1);

namespace KornSW\SpaHost\Admin;

use KornSW\SpaHost\Apps\AppDirectory;
use KornSW\SpaHost\Apps\AppInstaller;
use KornSW\SpaHost\Apps\AppManifest;
use KornSW\SpaHost\Apps\AppRepository;
use KornSW\SpaHost\Apps\BundledDemos;
use KornSW\SpaHost\HostContract\EndpointMappings;
use KornSW\SpaHost\Http\AppUrls;
use KornSW\SpaHost\Settings;

/**
 * Admin menu 'SPA Host (KornSW)': applications (overrides, upload, delete), settings (route, endpoint mappings)
 * and deployment status (folder, protection self-test, permalinks, instructions).
 * All state changes are POST requests to admin-post.php with nonce and capability check.
 */
final class AdminPage {

  public const PAGE_SLUG = 'kornsw-spahost';

  private const CAPABILITY = 'manage_options';

  private const NOTICE_TRANSIENT_PREFIX = 'kornsw_spahost_notice_';

  public function __construct(
    private readonly Settings $settings,
    private readonly AppRepository $repository,
    private readonly AppDirectory $directory,
    private readonly AppInstaller $installer,
    private readonly ProtectionCheck $protectionCheck,
    private readonly AppUrls $urls
  ) {
  }

  /**
   * Registers menu, plugin list link, admin-post handlers and the admin notice.
   */
  public function register(): void {
    add_action('admin_menu', [$this, 'registerMenu']);
    add_filter('plugin_action_links_' . plugin_basename(KORNSW_SPAHOST_FILE), [$this, 'addSettingsLink']);
    add_action('admin_post_kornsw_spahost_save_apps', [$this, 'handleSaveApps']);
    add_action('admin_post_kornsw_spahost_app_update', [$this, 'handleAppUpdate']);
    add_action('admin_post_kornsw_spahost_resource_test', [$this, 'handleResourceTest']);
    add_action('admin_post_kornsw_spahost_resource_source', [$this, 'handleResourceSource']);
    add_action('admin_post_kornsw_spahost_upload', [$this, 'handleUpload']);
    add_action('admin_post_kornsw_spahost_install_demo', [$this, 'handleInstallDemo']);
    add_action('admin_post_kornsw_spahost_delete', [$this, 'handleDelete']);
    add_action('admin_post_kornsw_spahost_save_settings', [$this, 'handleSaveSettings']);
    add_action('admin_post_kornsw_spahost_recheck', [$this, 'handleRecheck']);
    add_action('admin_notices', [$this, 'renderGlobalNotice']);
  }

  /**
   * admin_menu callback.
   */
  public function registerMenu(): void {
    add_menu_page('SPA Host (KornSW)', 'SPA Host (KornSW)', self::CAPABILITY, self::PAGE_SLUG, [$this, 'render'], 'dashicons-screenoptions');
  }

  /**
   * Adds the 'Settings' link on the plugin list.
   *
   * @param array<int|string, string> $links
   * @return array<int|string, string>
   */
  public function addSettingsLink(array $links): array {
    array_unshift($links, '<a href="' . esc_url($this->pageUrl('apps')) . '">' . esc_html__('Settings', 'kornsw-spahost') . '</a>');
    return $links;
  }

  /**
   * Warns administrators on the plugin list and the dashboard if the host cannot work safely.
   */
  public function renderGlobalNotice(): void {
    if (!current_user_can(self::CAPABILITY)) {
      return;
    }
    $screen = get_current_screen();
    if ($screen === null || !in_array($screen->id, ['plugins', 'dashboard'], true)) {
      return;
    }
    $problems = [];
    if ((string)get_option('permalink_structure') === '') {
      $problems[] = esc_html__('Pretty permalinks are switched off, so app URLs do not reach WordPress.', 'kornsw-spahost');
    }
    $protection = $this->protectionCheck->getResult(false);
    if ($protection['status'] === ProtectionCheck::STATUS_EXPOSED) {
      $problems[] = esc_html__('The applications folder is publicly readable - protected apps can be downloaded without login.', 'kornsw-spahost');
    }
    if (count($problems) === 0) {
      return;
    }
    echo '<div class="notice notice-warning"><p><strong>KornSW SpaHost:</strong> ' . implode(' ', $problems)
      . ' <a href="' . esc_url($this->pageUrl('deployment')) . '">' . esc_html__('Details', 'kornsw-spahost') . '</a></p></div>';
  }

  /**
   * Renders the admin page.
   */
  public function render(): void {
    if (!current_user_can(self::CAPABILITY)) {
      wp_die(esc_html__('You are not allowed to access this page.', 'kornsw-spahost'));
    }
    $this->directory->ensureExists();
    $tab = 'apps';
    if (isset($_GET['tab']) && in_array($_GET['tab'], ['apps', 'settings', 'deployment'], true)) {
      $tab = (string)$_GET['tab'];
    }
    echo '<div class="wrap"><h1>' . esc_html__('SPA Host (KornSW)', 'kornsw-spahost') . '</h1>';
    $this->renderNotice();
    echo '<nav class="nav-tab-wrapper">';
    foreach (['apps' => __('Applications', 'kornsw-spahost'), 'settings' => __('Settings', 'kornsw-spahost'), 'deployment' => __('Deployment & status', 'kornsw-spahost')] as $tabId => $label) {
      $class = 'nav-tab';
      if ($tabId === $tab) {
        $class .= ' nav-tab-active';
      }
      echo '<a class="' . esc_attr($class) . '" href="' . esc_url($this->pageUrl($tabId)) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';
    if ($tab === 'settings') {
      $this->renderSettingsTab();
    } elseif ($tab === 'deployment') {
      $this->renderDeploymentTab();
    } else {
      $this->renderAppsTab();
    }
    echo '</div>';
  }

  private function renderAppsTab(): void {
    $apps = $this->repository->all();
    echo '<h2>' . esc_html__('Installed applications', 'kornsw-spahost') . '</h2>';
    if (count($apps) === 0) {
      echo '<p>' . esc_html__('No applications found yet. Upload a ZIP below or copy an app folder into:', 'kornsw-spahost') . ' <code>' . esc_html($this->directory->getPath()) . '</code></p>';
    } else {
      echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
      echo '<input type="hidden" name="action" value="kornsw_spahost_save_apps">';
      wp_nonce_field('kornsw_spahost_save_apps');
      echo '<table class="widefat striped"><thead><tr>'
        . '<th>' . esc_html__('Application', 'kornsw-spahost') . '</th>'
        . '<th>' . esc_html__('Enabled', 'kornsw-spahost') . '</th>'
        . '<th>' . esc_html__('Access', 'kornsw-spahost') . '</th>'
        . '<th>' . esc_html__('Roles / capability (restricted)', 'kornsw-spahost') . '</th>'
        . '<th>' . esc_html__('Catalog', 'kornsw-spahost') . '</th>'
         . '<th>' . esc_html__('Offline startup', 'kornsw-spahost') . '</th>'
        . '<th>' . esc_html__('Status', 'kornsw-spahost') . '</th>'
        . '</tr></thead><tbody>';
      foreach ($apps as $app) {
        $override = $this->settings->getAppOverride($app->id);
        $fieldPrefix = 'apps[' . $app->id . ']';
        echo '<tr><td><strong>' . esc_html($app->getName()) . '</strong><br><code>' . esc_html($app->id) . '</code>';
        if ($app->manifest !== null && $app->manifest->version !== null) {
          echo ' &middot; v' . esc_html($app->manifest->version);
        }
        if (BundledDemos::isDemo($app->id) && BundledDemos::canReplace(BundledDemos::compare(BundledDemos::sourceDirectory($app->id), $app->directory)['status'])) {
          echo ' &middot; <a href="#kornsw-spahost-demos">' . esc_html__('Update available', 'kornsw-spahost') . '</a>';
        }
        if ($app->isServable()) {
          $appUrl = $this->urls->getAppUrl($app->id);
          echo '<br><a href="' . esc_url($appUrl) . '" target="_blank" rel="noopener">' . esc_html($appUrl) . '</a>';
        }
        if ($app->manifest && $app->manifest->resourcePackages) {
          echo '<br><a href="'.esc_url($this->pageUrl('apps').'&resourceApp='.rawurlencode($app->id).'#resource-diagnostics').'">Resource diagnostics</a>';
        }
        if ($app->manifest) echo '<br><a href="'.esc_url($this->pageUrl('apps').'&updateApp='.rawurlencode($app->id).'#app-updates').'">GitHub update</a>';
        echo '<input type="hidden" name="' . esc_attr($fieldPrefix . '[present]') . '" value="1"></td>';
        echo '<td><input type="checkbox" name="' . esc_attr($fieldPrefix . '[enabled]') . '" value="1"' . checked((bool)$override['enabled'], true, false) . '></td>';

        $manifestAccess = '-';
        $manifestCatalog = '-';
        if ($app->manifest !== null) {
          $manifestAccess = $app->manifest->access;
          $manifestCatalog = $app->manifest->catalog;
        }
        echo '<td>' . $this->renderSelect($fieldPrefix . '[access]', AppManifest::ACCESS_LEVELS, $override['access'], $manifestAccess) . '</td>';
        $rolesText = '';
        if (is_array($override['roles'])) {
          $rolesText = implode(', ', $override['roles']);
        }
        $capabilityText = '';
        if (is_string($override['capability'])) {
          $capabilityText = $override['capability'];
        }
        $rolesPlaceholder = '';
        $capabilityPlaceholder = '';
        if ($app->manifest !== null) {
          $rolesPlaceholder = implode(', ', $app->manifest->roles);
          $capabilityPlaceholder = (string)$app->manifest->capability;
        }
        echo '<td><input type="text" class="regular-text" style="width:14em" name="' . esc_attr($fieldPrefix . '[roles]') . '" value="' . esc_attr($rolesText) . '" placeholder="' . esc_attr($rolesPlaceholder) . '" title="' . esc_attr__('Comma-separated role slugs, e.g. subscriber, editor', 'kornsw-spahost') . '"><br>'
          . '<input type="text" style="width:14em" name="' . esc_attr($fieldPrefix . '[capability]') . '" value="' . esc_attr($capabilityText) . '" placeholder="' . esc_attr($capabilityPlaceholder) . '" title="' . esc_attr__('Optional capability, e.g. read', 'kornsw-spahost') . '"></td>';
        echo '<td>' . $this->renderSelect($fieldPrefix . '[catalog]', AppManifest::CATALOG_MODES, $override['catalog'], $manifestCatalog) . '</td>';
        echo '<td><label><input type="checkbox" name="' . esc_attr($fieldPrefix . '[offline]') . '" value="1"' . checked($app->offlineRequested, true, false) . '> ' . esc_html__('Enable', 'kornsw-spahost') . '</label><br><small>' . esc_html(\KornSW\SpaHost\Http\OfflineDelivery::eligibility($app) ?? 'Authorized static resources only. Downloaded copies remain usable offline until the next confirmed denial. Soft revoke retains static resources but blocks app launch; use expiring app licenses for stronger limits. Readiness is verified on device.') . '</small></td>';
        echo '<td>';
        if (count($app->errors) > 0) {
          echo '<span style="color:#b32d2e">&#9888; ' . esc_html__('Not served:', 'kornsw-spahost') . '</span><ul style="margin:0;list-style:disc;padding-left:1.2em">';
          foreach ($app->errors as $error) {
            echo '<li>' . esc_html($error) . '</li>';
          }
          echo '</ul>';
        } elseif (!$app->enabled) {
          echo esc_html__('Disabled', 'kornsw-spahost');
        } else {
          echo '<span style="color:#008a20">&#10003; ' . esc_html__('Online', 'kornsw-spahost') . '</span> (' . esc_html($app->access) . ')';
        }
        echo '</td></tr>';
      }
      echo '</tbody></table>';
      echo '<p class="description">' . esc_html__('Empty fields use the values of the app\'s app.json (shown as placeholder / default option).', 'kornsw-spahost') . '</p>';
      submit_button(__('Save applications', 'kornsw-spahost'));
      echo '</form>';

      echo '<h3>' . esc_html__('Remove an application', 'kornsw-spahost') . '</h3>';
      echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js(__('Delete the application folder with all its files? User settings stored by the app are kept.', 'kornsw-spahost')) . '\');">';
      echo '<input type="hidden" name="action" value="kornsw_spahost_delete">';
      wp_nonce_field('kornsw_spahost_delete');
      echo '<select name="appId">';
      foreach ($apps as $app) {
        echo '<option value="' . esc_attr($app->id) . '">' . esc_html($app->id) . '</option>';
      }
      echo '</select> ';
      submit_button(__('Delete application', 'kornsw-spahost'), 'delete', 'submit', false);
      echo '</form>';
    }

    echo '<h2>' . esc_html__('Upload / update an application (ZIP)', 'kornsw-spahost') . '</h2>';
    echo '<p>' . esc_html__('The ZIP contains app.json and the entry HTML file in its root (or in exactly one top-level folder). Server-side code (PHP etc.) and hidden files are rejected.', 'kornsw-spahost') . '</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="kornsw_spahost_upload">';
    wp_nonce_field('kornsw_spahost_upload');
    echo '<input type="file" name="package" accept=".zip,application/zip" required> ';
    echo '<label><input type="checkbox" name="overwrite" value="1"> ' . esc_html__('Replace existing application', 'kornsw-spahost') . '</label>';
    echo '<p class="description">' . esc_html(sprintf(__('Maximum upload size of this server: %s.', 'kornsw-spahost'), size_format(wp_max_upload_size()))) . '</p>';
    submit_button(__('Upload and install', 'kornsw-spahost'));
    echo '</form>';

    $this->renderAppUpdates($apps);
    $this->renderResourceSources($apps);
    $this->renderResourceDiagnostics($apps);
    $this->renderBundledDemos();

    echo '<h2>' . esc_html__('Shortcodes', 'kornsw-spahost') . '</h2>';
    echo '<p><code>[kornsw_spahost_gallery]</code> / <code>[kornsw_spahost_catalog]</code> ' . esc_html__('lists the applications visible to the current visitor.', 'kornsw-spahost') . '<br>'
      . '<code>[kornsw_spahost_launch app="&lt;app-id&gt;" label="Start"]</code> ' . esc_html__('renders a start button (with login when required).', 'kornsw-spahost') . '</p>';
  }

  private function renderSettingsTab(): void {
    $mappingsJson = '';
    $mappings = $this->settings->getEndpointMappings();
    if (count($mappings) > 0) {
      $mappingsJson = (string)wp_json_encode($mappings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $example = '[{"endpointType": "ujmw:MyCompany.Reports.ReportService", "address": "/ujmw/api/reports/", "transport": "ujmw-queue", "apps": ["my-app"]}]';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="kornsw_spahost_save_settings">';
    wp_nonce_field('kornsw_spahost_save_settings');
    echo '<table class="form-table"><tbody>';
    echo '<tr><th scope="row"><label for="kornsw-spahost-route-base">' . esc_html__('Route base', 'kornsw-spahost') . '</label></th><td>'
      . '<code>' . esc_html(home_url('/')) . '</code><input id="kornsw-spahost-route-base" type="text" name="routeBase" value="' . esc_attr($this->settings->getRouteBase()) . '" style="width:10em"><code>/&lt;app-id&gt;/</code>'
      . '<p class="description">' . esc_html__('Changing it changes all app URLs (installed PWAs and bookmarks break).', 'kornsw-spahost') . '</p></td></tr>';
    echo '<tr><th scope="row">' . esc_html__('Unresolved endpoints', 'kornsw-spahost') . '</th><td><select name="unresolvedEndpointStatus">'
      . '<option value="delegate"' . selected($this->settings->getUnresolvedEndpointStatus(), EndpointMappings::STATUS_DELEGATE, false) . '>' . esc_html__('delegate (app may use its configured fallback)', 'kornsw-spahost') . '</option>'
      . '<option value="notFound"' . selected($this->settings->getUnresolvedEndpointStatus(), EndpointMappings::STATUS_NOT_FOUND, false) . '>' . esc_html__('notFound', 'kornsw-spahost') . '</option>'
      . '</select></td></tr>';
    echo '<tr><th scope="row"><label for="kornsw-spahost-mappings">' . esc_html__('Endpoint mappings (JSON)', 'kornsw-spahost') . '</label></th><td>'
      . '<textarea id="kornsw-spahost-mappings" name="endpointMappings" rows="10" class="large-text code" placeholder="' . esc_attr($example) . '">' . esc_textarea($mappingsJson) . '</textarea>'
      . '<p class="description">' . esc_html__('Answers of ResolveEndpoint: endpointType (unchanged Endpoint Discovery expression), address, transport (ujmw-http, ujmw-queue, http, ...), optional infrastructureZone ("*" = all), apps ("*" or list of app ids), metadataJson. A UJMW Queue relay URL can be used as address with transport "ujmw-queue".', 'kornsw-spahost') . '</p></td></tr>';
    echo '</tbody></table>';
    submit_button(__('Save settings', 'kornsw-spahost'));
    echo '</form>';
  }

  private function renderDeploymentTab(): void {
    $protection = $this->protectionCheck->getResult(false);
    $path = $this->directory->getPath();
    $statusTexts = [
      ProtectionCheck::STATUS_PROTECTED => ['#008a20', __('Protected: direct access is blocked.', 'kornsw-spahost')],
      ProtectionCheck::STATUS_OUTSIDE_WEBROOT => ['#008a20', __('Protected: the folder lies outside the web root.', 'kornsw-spahost')],
      ProtectionCheck::STATUS_EXPOSED => ['#b32d2e', __('EXPOSED: files can be downloaded directly, bypassing the access control. Public apps are fine; protected apps are not.', 'kornsw-spahost')],
      ProtectionCheck::STATUS_UNKNOWN => ['#996800', __('Unknown: the self-test could not run.', 'kornsw-spahost')],
    ];
    $statusText = $statusTexts[$protection['status']] ?? $statusTexts[ProtectionCheck::STATUS_UNKNOWN];

    echo '<h2>' . esc_html__('Status', 'kornsw-spahost') . '</h2><table class="widefat striped" style="max-width:60em"><tbody>';
    echo '<tr><th>' . esc_html__('Applications folder', 'kornsw-spahost') . '</th><td><code>' . esc_html($path) . '</code>';
    if (is_dir($path) && wp_is_writable($path)) {
      echo ' &middot; ' . esc_html__('writable', 'kornsw-spahost');
    } else {
      echo ' &middot; <span style="color:#b32d2e">' . esc_html__('not writable (ZIP upload unavailable)', 'kornsw-spahost') . '</span>';
    }
    echo '</td></tr>';
    echo '<tr><th>' . esc_html__('Direct access protection', 'kornsw-spahost') . '</th><td><span style="color:' . esc_attr($statusText[0]) . '">' . esc_html($statusText[1]) . '</span><br><small>'
      . esc_html($protection['detail'] . ' (' . $protection['checkedUtc'] . ')') . '</small> '
      . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">'
      . '<input type="hidden" name="action" value="kornsw_spahost_recheck">' . wp_nonce_field('kornsw_spahost_recheck', '_wpnonce', true, false)
      . '<button type="submit" class="button button-small">' . esc_html__('Check again', 'kornsw-spahost') . '</button></form></td></tr>';
    $permalinksOk = (string)get_option('permalink_structure') !== '';
    echo '<tr><th>' . esc_html__('Pretty permalinks', 'kornsw-spahost') . '</th><td>';
    if ($permalinksOk) {
      echo '<span style="color:#008a20">' . esc_html__('on', 'kornsw-spahost') . '</span>';
    } else {
      echo '<span style="color:#b32d2e">' . esc_html__('off - app URLs will not work.', 'kornsw-spahost') . '</span> <a href="' . esc_url(admin_url('options-permalink.php')) . '">' . esc_html__('Settings > Permalinks', 'kornsw-spahost') . '</a>';
    }
    echo '</td></tr>';
    echo '<tr><th>' . esc_html__('PHP zip extension', 'kornsw-spahost') . '</th><td>';
    if (class_exists(\ZipArchive::class)) {
      echo esc_html__('available', 'kornsw-spahost');
    } else {
      echo esc_html__('missing - use FTP/SFTP deployment', 'kornsw-spahost');
    }
    echo '</td></tr>';
    echo '<tr><th>' . esc_html__('App URL pattern', 'kornsw-spahost') . '</th><td><code>' . esc_html(home_url('/' . $this->settings->getRouteBase() . '/<app-id>/')) . '</code></td></tr>';
    echo '</tbody></table>';

    echo '<h2>' . esc_html__('Deploying an application', 'kornsw-spahost') . '</h2><ol>';
    echo '<li>' . esc_html__('Build the app with relative asset paths (e.g. Vite base "./"), so it runs below any URL.', 'kornsw-spahost') . '</li>';
    echo '<li>' . esc_html__('Put an app.json next to index.html (see doc/app-manifest.md in the plugin repository).', 'kornsw-spahost') . '</li>';
    echo '<li>' . esc_html__('Either upload the build folder as ZIP on the Applications tab, or copy it via FTP/SFTP to', 'kornsw-spahost') . ' <code>' . esc_html($path) . '/&lt;app-id&gt;/</code>.</li>';
    echo '<li>' . esc_html__('Open the app URL; adjust access and catalog visibility on the Applications tab if needed.', 'kornsw-spahost') . '</li></ol>';

    echo '<h2>' . esc_html__('nginx', 'kornsw-spahost') . '</h2><p>' . esc_html__('nginx ignores .htaccess. Block the folder in the server block (or set KORNSW_SPAHOST_APPS_DIR in wp-config.php to a folder outside the web root):', 'kornsw-spahost') . '</p>';
    echo '<pre style="background:#f6f7f7;padding:1em;max-width:60em">location ^~ /wp-content/applications/ {
    deny all;
    return 404;
}</pre>';
    echo '<p>' . esc_html__('Outside the web root (wp-config.php, before "That\'s all, stop editing"):', 'kornsw-spahost') . '</p>';
    echo '<pre style="background:#f6f7f7;padding:1em;max-width:60em">define(\'KORNSW_SPAHOST_APPS_DIR\', \'/home/&lt;account&gt;/spa-applications\');</pre>';
  }

  /**
   * Saves the per-app overrides.
   */
  public function handleSaveApps(): void {
    $this->guard('kornsw_spahost_save_apps');
    $posted = $_POST['apps'] ?? [];
    if (!is_array($posted)) {
      $posted = [];
    }
    $posted = wp_unslash($posted);
    $count = 0;
    foreach ($this->repository->all() as $app) {
      if (!isset($posted[$app->id]) || !is_array($posted[$app->id])) {
        continue;
      }
      $row = $posted[$app->id];
      $access = self::readOptional($row, 'access');
      $catalog = self::readOptional($row, 'catalog');
      $capability = self::readOptional($row, 'capability');
      if ($capability !== null) {
        $capability = sanitize_key($capability);
      }
      $roles = null;
      $rolesText = self::readOptional($row, 'roles');
      if ($rolesText !== null) {
        $roles = array_values(array_filter(array_map('sanitize_key', explode(',', $rolesText)), static fn (string $role): bool => $role !== ''));
      }
      $this->settings->saveAppOverride($app->id, isset($row['enabled']) && $row['enabled'] === '1', $access, $roles, $capability, $catalog, ($row['offline'] ?? '') === '1');
      $count++;
    }
    $this->redirectWithNotice('apps', 'success', sprintf(__('%d application(s) saved.', 'kornsw-spahost'), $count));
  }

  /**
   * Table of bundled demo games with one-click install, update (newer bundled version) or repair (same version, files differ).
   */
  private function renderBundledDemos(): void {
    echo '<h2 id="kornsw-spahost-demos">' . esc_html__('Bundled demo games', 'kornsw-spahost') . '</h2>';
    echo '<p>' . esc_html__('Free, self-contained demos shipped with this plugin. Install adds a demo (hidden from the catalog initially). Update replaces the files of an installed demo with the newer bundled version in one step; app settings, access overrides and the players\' local save data are kept.', 'kornsw-spahost') . '</p>';
    echo '<table class="widefat striped" style="max-width:60em"><thead><tr>'
      . '<th>' . esc_html__('Demo', 'kornsw-spahost') . '</th>'
      . '<th>' . esc_html__('Bundled', 'kornsw-spahost') . '</th>'
      . '<th>' . esc_html__('Installed', 'kornsw-spahost') . '</th>'
      . '<th>' . esc_html__('Status', 'kornsw-spahost') . '</th>'
      . '<th></th></tr></thead><tbody>';
    foreach (BundledDemos::DEMOS as $id => $label) {
      $state = BundledDemos::compare(BundledDemos::sourceDirectory($id), $this->directory->getPath() . '/' . $id);
      $button = null;
      switch ($state['status']) {
        case BundledDemos::STATUS_NOT_INSTALLED:
          $status = __('Not installed', 'kornsw-spahost');
          $button = __('Install', 'kornsw-spahost');
          break;
        case BundledDemos::STATUS_UPDATE:
          $status = __('Update available', 'kornsw-spahost');
          $button = sprintf(__('Update to v%s', 'kornsw-spahost'), (string)$state['bundledVersion']);
          break;
        case BundledDemos::STATUS_REPAIR:
          $status = sprintf(__('Same version, but %d file(s) missing or changed', 'kornsw-spahost'), count($state['changedFiles']));
          $button = __('Repair (reinstall bundled files)', 'kornsw-spahost');
          break;
        case BundledDemos::STATUS_NEWER:
          $status = __('Installed copy is newer - left unchanged', 'kornsw-spahost');
          break;
        default:
          $status = __('Up to date', 'kornsw-spahost');
      }
      echo '<tr><td><strong>' . esc_html($label) . '</strong><br><code>' . esc_html($id) . '</code></td>'
        . '<td>' . esc_html($state['bundledVersion'] !== null ? 'v' . $state['bundledVersion'] : '-') . '</td>'
        . '<td>' . esc_html($state['installedVersion'] !== null ? 'v' . $state['installedVersion'] : '-') . '</td>'
        . '<td>' . esc_html($status) . '</td><td>';
      if ($button !== null) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0">';
        echo '<input type="hidden" name="action" value="kornsw_spahost_install_demo">';
        echo '<input type="hidden" name="demo" value="' . esc_attr($id) . '">';
        wp_nonce_field('kornsw_spahost_install_demo');
        submit_button($button, $state['status'] === BundledDemos::STATUS_NOT_INSTALLED ? 'secondary' : 'primary', 'submit', false);
        echo '</form>';
      }
      echo '</td></tr>';
    }
    echo '</tbody></table>';
  }

  /**
   * Installs, updates or repairs an allowlisted bundled demo through the regular ZIP installer.
   * Replacing an installed copy is only allowed when the bundled version is newer or the bundled files differ.
   */
  public function handleInstallDemo(): void {
    $this->guard('kornsw_spahost_install_demo');
    $demo = sanitize_key(wp_unslash((string)($_POST['demo'] ?? '')));
    if (!BundledDemos::isDemo($demo)) {
      $this->redirectWithNotice('apps', 'error', __('Unknown demo game.', 'kornsw-spahost'));
    }
    if (!class_exists(\ZipArchive::class)) {
      $this->redirectWithNotice('apps', 'error', __('The PHP zip extension is required.', 'kornsw-spahost'));
    }
    $source = BundledDemos::sourceDirectory($demo);
    $state = BundledDemos::compare($source, $this->directory->getPath() . '/' . $demo);
    if ($state['status'] === BundledDemos::STATUS_CURRENT) {
      $this->redirectWithNotice('apps', 'success', __('The demo is already up to date.', 'kornsw-spahost'));
    }
    if ($state['status'] === BundledDemos::STATUS_NEWER) {
      $this->redirectWithNotice('apps', 'error', __('The installed copy is newer than the bundled demo and was not changed.', 'kornsw-spahost'));
    }
    $replace = BundledDemos::canReplace($state['status']);
    $temporary = wp_tempnam($demo . '.zip');
    if (!$temporary) {
      $this->redirectWithNotice('apps', 'error', __('Cannot create temporary package.', 'kornsw-spahost'));
    }
    $result = ['appId' => null, 'errors' => ['Cannot create demo package.']];
    try {
      $zip = new \ZipArchive();
      if ($zip->open($temporary, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
        // Package every file of the demo folder (not a fixed list), so multi-file demos stay complete.
        $files = BundledDemos::files($source);
        $complete = in_array('app.json', $files, true);
        foreach ($files as $name) {
          if (!$zip->addFile($source . '/' . $name, $name)) {
            $complete = false;
          }
        }
        $closed = $zip->close();
        if ($complete && $closed) {
          $result = $this->installer->installFromZip($temporary, $demo . '.zip', $replace);
        }
      }
    } finally {
      if (is_file($temporary)) {
        unlink($temporary);
      }
    }
    $this->repository->reset();
    if (count($result['errors']) > 0) {
      $this->redirectWithNotice('apps', 'error', implode(' ', $result['errors']));
    }
    $appUrl = $this->urls->getAppUrl((string)$result['appId']);
    if ($state['status'] === BundledDemos::STATUS_UPDATE) {
      $this->redirectWithNotice('apps', 'success', sprintf(__('Demo updated to v%1$s: %2$s', 'kornsw-spahost'), (string)$state['bundledVersion'], $appUrl));
    }
    if ($state['status'] === BundledDemos::STATUS_REPAIR) {
      $this->redirectWithNotice('apps', 'success', sprintf(__('Demo repaired: %s', 'kornsw-spahost'), $appUrl));
    }
    $this->redirectWithNotice('apps', 'success', sprintf(__('Demo installed: %s', 'kornsw-spahost'), $appUrl));
  }

  /**
   * Installs an uploaded ZIP.
   */

  private function renderResourceDiagnostics(array $apps): void {
    $id=sanitize_key(wp_unslash((string)($_GET['resourceApp']??'')));
    $app=$apps[$id]??null;
    if(!$app||!$app->manifest||!$app->manifest->resourcePackages)return;
    $d=ResourceDiagnostics::snapshot($app,$this->directory);
    echo '<section id="resource-diagnostics"><h2>Resource diagnostics: '.esc_html($id).'</h2>';
    echo '<p>Server cache: '.esc_html((string)$d['readyChunks']).' / '.esc_html((string)$d['totalChunks']).' chunks; '.esc_html(size_format($d['readyBytes'])).' / '.esc_html(size_format($d['totalBytes'])).'. Browser offline readiness is separate.</p>';
    echo '<p>Repository: '.esc_html($d['repository']??'Not configured').' | Token: '.($d['tokenConfigured']?'Configured (not yet verified)':'Missing').' | Protection: '.esc_html($d['protection']).' | Storage writable: '.($d['storageWritable']?'Yes':'No').' | ZIP: '.($d['zipAvailable']?'Yes':'No').'</p>';
    if($d['lastTest'])echo '<p><strong>Last explicit test: '.esc_html($d['lastTest']['code']).'</strong> '.esc_html($d['lastTest']['detail']).'</p>';
    echo '<p>Test one chunk using the production download path. This may download and cache that chunk. No credentials appear in this report.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_resource_test"><input type="hidden" name="appId" value="'.esc_attr($id).'">';
    wp_nonce_field('kornsw_spahost_resource_test');
    echo '<label>Package / chunk <select name="chunk">';
    foreach($d['chunks'] as $c)echo '<option value="'.esc_attr($c['package'].':'.$c['index']).'">'.esc_html($c['asset'].' — '.$c['state'].' — '.size_format($c['bytes'])).'</option>';
    echo '</select></label>';
    submit_button('Test selected resource chunk');
    echo '</form><details><summary>Copyable diagnostic report (JSON)</summary><textarea readonly rows="18" style="width:100%">'.esc_textarea((string)wp_json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</textarea></details></section>';
  }

  public function handleResourceTest(): void {
    $this->guard('kornsw_spahost_resource_test');
    $id=sanitize_key(wp_unslash((string)($_POST['appId']??'')));
    $app=$this->repository->find($id);
    $chunk=wp_unslash((string)($_POST['chunk']??''));
    if(!$app||!preg_match('/^([a-z0-9-]+):([0-9]{1,3})$/D',$chunk,$m))wp_die('Invalid resource test.',400);
    try {ResourceDiagnostics::test($app,$m[1],(int)$m[2]);}catch(\Throwable $e){wp_die('Invalid resource test.',400);}
    wp_safe_redirect($this->pageUrl('apps').'&resourceApp='.rawurlencode($id).'#resource-diagnostics');exit;
  }

  private function renderAppUpdates(array $apps): void {
    $id=sanitize_key(wp_unslash((string)($_GET['updateApp']??'')));
    $app=$apps[$id]??null;
    if(!$app||!$app->manifest)return;
    $c=\KornSW\SpaHost\Apps\GitHubAppUpdates::config($id);
    $shared=\KornSW\SpaHost\Apps\ResourcePackages::binding($id);
    $mode=$c['mode']??'off';
    echo '<section id="app-updates"><h2>GitHub application update: '.esc_html($id).'</h2><p>Installed version: '.esc_html($app->manifest->version??'unknown').'. Updates require explicit administrator authorization; resource cache and app overrides are retained.</p>';
    $last=get_transient('kornsw_spahost_update_'.get_current_user_id().'_'.$id);
    if(is_array($last))echo '<p><strong>'.esc_html($last['message']).'</strong></p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_app_update"><input type="hidden" name="appId" value="'.esc_attr($id).'">';
    wp_nonce_field('kornsw_spahost_app_update');
    echo '<p><label>Update source <select name="mode">';
    foreach(['off'=>'Disabled','shared'=>'Reuse existing resource source','separate'=>'Separate GitHub repository'] as $k=>$label){
      if($k==='shared'&&!isset($shared['repository']))continue;
      echo '<option value="'.esc_attr($k).'"'.selected($mode,$k,false).'>'.esc_html($label).'</option>';
    }
    echo '</select></label></p><p><label>Separate repository <input name="repository" value="'.esc_attr($c['repository']??'').'" placeholder="owner/repository"></label></p><p><label>Read token <input name="token" type="password" autocomplete="new-password" placeholder="Leave blank to keep; optional for public repository"></label></p>';
    echo '<button class="button" name="operation" value="save">Save update source</button> ';
    if($mode!=='off')echo '<button class="button" name="operation" value="check">Check for update</button> <button class="button button-primary" name="operation" value="install">Update application</button>';
    echo '</form></section>';
  }

  public function handleAppUpdate(): void {
    $this->guard('kornsw_spahost_app_update');
    $id=sanitize_key(wp_unslash((string)($_POST['appId']??'')));
    $app=$this->repository->find($id);
    if(!$app||!$app->manifest)wp_die('Invalid application.',400);
    $op=(string)($_POST['operation']??'');
    try{
      $u=\KornSW\SpaHost\Apps\GitHubAppUpdates::class;
      if($op==='save'){
        $u::save($id,(string)($_POST['mode']??''),trim(wp_unslash((string)($_POST['repository']??''))),trim(wp_unslash((string)($_POST['token']??''))));
        $message='Update source saved.';
      }elseif($op==='check'||$op==='install'){
        $d=$op==='check'?$u::inspect($app):$u::install($app,$this->installer,$this->directory);
        $message=$d['available']?($op==='check'?'Update available: ':'Application updated to ').$d['version'].' ('.size_format($d['bytes']).')':'Already current; no update installed.';
      }else throw new \RuntimeException('AU_CONFIG');
    }catch(\Throwable $e){
      $message=preg_match('/^AU_[A-Z_0-9]+/',$e->getMessage(),$m)?$m[0]:'AU_INTERNAL';
      if($message==='AU_INSTALL')$message=$e->getMessage();
    }
    set_transient('kornsw_spahost_update_'.get_current_user_id().'_'.$id,['message'=>$message],600);
    wp_safe_redirect($this->pageUrl('apps').'&updateApp='.rawurlencode($id).'#app-updates');exit;
  }

  private function renderResourceSources(array $apps): void {
    foreach ($apps as $app) {
      if (!$app->manifest || !$app->manifest->resourcePackages) continue;
      $binding=\KornSW\SpaHost\Apps\ResourcePackages::binding($app->id);
      echo '<h2>External resource source: '.esc_html($app->id).'</h2><p><a href="'.esc_url($this->pageUrl('apps').'&resourceApp='.rawurlencode($app->id).'#resource-diagnostics').'">Resource diagnostics</a></p>';
      echo '<p>Private GitHub repository, fine-grained token with Contents: Read only. Token is stored server-side in the WordPress database (not encrypted); never shipped to browsers. Approve only trusted packages.</p>';
      echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
      echo '<input type="hidden" name="action" value="kornsw_spahost_resource_source"><input type="hidden" name="appId" value="'.esc_attr($app->id).'">';
      wp_nonce_field('kornsw_spahost_resource_source');
      echo '<p><label>Repository <input name="repository" type="text" class="regular-text" value="'.esc_attr($binding['repository']??'').'" placeholder="owner/repository"></label></p>';
      echo '<p><label>Read token <input name="token" type="password" autocomplete="new-password" class="regular-text" placeholder="'.(isset($binding['token'])?'Configured; leave blank to keep':'Not configured').'"></label></p>';
      echo '<p><label><input type="checkbox" name="clear" value="1"> Remove stored credentials</label></p>';
      submit_button('Save resource source');
      echo '</form>';
    }
  }

  public function handleResourceSource(): void {
    $this->guard('kornsw_spahost_resource_source');
    $id=sanitize_key(wp_unslash((string)($_POST['appId']??'')));
    $app=$this->repository->find($id);
    if (!$app || !$app->manifest || !$app->manifest->resourcePackages) $this->redirectWithNotice('apps','error','No resource package declared.');
    try {
      \KornSW\SpaHost\Apps\ResourcePackages::saveBinding($id,trim(wp_unslash((string)($_POST['repository']??''))),trim(wp_unslash((string)($_POST['token']??''))),($_POST['clear']??'')==='1');
    } catch (\Throwable $e) { $this->redirectWithNotice('apps','error',$e->getMessage()); }
    $this->redirectWithNotice('apps','success','Resource source saved. Open the protected application to fetch resources.');
  }

  public function handleUpload(): void {
    $this->guard('kornsw_spahost_upload');
    $file = $_FILES['package'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
      $this->redirectWithNotice('apps', 'error', __('The upload failed (no file or file larger than the server limit).', 'kornsw-spahost'));
    }
    $overwrite = isset($_POST['overwrite']) && $_POST['overwrite'] === '1';
    $result = $this->installer->installFromZip((string)$file['tmp_name'], sanitize_file_name((string)$file['name']), $overwrite);
    $this->repository->reset();
    if (count($result['errors']) > 0) {
      $this->redirectWithNotice('apps', 'error', __('The application was not installed:', 'kornsw-spahost') . ' ' . implode(' ', $result['errors']));
    }
    $appUrl = $this->urls->getAppUrl((string)$result['appId']);
    $this->redirectWithNotice('apps', 'success', sprintf(__('Application "%1$s" installed: %2$s', 'kornsw-spahost'), (string)$result['appId'], $appUrl));
  }

  /**
   * Deletes an application folder.
   */
  public function handleDelete(): void {
    $this->guard('kornsw_spahost_delete');
    $appId = sanitize_key(wp_unslash((string)($_POST['appId'] ?? '')));
    $error = $this->installer->delete($appId);
    if ($error !== null) {
      $this->redirectWithNotice('apps', 'error', $error);
    }
    $this->redirectWithNotice('apps', 'success', sprintf(__('Application "%s" deleted.', 'kornsw-spahost'), $appId));
  }

  /**
   * Saves the general settings.
   */
  public function handleSaveSettings(): void {
    $this->guard('kornsw_spahost_save_settings');
    $routeBase = strtolower(trim(wp_unslash((string)($_POST['routeBase'] ?? '')), " /\t\n\r"));
    if (!Settings::isValidRouteBase($routeBase)) {
      $this->redirectWithNotice('settings', 'error', __('Invalid route base (lower case letters, digits, "-", up to three segments separated by "/").', 'kornsw-spahost'));
    }
    $unresolved = EndpointMappings::STATUS_DELEGATE;
    if (($_POST['unresolvedEndpointStatus'] ?? '') === EndpointMappings::STATUS_NOT_FOUND) {
      $unresolved = EndpointMappings::STATUS_NOT_FOUND;
    }
    $errors = [];
    $mappings = EndpointMappings::parse(wp_unslash((string)($_POST['endpointMappings'] ?? '')), $errors);
    if (count($errors) > 0) {
      $this->redirectWithNotice('settings', 'error', __('Endpoint mappings not saved:', 'kornsw-spahost') . ' ' . implode(' ', $errors));
    }
    $this->settings->saveGeneral($routeBase, $unresolved, $mappings);
    $this->redirectWithNotice('settings', 'success', __('Settings saved.', 'kornsw-spahost'));
  }

  /**
   * Re-runs the protection check.
   */
  public function handleRecheck(): void {
    $this->guard('kornsw_spahost_recheck');
    $this->protectionCheck->getResult(true);
    $this->redirectWithNotice('deployment', 'success', __('Protection check repeated.', 'kornsw-spahost'));
  }

  private function guard(string $nonceAction): void {
    if (!current_user_can(self::CAPABILITY)) {
      wp_die(esc_html__('You are not allowed to do this.', 'kornsw-spahost'), 403);
    }
    check_admin_referer($nonceAction);
  }

  /**
   * Stores a notice for the current user and redirects back to the tab (never returns).
   */
  private function redirectWithNotice(string $tab, string $type, string $message): never {
    set_transient(self::NOTICE_TRANSIENT_PREFIX . get_current_user_id(), ['type' => $type, 'message' => $message], 120);
    wp_safe_redirect($this->pageUrl($tab));
    exit;
  }

  private function renderNotice(): void {
    $key = self::NOTICE_TRANSIENT_PREFIX . get_current_user_id();
    $notice = get_transient($key);
    if (!is_array($notice)) {
      return;
    }
    delete_transient($key);
    $class = 'notice-success';
    if (($notice['type'] ?? '') === 'error') {
      $class = 'notice-error';
    }
    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html((string)($notice['message'] ?? '')) . '</p></div>';
  }

  /**
   * Select with an empty option "(app.json: <value>)" followed by the allowed values.
   *
   * @param list<string> $values
   */
  private function renderSelect(string $name, array $values, mixed $current, string $manifestValue): string {
    $html = '<select name="' . esc_attr($name) . '"><option value="">' . esc_html(sprintf(__('(app.json: %s)', 'kornsw-spahost'), $manifestValue)) . '</option>';
    foreach ($values as $value) {
      $html .= '<option value="' . esc_attr($value) . '"' . selected($current, $value, false) . '>' . esc_html($value) . '</option>';
    }
    return $html . '</select>';
  }

  /**
   * @param array<string, mixed> $row
   */
  private static function readOptional(array $row, string $name): ?string {
    $value = $row[$name] ?? null;
    if (!is_string($value)) {
      return null;
    }
    $value = trim(sanitize_text_field($value));
    if ($value === '') {
      return null;
    }
    return $value;
  }

  private function pageUrl(string $tab): string {
    return admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=' . $tab);
  }

}
