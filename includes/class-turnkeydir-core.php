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

        // Initialize installation wizard
        new TURNKEYDIR_Installation_Wizard();
        
        // Initialize dynamic routing system
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-dynamic-routing.php';
        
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

        // The database-optimizer utility class was removed in 3.0.7 together
        // with the manual Database admin screen (its only caller). The
        // performance indexes it offered are created automatically on
        // activation and in the 2.6 upgrade step by
        // TURNKEYDIR_Performance_Cache::create_performance_indexes().

        // Business meta class (custom fields)
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-business-meta.php';
        
        // Hooks documentation class
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-hooks.php';
        
        // Core include classes
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-mapillary-api.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-mapillary-batch-processor.php';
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
        
        // Include composer autoloader if available
        if (file_exists(TURNKEYDIR_PLUGIN_DIR . 'vendor/autoload.php')) {
            require_once TURNKEYDIR_PLUGIN_DIR . 'vendor/autoload.php';
        }
    }

    /**
     * Register all hooks related to the admin area
     */
    private function define_admin_hooks() {
        $admin = new TURNKEYDIR_Admin();
        
        // Admin menu and pages
        add_action('admin_menu', array($admin, 'add_admin_menu'));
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
        // Add security headers to all requests
        add_action('send_headers', array('TURNKEYDIR_Security', 'add_security_headers'));
        
        // Lock down REST API for non-logged in users
        add_filter('rest_authentication_errors', array($this, 'restrict_rest_api'));
        
        // Register a route to view security logs for admins
        add_action('admin_init', array($this, 'register_security_log_view'));
        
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
     * Restrict REST API to authenticated users
     * 
     * @param WP_Error|null $result Error from another authentication handler, null if no error
     * @return WP_Error|null|bool WP_Error if authentication error, null if authentication
     *                              was not handled, true if authentication succeeded.
     */
    public function restrict_rest_api($result) {
        // If a previous authentication check was applied, pass that result along
        if (null !== $result) {
            return $result;
        }

        // Only restrict this plugin's own REST namespace. The free plugin
        // registers no turnkeydir/ routes of its own (the external-integrations REST
        // API was removed in 3.0.7); this guard remains so any add-on that
        // registers turnkeydir/ routes gets them locked to logged-in users by default.
        if (strpos(turnkeydir_request_uri(), '/wp-json/turnkeydir/') !== false) {
            $request_uri = turnkeydir_request_uri();

            // Endpoints that authenticate themselves and must be reachable by
            // unauthenticated callers (add-on webhook receivers that verify
            // their own signatures). Add-ons register these via the
            // `turnkeydir_rest_public_endpoints` filter — the Pro add-on uses it for
            // its Stripe / Lemon Squeezy webhook routes. Anything not listed
            // here is 401'd before its callback runs.
            $self_authenticating_endpoints = apply_filters(
                'turnkeydir_rest_public_endpoints',
                array()
            );
            foreach ($self_authenticating_endpoints as $endpoint) {
                if (strpos($request_uri, $endpoint) !== false) {
                    return $result;
                }
            }

            // Require WordPress authentication for any other turnkeydir/ route.
            if (!is_user_logged_in()) {
                return new WP_Error(
                    'rest_not_logged_in',
                    __('You must be logged in to access this endpoint.', 'turnkey-directories'),
                    array('status' => 401)
                );
            }
        }

        return $result;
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
        
        // Register scripts and styles
        add_action('wp_enqueue_scripts', array($public, 'enqueue_styles'));
        add_action('wp_enqueue_scripts', array($public, 'enqueue_scripts'));
        
        // Register URL rewrite rules
        add_action('init', array($public, 'register_rewrite_rules'));
        
        // Handle template loading
        add_filter('template_include', array($public, 'template_loader'));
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
     * Clean up old cache transients to prevent database bloat
     */
    public function cleanup_old_cache_transients() {
        global $wpdb;
        
        // Remove expired transients older than 1 week
        $week_ago = time() - WEEK_IN_SECONDS;
        
        // PR-20 (audit §6, LikeWildcardsInQuery ERROR): build the LIKE
        // pattern through $wpdb->esc_like() and pass it as a %s
        // placeholder so PCP can verify the wildcards are intentional.
        $like = $wpdb->esc_like( '_transient_timeout_turnkeydir_' ) . '%';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- {$wpdb->options} is the core table property; values are prepared placeholders; scheduled maintenance query.
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
            $like,
            $week_ago
        ));
        
        if ($deleted) {
            turnkeydir_debug_log("Performance: Cleaned up {$deleted} expired cache transients");
        }
    }
} 