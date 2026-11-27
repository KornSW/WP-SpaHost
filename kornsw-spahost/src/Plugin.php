<?php

declare(strict_types=1);

namespace KornSW\SpaHost;

if (!defined('ABSPATH')) {
  exit;
}

final class Plugin {

  public static function activate(): void {
    // TODO: create wp-content/applications/ and flush rewrite rules.
  }

  public static function boot(): void {
    add_action('admin_menu', [self::class, 'registerAdminMenu']);
    add_filter('plugin_action_links_' . plugin_basename(KORNSW_SPAHOST_FILE), [self::class, 'addSettingsLink']);
  }

  public static function registerAdminMenu(): void {
    add_menu_page('SPA Host (KornSW)', 'SPA Host (KornSW)', 'manage_options', 'kornsw-spahost', [self::class, 'renderAdminPage'], 'dashicons-screenoptions');
  }

  public static function renderAdminPage(): void {
    echo '<div class="wrap"><h1>' . esc_html__('SPA Host (KornSW)', 'kornsw-spahost') . '</h1><p>' . esc_html__('Not implemented yet.', 'kornsw-spahost') . '</p></div>';
  }

  /** @param string[] $links */
  public static function addSettingsLink(array $links): array {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=kornsw-spahost')) . '">' . esc_html__('Settings', 'kornsw-spahost') . '</a>');
    return $links;
  }
}
