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

  private function appDetailUrl(string $id): string {
    return $this->pageUrl('apps').'&app='.rawurlencode($id);
  }

  private function renderAppsTab(): void {
    $apps=$this->repository->all();
    echo '<style>.ks-apps{max-width:100%;min-width:0}.ks-apps *{box-sizing:border-box}.ks-apps .ks-actions{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}.ks-apps .ks-panel{background:white;border:1px solid #dcdcde;padding:16px;margin:12px 0;max-width:760px;overflow-wrap:anywhere}.ks-apps label.ks-field{display:block;margin:12px 0}.ks-apps .ks-field input:not([type=checkbox]),.ks-apps .ks-field select{display:block;width:100%;max-width:420px}.ks-apps select,.ks-apps input,.ks-apps textarea{max-width:100%}.ks-apps .ks-list{width:100%;table-layout:fixed}.ks-apps .ks-list td{vertical-align:middle;overflow-wrap:anywhere}.ks-apps .ks-meta{color:#646970;font-size:12px}.ks-apps .ks-mobile{display:none}.ks-apps .ks-list .button{white-space:nowrap}.ks-apps .ks-status{font-weight:600}.ks-apps details>summary{cursor:pointer;font-weight:600}.ks-apps .ks-demo{padding:10px 0;border-bottom:1px solid #eee}@media(max-width:782px){.ks-apps .ks-desktop{display:none}.ks-apps .ks-mobile{display:block}.ks-apps .ks-list th:first-child{width:70%!important}.ks-apps .ks-list td{padding:10px 8px}.ks-apps .ks-panel{padding:12px}.ks-apps .ks-list .button{min-height:36px}}</style>';
    echo '<div class="ks-apps">';
    $id=sanitize_key(wp_unslash((string)($_GET['app']??$_GET['resourceApp']??$_GET['updateApp']??'')));
    if($id!==''&&isset($apps[$id])) {
      $this->renderAppDetail($apps[$id]); echo '</div>';return;
    }
    echo '<div class="ks-actions"><a class="button button-primary" href="'.esc_url($this->pageUrl('apps').'&view=upload').'">Upload application</a><a class="button" href="'.esc_url($this->pageUrl('apps').'&view=demos').'">Install demo</a></div>';
    $view=(string)($_GET['view']??'');
    if($view==='upload'){$this->renderUploadPanel();echo '</div>';return;}
    if($view==='demos'){$this->renderBundledDemos();echo '</div>';return;}
    echo '<h2>Installed applications</h2>';
    if(!$apps){echo '<p>No applications installed.</p></div>';return;}
    echo '<table class="widefat striped ks-list"><thead><tr><th style="width:34%">Application</th><th class="ks-desktop">Access</th><th class="ks-desktop">Offline</th><th class="ks-desktop">Status</th><th style="width:100px"></th></tr></thead><tbody>';
    foreach($apps as $app){
      $status=$app->errors?'Invalid':($app->enabled?'Online':'Disabled');
      $offline=$app->offlineRequested?'Enabled':'Off';
      $url=$this->appDetailUrl($app->id);
      echo '<tr><td><strong><a href="'.esc_url($url).'">'.esc_html($app->getName()).'</a></strong><div class="ks-meta">'.esc_html($app->id.($app->manifest?->version?' · v'.$app->manifest->version:'')).'</div>';
      echo '<div class="ks-mobile ks-meta">'.esc_html($app->access.' · Offline '.$offline.' · '.$status).'</div></td>';
      echo '<td class="ks-desktop">'.esc_html($app->access).'</td><td class="ks-desktop">'.esc_html($offline).'</td><td class="ks-desktop ks-status">'.esc_html($status).'</td><td><a class="button" href="'.esc_url($url).'">Details</a></td></tr>';
    }
    echo '</tbody></table></div>';
  }

  private function renderUploadPanel(): void {
    echo '<div class="ks-panel"><h2>Upload / replace application</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_upload">';
    wp_nonce_field('kornsw_spahost_upload');
    echo '<p><input type="file" name="package" accept=".zip,application/zip" required></p><p><label><input type="checkbox" name="overwrite" value="1"> Replace existing application</label></p><p class="description">ZIP with app.json and entry HTML. Maximum upload: '.esc_html(size_format(wp_max_upload_size())).'</p>';
    submit_button('Upload and install');echo '</form><a href="'.esc_url($this->pageUrl('apps')).'">Back to applications</a></div>';
  }

  private function renderAppDetail(\KornSW\SpaHost\Apps\HostedApp $app): void {
    echo '<p><a href="'.esc_url($this->pageUrl('apps')).'">← Applications</a></p><h2>'.esc_html($app->getName()).'</h2><p class="ks-meta">'.esc_html($app->id.' · v'.($app->manifest?->version??'unknown')).'</p>';
    if($app->isServable())echo '<p><a class="button" target="_blank" rel="noopener" href="'.esc_url($this->urls->getAppUrl($app->id)).'">Open application</a></p>';
    foreach($app->errors as $error)echo '<p class="notice notice-error">'.esc_html($error).'</p>';
    $o=$this->settings->getAppOverride($app->id);$m=$app->manifest;$f='apps['.$app->id.']';
    echo '<section class="ks-panel"><h3>Application settings</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_save_apps"><input type="hidden" name="detailApp" value="'.esc_attr($app->id).'">';
    wp_nonce_field('kornsw_spahost_save_apps');
    echo '<input type="hidden" name="'.esc_attr($f.'[present]').'" value="1"><p><label><input type="checkbox" name="'.esc_attr($f.'[enabled]').'" value="1"'.checked((bool)$o['enabled'],true,false).'> Enabled</label></p>';
    echo '<label class="ks-field">Access '.$this->renderSelect($f.'[access]',AppManifest::ACCESS_LEVELS,$o['access'],$m?->access??'admin').'</label>';
    echo '<label class="ks-field">Roles (comma-separated)<input name="'.esc_attr($f.'[roles]').'" value="'.esc_attr(is_array($o['roles'])?implode(', ',$o['roles']):'').'" placeholder="'.esc_attr(implode(', ',$m?->roles??[])).'"></label>';
    echo '<label class="ks-field">Capability<input name="'.esc_attr($f.'[capability]').'" value="'.esc_attr((string)$o['capability']).'" placeholder="'.esc_attr((string)$m?->capability).'"></label>';
    echo '<label class="ks-field">Catalog '.$this->renderSelect($f.'[catalog]',AppManifest::CATALOG_MODES,$o['catalog'],$m?->catalog??'hidden').'</label>';
    echo '<p><label><input type="checkbox" name="'.esc_attr($f.'[offline]').'" value="1"'.checked($app->offlineRequested,true,false).'> Enable offline startup</label></p><p class="description">'.esc_html(\KornSW\SpaHost\Http\OfflineDelivery::eligibility($app)??'Authorized static files remain on the device; readiness is verified on the device.').'</p>';
    submit_button('Save application settings');echo '</form></section>';
    if($m)$this->renderUnifiedGitHub($app);
    if($m&&$m->resourcePackages){echo '<details class="ks-panel"><summary>Resource diagnostics</summary>';$this->renderResourceDiagnostics([$app->id=>$app],$app->id);echo '</details>';}
    echo '<details class="ks-panel"><summary>Remove application</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" onsubmit="return confirm(\'Delete application files?\');"><input type="hidden" name="action" value="kornsw_spahost_delete"><input type="hidden" name="appId" value="'.esc_attr($app->id).'">';
    wp_nonce_field('kornsw_spahost_delete');submit_button('Delete application','delete');echo '</form></details>';
  }

  private function renderUnifiedGitHub(\KornSW\SpaHost\Apps\HostedApp $app): void {
    $id=$app->id;$u=\KornSW\SpaHost\Apps\GitHubAppUpdates::class;$b=$u::unifiedSource($id);$enabled=$u::enabled($id);
    echo '<section class="ks-panel" id="app-updates"><h3>GitHub source</h3><p class="description">Optional shared source for external resources and application releases. Contents: Read-only token; stored on the server.</p>';
    $last=get_transient('kornsw_spahost_update_'.get_current_user_id().'_'.$id);
    if(is_array($last))echo '<p><strong>'.esc_html($last['message']).'</strong></p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_app_update"><input type="hidden" name="appId" value="'.esc_attr($id).'">';
    wp_nonce_field('kornsw_spahost_app_update');
    echo '<label class="ks-field">Repository<input name="repository" value="'.esc_attr($b['repository']??'').'" placeholder="owner/repository"></label><label class="ks-field">Read token<input name="token" type="password" autocomplete="new-password" placeholder="'.(!empty($b['token'])?'Configured; leave blank to keep':'Optional for public repository').'"></label>';
    echo '<p><label><input type="checkbox" name="enableUpdates" value="1"'.checked($enabled,true,false).'> Enable application updates from this repository</label></p><p><label><input type="checkbox" name="clear" value="1"> Remove GitHub source and disable updates</label></p>';
    echo '<button class="button button-primary" name="operation" value="save">Save GitHub source</button></form>';
    if(isset($b['repository'])){
      echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="ks-actions"><input type="hidden" name="action" value="kornsw_spahost_app_update"><input type="hidden" name="appId" value="'.esc_attr($id).'">';
      wp_nonce_field('kornsw_spahost_app_update');
      echo '<button class="button" name="operation" value="probe">Check repository / release</button>';
      if($enabled)echo '<button class="button button-primary" name="operation" value="install">Update application</button>';
      echo '</form>';
    }
    echo '</section>';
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
    $detail=sanitize_key(wp_unslash((string)($_POST['detailApp']??'')));
    if($detail!==''&&$this->repository->find($detail)){set_transient(self::NOTICE_TRANSIENT_PREFIX.get_current_user_id(),['type'=>'success','message'=>'Application settings saved.'],120);wp_safe_redirect($this->appDetailUrl($detail));exit;}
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

  private function renderResourceDiagnostics(array $apps, string $id): void {
    $app=$apps[$id]??null;
    if(!$app||!$app->manifest||!$app->manifest->resourcePackages)return;
    $d=ResourceDiagnostics::snapshot($app,$this->directory);
    echo '<section id="resource-diagnostics">';
    echo '<p>Server cache: '.esc_html((string)$d['readyChunks']).' / '.esc_html((string)$d['totalChunks']).' chunks; '.esc_html(size_format($d['readyBytes'])).' / '.esc_html(size_format($d['totalBytes'])).'. Browser offline readiness is separate.</p>';
    echo '<p>Repository: '.esc_html($d['repository']??'Not configured').' | Token: '.($d['tokenConfigured']?'Configured (not yet verified)':'Missing').' | Protection: '.esc_html($d['protection']).' | Storage writable: '.($d['storageWritable']?'Yes':'No').' | ZIP: '.($d['zipAvailable']?'Yes':'No').'</p>';
    if($d['lastTest'])echo '<p><strong>Last explicit test: '.esc_html($d['lastTest']['code']).'</strong> '.esc_html($d['lastTest']['detail']).'</p>';
    echo '<p>Test one chunk using the production download path. This may download and cache that chunk. No credentials appear in this report.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kornsw_spahost_resource_test"><input type="hidden" name="appId" value="'.esc_attr($id).'">';
    wp_nonce_field('kornsw_spahost_resource_test');
    echo '<label class="ks-field">Package / chunk <select name="chunk">';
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
    wp_safe_redirect($this->appDetailUrl($id).'#resource-diagnostics');exit;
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
        $u::saveUnified($id,trim(wp_unslash((string)($_POST['repository']??''))),trim(wp_unslash((string)($_POST['token']??''))),($_POST['enableUpdates']??'')==='1',($_POST['clear']??'')==='1');
        $message='GitHub source saved.';
      }elseif($op==='probe'||$op==='check'){
        $d=$u::probe($app);
        $message=$d['message'];
      }elseif($op==='install'){
        $d=$u::install($app,$this->installer,$this->directory);
        $message=$d['available']?'Application updated to '.$d['version']:'Already current.';
      }else throw new \RuntimeException('AU_CONFIG');
    }catch(\Throwable $e){
      $code=preg_match('/^AU_[A-Z_0-9]+/',$e->getMessage(),$m)?$m[0]:'AU_INTERNAL';
      $message=$code==='AU_INSTALL'?$e->getMessage():\KornSW\SpaHost\Apps\GitHubAppUpdates::explain($code);
    }
    set_transient('kornsw_spahost_update_'.get_current_user_id().'_'.$id,['message'=>$message],600);
    wp_safe_redirect($this->appDetailUrl($id).'#app-updates');exit;
  }

  public function handleResourceSource(): void {
    // Compatibility for already open legacy forms; new UI uses the unified source.
    $this->guard('kornsw_spahost_resource_source');
    $id=sanitize_key(wp_unslash((string)($_POST['appId']??'')));
    $app=$this->repository->find($id);
    if(!$app||!$app->manifest)wp_die('Invalid application.',400);
    try{\KornSW\SpaHost\Apps\GitHubAppUpdates::saveUnified($id,trim(wp_unslash((string)($_POST['repository']??''))),trim(wp_unslash((string)($_POST['token']??''))),\KornSW\SpaHost\Apps\GitHubAppUpdates::enabled($id),($_POST['clear']??'')==='1');}
    catch(\Throwable $e){$this->redirectWithNotice('apps','error','GitHub source not saved.');}
    wp_safe_redirect($this->appDetailUrl($id));exit;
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
