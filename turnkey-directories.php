<?php
/**
 * Plugin Name: TurnKey Directories
 * Plugin URI: https://turnkeydirectories.com/getting-started/
 * Description: Build a high-performance business directory: create listings manually, dynamic directory pages, LocalBusiness schema, and XML + HTML sitemaps.
 * Version: 3.1.13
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
define('TURNKEYDIR_VERSION', '3.1.13');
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

// Plugin debug logging is opt-in: add define('TURNKEYDIR_DEBUG', true); to
// wp-config.php to write the plugin's diagnostic messages to debug.log.
// (Up to 3.1.3 it followed WP_DEBUG, flooding debug.log on every site that
// was debugging something else.)
if (!defined('TURNKEYDIR_DEBUG')) {
    define('TURNKEYDIR_DEBUG', false);
}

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

// Route-aware helpers for the directory templates (stored names for the
// current niche / country / state / city, pagination).
require_once plugin_dir_path(__FILE__) . 'includes/turnkeydir-template-functions.php';

// Translatable text for the plugin's JavaScript.
require_once plugin_dir_path(__FILE__) . 'includes/turnkeydir-js-i18n.php';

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
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-hours.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-timezone.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-address.php';

require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-core.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-theme-compatibility.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-ajax-handlers.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-seo-content-generator.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-seo.php';
require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-style-bundles.php';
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
// Sites added to a network where the plugin is network-activated.
add_action('wp_initialize_site', array('TURNKEYDIR_Activator', 'setup_new_site'), 20);
register_deactivation_hook(__FILE__, array('TURNKEYDIR_Deactivator', 'deactivate'));

// Run database upgrades when needed (adds missing columns, etc.). Heavy
// steps run only from wp-admin / cron / WP-CLI, behind a lock.
add_action('plugins_loaded', array('TURNKEYDIR_Activator', 'check_database_upgrades'));

// In-place updates don't fire the activation hook: create any tables,
// directories and cron events a new version needs, once per version.
add_action('admin_init', array('TURNKEYDIR_Activator', 'maybe_upgrade_install'), 5);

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

// One title / description / canonical per directory page (or hand them to
// the active SEO plugin).
TURNKEYDIR_SEO::init();

// Combined stylesheets on directory pages (see public/css/dist/).
TURNKEYDIR_Style_Bundles::init();

// Register widget
add_action('widgets_init', array('TURNKEYDIR_Niche_Page_Manager', 'register_widget'));

// Front-end requests read ~20 display options, most of which a site never
// saves; each missing option costs a database query. Load them in one.
function turnkeydir_prime_frontend_options() {
    if (is_admin() || !function_exists('wp_prime_option_caches') || !turnkeydir_is_plugin_page()) {
        return;
    }
    $names = array(
        'turnkeydir_font_family', 'turnkeydir_font_italic', 'turnkeydir_line_height',
        'turnkeydir_letter_spacing', 'turnkeydir_letter_spacing_unit', 'turnkeydir_text_transform',
        'turnkeydir_p_size', 'turnkeydir_p_size_unit', 'turnkeydir_p_weight',
        'turnkeydir_compat_force_stylesheet', 'turnkeydir_show_powered_by', 'turnkeydir_mapillary_enable',
        'turnkeydir_glass_background_color', 'turnkeydir_directory_slug',
        'turnkeydir_facebook_url', 'turnkeydir_twitter_url', 'turnkeydir_instagram_url',
        'turnkeydir_linkedin_url', 'turnkeydir_contact_phone',
    );
    foreach (array('h1', 'h2', 'h3', 'h4') as $level) {
        $names[] = "turnkeydir_{$level}_size";
        $names[] = "turnkeydir_{$level}_size_unit";
        $names[] = "turnkeydir_{$level}_weight";
    }
    wp_prime_option_caches($names);
}
add_action('wp', 'turnkeydir_prime_frontend_options', 0);

// One-shot rewrite flush: consume the flag that activation / upgrades /
// sitemap settings set. Directory URLs need no rewrite rules (see
// TURNKEYDIR_Router); this refreshes the sitemap rules and clears rules
// stored by older versions. Soft flush — never rewrites .htaccess from a
// front-end request. The flag is cleared (not deleted) so it stays in the
// autoloaded options and checking it costs no query.
function turnkeydir_manage_rewrite_rules() {
    if (get_option('turnkeydir_flush_rewrite')) {
        update_option('turnkeydir_flush_rewrite', '', true);
        flush_rewrite_rules(false);
    }
}
add_action('init', 'turnkeydir_manage_rewrite_rules', 99);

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

// Initialize the plugin
function turnkeydir_run() {
    $plugin = new TURNKEYDIR_Core();
    $plugin->run();
}

// Run the plugin
turnkeydir_run();

// Debug panel and template tracking code removed for production 