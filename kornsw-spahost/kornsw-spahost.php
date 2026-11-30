<?php
/**
 * Plugin Name:       KornSW SpaHost
 * Version: 0.2.13
 * Update URI: https://raw.githubusercontent.com/KornSW/WP-SpaHost/master/doc/kornsw-spahost.update.json
 * Plugin URI: https://github.com/KornSW/WP-SpaHost
 * Description:       Generic host for single-page applications: discovers apps from wp-content/applications, serves them theme-free on stable routes with access control, PWA metadata and the UJMW host contract.
 * Requires at least: 7.1
 * Requires PHP:      8.4
 * Author:            KornSW
 * License:           GPL-3.0
 * Text Domain:       kornsw-spahost
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
  exit;
}


/*************** SELF-UPDATE ***************/
define( 'KSWKORNSWSPAHOSB9A2_SELF_UPDATE_DIAGNOSTICS', false );
require_once __DIR__ . '/self-update.php';
kswkornswspahosb9a2_bootstrap( __FILE__ );
/*******************************************/

define('KORNSW_SPAHOST_FILE', __FILE__);
define('KORNSW_SPAHOST_DIR', plugin_dir_path(__FILE__));
define('KORNSW_SPAHOST_URL', plugin_dir_url(__FILE__));
define('KORNSW_SPAHOST_VERSION', get_file_data(__FILE__, ['Version' => 'Version'])['Version']);

spl_autoload_register(function (string $className): void {
  $namespacePrefix = 'KornSW\\SpaHost\\';
  if (strncmp($className, $namespacePrefix, strlen($namespacePrefix)) !== 0) {
    return;
  }
  $relativeClassName = substr($className, strlen($namespacePrefix));
  $fileName = KORNSW_SPAHOST_DIR . 'src/' . str_replace('\\', '/', $relativeClassName) . '.php';
  if (is_readable($fileName)) {
    require_once $fileName;
  }
});

register_activation_hook(__FILE__, [\KornSW\SpaHost\Plugin::class, 'activate']);
add_action('plugins_loaded', [\KornSW\SpaHost\Plugin::class, 'boot']);
