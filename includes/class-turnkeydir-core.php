<?php

/**
 * Core plugin class
 *
 * This class is responsible for initializing the plugin, loading dependencies,
 * and registering all WordPress hooks and filters.
 *
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/includes
 * @since      2.0.0
 * @author     turnkey.directories
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
class TURNKEYDIR_Core {

    /**
     * Initialize the plugin
     *
     * Loads all dependencies, initializes security features, and registers
     * all WordPress hooks and filters.
     *
     * @since 2.0.0
     * @return void
     */
    public function run() {
        $this->load_dependencies();
        
        // Initialize security features
        TURNKEYDIR_Security::init();
        
        // On-site customer reviews (submission + management) belong to the
        // separate Pro add-on. Free stores no reviews of its own: the header
        // rating uses imported data, and add-ons inject on-site review data
        // through the turnkeydir_listing_customer_reviews / turnkeydir_listing_review_stats
        // filters plus the turnkeydir_listing_reviews render hook in
        // single-listing.php.
        
        // The external-integrations REST API (the turnkeydir/v1 listings routes and
        // their API key) was removed from Free in 3.0.7. The
        // rest_authentication_errors guard in restrict_rest_api() stays so any
        // add-on that registers turnkeydir/ routes is locked down by default.

        // Initialize integrations.
        TURNKEYDIR_Google_OAuth::init();

        // The bulk-file column mapper (TURNKEYDIR_Column_Mapper) moved to the Pro add-on
        // with the importer; Free no longer loads or initializes it (the manual
        // "Add a Listing" form needs no column mapping).
        TURNKEYDIR_Sitemap::init();

        // The customer portal, keyword tracker and cross-site link network are
        // provided by the separate Pro add-on, which registers all of its own
        // routes, hooks and cron events; this plugin ships none of that code.

        // Initialize installation wizard (the shared instance registers its hooks)
        TURNKEYDIR_Installation_Wizard::instance();
        
        // Directory data queries + URL router
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-dynamic-routing.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-router.php';
        
        // Initialize shortcodes
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-shortcodes.php';
        new TURNKEYDIR_Shortcodes();
        
        $this->define_admin_hooks();
        $this->define_public_hooks();
        
        // Register additional security hooks
        $this->register_security_hooks();
        
        // Register performance hooks and scheduled tasks
        $this->register_performance_hooks();
    }

    /**
     * Load the required dependencies for this plugin
     */
    private function load_dependencies() {
        // Security classes - load first for use by other components
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-security.php';
        
        // Cache class - load early for use by other components
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-cache.php';

        // Slug → stored-value resolver used by every directory query.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-route-registry.php';

        // The database-optimizer utility class was removed in 3.0.7 together
        // with the manual Database admin screen (its only caller). The
        // performance indexes it offered are created automatically on
        // activation and in the 2.6 upgrade step by
        // TURNKEYDIR_Performance_Cache::create_performance_indexes().

        // Hooks documentation class
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-hooks.php';
        
        // Core include classes
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-mapillary-api.php';
        // Decides which image a listing shows (owner image, street view,
        // imported photo, placeholder) for every page, card, feed and SEO tag.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-listing-image.php';
        // One-time update of 3.1.4: moves images kept in old places and
        // stores every listing's image tier (database step 3.0).
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-image-migration.php';
        // Shared listing-creation core (slug/sanitize/single-row insert +
        // Mapillary machinery). Used by the manual "Add a Listing" form here in
        // Free and by the bulk CSV/XLSX importer in the Pro add-on.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-listing-core.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-listing-editor.php';
        // class-turnkeydir-customer-reviews.php moved to the Pro add-on — Phase 3, step 8b.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-theme-compatibility.php';
        
        // The external-integrations REST API class was removed in 3.0.7.

        // Performance and caching classes
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-performance-cache.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-performance-optimizer.php';
        // The old TURNKEYDIR_SEO_Optimizer (site-wide robots.txt override) was
        // removed: the sitemap class adds its robots.txt line through the
        // core `robots_txt` filter, and page templates emit their own
        // JSON-LD — a directory plugin must not rewrite site-wide files.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-ajax-handlers.php';

        // New integration classes
        // OLD Google Integration (includes/class-turnkeydir-google-integration.php) was a
        // fully-disabled stub that also defined an unprefixed `Google_Client` class.
        // It was dead code (never instantiated) and the unprefixed common-word class
        // tripped the WordPress.org Plugin Check, so the file was removed entirely.
        // The active Google OAuth handler below is the one that actually works.

        // NEW Google OAuth handler - the one that actually works
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-google-oauth.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-analytics-fetcher.php';
        // The keyword-tracker and bulk-import scraper classes moved to the Pro add-on.
        // The bulk-file column mapper (TURNKEYDIR_Column_Mapper) also moved to Pro with
        // the importer; Free no longer loads it.
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-sitemap.php';
        // class-turnkeydir-customer-portal.php moved to the Pro add-on — Phase 3, step 8a.

        // Admin classes
        require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-admin.php';
        // The bulk CSV/XLSX importer (admin/class-turnkeydir-importer.php) moved to the
        // Pro add-on as TURNKEYDIR_Pro_CSV_Importer. Its reusable listing-creation +
        // Mapillary logic now lives in TURNKEYDIR_Listing_Core (loaded above); Free
        // creates listings one at a time through the manual "Add a Listing" form.
        // The Database and Meta Fields admin screens were removed in 3.0.7:
        // both exposed manual maintenance buttons for work that runs in the
        // background anyway (performance indexes via TURNKEYDIR_Performance_Cache;
        // business meta via the REST API + listing editor).
        require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-installation-wizard.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-analytics-admin.php';


        // Public classes
        require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-public.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-listing.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-directory.php';
        
    }

    /**
     * Register all hooks related to the admin area
     */
    private function define_admin_hooks() {
        $admin = new TURNKEYDIR_Admin();
        
        // Admin menu and pages
        // (add_admin_menu is hooked by TURNKEYDIR_Admin's constructor.)
        add_action('admin_enqueue_scripts', array($admin, 'enqueue_styles'));
        add_action('admin_enqueue_scripts', array($admin, 'enqueue_scripts'));
        
        // Update all slugs to new format - run once on admin init
        add_action('admin_init', array($admin, 'update_all_slugs'));
        
        // The 30d→28d analytics-period migration runs from the versioned
        // upgrade ladder in TURNKEYDIR_Activator::check_database_upgrades(), after
        // the analytics tables are guaranteed to exist.

        // Initialize the shared listing core (registers the Mapillary cron +
        // admin_init pending-jobs check that the importer used to own).
        TURNKEYDIR_Listing_Core::init();

        // The Database / Meta Fields admin screens were removed in 3.0.7 —
        // see the note in load_dependencies().

        // Bulk-import AJAX hooks (turnkeydir_upload_file / turnkeydir_process_batch) moved to
        // the Pro add-on with TURNKEYDIR_Pro_CSV_Importer. Free creates listings one at
        // a time via the manual "Add a Listing" form, so it registers no
        // bulk-file upload / batch-processing endpoints here.
        // Listing save/image-upload AJAX is registered once by TURNKEYDIR_Admin
        // (wp_ajax_turnkeydir_save_listing → TURNKEYDIR_Listing_Editor::ajax_save_listing,
        // wp_ajax_turnkeydir_upload_image); no duplicate wrappers live here.
    }
    
    /**
     * Register security-specific hooks
     */
    private function register_security_hooks() {
        // Lock this plugin's REST namespace (turnkeydir/*) to logged-in users,
        // checked on the route WordPress actually dispatches.
        add_filter('rest_pre_dispatch', array($this, 'restrict_rest_routes'), 10, 3);
        
        // Register the (hidden) Security Logs admin page. Must be admin_menu:
        // WordPress checks page access before admin_init, so a page added
        // there always answered "not allowed" (403).
        add_action('admin_menu', array($this, 'register_security_log_view'));
        
        // Security checks during plugin activation (the activator fires
        // 'turnkeydir_plugin_activated' at the end of activate()).
        add_action('turnkeydir_plugin_activated', array($this, 'verify_plugin_security'));
    }
    
    /**
     * Verify plugin security after activation
     */
    public function verify_plugin_security() {
        // Verify directory permissions - should not be world-writable
        $plugin_dir = TURNKEYDIR_PLUGIN_DIR;
        $uploads_dir = TURNKEYDIR_IMPORTS_DIR;

        // PR-20 (audit §6, file_system_operations_chmod ERROR): use the
        // WP_Filesystem chmod() wrapper instead of direct PHP chmod()
        // so the call works under SSH/FTP-mode WP installations as well
        // as direct-write hosts. WP_Filesystem also no-ops gracefully
        // when the underlying transport doesn't support chmod (Windows
        // file systems, locked-down hosts), where the direct call would
        // emit a warning.
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();
        global $wp_filesystem;

        // Check directory permissions
        if (is_dir($plugin_dir) && substr(sprintf('%o', fileperms($plugin_dir)), -4) === '0777') {
            if ( $wp_filesystem ) {
                $wp_filesystem->chmod( $plugin_dir, FS_CHMOD_DIR );
            }
            turnkeydir_debug_log("Security Warning: Plugin directory has insecure permissions");
        }

        // Create uploads directory with secure permissions if it doesn't exist
        if (!is_dir($uploads_dir)) {
            wp_mkdir_p($uploads_dir);
            if ( $wp_filesystem ) {
                $wp_filesystem->chmod( $uploads_dir, FS_CHMOD_DIR );
            }
        }

        // Check for .htaccess in uploads dir
        if (!file_exists($uploads_dir . '/.htaccess')) {
            $htaccess_content = "# Disable PHP execution\n" .
                                "<Files *.php>\n" .
                                "    deny from all\n" .
                                "</Files>\n\n" .
                                "# Disable directory listing\n" .
                                "Options -Indexes\n";
            if ( $wp_filesystem ) {
                $wp_filesystem->put_contents( $uploads_dir . '/.htaccess', $htaccess_content, FS_CHMOD_FILE );
            }
        }
    }
    
    /**
     * Kept for add-ons written against 3.1.3 and earlier; the check moved to
     * restrict_rest_routes(), which sees the dispatched route instead of the
     * raw request URI.
     *
     * @param WP_Error|null|bool $result Result from earlier authentication handlers.
     * @return WP_Error|null|bool Unchanged.
     */
    public function restrict_rest_api($result) {
        return $result;
    }

    /**
     * Require a logged-in user for every route in the turnkeydir/ namespace,
     * except endpoints that authenticate themselves (add-on webhook receivers
     * that verify their own signatures, registered through the
     * `turnkeydir_rest_public_endpoints` filter).
     *
     * Up to 3.1.3 this matched "/wp-json/turnkeydir/" against the request
     * URI, which ?rest_route=, URL-encoding or a different letter case
     * bypassed, and an allow-listed string anywhere in the URL unlocked
     * every route.
     *
     * @param mixed           $result  Response to short-circuit with, or null.
     * @param WP_REST_Server  $server  Server instance.
     * @param WP_REST_Request $request Request.
     * @return mixed
     */
    public function restrict_rest_routes($result, $server, $request) {
        if (null !== $result || !($request instanceof WP_REST_Request)) {
            return $result;
        }

        $route = trim(strtolower((string) preg_replace('#/+#', '/', $request->get_route())), '/');
        if (0 !== strpos($route . '/', 'turnkeydir/')) {
            return $result;
        }

        foreach ((array) apply_filters('turnkeydir_rest_public_endpoints', array()) as $endpoint) {
            if ($route === self::normalize_rest_route((string) $endpoint)) {
                return $result;
            }
        }

        if (!is_user_logged_in()) {
            return new WP_Error(
                'rest_not_logged_in',
                __('You must be logged in to access this endpoint.', 'turnkey-directories'),
                array('status' => 401)
            );
        }

        return $result;
    }

    /**
     * Allow-list entry ("/wp-json/turnkeydir/v1/x/", "turnkeydir/v1/x") →
     * route ("turnkeydir/v1/x").
     *
     * @param string $endpoint Endpoint URL path or route.
     * @return string
     */
    private static function normalize_rest_route($endpoint) {
        $endpoint = strtolower((string) preg_replace('#/+#', '/', (string) $endpoint));
        $pos      = strpos($endpoint, 'turnkeydir/');
        if (false !== $pos) {
            $endpoint = substr($endpoint, $pos);
        }
        return trim($endpoint, '/');
    }

    /**
     * Register admin page for viewing security logs
     */
    public function register_security_log_view() {
        if (TURNKEYDIR_Security::user_can_access('manage_options')) {
            $hook = add_submenu_page(
                '', // Hidden from menu (empty string; a NULL parent is deprecated)
                __('Security Logs', 'turnkey-directories'),
                __('Security Logs', 'turnkey-directories'),
                'manage_options',
                'turnkeydir-security-logs',
                array($this, 'render_security_logs')
            );
            // Hidden pages have no menu entry for core to derive the page
            // <title> from, which leaves the $title global null and triggers a
            // PHP 8.1 strip_tags(null) deprecation in admin-header.php.
            if ($hook) {
                add_action('load-' . $hook, static function () {
                    global $title;
                    if (empty($title)) {
                        $title = __('Security Logs', 'turnkey-directories');
                    }
                });
            }
        }
    }
    
    /**
     * Render security logs page
     */
    public function render_security_logs() {
        // Only admins can view this
        if (!TURNKEYDIR_Security::user_can_access('manage_options')) {
            wp_die( esc_html__('You do not have sufficient permissions to access this page.', 'turnkey-directories'));
        }
        
        // Get log data
        $logs = get_option('turnkeydir_security_log', array());
        $blocked_ips = get_option('turnkeydir_blocked_ips', array());
        $block_log = get_option('turnkeydir_ip_block_log', array());
        
        // Render template
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/security-logs.php';
    }

    // The secure_import_upload() / secure_import_batch() wrappers (and their
    // turnkeydir_upload_file / turnkeydir_process_batch AJAX hooks) moved to the Pro add-on
    // together with TURNKEYDIR_Importer (now TURNKEYDIR_Pro_CSV_Importer). Free has no bulk
    // CSV/XLSX importer, so these wrappers are gone from this tree.

    /**
     * Register all hooks related to the public-facing functionality
     */
    private function define_public_hooks() {
        $public = new TURNKEYDIR_Public();

        // Register scripts and styles (registered once, here — the public
        // class no longer hooks them a second time).
        add_action('wp_enqueue_scripts', array($public, 'enqueue_styles'));
        add_action('wp_enqueue_scripts', array($public, 'enqueue_scripts'));
        add_action('wp_head', array($public, 'print_mobile_layout_css'), 999);

        // Directory URLs: claimed at request time, no rewrite rules.
        TURNKEYDIR_Router::init();
    }
    
    /**
     * Register performance-related hooks and scheduled tasks
     */
    private function register_performance_hooks() {
        // Cache invalidation on listing changes is registered by
        // TURNKEYDIR_Performance_Cache's own constructor (instance callbacks on
        // turnkeydir_after_listing_update / turnkeydir_listing_updated / import completion).

        // Register scheduled tasks for cache management
        add_action('turnkeydir_preload_caches', array('TURNKEYDIR_Performance_Cache', 'preload_critical_caches'));
        add_action('turnkeydir_cleanup_old_caches', array($this, 'cleanup_old_cache_transients'));
        add_action('turnkeydir_cleanup_old_caches', array('TURNKEYDIR_Utils', 'cleanup_exports'));
        
        // Register daily analytics sync from Google APIs
        add_action('turnkeydir_sync_analytics', array('TURNKEYDIR_Analytics_Fetcher', 'sync_all'));
        
        // Keyword-related cron hooks belong to the separate Pro add-on, which
        // registers and schedules its own events; this plugin binds none.

        // Clear location caches after a Pro bulk import finishes.
        // 'turnkeydir_post_import_complete' is the hook the Pro importer actually
        // fires when a batch import completes.
        add_action('turnkeydir_post_import_complete', array('TURNKEYDIR_Ajax_Handlers', 'clear_location_caches'));
    }
    
    /**
     * Remove expired transients (weekly cron).
     *
     * Deletes each expired value together with its timeout row. The previous
     * version deleted only the `_transient_timeout_` rows, which left the
     * value rows behind with no expiry — turning expired cache entries into
     * permanent ones.
     */
    public function cleanup_old_cache_transients() {
        if (function_exists('delete_expired_transients')) {
            delete_expired_transients();
        }
    }
} 