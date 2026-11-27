<?php

declare(strict_types=1);

namespace KornSW\SpaHost;

use KornSW\SpaHost\Admin\AdminPage;
use KornSW\SpaHost\Admin\ProtectionCheck;
use KornSW\SpaHost\Apps\AppDirectory;
use KornSW\SpaHost\Apps\AppInstaller;
use KornSW\SpaHost\Apps\AppRepository;
use KornSW\SpaHost\Frontend\Shortcodes;
use KornSW\SpaHost\HostContract\HostBootstrap;
use KornSW\SpaHost\HostContract\HostEndpoint;
use KornSW\SpaHost\HostContract\HostService;
use KornSW\SpaHost\HostContract\UserSettingsStore;
use KornSW\SpaHost\Http\AppResponder;
use KornSW\SpaHost\Http\AppRouter;
use KornSW\SpaHost\Http\AppUrls;
use KornSW\SpaHost\Security\AccessGuard;

/**
 * Composition root: creates the services and registers all WordPress hooks.
 */
final class Plugin {

  private static ?Plugin $instance = null;

  private function __construct(
    private readonly AppRouter $router,
    private readonly HostEndpoint $hostEndpoint,
    private readonly Shortcodes $shortcodes,
    private readonly AdminPage $adminPage
  ) {
  }

  /**
   * Activation hook: creates the protected applications folder and the settings option. Existing data is never
   * touched; deactivating or deleting the plugin keeps apps, settings and user settings.
   */
  public static function activate(): void {
    (new AppDirectory())->ensureExists();
    add_option(Settings::OPTION_NAME, Settings::getDefaults(), '', false);
  }

  /**
   * Boots the plugin once (hooked to plugins_loaded).
   */
  public static function boot(): void {
    if (self::$instance !== null) {
      return;
    }
    self::$instance = self::create();
    self::$instance->registerHooks();
  }

  /**
   * Wires all services.
   */
  private static function create(): Plugin {
    $settings = new Settings();
    $directory = new AppDirectory();
    $repository = new AppRepository($directory, $settings);
    $accessGuard = new AccessGuard();
    $urls = new AppUrls($settings);
    $hostService = new HostService($settings, $urls, new UserSettingsStore());
    $responder = new AppResponder($urls, new HostBootstrap($urls, $hostService));
    return new Plugin(
      new AppRouter($settings, $repository, $accessGuard, $urls, $responder),
      new HostEndpoint($repository, $accessGuard, $hostService),
      new Shortcodes($repository, $accessGuard, $urls),
      new AdminPage($settings, $repository, $directory, new AppInstaller($directory), new ProtectionCheck($directory), $urls)
    );
  }

  /**
   * Registers the hooks of all features.
   */
  private function registerHooks(): void {
    $this->router->register();
    $this->hostEndpoint->register();
    $this->shortcodes->register();
    if (is_admin()) {
      $this->adminPage->register();
    }
  }

}
