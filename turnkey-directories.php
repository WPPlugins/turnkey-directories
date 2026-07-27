<?php
/**
 * Plugin Name: TurnKey Directories
 * Plugin URI: https://turnkeydirectories.com/getting-started/
 * Description: Build a high-performance business directory: create listings manually, dynamic directory pages, LocalBusiness schema, and XML + HTML sitemaps.
 * Version: 3.1.2
 * Author: turnkey.directories
 * Author URI: https://turnkeydirectories.com/
 * Text Domain: turnkey-directories
 * Domain Path: /languages
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * TurnKey Directories is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License v2 (or
 * later) as published by the Free Software Foundation. The full text
 * of the GPLv2 ships with this plugin in the LICENSE file at the
 * plugin root.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('TURNKEYDIR_VERSION', '3.1.2');
define('TURNKEYDIR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TURNKEYDIR_PLUGIN_URL', plugin_dir_url(__FILE__));
// wp_upload_dir() with $create_dir = false: resolving the paths must not
// attempt directory creation on every request — the turnkeydir-imports dir is
// created on activation (and re-checked by verify_plugin_security).
$turnkeydir_upload_paths = wp_upload_dir(null, false);
define('TURNKEYDIR_IMPORTS_DIR', $turnkeydir_upload_paths['basedir'] . '/turnkeydir-imports');
define('TURNKEYDIR_UPLOADS_URL', $turnkeydir_upload_paths['baseurl'] . '/turnkeydir-imports');
unset($turnkeydir_upload_paths);
define('TURNKEYDIR_TABLE_NAME', 'turnkeydir_listings');

// Debug mode - only enable if WP_DEBUG is true
// When enabled, debug messages will be logged to debug.log
define('TURNKEYDIR_DEBUG', defined('WP_DEBUG') && WP_DEBUG);

// Include debug helper functions (must load early)
require_once plugin_dir_path(__FILE__) . 'includes/class-turnkeydir-debug.php';

// Page-detection helpers (must load before any class that gates enqueues
// / body_class / wp_head injection on turnkeydir_is_plugin_page(); that includes
// TURNKEYDIR_Theme_Compatibility, TURNKEYDIR_Public, TURNKEYDIR_Performance_Optimizer, and the
// niche-widget enqueue). Pure functions, no class dependencies. See the
// file's docblock for what counts as a plugin page.
require_once plugin_dir_path(__FILE__) . 'includes/turnkeydir-page-detection.php';

// Shared helper functions (sanitized request URI + outbound pricing links).
// Must load before any admin partial or template that uses them.
require_once plugin_dir_path(__FILE__) . 'includes/turnkeydir-helpers.php';

// Encryption + secret-helper functions (must load before any class that
// reads/writes third-party API credentials via turnkeydir_get_secret /
// turnkeydir_set_secret).
require_once plugin_dir_path(__FILE__) . 'includes/class-turnkeydir-encryption.php';

// Include required files
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-cron-registry.php';
// Migration framework + admin-notice queue (PR-12). Loaded before
// the activator so check_database_upgrades can call TURNKEYDIR_Migrator::log()
// on its first run after upgrade.
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-migrator.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-admin-notice.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-deactivator.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-utils.php';

require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-core.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-theme-compatibility.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-ajax-handlers.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-seo-content-generator.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-niche-page-manager.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-directory-block.php';

require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-google-oauth.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-installation-wizard.php';

// Unified Health dashboard tab (data collectors + renderer). Always
// loaded in admin context; the tab body is rendered from the dashboard
// tab switch in admin/partials/admin-tabs.php.
if (is_admin()) {
    require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-health-page.php';
    TURNKEYDIR_Health_Page::init();
}

// Register activation and deactivation hooks - MUST BE DIRECT FILE PATH.
// Indexing-cron unscheduling is handled centrally by TURNKEYDIR_Deactivator via
// TURNKEYDIR_Cron_Registry, so the previous separate register_deactivation_hook
// for TURNKEYDIR_Indexing_Cron::unschedule was removed in PR-2 to avoid two
// independent cleanup paths drifting apart.
register_activation_hook(__FILE__, array('TURNKEYDIR_Activator', 'activate'));
register_deactivation_hook(__FILE__, array('TURNKEYDIR_Deactivator', 'deactivate'));

// Run database upgrades when needed (adds missing columns, etc.)
add_action('plugins_loaded', array('TURNKEYDIR_Activator', 'check_database_upgrades'));

// Migration framework + admin-notice queue (PR-12). Initialized
// early so the daily snapshot-prune cron is scheduled and any
// queued admin notices render on every wp-admin page.
TURNKEYDIR_Migrator::init();
TURNKEYDIR_Admin_Notice::init();

// Translations: WordPress 4.6+ loads plugin translations automatically from
// the Text Domain / Domain Path headers above — the manual textdomain call
// is unnecessary (and discouraged by Plugin Check), so none is made here.

// Initialize theme compatibility
function turnkeydir_init_theme_compatibility() {
    // This will initialize the singleton instance
    TURNKEYDIR_Theme_Compatibility::get_instance();
}
add_action('plugins_loaded', 'turnkeydir_init_theme_compatibility', 20);

// Initialize niche page manager
TURNKEYDIR_Niche_Page_Manager::init();

// Register the turnkeydir/directory anchor block (editable directory page)
TURNKEYDIR_Directory_Block::init();

// Register widget
add_action('widgets_init', array('TURNKEYDIR_Niche_Page_Manager', 'register_widget'));

// Unified rewrite rules management: consume the one-shot flush flag that
// activation / settings changes set. Rules themselves are registered on
// every init by TURNKEYDIR_Public::register_rewrite_rules(); flushing is a
// one-time event, never a per-request loop.
function turnkeydir_manage_rewrite_rules() {
    if (get_option('turnkeydir_flush_rewrite')) {
        flush_rewrite_rules();
        delete_option('turnkeydir_flush_rewrite');
    }
}
add_action('init', 'turnkeydir_manage_rewrite_rules', 5);

/**
 * Helper function to get the permalink for a listing
 * Can be used in templates
 *
 * @param object $listing The listing object
 * @return string The full permalink URL
 */
function turnkeydir_get_listing_permalink($listing) {
    if (!class_exists('TURNKEYDIR_Listing')) {
        require_once plugin_dir_path(__FILE__) . 'public/class-turnkeydir-listing.php';
    }
    
    return TURNKEYDIR_Listing::get_listing_permalink($listing);
}

// Note on frontend caching headers: CDN-friendly headers for the plugin's
// static assets are emitted by TURNKEYDIR_Performance_Optimizer::send_headers(),
// scoped to the plugin's asset path + known file extensions only (dynamic
// HTML routes are never long-cached). The plugin does not remove or alter
// any site-wide WordPress head output — that belongs to optimization
// plugins the site owner chooses.

// Initialize the plugin
function turnkeydir_run() {
    $plugin = new TURNKEYDIR_Core();
    $plugin->run();
}

// Run the plugin
turnkeydir_run();

// Debug panel and template tracking code removed for production 