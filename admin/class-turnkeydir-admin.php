<?php

/**
 * The admin-specific functionality of the plugin
 * Now uses modular architecture for better organization
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// PR-20 (audit §6 — WP.org Plugin Check pass): the queries in this
// file interpolate WordPress's ${wpdb}->prefix . 'turnkeydir_x' table
// names directly into the SQL string. PCP cannot trace that
// interpolation back to a constant safe value, so it raises false
// positives for several rules. The actual user-supplied parameters
// in every query are passed through ${wpdb}->prepare() with %s/%d
// placeholders, so the queries are safe from injection.
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Admin {

    /**
     * Settings module instance
     * @var TURNKEYDIR_Admin_Settings
     */
    private $settings;

    /**
     * Listings module instance
     * @var TURNKEYDIR_Admin_Listings
     */
    private $listings;

    /**
     * Initialize admin functionality
     */
    public function __construct() {
        // Initialize modules
        $this->init_modules();
        
        // Hook admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Hook admin init (modules handle their own init hooks)
        add_action('admin_init', array($this, 'admin_init'));
        
        // Admin CSS attached to core's always-enqueued 'common' stylesheet via
        // wp_add_inline_style (wp.org: no raw inline style; admin screens are
        // explicitly not an exception). Priority 20 so 'common' is enqueued first.
        // size_menu_icon runs on EVERY admin page (unconditional) so the menu
        // glyph is pinned to 20px everywhere, not just on TurnkeyDir screens.
        add_action('admin_enqueue_scripts', array($this, 'size_menu_icon'), 20);
        add_action('admin_enqueue_scripts', array($this, 'add_critical_brand_styles'), 20);
        // Tag the dashboard + wizard pages with a shared body class for full-screen "app mode"
        add_filter('admin_body_class', array($this, 'add_fullscreen_body_class'));
        
        // Allow modern image formats in uploads — scoped inside the filter
        // callback to this plugin's own admin screens only (a directory
        // plugin must not change site-wide upload policy).
        add_filter('upload_mimes', array($this, 'add_image_mime_types'));
        
        // Save screen options
        add_filter('set-screen-option', array($this, 'save_screen_options'), 10, 3);
        
        // Register AJAX handlers
        $this->register_ajax_handlers();
    }

    /**
     * Initialize admin modules
     */
    private function init_modules() {
        // Require module files
        require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-admin-settings.php';
        require_once TURNKEYDIR_PLUGIN_DIR . 'admin/class-turnkeydir-admin-listings.php';

        // Initialize modules
        $this->settings = new TURNKEYDIR_Admin_Settings();
        $this->listings = new TURNKEYDIR_Admin_Listings();
    }

    /**
     * Register the stylesheets for the admin area
     */
    public function enqueue_styles() {
        $screen = get_current_screen();
        
        // Only load on plugin pages
        if (strpos($screen->id, 'turnkeydir') !== false) {
            $version = TURNKEYDIR_VERSION;
            // PR-20 (audit §6, OffloadedContent ERROR): Inter is bundled
            // under public/vendor/inter/ and served locally; no external
            // font host is contacted on any admin pageview.
            wp_enqueue_style('turnkeydir-inter-font', TURNKEYDIR_PLUGIN_URL . 'public/vendor/inter/inter.css', array(), '4.0.0');
            wp_enqueue_style('turnkeydir-admin', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin.css', array('turnkeydir-inter-font'), $version);
            wp_enqueue_style('turnkeydir-admin-tabs', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-tabs.css', array('turnkeydir-admin'), $version);

            // Expose the dashboard brand color as a CSS variable on every TurnkeyDir
            // admin page so admin-side highlights follow the user's chosen brand
            // color instead of a hardcoded orange.
            $accent_hex = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA'));
            if (!$accent_hex) {
                $accent_hex = '#1A5BFA';
            }
            $accent_r = hexdec(substr($accent_hex, 1, 2));
            $accent_g = hexdec(substr($accent_hex, 3, 2));
            $accent_b = hexdec(substr($accent_hex, 5, 2));
            wp_add_inline_style('turnkeydir-admin-tabs', sprintf(
                ':root { --tkd-accent-color: %s; --tkd-accent-rgb: %d, %d, %d; }',
                esc_attr($accent_hex), $accent_r, $accent_g, $accent_b
            ));
            wp_enqueue_style('turnkeydir-ui-components', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-ui-components.css', array('turnkeydir-admin-tabs'), $version);

            // wp.org Plugin Check (NoInlineStyles): static CSS that previously
            // lived as inline style blocks inside the admin partials
            // (security-logs, tabs/upgrade, tabs/compatibility, tabs/setup-wizard,
            // wizard-mapillary) is consolidated into this
            // single cacheable stylesheet. Loaded on every TurnkeyDir admin page; the
            // class selectors are scoped to each partial's markup so the unused
            // rules are inert where that partial isn't rendered.
            wp_enqueue_style('turnkeydir-admin-extracted', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-extracted.css', array('turnkeydir-admin-tabs'), $version);

            // Mobile / tablet polish — loads last so it can override base layout rules.
            wp_enqueue_style('turnkeydir-admin-mobile', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-mobile.css', array('turnkeydir-admin-tabs', 'turnkeydir-ui-components'), $version);
            
            // Add wizard styles for wizard page
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-wizard') {
                wp_enqueue_style('turnkeydir-wizard', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard.css', array(), TURNKEYDIR_VERSION);
                wp_enqueue_style('turnkeydir-wizard-animations', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard-animations.css', array('turnkeydir-wizard'), TURNKEYDIR_VERSION);
            }
            
            // Analytics dashboard styles
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-dashboard' && isset($_GET['tab']) && $_GET['tab'] === 'analytics') {
                wp_enqueue_style('turnkeydir-analytics-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-analytics-dashboard.css', array('turnkeydir-admin'), TURNKEYDIR_VERSION);
            }
            
            // Listings dashboard styles
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-dashboard' && isset($_GET['tab']) && $_GET['tab'] === 'listings') {
                wp_enqueue_style('turnkeydir-listings-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-listings-dashboard.css', array('turnkeydir-admin'), TURNKEYDIR_VERSION);
            }
            
            // Edit listing page styles
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-edit-listing') {
                wp_enqueue_media();
                // PR-20 (audit §6, OffloadedContent ERROR): Leaflet is now
                // bundled under public/vendor/leaflet/. We upgraded the version
                // to 1.9.4 (the latest stable BSD-2-licensed release) at the
                // same time. The map renderer in admin/js/turnkeydir-edit-listing.js
                // is forward-compatible.
                wp_enqueue_style('turnkeydir-leaflet', TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css', array(), '1.9.4');
                wp_enqueue_style('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-edit-listing.css', array('turnkeydir-admin', 'turnkeydir-leaflet'), TURNKEYDIR_VERSION);
            }

            // Add New Listing page styles — reuse the edit-listing stylesheet so
            // the create form matches the edit form's look.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-add-listing') {
                wp_enqueue_style('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-edit-listing.css', array('turnkeydir-admin'), TURNKEYDIR_VERSION);
            }
        }
    }

    /**
     * Register the JavaScript for the admin area
     */
    public function enqueue_scripts() {
        $screen = get_current_screen();
        
        // Only load on plugin pages
        if (strpos($screen->id, 'turnkeydir') !== false) {
            // The wizard's own class enqueues + localizes turnkeydir-wizard.js
            // (TURNKEYDIR_Installation_Wizard::enqueue_wizard_assets) with the full
            // params set — no duplicate registration here.

            // Add tabs script for dashboard
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-dashboard') {
                wp_enqueue_script('turnkeydir-admin-tabs', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-admin-tabs.js', array('jquery'), TURNKEYDIR_VERSION, true);
                // Drawer + responsive toggles for tablets/phones.
                wp_enqueue_script('turnkeydir-admin-mobile', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-admin-mobile.js', array('jquery', 'turnkeydir-admin-tabs'), TURNKEYDIR_VERSION, true);
                
                // Keywords dashboard scripts moved to the Pro add-on
                // (TURNKEYDIR_Keywords_Admin::enqueue_assets) — Phase 3, step 5.

                // Analytics dashboard scripts (only on analytics tab)
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
                if (isset($_GET['tab']) && $_GET['tab'] === 'analytics') {
                    // PR-20 (audit §6, OffloadedContent ERROR): Chart.js +
                    // jsvectormap are now bundled under public/vendor/.
                    wp_enqueue_script('turnkeydir-chartjs', TURNKEYDIR_PLUGIN_URL . 'public/vendor/chartjs/chart.umd.min.js', array(), '4.5.1', true);

                    // jsvectormap for the world traffic map.
                    wp_enqueue_style('turnkeydir-jsvectormap', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/jsvectormap.min.css', array(), '1.7.0');
                    wp_enqueue_script('turnkeydir-jsvectormap', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/jsvectormap.min.js', array(), '1.7.0', true);
                    wp_enqueue_script('turnkeydir-jsvectormap-world', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/maps/world.js', array('turnkeydir-jsvectormap'), '1.7.0', true);

                    wp_enqueue_script('turnkeydir-analytics-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-analytics-dashboard.js', array('jquery', 'turnkeydir-chartjs'), TURNKEYDIR_VERSION, true);
                    wp_enqueue_script('turnkeydir-analytics-map', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-analytics-map.js', array('turnkeydir-analytics-dashboard', 'turnkeydir-jsvectormap-world'), TURNKEYDIR_VERSION, true);
                    wp_localize_script('turnkeydir-analytics-dashboard', 'turnkeydir_analytics_params', array(
                        'ajax_url' => admin_url('admin-ajax.php'),
                        'nonce'    => wp_create_nonce('turnkeydir_analytics_nonce'),
                        'i18n'     => array(
                            'select_property'   => __('Select a property...', 'turnkey-directories'),
                            'no_properties'     => __('No GA4 properties found', 'turnkey-directories'),
                            'load_error'        => __('Failed to load properties. You can enter your Property ID manually below.', 'turnkey-directories'),
                            'saving'            => __('Saving...', 'turnkey-directories'),
                            'save_start'        => __('Save & Start Sync', 'turnkey-directories'),
                            'save_error'        => __('Failed to save property', 'turnkey-directories'),
                            'enter_property_id' => __('Please enter a GA4 Property ID (numeric).', 'turnkey-directories'),
                            'syncing'           => __('Syncing...', 'turnkey-directories'),
                            'fetching'          => __('Fetching data...', 'turnkey-directories'),
                            'refresh'           => __('Refresh', 'turnkey-directories'),
                            'fetch_data'        => __('Fetch Analytics Data', 'turnkey-directories'),
                            'sync_error'        => __('Sync failed. Please try again.', 'turnkey-directories'),
                            'no_data'           => __('No data available for this period.', 'turnkey-directories'),
                            'clicks'            => __('Clicks', 'turnkey-directories'),
                            'visitors'          => __('Visitors', 'turnkey-directories'),
                            'impressions_label' => __('Impressions', 'turnkey-directories'),
                        ),
                    ));
                }

                // The link-building tab scripts moved to the Pro add-on
                // (TURNKEYDIR_Link_Building_Admin::enqueue_assets) - Phase 3, step 7.

                // Listings dashboard scripts
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
                if (isset($_GET['tab']) && $_GET['tab'] === 'listings') {
                    wp_enqueue_script('turnkeydir-listings-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-listings-dashboard.js', array('jquery'), TURNKEYDIR_VERSION, true);
                    wp_localize_script('turnkeydir-listings-dashboard', 'turnkeydir_listings_params', array(
                        'ajax_url'     => admin_url('admin-ajax.php'),
                        'nonce'        => wp_create_nonce('turnkeydir_listings_nonce'),
                        'export_nonce' => wp_create_nonce('turnkeydir_export_nonce'),
                        'delete_nonce' => wp_create_nonce('turnkeydir_delete_nonce'),
                        'import_url'   => admin_url('admin.php?page=turnkeydir-add-listing'),
                        'i18n'         => array(
                            'loading'          => __('Loading listings...', 'turnkey-directories'),
                            'no_listings'      => __('No Listings Found', 'turnkey-directories'),
                            'no_listings_desc' => __('Add a listing to get started with your directory.', 'turnkey-directories'),
                            'import_listings'  => __('Add a Listing', 'turnkey-directories'),
                            'select_action'    => __('Please select an action.', 'turnkey-directories'),
                            'select_listing'   => __('Please select at least one listing.', 'turnkey-directories'),
                            'confirm_delete'   => __('Are you sure you want to delete the selected listings? This cannot be undone.', 'turnkey-directories'),
                            'selected'         => __('selected', 'turnkey-directories'),
                            'preparing_export' => __('Preparing export...', 'turnkey-directories'),
                            'export_complete'  => __('Export complete. Download started.', 'turnkey-directories'),
                            'export_failed'    => __('Export failed. Please try again.', 'turnkey-directories'),
                            'deleting'         => __('Deleting listings...', 'turnkey-directories'),
                            'delete_success'   => __('Listings deleted successfully.', 'turnkey-directories'),
                            'delete_failed'    => __('Delete failed. Please try again.', 'turnkey-directories'),
                            'export_all'       => __('Export All', 'turnkey-directories'),
                            'export_selected'  => __('Export Selected', 'turnkey-directories'),
                        ),
                    ));
                }
            }
            
            // Add specific script for edit page
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-edit-listing') {
                // PR-20 (audit §6, OffloadedContent ERROR): Leaflet bundled
                // locally — bumped to 1.9.4 (the upstream stable release).
                wp_enqueue_script('turnkeydir-leaflet', TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js', array(), '1.9.4', true);
                wp_enqueue_script('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-edit-listing.js', array('jquery', 'turnkeydir-leaflet'), TURNKEYDIR_VERSION, true);
                
                wp_localize_script('turnkeydir-edit-listing', 'turnkeydir_edit_params', array(
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('turnkeydir_nonce'),
                    'edit_in_progress' => __('Saving changes...', 'turnkey-directories'),
                    'edit_complete' => __('Changes saved successfully!', 'turnkey-directories'),
                    'edit_error' => __('An error occurred while saving', 'turnkey-directories'),
                    'upload_in_progress' => __('Uploading image...', 'turnkey-directories'),
                    'upload_complete' => __('Image uploaded successfully!', 'turnkey-directories'),
                    'upload_error' => __('An error occurred during upload', 'turnkey-directories'),
                    'revert_confirm' => __('Revert this field to its original value?', 'turnkey-directories'),
                    'days' => array(
                        'monday'    => __('Monday', 'turnkey-directories'),
                        'tuesday'   => __('Tuesday', 'turnkey-directories'),
                        'wednesday' => __('Wednesday', 'turnkey-directories'),
                        'thursday'  => __('Thursday', 'turnkey-directories'),
                        'friday'    => __('Friday', 'turnkey-directories'),
                        'saturday'  => __('Saturday', 'turnkey-directories'),
                        'sunday'    => __('Sunday', 'turnkey-directories'),
                    ),
                ));
            }

            // Add New Listing page script — handles the create form's AJAX submit.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-add-listing') {
                wp_enqueue_script('turnkeydir-add-listing', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-add-listing.js', array('jquery'), TURNKEYDIR_VERSION, true);
                wp_localize_script('turnkeydir-add-listing', 'turnkeydir_add_params', array(
                    'ajax_url'           => admin_url('admin-ajax.php'),
                    'nonce'              => wp_create_nonce('turnkeydir_nonce'),
                    'create_in_progress' => __('Creating listing...', 'turnkey-directories'),
                    'create_complete'    => __('Listing created successfully!', 'turnkey-directories'),
                    'create_error'       => __('An error occurred while creating the listing', 'turnkey-directories'),
                ));
            }
        }
    }

    /**
     * Add menu items to WordPress admin
     */
    public function add_admin_menu() {
        // Logo-kit WHITE PIN (icon-small variant, drawn for small sizes) as
        // a file-URL SVG <img>. White, not blue: WP highlights the ACTIVE
        // menu item with a blue background, where a blue pin would vanish;
        // and a white glyph inherits core's native img dimming (grey at
        // rest, bright on hover/active) so it behaves exactly like the
        // neighboring dashicons. File URL, not a base64 data URI, so
        // svg-painter leaves it alone.
        //
        // Icon sizing is defended in THREE independent layers so the glyph is
        // never oversized, whichever layer holds: (1) the SVG's own
        // width="20" height="20" root attributes bound its intrinsic size;
        // (2) size_menu_icon() pins the rendered <img> to 20px on every admin
        // page, which also shrinks a stale/oversized SVG served from an HTTP
        // cache; (3) the ?ver= cache-buster below forces browsers/proxies to
        // re-fetch the file whenever the plugin version changes, since the
        // previously-cached URL had no query string at all.
        $turnkeydir_dashboard_hook = add_menu_page(
            __('TurnKey Directories 2.0', 'turnkey-directories'),
            // MENU label only (page titles keep the full name). One short
            // word on ONE LINE — "TurnKey Directories" wraps to two rows in
            // the 160px sidebar and WP centers the icon against the whole
            // two-row block (the lopsided layout flagged repeatedly). A
            // one-line label + icon = the exact layout of LiteSpeed/Woo.
            __('TurnkeyDir', 'turnkey-directories'),
            'manage_options',
            'turnkeydir-dashboard',
            array($this, 'render_dashboard'),
            TURNKEYDIR_PLUGIN_URL . 'admin/images/turnkeydir-menu-icon.svg?ver=' . TURNKEYDIR_VERSION,
            30
        );

        // Belt-and-suspenders: mark the dashboard page as never-cache. A
        // caching layer (LiteSpeed on some hosts, an upstream proxy, or the
        // browser) was observed serving a stale/truncated copy of a dashboard
        // tab — a blank body with a stray character — until a hard refresh.
        // WordPress already sends no-cache headers for admin, but we reassert
        // them here AND fire LiteSpeed Cache's own no-cache signal (a no-op
        // when that plugin isn't active) so no layer can store this page.
        if ($turnkeydir_dashboard_hook) {
            add_action('load-' . $turnkeydir_dashboard_hook, array($this, 'dashboard_no_cache'));
        }


        // Dashboard submenu (all functionality is in dashboard tabs)
        add_submenu_page(
            'turnkeydir-dashboard',
            __('Dashboard', 'turnkey-directories'),
            __('Dashboard', 'turnkey-directories'),
            'manage_options',
            'turnkeydir-dashboard',
            array($this, 'render_dashboard')
        );

        // Hidden Edit Listing page (accessed from listings)
        $turnkeydir_edit_hook = add_submenu_page(
            '', // No parent, so not shown in menu (empty string; a NULL parent is deprecated)
            __('Edit Listing', 'turnkey-directories'),
            __('Edit Listing', 'turnkey-directories'),
            'manage_options',
            'turnkeydir-edit-listing',
            array($this, 'render_edit_listing_page')
        );
        // Hidden pages have no menu entry for core to derive the page <title>
        // from, which leaves the $title global null and triggers a PHP 8.1
        // strip_tags(null) deprecation in admin-header.php — set it ourselves.
        if ($turnkeydir_edit_hook) {
            add_action('load-' . $turnkeydir_edit_hook, static function () {
                global $title;
                if (empty($title)) {
                    $title = __('Edit Listing', 'turnkey-directories');
                }
            });
        }

        // Add New Listing page — the Free manual one-at-a-time listing creator
        // (replaces the bulk importer in Free). Registered HIDDEN (no menu item,
        // like the Edit Listing page); reached from the Manage Listings tab's
        // "Add New Listing" button and the wizard's data-import step.
        $turnkeydir_add_hook = add_submenu_page(
            '', // Hidden from the TurnkeyDir menu (kept simple: Dashboard only)
            __('Add New Listing', 'turnkey-directories'),
            __('Add New Listing', 'turnkey-directories'),
            'manage_options',
            'turnkeydir-add-listing',
            array($this, 'render_add_listing_page')
        );
        if ($turnkeydir_add_hook) {
            add_action('load-' . $turnkeydir_add_hook, static function () {
                global $title;
                if (empty($title)) {
                    $title = __('Add New Listing', 'turnkey-directories');
                }
            });
        }
    }
    
    /**
     * Add a shared body class for the full-screen "app mode" pages.
     *
     * Both the dashboard (toplevel_page_turnkeydir-dashboard) and the setup wizard
     * (admin_page_turnkeydir-wizard — a hidden submenu) should hide the WordPress
     * admin chrome. Using one class keeps the CSS decoupled from WordPress's
     * per-page auto-generated body classes so the wizard matches the dashboard.
     *
     * @param string $classes Space-separated body class string.
     * @return string
     */
    public function add_fullscreen_body_class($classes) {
        $screen = get_current_screen();
        if ($screen && in_array($screen->id, array('toplevel_page_turnkeydir-dashboard', 'admin_page_turnkeydir-wizard'), true)) {
            $classes .= ' tkd-fullscreen';
        }
        return $classes;
    }

    /**
     * Add critical brand styles inline to ensure they apply immediately
     */
    public function add_critical_brand_styles() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'turnkeydir') === false) {
            return;
        }
        // Full-Screen App Mode
        $css  = 'body.tkd-fullscreen #adminmenuwrap,body.tkd-fullscreen #adminmenuback,body.tkd-fullscreen #wpadminbar,body.tkd-fullscreen #wpfooter{display:none !important;}';
        $css .= 'body.tkd-fullscreen #wpcontent,body.tkd-fullscreen #wpbody{margin-left:0 !important;padding-left:0 !important;}';
        $css .= 'body.tkd-fullscreen.admin-bar #wpcontent,body.tkd-fullscreen.admin-bar #wpbody{padding-top:0 !important;}';
        // html.wp-toolbar can't be targeted via the body class, so guard it to the full-screen screens (dashboard + wizard).
        if (in_array($screen->id, array('toplevel_page_turnkeydir-dashboard', 'admin_page_turnkeydir-wizard'), true)) {
            $css .= 'html.wp-toolbar{padding-top:0 !important;}';
        }
        $css .= 'body.tkd-fullscreen{padding-top:0 !important;}';
        $css .= 'body.tkd-fullscreen #wpcontent{background:var(--tkd-bg, #F7F8FC) !important;}';
        $css .= 'body.tkd-fullscreen #wpbody-content{padding-bottom:0 !important;background:transparent !important;}';
        $css .= 'body.tkd-fullscreen #wpbody-content > .notice,body.tkd-fullscreen #wpbody-content > .updated,body.tkd-fullscreen #wpbody-content > .error{margin:12px 24px !important;}';
        wp_add_inline_style('common', $css);
    }
    
    /**
     * Pin the TurnkeyDir menu icon to the native 20px glyph size on EVERY admin
     * page.
     *
     * This is the second of three independent sizing defenses (see the
     * add_menu_page docblock): it constrains the RENDERED <img> regardless
     * of the SVG's intrinsic dimensions, so even a stale oversized SVG held
     * in an HTTP cache is drawn at 20px. Scoped to the plugin's own top-level
     * menu id, added to core's always-present 'common' handle (wp.org: no raw
     * inline style), and hooked unconditionally so it also covers submenu
     * and unrelated admin pages where the menu is visible.
     */
    public function size_menu_icon() {
        $css  = '#adminmenu #toplevel_page_turnkeydir-dashboard .wp-menu-image{display:flex !important;align-items:center !important;justify-content:center !important;}';
        $css .= '#adminmenu #toplevel_page_turnkeydir-dashboard .wp-menu-image img{width:auto !important;height:20px !important;max-width:20px !important;padding:0 !important;margin:0 !important;display:block !important;}';
        wp_add_inline_style('common', $css);
    }

    // Three legacy page-render methods were removed in 3.1.1 — no menu
    // registration pointed at them; the Mapillary batch controls live on
    // the Settings tab (turnkeydir-settings-tab.js).

    // (Two further legacy page-render methods for screens that ship only in
    // the separate Pro add-on were removed earlier; Pro renders its own tabs
    // via the turnkeydir_render_admin_tab action.)

    /**
     * Render the dashboard page
     */
    /**
     * Emit no-cache headers for the TurnkeyDir dashboard page (wired to the
     * load-{hook} action in add_admin_menu). Prevents any caching layer from
     * storing or serving a stale/truncated copy of the dashboard tabs — a
     * blank body with a stray character was observed until a hard refresh on
     * a LiteSpeed host. WordPress already no-caches admin pages; this reasserts
     * it and adds LiteSpeed Cache's own signal (a no-op without that plugin).
     */
    public function dashboard_no_cache() {
        // WordPress's standard admin no-cache headers (Expires / Cache-Control /
        // Pragma). Runs on load-{hook}, before any output, so headers_sent() is
        // false here.
        nocache_headers();

        // Reassert the strongest directives explicitly across every caching
        // layer. The Upgrade tab renders the largest body of any tab (a full
        // pricing table), so it is the one a stale/truncated cached copy shows
        // up on first — the "blank body with a stray character until a hard
        // refresh" report. nocache_headers() alone was not enough because:
        //   - it does not guarantee "no-store" on every WP version, and
        //     "no-store" is what stops the BROWSER from ever keeping a copy
        //     (hence a hard refresh was the only thing that fixed it); and
        //   - Hostinger and similar hosts run LiteSpeed at the WEB-SERVER level,
        //     which honours the X-LiteSpeed-Cache-Control RESPONSE HEADER but
        //     never sees the litespeed_control_set_nocache PLUGIN action below.
        if ( ! headers_sent() ) {
            header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0', true );
            header( 'Pragma: no-cache', true );
            header( 'Expires: 0', true );
            // Server-level LiteSpeed (LSCache in the web server) obeys this even
            // when the LiteSpeed Cache plugin is not the caching layer.
            header( 'X-LiteSpeed-Cache-Control: no-cache, no-store', true );
        }

        // LiteSpeed Cache PLUGIN signal (a no-op when that plugin isn't active).
        do_action( 'litespeed_control_set_nocache', 'TurnkeyDir dashboard is a dynamic admin page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- invoking LiteSpeed Cache's own integration hook.
    }

    public function render_dashboard() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get listing counts from listings module
        $total_listings = $this->listings->get_listings_count();
        $edited_listings = $this->listings->get_edited_listings_count();
        
        // Include the new tabbed interface
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/admin-tabs.php';
    }

    /**
     * Render the edit listing page
     */
    public function render_edit_listing_page() {
        $this->listings->render_edit_listing_page();
    }

    /**
     * Render the "Add New Listing" page (manual one-at-a-time creation, Free).
     */
    public function render_add_listing_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'turnkey-directories'));
        }
        $editable_fields = TURNKEYDIR_Listing_Editor::get_editable_fields();
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/add-listing.php';
    }

    /**
     * Register AJAX handlers
     */
    public function register_ajax_handlers() {
        // Existing handlers
        add_action('wp_ajax_turnkeydir_save_listing', array('TURNKEYDIR_Listing_Editor', 'ajax_save_listing'));
        add_action('wp_ajax_turnkeydir_create_listing', array('TURNKEYDIR_Listing_Editor', 'ajax_create_listing'));
        add_action('wp_ajax_turnkeydir_upload_image', array($this, 'ajax_upload_image'));
        add_action('wp_ajax_turnkeydir_revert_field', array('TURNKEYDIR_Listing_Editor', 'ajax_revert_field'));
        
        // Geocoding handlers
        add_action('wp_ajax_turnkeydir_geocode_address', array($this, 'ajax_geocode_address'));
        add_action('wp_ajax_turnkeydir_reverse_geocode', array($this, 'ajax_reverse_geocode'));

        // Listings dashboard AJAX
        add_action('wp_ajax_turnkeydir_get_listings_data', array($this, 'ajax_get_listings_data'));

        // Invalidate listing filter cache after imports
        add_action('turnkeydir_post_import_complete', function () { delete_transient('turnkeydir_listing_filters'); });

        // Bulk action handlers
        add_action('wp_ajax_turnkeydir_export_listings', array($this, 'ajax_export_listings'));
        add_action('wp_ajax_turnkeydir_delete_listings', array($this, 'ajax_delete_listings'));
        add_action('wp_ajax_turnkeydir_export_all_listings', array($this, 'ajax_export_all_listings'));
        add_action('wp_ajax_turnkeydir_delete_all_listings', array($this, 'ajax_delete_all_listings'));
        add_action('wp_ajax_turnkeydir_download_export', array($this, 'ajax_download_export'));

        // Mapillary refresh handlers
        add_action('wp_ajax_turnkeydir_refresh_mapillary', array($this, 'ajax_refresh_mapillary'));
        add_action('wp_ajax_turnkeydir_mapillary_status', array($this, 'ajax_mapillary_status'));
        add_action('wp_ajax_turnkeydir_process_mapillary_one', array($this, 'ajax_process_mapillary_one'));
        add_action('wp_ajax_turnkeydir_stop_mapillary', array($this, 'ajax_stop_mapillary'));

        // Settings save (AJAX)
        add_action('wp_ajax_turnkeydir_save_settings', array($this, 'ajax_save_settings'));

        // Sitemap
        add_action('wp_ajax_turnkeydir_regenerate_sitemap', array($this, 'ajax_regenerate_sitemap'));
        add_action('wp_ajax_turnkeydir_submit_sitemap', array($this, 'ajax_submit_sitemap'));
        add_action('wp_ajax_turnkeydir_save_sitemap_settings', array($this, 'ajax_save_sitemap_settings'));

        // Wizard actions
        add_action('wp_ajax_turnkeydir_restart_wizard', array($this, 'ajax_restart_wizard'));
    }

    /**
     * AJAX handler for geocoding an address using Nominatim
     */
    public function ajax_geocode_address() {
        // SECURITY FIX: Check nonce and capability
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!isset($_GET['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'turnkeydir_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }

        // Check user capability
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        // Check if address is provided
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!isset($_GET['address']) || empty($_GET['address'])) {
            wp_send_json_error( esc_html__('No address provided.', 'turnkey-directories'));
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $address = sanitize_text_field( wp_unslash( $_GET['address'] ) );
        
        // Call Nominatim API with proper user-agent
        $response = wp_remote_get(add_query_arg(
            array(
                'q' => $address,
                'format' => 'json',
                'addressdetails' => 1,
                'limit' => 1
            ),
            'https://nominatim.openstreetmap.org/search'
        ), array(
            'user-agent' => get_bloginfo('name') . ' / Turnkey Directories Plugin',
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error( esc_html__('Failed to contact geocoding service.', 'turnkey-directories'));
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body);
        
        if (empty($data)) {
            wp_send_json_error( esc_html__('No results found.', 'turnkey-directories'));
        }
        
        wp_send_json_success($data);
    }

    /**
     * AJAX handler for reverse geocoding coordinates using Nominatim
     */
    public function ajax_reverse_geocode() {
        // SECURITY FIX: Check nonce and capability
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!isset($_GET['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'turnkeydir_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }

        // Check user capability
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        // Check if coordinates are provided
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!isset($_GET['lat']) || !isset($_GET['lng'])) {
            wp_send_json_error( esc_html__('Coordinates not provided.', 'turnkey-directories'));
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $lat = (float) $_GET['lat'];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $lng = (float) $_GET['lng'];
        
        // Call Nominatim API with proper user-agent
        $response = wp_remote_get(add_query_arg(
            array(
                'lat' => $lat,
                'lon' => $lng,
                'format' => 'json',
                'addressdetails' => 1,
                'zoom' => 18
            ),
            'https://nominatim.openstreetmap.org/reverse'
        ), array(
            'user-agent' => get_bloginfo('name') . ' / Turnkey Directories Plugin',
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error( esc_html__('Failed to contact reverse geocoding service.', 'turnkey-directories'));
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body);
        
        if (empty($data) || !isset($data->address)) {
            wp_send_json_error( esc_html__('No address found for these coordinates.', 'turnkey-directories'));
        }
        
        wp_send_json_success($data->address);
    }

    /**
     * AJAX handler for image upload
     */
    public function ajax_upload_image() {
        // SECURITY FIX: Check nonce and capability
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }

        // Check user capability
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        // Check if listing_id is provided
        if (!isset($_POST['listing_id']) || empty($_POST['listing_id'])) {
            wp_send_json_error( esc_html__('No listing ID provided.', 'turnkey-directories'));
        }

        // Check if file is uploaded
        if (!isset($_FILES['image']) || empty($_FILES['image']['name'])) {
            wp_send_json_error( esc_html__('No file uploaded.', 'turnkey-directories'));
        }
        
        $listing_id = (int) $_POST['listing_id'];
        
        // Check file type (support modern formats: HEIC, WebP, AVIF, etc.)
        $allowed_types = array(
            'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
            'image/webp', 'image/heic', 'image/heif', 'image/avif',
            'image/bmp', 'image/tiff',
        );
        $allowed_exts = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'avif', 'bmp', 'tiff', 'tif');
        $image_name = sanitize_file_name( wp_unslash( $_FILES['image']['name'] ) );
        $file_type = wp_check_filetype(basename($image_name));
        $file_ext = strtolower(pathinfo($image_name, PATHINFO_EXTENSION));
        if (!in_array($file_type['type'], $allowed_types) && !in_array($file_ext, $allowed_exts)) {
            wp_send_json_error( esc_html__('Invalid file type. Supported: JPEG, PNG, GIF, WebP, HEIC, AVIF, BMP, TIFF.', 'turnkey-directories'));
        }
        
        // PR-20 (audit §6, ForbiddenFunctions ERROR): replaced the previous
        // `move_uploaded_file()` call with `wp_handle_upload()`. WP.org PCP
        // forbids the raw PHP function because it bypasses WordPress's
        // upload-validation pipeline (sanitised filename, MIME re-check,
        // automatic SAPI handling for non-CGI environments, hooks for
        // antivirus integration). We register a temporary upload_dir filter
        // so the file lands in our existing turnkeydir-listings/Y/m subdirectory.
        $subdir       = '/turnkeydir-listings/' . gmdate( 'Y/m' );
        $custom_subdir_filter = static function ( $dirs ) use ( $subdir ) {
            $dirs['subdir'] = $subdir;
            $dirs['path']   = $dirs['basedir'] . $subdir;
            $dirs['url']    = $dirs['baseurl'] . $subdir;
            return $dirs;
        };
        add_filter( 'upload_dir', $custom_subdir_filter );

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $movefile = wp_handle_upload( $_FILES['image'], array( 'test_form' => false ) );
        remove_filter( 'upload_dir', $custom_subdir_filter );

        if ( ! $movefile || isset( $movefile['error'] ) ) {
            $msg = isset( $movefile['error'] ) ? (string) $movefile['error'] : esc_html__( 'Failed to move uploaded file.', 'turnkey-directories' );
            wp_send_json_error( $msg );
        }

        $url = $movefile['url'];
        
        // Delegate override save to the single source of truth
        $save_result = TURNKEYDIR_Listing_Editor::save_listing($listing_id, array('mapillary_image_url' => $url));
        
        if (is_wp_error($save_result)) {
            wp_send_json_error($save_result->get_error_message());
        }
        
        wp_send_json_success(array(
            'message' => __('Image uploaded successfully.', 'turnkey-directories'),
            'url' => $url
        ));
    }

    /**
     * Allow modern image formats (HEIC, AVIF, WebP, etc.) for uploads made
     * from this plugin's own admin screens.
     *
     * Scoped: the extra types apply only while a TurnkeyDir admin page (or one of
     * the plugin's own AJAX actions) is handling the request — site-wide
     * upload policy is the site owner's, not this plugin's.
     */
    public function add_image_mime_types($mimes) {
        $is_turnkeydir_context = false;

        if (wp_doing_ajax()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check; the AJAX handlers themselves verify nonces.
            $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
            $is_turnkeydir_context = (strpos($action, 'turnkeydir_') === 0);
        } elseif (is_admin()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            $is_turnkeydir_context = (strpos($page, 'turnkeydir-') === 0);
        }

        if (!$is_turnkeydir_context) {
            return $mimes;
        }

        $mimes['webp'] = 'image/webp';
        $mimes['heic'] = 'image/heic';
        $mimes['heif'] = 'image/heif';
        $mimes['avif'] = 'image/avif';
        $mimes['bmp']  = 'image/bmp';
        $mimes['tiff'] = 'image/tiff';
        $mimes['tif']  = 'image/tiff';
        return $mimes;
    }

    /**
     * AJAX handler for listings dashboard table data
     */
    public function ajax_get_listings_data() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_listings_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $page     = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? min(100, max(5, absint($_POST['per_page']))) : 20;
        $search   = isset($_POST['search']) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $category = isset($_POST['category']) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        $country  = isset($_POST['country']) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
        $state_f  = isset($_POST['state']) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
        $city     = isset($_POST['city']) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
        $status   = isset($_POST['status']) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
        $orderby  = isset($_POST['orderby']) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'business_name';
        $order    = isset($_POST['order']) && 'DESC' === strtoupper(sanitize_text_field(wp_unslash($_POST['order']))) ? 'DESC' : 'ASC';

        $allowed_orderby = array('business_name', 'business_niche', 'city', 'state', 'country', 'is_edited');
        if ($orderby === 'has_image') {
            $orderby = 'business_name';
        }
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'business_name';
        }

        $where  = array();
        $values = array();

        if ($search !== '') {
            $like     = '%' . $wpdb->esc_like($search) . '%';
            $where[]  = '(business_name LIKE %s OR business_niche LIKE %s OR city LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }
        if ($category !== '') {
            $where[]  = 'business_niche = %s';
            $values[] = $category;
        }
        if ($country !== '') {
            $where[]  = 'country = %s';
            $values[] = $country;
        }
        if ($state_f !== '') {
            $where[]  = 'state = %s';
            $values[] = $state_f;
        }
        if ($city !== '') {
            $where[]  = 'city = %s';
            $values[] = $city;
        }
        if ($status === 'edited') {
            $where[] = 'is_edited = 1';
        } elseif ($status === 'default') {
            $where[] = 'is_edited = 0';
        } elseif ($status === 'claimed') {
            $where[] = 'claimed = 1';
        } elseif ($status === 'sponsored') {
            $where[] = 'sponsored = 1';
        } elseif ($status === 'verified') {
            $where[] = 'verified = 1';
        } elseif ($status === 'boosted') {
            // priority_boost is a TINYINT flag today; >= 1 also tolerates a
            // future weighted value without changing this filter.
            $where[] = 'priority_boost >= 1';
        }

        $where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        // Total count
        $count_sql = "SELECT COUNT(*) FROM $table_name $where_clause";
        if (!empty($values)) {
            $count_sql = $wpdb->prepare($count_sql, $values);
        }
        $total = (int) $wpdb->get_var($count_sql);

        // Paginated data — mirrors the proven older-version query structure.
        // The CASE is inlined directly in ORDER BY, matching the working
        // pattern. "Displayable image" mirrors TURNKEYDIR_Utils::has_displayable_image:
        // non-empty AND not hosted on a blocked host (turnkeydir_blocked_image_hosts —
        // the plugin never renders images from those hosts).
        $pg_offset = ($page - 1) * $per_page;
        $blocked_hosts_sql = '';
        foreach (turnkeydir_blocked_image_hosts() as $blocked_host) {
            $blocked_hosts_sql .= $wpdb->prepare(' AND mapillary_image_url NOT LIKE %s', '%' . $wpdb->esc_like($blocked_host) . '%');
        }

        $data_sql = "SELECT id, business_name, business_niche, country, state, city, slug, mapillary_image_url, is_edited
                     FROM $table_name $where_clause
                     ORDER BY CASE WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0'{$blocked_hosts_sql} THEN 0 ELSE 1 END,
                     $orderby $order
                     LIMIT %d OFFSET %d";

        $prepared_values = $values;
        $prepared_values[] = $per_page;
        $prepared_values[] = $pg_offset;

        $listings_raw = $wpdb->get_results($wpdb->prepare($data_sql, $prepared_values));

        $listings = array();
        foreach ($listings_raw as $l) {
            $url = isset($l->mapillary_image_url) ? trim($l->mapillary_image_url) : '';
            // Match the front-end renderer: a non-empty column is NOT "an image"
            // if it holds a Google URL (the single-listing template discards
            // those), otherwise the row shows green but renders nothing.
            $has_image = TURNKEYDIR_Utils::has_displayable_image($url);

            if ($has_image) {
                $is_user_upload = (strpos($url, 'turnkeydir-listings') !== false || strpos($url, 'turnkeydir-imports') !== false);
                $image_type = $is_user_upload ? 'uploaded' : 'mapillary';
            } else {
                $image_type = 'none';
            }

            $listings[] = array(
                'id'             => $l->id,
                'business_name'  => $l->business_name,
                'business_niche' => $l->business_niche,
                'country'        => $l->country,
                'state'          => $l->state,
                'city'           => $l->city,
                'is_edited'      => $l->is_edited,
                'image_type'     => $image_type,
                'view_url'       => home_url('/' . $l->slug . '/'),
                'edit_url'       => admin_url('admin.php?page=turnkeydir-edit-listing&id=' . $l->id),
            );
        }

        // KPI stats (same displayable-image definition as above)
        $kpi_sql = "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_edited = 1 THEN 1 ELSE 0 END) AS edited,
            SUM(CASE WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0'{$blocked_hosts_sql} THEN 1 ELSE 0 END) AS with_images,
            COUNT(DISTINCT business_niche) AS categories
            FROM $table_name";
        $kpis = $wpdb->get_row($kpi_sql, ARRAY_A);

        // Filter dropdown values (cached)
        $filters = $this->get_cached_listing_filters();

        // Pagination info
        $total_pages = max(1, ceil($total / $per_page));
        $start = $total > 0 ? ($page - 1) * $per_page + 1 : 0;
        $end   = min($page * $per_page, $total);

        wp_send_json_success(array(
            'listings'   => $listings,
            'pagination' => array(
                'current'      => $page,
                'total_pages'  => $total_pages,
                'total'        => $total,
                'per_page'     => $per_page,
                'showing_text' => $total > 0
                    /* translators: 1: first row index, 2: last row index, 3: total row count */
                    ? sprintf( esc_html__( 'Showing %1$s-%2$s of %3$s', 'turnkey-directories' ), number_format_i18n( $start ), number_format_i18n( $end ), number_format_i18n( $total ) )
                    : esc_html__( 'No listings found', 'turnkey-directories' ),
            ),
            'kpis'    => $kpis,
            'filters' => $filters,
        ));
    }

    /**
     * Get cached filter dropdown values for listings dashboard
     */
    private function get_cached_listing_filters() {
        $cached = get_transient('turnkeydir_listing_filters');
        if ($cached !== false) {
            return $cached;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $filters = array(
            'categories' => $wpdb->get_col("SELECT DISTINCT business_niche FROM $table_name WHERE business_niche != '' ORDER BY business_niche ASC"),
            'countries'  => $wpdb->get_col("SELECT DISTINCT country FROM $table_name WHERE country != '' ORDER BY country ASC"),
            'states'     => $wpdb->get_col("SELECT DISTINCT state FROM $table_name WHERE state != '' ORDER BY state ASC"),
            'cities'     => $wpdb->get_col("SELECT DISTINCT city FROM $table_name WHERE city != '' ORDER BY city ASC"),
        );

        set_transient('turnkeydir_listing_filters', $filters, 5 * MINUTE_IN_SECONDS);
        return $filters;
    }

    /**
     * AJAX handler for exporting listings to CSV
     */
    public function ajax_export_listings() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_export_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }
        if (!isset($_POST['listing_ids']) || !is_array($_POST['listing_ids'])) {
            wp_send_json_error( esc_html__('No listings selected for export.', 'turnkey-directories'));
        }

        $listing_ids = array_map('intval', $_POST['listing_ids']);
        if (empty($listing_ids)) {
            wp_send_json_error( esc_html__('No valid listings selected for export.', 'turnkey-directories'));
        }

        try {
            global $wpdb;
            $listings_table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';

            $placeholders = implode(',', array_fill(0, count($listing_ids), '%d'));

            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $listings_table WHERE id IN ($placeholders)",
                $listing_ids
            ), ARRAY_A);

            if (empty($listings)) {
                wp_send_json_error( esc_html__('No listings found with the provided IDs.', 'turnkey-directories'));
            }

            $listings = $this->apply_overrides($listings, $listing_ids, $overrides_table);

            $csv      = $this->generate_csv($listings);
            $filename = 'listings-export-' . gmdate('Y-m-d') . '.csv';
            $result   = $this->save_export_file($csv, $filename);

            wp_send_json_success($result);
        } catch (\Throwable $e) {
            wp_send_json_error( esc_html__('Export failed: ', 'turnkey-directories') . $e->getMessage());
        }
    }

    /**
     * AJAX handler for deleting listings
     */
    public function ajax_delete_listings() {
        try {
            // SECURITY FIX: Check nonce and capability
            if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_delete_nonce')) {
                wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
                return;
            }
            
            // Check user capability
            if (!current_user_can('manage_options')) {
                wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
                return;
            }
            
            // Check if listing IDs are provided
            if (!isset($_POST['listing_ids']) || !is_array($_POST['listing_ids'])) {
                wp_send_json_error( esc_html__('No listings selected for deletion.', 'turnkey-directories'));
                return;
            }
            
            $listing_ids = array_map('intval', $_POST['listing_ids']);
            
            if (empty($listing_ids)) {
                wp_send_json_error( esc_html__('No valid listings selected for deletion.', 'turnkey-directories'));
                return;
            }
            
            // Delete listings
            global $wpdb;
            $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
            
            // First check if the tables exist
            $listings_table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $listings_table)) === $listings_table;
            $overrides_table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table;
            
            if (!$listings_table_exists) {
                wp_send_json_error( esc_html__('Listings table does not exist. Please deactivate and reactivate the plugin.', 'turnkey-directories'));
                return;
            }
            
            // Start transaction
            $wpdb->query('START TRANSACTION');
            
            try {
                // Prepare placeholders for the IN clause
                $placeholders = implode(',', array_fill(0, count($listing_ids), '%d'));
                
                // Get slugs for cache clearing (with error handling)
                if (!empty($placeholders)) {
                    $query = $wpdb->prepare(
                        "SELECT id, slug FROM $listings_table WHERE id IN ($placeholders)",
                        $listing_ids
                    );
                    $listings = $wpdb->get_results($query);
                    
                    // Check for database error
                    if ($wpdb->last_error) {
                        throw new Exception("Database error fetching listings: " . $wpdb->last_error);
                    }
                }
                
                // Delete from overrides table first if it exists
                if ($overrides_table_exists) {
                    $wpdb->query($wpdb->prepare(
                        "DELETE FROM $overrides_table WHERE listing_id IN ($placeholders)",
                        $listing_ids
                    ));
                    
                    // Check for database error
                    if ($wpdb->last_error) {
                        throw new Exception("Database error deleting from overrides: " . $wpdb->last_error);
                    }
                }
                
                // Delete from listings table
                $deleted = $wpdb->query($wpdb->prepare(
                    "DELETE FROM $listings_table WHERE id IN ($placeholders)",
                    $listing_ids
                ));
                
                // Check for database error
                if ($wpdb->last_error) {
                    throw new Exception("Database error deleting listings: " . $wpdb->last_error);
                }
                
                // Commit transaction
                $wpdb->query('COMMIT');

                // Clear cache for deleted listings if the Directory class exists
                if (class_exists('TURNKEYDIR_Directory') && isset($listings) && is_array($listings)) {
                    foreach ($listings as $listing) {
                        if (isset($listing->id) && isset($listing->slug)) {
                            TURNKEYDIR_Directory::clear_listing_cache($listing->id, $listing->slug);
                        }
                    }

                    // Also clear the directory cache
                    TURNKEYDIR_Directory::clear_cache();
                }

                delete_transient('turnkeydir_listing_filters');

                // Listing lifecycle: consumed by the sitemap auto-regenerate
                // (once per request) and the documented per-listing add-on hook.
                foreach ($listing_ids as $deleted_id) {
                    do_action('turnkeydir_listing_deleted', (int) $deleted_id);
                    do_action('turnkeydir_after_listing_delete', (int) $deleted_id);
                }

                wp_send_json_success(array(
                    'message' => sprintf(
                        /* translators: %d: number of listings deleted */
                        _n( '%d listing deleted successfully.', '%d listings deleted successfully.', $deleted, 'turnkey-directories' ),
                        $deleted
                    )
                ));
                
            } catch (Exception $e) {
                turnkeydir_debug_log("Delete Error", $e->getMessage());
                
                // Rollback on error
                $wpdb->query('ROLLBACK');
                wp_send_json_error( esc_html__('An error occurred while deleting listings.', 'turnkey-directories') . ' ' . $e->getMessage());
            }
        } catch (Exception $outer_e) {
            turnkeydir_debug_log("Critical Error", $outer_e->getMessage());
            wp_send_json_error( esc_html__('A critical error occurred during deletion.', 'turnkey-directories') . ' ' . $outer_e->getMessage());
        }
    }

    /**
     * AJAX handler for deleting ALL listings (select-all-global)
     */
    public function ajax_delete_all_listings() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_delete_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        try {
            global $wpdb;
            $listings_table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';

            $wpdb->query('START TRANSACTION');

            $overrides_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table;
            if ($overrides_exists) {
                $wpdb->query("DELETE FROM $overrides_table");
                if ($wpdb->last_error) {
                    throw new Exception($wpdb->last_error);
                }
            }

            $deleted = $wpdb->query("DELETE FROM $listings_table");
            if ($wpdb->last_error) {
                throw new Exception($wpdb->last_error);
            }

            $wpdb->query('COMMIT');

            if (class_exists('TURNKEYDIR_Directory')) {
                TURNKEYDIR_Directory::clear_cache();
            }
            delete_transient('turnkeydir_listing_filters');

            // Listing lifecycle: every listing is gone — one signal is enough
            // for the sitemap regenerate + any add-on listeners.
            do_action('turnkeydir_listing_deleted', 0);

            wp_send_json_success(array(
                'message' => sprintf(
                    /* translators: %d: number of listings deleted */
                    _n( '%d listing deleted successfully.', '%d listings deleted successfully.', $deleted, 'turnkey-directories' ),
                    $deleted
                ),
            ));
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error( esc_html__('An error occurred while deleting listings.', 'turnkey-directories') . ' ' . $e->getMessage());
        }
    }

    /**
     * AJAX handler for exporting all listings to CSV
     */
    public function ajax_export_all_listings() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_export_nonce')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        try {
            $max_execution = ini_get('max_execution_time');
            if ($max_execution > 0) {
                @set_time_limit(max(120, $max_execution * 2)); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- needed for large CSV imports
            }

            global $wpdb;
            $listings_table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';

            $batch_size     = 1000;
            $offset         = 0;
            $all_listings   = array();
            $total_listings = (int) $wpdb->get_var("SELECT COUNT(*) FROM $listings_table");
            $overrides_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table);

            while (true) {
                $batch_listings = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM $listings_table ORDER BY id ASC LIMIT %d OFFSET %d",
                    $batch_size, $offset
                ), ARRAY_A);

                if (empty($batch_listings)) {
                    break;
                }

                if ($overrides_exists) {
                    $listing_ids  = array_column($batch_listings, 'id');
                    $batch_listings = $this->apply_overrides($batch_listings, $listing_ids, $overrides_table);
                }

                $all_listings = array_merge($all_listings, $batch_listings);
                $offset += $batch_size;

                if (count($all_listings) >= $total_listings) {
                    break;
                }
            }

            $csv      = $this->generate_csv($all_listings);
            $filename = 'all-listings-export-' . gmdate('Y-m-d') . '.csv';
            $result   = $this->save_export_file($csv, $filename);
            $result['count'] = count($all_listings);

            wp_send_json_success($result);
        } catch (\Throwable $e) {
            wp_send_json_error( esc_html__('Export failed: ', 'turnkey-directories') . $e->getMessage());
        }
    }

    /**
     * Apply overrides from the overrides table to listings.
     */
    private function apply_overrides($listings, $listing_ids, $overrides_table) {
        global $wpdb;

        $overrides_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table);
        if (!$overrides_exists || empty($listing_ids)) {
            return $listings;
        }

        $placeholders  = implode(',', array_fill(0, count($listing_ids), '%d'));
        $overrides_raw = $wpdb->get_results($wpdb->prepare(
            "SELECT listing_id, field_name, field_value FROM $overrides_table WHERE listing_id IN ($placeholders)",
            $listing_ids
        ), ARRAY_A);

        if (empty($overrides_raw)) {
            return $listings;
        }

        $overrides = array();
        foreach ($overrides_raw as $ov) {
            $overrides[$ov['listing_id']][$ov['field_name']] = $ov['field_value'];
        }

        foreach ($listings as &$listing) {
            if (isset($overrides[$listing['id']])) {
                foreach ($overrides[$listing['id']] as $field => $value) {
                    $listing[$field] = $value;
                }
            }
        }
        unset($listing);

        return $listings;
    }

    /**
     * Save CSV string to a temp file in uploads and return download info.
     */
    private function save_export_file($csv, $filename) {
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/turnkeydir-exports';

        if (!file_exists($export_dir)) {
            wp_mkdir_p($export_dir);
        }

        $htaccess = $export_dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Options -Indexes\n");
        }

        $token     = wp_generate_password(16, false);
        $safe_name = sanitize_file_name($filename);
        $file_path = $export_dir . '/' . $token . '-' . $safe_name;

        $bom = "\xEF\xBB\xBF";
        $written = file_put_contents($file_path, $bom . $csv);

        if ($written === false) {
            wp_send_json_error( esc_html__('Could not write export file.', 'turnkey-directories'));
        }

        set_transient('turnkeydir_export_' . $token, array(
            'file' => $file_path,
            'name' => $safe_name,
        ), HOUR_IN_SECONDS);

        $download_url = add_query_arg(array(
            'action' => 'turnkeydir_download_export',
            'token'  => $token,
            'nonce'  => wp_create_nonce('turnkeydir_download_' . $token),
        ), admin_url('admin-ajax.php'));

        return array(
            'download_url' => $download_url,
            'filename'     => $safe_name,
        );
    }

    /**
     * Serve a previously generated export file for download.
     */
    public function ajax_download_export() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $token = isset($_GET['token']) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $nonce = isset($_GET['nonce']) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

        if (!wp_verify_nonce($nonce, 'turnkeydir_download_' . $token)) {
            wp_die( esc_html__('Invalid download link.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_die( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        $data = get_transient('turnkeydir_export_' . $token);
        if (!$data || !file_exists($data['file'])) {
            wp_die( esc_html__('Export file not found or has expired. Please export again.', 'turnkey-directories'));
        }

        $file_path = $data['file'];
        $file_name = $data['name'];

        delete_transient('turnkeydir_export_' . $token);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file_name . '"');
        header('Content-Length: ' . filesize($file_path));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        // PR-20 (audit §6, file_system_operations_readfile ERROR):
        // readfile() is the correct PHP idiom for streaming a file to
        // the HTTP response without buffering it into PHP memory.
        // WP_Filesystem::get_contents() would load the whole CSV into
        // RAM, which defeats the streaming download. Suppress PCP per
        // call (the suppression must be inline on the readfile line for
        // PCP to honour it; the line-above form was ignored).
        readfile($file_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming CSV download; WP_Filesystem buffers into memory.

        @wp_delete_file($file_path);

        exit;
    }

    /**
     * Generate CSV from listings data
     *
     * @param array $listings Array of listings data
     * @return string CSV data
     */
    private function generate_csv($listings) {
        if (empty($listings)) {
            return '';
        }

        $include_headers = get_option('turnkeydir_export_include_headers', 1);
        $csv_delimiter   = get_option('turnkeydir_csv_delimiter', ',');
        $delimiter       = ($csv_delimiter === 'tab') ? "\t" : (is_string($csv_delimiter) && strlen($csv_delimiter) === 1 ? $csv_delimiter : ',');

        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
        $all_field_definitions = TURNKEYDIR_Activator::get_all_possible_listing_fields();

        $field_labels = array('id' => __('ID', 'turnkey-directories'));
        foreach ($all_field_definitions as $field) {
            $field_labels[$field['name']] = $field['label'];
        }

        $selected_fields = get_option('turnkeydir_export_fields', false);

        if (empty($selected_fields) || !is_array($selected_fields)) {
            $selected_fields = array_keys($listings[0]);
        } else {
            $available_keys  = array_keys($listings[0]);
            $selected_fields = array_values(array_intersect($selected_fields, $available_keys));
            if (empty($selected_fields)) {
                $selected_fields = $available_keys;
            }
        }

        if (!in_array('id', $selected_fields)) {
            array_unshift($selected_fields, 'id');
        }

        $csv = '';

        if ($include_headers) {
            $header = array();
            foreach ($selected_fields as $f) {
                $header[] = $this->esc_csv_field(isset($field_labels[$f]) ? $field_labels[$f] : $f, $delimiter);
            }
            $csv .= implode($delimiter, $header) . "\r\n";
        }

        foreach ($listings as $listing) {
            $row = array();
            foreach ($selected_fields as $f) {
                $val = isset($listing[$f]) ? (string) $listing[$f] : '';
                $row[] = $this->esc_csv_field($val, $delimiter);
            }
            $csv .= implode($delimiter, $row) . "\r\n";
        }

        return $csv;
    }

    private function esc_csv_field($value, $delimiter) {
        $value = str_replace(array("\r\n", "\r"), "\n", (string) $value);
        // SECURITY: neutralize CSV/spreadsheet formula injection. A cell
        // beginning with = + - @ or a tab is treated as a formula by
        // Excel/Google Sheets; prefix a single quote so it renders as
        // literal text instead of executing.
        if ($value !== '' && in_array($value[0], array('=', '+', '-', '@', "\t"), true)) {
            $value = "'" . $value;
        }
        if (strpos($value, $delimiter) !== false || strpos($value, '"') !== false || strpos($value, "\n") !== false) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    /**
     * Admin init hook — settings registration is handled by TURNKEYDIR_Admin_Settings
     */
    public function admin_init() {
    }

    /**
     * AJAX handler for saving settings from the dashboard Settings tab.
     * Accepts form-serialized data, sanitizes each known option, and saves it.
     */
    public function ajax_save_settings() {
        check_ajax_referer('turnkeydir_save_settings', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        // Plain text options. The Mapillary client token was previously
        // here but is now routed through turnkeydir_set_secret() below so it is
        // encrypted at rest (PR-3, audit Section 2).
        $text_options = array(
            'turnkeydir_csv_delimiter',
        );

        // CSS unit options end up concatenated into generated stylesheet
        // text, so they are restricted to a fixed unit whitelist.
        $unit_options = array(
            'turnkeydir_font_size_unit',
            'turnkeydir_letter_spacing_unit',
            'turnkeydir_h1_size_unit', 'turnkeydir_h2_size_unit', 'turnkeydir_h3_size_unit',
            'turnkeydir_h4_size_unit', 'turnkeydir_p_size_unit',
        );

        // Secret options must be encrypted before storage.
        $secret_options = array(
            'turnkeydir_mapillary_client_token',
        );
        // Only this plugin's own settings are saved here; the Pro add-on
        // registers and saves its own options (keyword tracker etc.).
        $int_options = array(
            'turnkeydir_batch_size',
        );
        $bool_options = array(
            'turnkeydir_mapillary_enable',
            'turnkeydir_font_italic',
            'turnkeydir_export_include_headers',
            // Front-end opt-ins. All render as hidden-0 + checkbox-1 pairs in
            // the Settings form, so the !empty() loop below saves 0 when
            // unchecked and 1 when checked.
            'turnkeydir_show_powered_by',
        );
        $color_options = array(
            'turnkeydir_main_background_color',
            'turnkeydir_text_color',
            'turnkeydir_accent_color',
        );

        foreach ($text_options as $key) {
            if (isset($_POST[$key])) {
                update_option($key, sanitize_text_field(wp_unslash($_POST[$key])));
            }
        }
        foreach ($unit_options as $key) {
            if (isset($_POST[$key])) {
                update_option($key, turnkeydir_sanitize_css_unit(sanitize_text_field(wp_unslash($_POST[$key]))));
            }
        }
        foreach ($secret_options as $key) {
            if (isset($_POST[$key])) {
                $secret_value = sanitize_text_field(wp_unslash($_POST[$key]));
                // Secrets render as empty password fields once saved (they
                // are never echoed back into the page), so an empty
                // submission means "keep the stored value".
                if ($secret_value !== '') {
                    turnkeydir_set_secret($key, $secret_value);
                }
            }
        }
        foreach ($int_options as $key) {
            if (isset($_POST[$key])) {
                update_option($key, intval($_POST[$key]));
            }
        }
        foreach ($bool_options as $key) {
            update_option($key, !empty($_POST[$key]) ? 1 : 0);
        }
        foreach ($color_options as $key) {
            if (isset($_POST[$key])) {
                $color = sanitize_hex_color(wp_unslash($_POST[$key]));
                if ($color) {
                    update_option($key, $color);
                }
            }
        }

        $allowed_view_modes = array('classic', 'split', 'full-image');
        if (isset($_POST['turnkeydir_mapillary_view_mode'])) {
            $mode = sanitize_text_field(wp_unslash($_POST['turnkeydir_mapillary_view_mode']));
            if (!in_array($mode, $allowed_view_modes, true)) {
                $mode = 'classic';
            }
            $old_mode = get_option('turnkeydir_mapillary_view_mode', 'classic');
            update_option('turnkeydir_mapillary_view_mode', $mode);
            if ($mode !== $old_mode && function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }
        }

        // The GA4 visitor-tracking tag (Measurement ID + tracking toggles)
        // was removed from Free in 3.0.7, so nothing is saved for it here.

        // Inter is the bundled font; the rest are OS fonts. Fonts that would
        // require a remote font service are not offered (nothing loads one).
        $allowed_fonts = array(
            'Inter',
            'Arial', 'Helvetica', 'Georgia', 'Verdana',
        );
        if (isset($_POST['turnkeydir_font_family'])) {
            $font = sanitize_text_field(wp_unslash($_POST['turnkeydir_font_family']));
            if (!in_array($font, $allowed_fonts, true)) {
                $font = 'Inter';
            }
            update_option('turnkeydir_font_family', $font);
        }

        $allowed_transforms = array('none', 'capitalize', 'uppercase', 'lowercase');
        if (isset($_POST['turnkeydir_text_transform'])) {
            $t = sanitize_text_field(wp_unslash($_POST['turnkeydir_text_transform']));
            if (!in_array($t, $allowed_transforms, true)) {
                $t = 'none';
            }
            update_option('turnkeydir_text_transform', $t);
        }

        $float_options = array(
            'turnkeydir_line_height'    => array(0.8, 3.0),
            'turnkeydir_letter_spacing' => array(-2, 5),
            'turnkeydir_font_size'      => array(10, 72),
            'turnkeydir_h1_size'        => array(10, 72),
            'turnkeydir_h2_size'        => array(10, 60),
            'turnkeydir_h3_size'        => array(10, 48),
            'turnkeydir_h4_size'        => array(10, 36),
            'turnkeydir_p_size'         => array(10, 24),
        );
        foreach ($float_options as $key => $range) {
            if (isset($_POST[$key])) {
                $val = floatval($_POST[$key]);
                $val = max($range[0], min($range[1], $val));
                update_option($key, $val);
            }
        }

        $weight_options = array(
            'turnkeydir_font_weight',
            'turnkeydir_h1_weight', 'turnkeydir_h2_weight', 'turnkeydir_h3_weight',
            'turnkeydir_h4_weight', 'turnkeydir_p_weight',
        );
        $allowed_weights = array('100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold');
        foreach ($weight_options as $key) {
            if (isset($_POST[$key])) {
                $w = sanitize_text_field(wp_unslash($_POST[$key]));
                if (!in_array($w, $allowed_weights, true)) {
                    $w = '400';
                }
                update_option($key, $w);
            }
        }

        update_option('turnkeydir_typography_cache_buster', time());

        // The color/typography values are emitted INLINE in the page HTML
        // (wp_add_inline_style), so a full-page cache (LiteSpeed etc.) keeps
        // serving the old values until purged — the file-version cache buster
        // alone cannot refresh them. Purge page caches so appearance changes
        // are visible immediately.
        if (class_exists('TURNKEYDIR_Cache')) {
            TURNKEYDIR_Cache::clear_page_caches();
        }

        wp_send_json_success(array('message' => __('Settings saved successfully.', 'turnkey-directories')));
    }

    /**
     * Sanitize color value and clear cache to force style updates
     * 
     * @param string $color Color value to sanitize
     * @return string Sanitized color value
     */
    public function sanitize_color_and_clear_cache($color) {
        // Clear any existing caches to force style refresh
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Clear object cache
        wp_cache_delete('turnkeydir_dynamic_styles', 'turnkeydir');
        
        // Clear any page caches
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }
        
        // Clear plugin cache
        delete_transient('turnkeydir_color_cache');
        
        // Sanitize the color
        return sanitize_hex_color($color);
    }

    /**
     * Sanitize export fields array
     * 
     * @param array $fields Array of field names to sanitize
     * @return array Sanitized field names
     */
    public function sanitize_export_fields($fields) {
        if (!is_array($fields)) {
            return array();
        }
        
        // Get all valid fields from the field definitions
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
        $all_field_definitions = TURNKEYDIR_Activator::get_all_possible_listing_fields();
        $valid_fields = array_column($all_field_definitions, 'name');
        
        return array_intersect($fields, $valid_fields);
    }

    /**
     * Force update all listing slugs to match the new URL structure
     * This is added for backwards compatibility when upgrading from older versions
     * 
     * @param bool $force Whether to force update all slugs even if they seem correct
     * @return int Number of listings updated
     */
    public function update_all_slugs($force = false) {
        // Only run if we have permission
        if (!current_user_can('manage_options')) {
            return 0;
        }

        // Once-per-plugin-version guard: this is a migration routine, not a
        // per-request job. Hooked on admin_init, an unguarded run meant a
        // full-table scan (and a possible rewrite flush) on every admin page
        // load. The slug format only changes with a plugin update, so one
        // pass per installed version is sufficient; $force bypasses.
        if (!$force && get_option('turnkeydir_slugs_migrated_version') === TURNKEYDIR_VERSION) {
            return 0;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get all listings
        // SECURITY NOTE: Static query with no user input - table name from constant
        $listings = $wpdb->get_results("SELECT id, business_name, business_niche, country, state, city, slug FROM $table_name");

        if (empty($listings)) {
            update_option('turnkeydir_slugs_migrated_version', TURNKEYDIR_VERSION, false);
            return 0;
        }
        
        // Start a transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            $updated = 0;
            
            foreach ($listings as $listing) {
                // Format each component to create a clean URL
                $business_niche = sanitize_title($listing->business_niche);
                $country = sanitize_title($listing->country);
                $state = sanitize_title($listing->state);
                $city = sanitize_title($listing->city);
                $business_name = sanitize_title($listing->business_name);
                
                // Add fallbacks for empty values
                if (empty($business_niche)) $business_niche = 'uncategorized';
                if (empty($country)) $country = 'unknown-country';
                if (empty($state)) $state = 'unknown-state';
                if (empty($city)) $city = 'unknown-city';
                
                // Build the new slug with all components in the correct order
                $new_slug = sprintf(
                    '%s/%s/%s/%s/%s',
                    $business_niche,
                    $country,
                    $state,
                    $city,
                    $business_name
                );
                
                // Check if we need to update this slug
                $needs_update = $force || $listing->slug !== $new_slug;
                
                // If force is true or the current slug doesn't match the expected format
                if ($needs_update) {
                    // Update the database
                    $result = $wpdb->update(
                        $table_name,
                        array('slug' => $new_slug),
                        array('id' => $listing->id)
                    );
                    
                    if ($result !== false) {
                        $updated++;
                    }
                }
            }
            
            // Commit the transaction
            $wpdb->query('COMMIT');

            // Mark this plugin version as migrated so the admin_init hook
            // becomes a cheap option read until the next update.
            update_option('turnkeydir_slugs_migrated_version', TURNKEYDIR_VERSION, false);

            // Force a rewrite rule flush when any slug changes
            if ($updated > 0) {
                update_option('turnkeydir_force_rewrites', time());
                // Force an immediate flush if we can
                if (function_exists('flush_rewrite_rules')) {
                    flush_rewrite_rules(true);
                }
                // Only log when slugs actually changed. This runs on every
                // admin_init, so logging the zero-case spammed debug.log.
                turnkeydir_debug_log("Updated $updated listing slugs to new format");
            }

            return $updated;
            
        } catch (Exception $e) {
            // Rollback on error
            $wpdb->query('ROLLBACK');
            turnkeydir_debug_log("Error: Failed to update slugs", $e->getMessage());
            return 0;
        }
    }

    /**
     * AJAX handler for manually triggering Mapillary refresh
     * 
     * Supports two modes:
     *   - mode=reset : Clear ALL stored Mapillary URLs and start fresh batch processing
     *   - mode=missing : Only fetch images for listings that don't have one yet
     */
    public function ajax_refresh_mapillary() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');

        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            wp_send_json_error('Mapillary integration is not enabled. Please enable it in Settings and add your client token.');
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $mode = isset($_POST['mode']) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : 'reset';
        
        if ($mode === 'reset') {
            $cleared = $wpdb->query("
                UPDATE $table_name 
                SET mapillary_image_url = NULL 
                WHERE mapillary_image_url IS NOT NULL 
                  AND mapillary_image_url != ''
            ");
            turnkeydir_debug_log("[Mapillary Refresh] Cleared $cleared stored URLs for full re-fetch");
            $this->purge_mapillary_transients();
        }
        
        $total_count = (int) $wpdb->get_var("
            SELECT COUNT(*) FROM $table_name 
            WHERE latitude IS NOT NULL AND longitude IS NOT NULL 
            AND latitude != 0 AND longitude != 0
            AND (mapillary_image_url IS NULL OR mapillary_image_url = '')
        ");
        
        if ($total_count == 0) {
            delete_option('turnkeydir_mapillary_queue');
            wp_send_json_success(array(
                'total' => 0,
                'stats' => $this->get_mapillary_stats()
            ));
            return;
        }
        
        // Store queue state -- the status poll endpoint drives processing
        update_option('turnkeydir_mapillary_queue', array(
            'status'  => 'running',
            'started' => time(),
            'updated' => time(),
        ), false);
        
        $this->clear_mapillary_cron_events();
        
        wp_send_json_success(array(
            'total' => $total_count,
            'stats' => $this->get_mapillary_stats()
        ));
    }
    
    /**
     * Lightweight status-only endpoint. Returns stats instantly, never calls the API.
     */
    public function ajax_mapillary_status() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $queue = get_option('turnkeydir_mapillary_queue', array());
        $is_running = !empty($queue) && ($queue['status'] ?? '') === 'running';
        
        wp_send_json_success(array(
            'running' => $is_running,
            'stats'   => $this->get_mapillary_stats(),
        ));
    }
    
    /**
     * Dedicated processing endpoint. Processes ONE listing per call.
     * Separated from status so a hanging API call can't block stat updates.
     * The browser fires this with a short timeout and aborts if it takes too long.
     */
    public function ajax_process_mapillary_one() {
        @set_time_limit(15); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- per-image worker bound
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $queue = get_option('turnkeydir_mapillary_queue', array());
        if (empty($queue) || ($queue['status'] ?? '') !== 'running') {
            wp_send_json_success(array('done' => true));
            return;
        }
        
        $this->process_one_mapillary_listing();
        
        // Signal retry phase so the client can add extra delay between calls
        $queue = get_option('turnkeydir_mapillary_queue', array());
        $is_retrying = !empty($queue['retry_started']);
        
        wp_send_json_success(array('done' => false, 'retrying' => $is_retrying));
    }
    
    /**
     * AJAX endpoint to stop the background Mapillary worker.
     * Sets the queue status to 'stopped'; the worker checks this each iteration.
     */
    public function ajax_stop_mapillary() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $queue = get_option('turnkeydir_mapillary_queue', array());
        if (!empty($queue)) {
            $queue['status'] = 'stopped';
            update_option('turnkeydir_mapillary_queue', $queue, false);
        }
        
        wp_send_json_success(array(
            'stats' => $this->get_mapillary_stats(),
            'queue' => $queue,
        ));
    }
    
    /**
     * Process a single Mapillary listing inline.
     * Called from the processing endpoint -- each browser call processes one listing.
     * 
     * Markers:
     *   NULL/''  = not yet checked
     *   'err'    = API error/timeout on first attempt (will be retried)
     *   'err2'   = being retried (second attempt in progress)
     *   '0'      = confirmed no Mapillary coverage (or failed after all retries)
     *   URL      = has an image
     * 
     * Flow: unchecked -> 'err' on fail -> retry pass converts 'err' to 'err2' ->
     *        'err2' on second fail -> mark '0' (give up) -> done
     * 
     * Pre-marks as 'err'/'err2' before calling the API so that if PHP dies
     * mid-request, the listing is retried later instead of permanently lost.
     */
    private function process_one_mapillary_listing() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
        $coords_where = "latitude IS NOT NULL AND longitude IS NOT NULL AND latitude != 0 AND longitude != 0";
        
        if (empty($token)) return;
        
        // Phase 1: Process unchecked listings (NULL or empty)
        $listing = $wpdb->get_row(
            "SELECT id, latitude, longitude FROM $table_name 
             WHERE $coords_where AND (mapillary_image_url IS NULL OR mapillary_image_url = '')
             ORDER BY id ASC LIMIT 1"
        );
        $is_retry = false;
        
        if (!$listing) {
            // Phase 2: Retry errored listings
            // First, promote 'err' to 'err2' in bulk (marks start of retry pass)
            $queue = get_option('turnkeydir_mapillary_queue', array());
            if (empty($queue['retry_started'])) {
                $err_count = (int) $wpdb->get_var(
                    "SELECT COUNT(*) FROM $table_name WHERE $coords_where AND mapillary_image_url = 'err'"
                );
                if ($err_count > 0) {
                    $wpdb->query("UPDATE $table_name SET mapillary_image_url = 'err2' WHERE $coords_where AND mapillary_image_url = 'err'");
                    $queue['retry_started'] = true;
                    $queue['retry_count'] = $err_count;
                    $queue['updated'] = time();
                    update_option('turnkeydir_mapillary_queue', $queue, false);
                    turnkeydir_debug_log("[Mapillary] Starting retry pass for $err_count failed listings");
                }
            }
            
            $listing = $wpdb->get_row(
                "SELECT id, latitude, longitude FROM $table_name 
                 WHERE $coords_where AND mapillary_image_url = 'err2'
                 ORDER BY id ASC LIMIT 1"
            );
            $is_retry = true;
        }
        
        if (!$listing) {
            // All done -- no unchecked, no errored listings left
            $queue = get_option('turnkeydir_mapillary_queue', array());
            $queue['status'] = 'done';
            $queue['updated'] = time();
            update_option('turnkeydir_mapillary_queue', $queue, false);
            return;
        }
        
        // Pre-mark: 'err' for first attempt, 'err2' stays for retries
        if (!$is_retry) {
            $wpdb->update($table_name, array('mapillary_image_url' => 'err'), array('id' => $listing->id), array('%s'), array('%d'));
        }
        
        $lat = floatval($listing->latitude);
        $lon = floatval($listing->longitude);
        
        // Use longer timeout for retries (6s vs 3s) to give the API a better chance
        $timeout = $is_retry ? 6 : 3;
        
        $image_data = $this->fast_mapillary_lookup($lat, $lon, $token, $timeout);
        
        if ($image_data && isset($image_data['id'])) {
            // Found an image
            $thumb_url = $this->fast_mapillary_thumbnail($image_data['id'], $token, $timeout);
            if (!empty($thumb_url)) {
                $wpdb->update($table_name, array('mapillary_image_url' => $thumb_url), array('id' => $listing->id), array('%s'), array('%d'));
            } else {
                $embed_url = sprintf('https://www.mapillary.com/embed?image_key=%s&style=photo', esc_attr($image_data['id']));
                $wpdb->update($table_name, array('mapillary_image_url' => $embed_url), array('id' => $listing->id), array('%s'), array('%d'));
            }
        } elseif ($image_data === null) {
            // Confirmed no coverage (API returned 200 with empty results)
            $wpdb->update($table_name, array('mapillary_image_url' => '0'), array('id' => $listing->id), array('%s'), array('%d'));
        } elseif ($is_retry) {
            // Second failure on retry -- give up and mark as no coverage
            $wpdb->update($table_name, array('mapillary_image_url' => '0'), array('id' => $listing->id), array('%s'), array('%d'));
            turnkeydir_debug_log("[Mapillary] Listing {$listing->id} failed twice, marking as no coverage");
        }
        // First-attempt API error: 'err' stays, will be retried in Phase 2
        
        $queue = get_option('turnkeydir_mapillary_queue', array());
        $queue['updated'] = time();
        update_option('turnkeydir_mapillary_queue', $queue, false);
    }
    
    
    /**
     * Fast Mapillary image lookup with progressive bbox expansion.
     * Uses small bounding boxes first to avoid API timeouts on large queries.
     * 
     * @param float $lat Latitude
     * @param float $lon Longitude
     * @param string $token Mapillary client token
     * @param int $timeout HTTP timeout in seconds (default 3, use 6 for retries)
     * @return array|null|false Image data array on success, null if no coverage, false on API error
     */
    private function fast_mapillary_lookup($lat, $lon, $token, $timeout = 3) {
        // Single small bbox (~1km radius) -- keeps the API query fast
        $bbox = sprintf(
            '%f,%f,%f,%f',
            $lon - 0.01, $lat - 0.01,
            $lon + 0.01, $lat + 0.01
        );
        
        $url = add_query_arg(array(
            'access_token' => $token,
            'fields'       => 'id',
            'bbox'         => $bbox,
            'limit'        => 1,
        ), 'https://graph.mapillary.com/images');
        
        $response = wp_remote_get($url, array(
            'timeout'     => $timeout,
            'redirection' => 0,
        ));

        if (is_wp_error($response)) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return false;
        }
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($data['data'][0]['id'])) {
            return $data['data'][0];
        }
        
        return null;
    }
    
    /**
     * Fast Mapillary thumbnail fetch -- single attempt.
     * 
     * @param string $image_id Mapillary image ID
     * @param string $token Mapillary client token
     * @param int $timeout HTTP timeout in seconds (default 3, use 6 for retries)
     */
    private function fast_mapillary_thumbnail($image_id, $token, $timeout = 3) {
        $url = add_query_arg(array(
            'access_token' => $token,
            'fields'       => 'thumb_1024_url,thumb_256_url',
        ), 'https://graph.mapillary.com/' . $image_id);
        
        $response = wp_remote_get($url, array(
            'timeout'     => $timeout,
            'redirection' => 0,
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return '';
        }
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (!empty($data['thumb_1024_url'])) return $data['thumb_1024_url'];
        if (!empty($data['thumb_256_url'])) return $data['thumb_256_url'];
        return '';
    }
    
    /**
     * Get current Mapillary image statistics for the settings page
     */
    private function get_mapillary_stats() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $coords_where = "latitude IS NOT NULL AND longitude IS NOT NULL AND latitude != 0 AND longitude != 0";
        
        $total_with_coords = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where"
        );
        
        $with_images = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where
             AND mapillary_image_url IS NOT NULL 
             AND mapillary_image_url != '' 
             AND mapillary_image_url != '0'
             AND mapillary_image_url != 'err'
             AND mapillary_image_url != 'err2'"
        );
        
        // Confirmed no Mapillary coverage (API returned 200 with empty results)
        $no_coverage = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where
             AND mapillary_image_url = '0'"
        );
        
        // API errors/timeouts that will be retried ('err' = first fail, 'err2' = retrying)
        $errors = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where
             AND (mapillary_image_url = 'err' OR mapillary_image_url = 'err2')"
        );
        
        // Not yet checked (NULL or empty)
        $pending = $total_with_coords - $with_images - $no_coverage - $errors;
        
        $coverage = $total_with_coords > 0 ? round(($with_images / $total_with_coords) * 100, 1) : 0;
        
        return array(
            'total_with_coords' => $total_with_coords,
            'with_images'       => $with_images,
            'no_coverage'       => $no_coverage,
            'errors'            => $errors,
            'pending'           => $pending,
            'coverage'          => $coverage,
        );
    }
    
    /**
     * Purge all Mapillary-related transient caches from the database
     */
    private function purge_mapillary_transients() {
        global $wpdb;
        
        $patterns = array(
            '_transient_turnkeydir_thumb_',
            '_transient_timeout_turnkeydir_thumb_',
            '_transient_turnkeydir_mapillary_biz_',
            '_transient_timeout_turnkeydir_mapillary_biz_',
            '_transient_turnkeydir_mapillary_ajax_',
            '_transient_timeout_turnkeydir_mapillary_ajax_',
        );
        
        foreach ($patterns as $pattern) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like($pattern) . '%'
            ));
        }
    }
    
    /**
     * Clear all pending Mapillary WP-Cron events
     */
    private function clear_mapillary_cron_events() {
        $cron_array = _get_cron_array();
        if (!is_array($cron_array)) return;
        
        foreach ($cron_array as $timestamp => $hooks) {
            if (isset($hooks[TURNKEYDIR_Listing_Core::MAPILLARY_CRON_HOOK])) {
                foreach ($hooks[TURNKEYDIR_Listing_Core::MAPILLARY_CRON_HOOK] as $key => $event) {
                    $args = isset($event['args']) ? $event['args'] : array();
                    wp_clear_scheduled_hook(TURNKEYDIR_Listing_Core::MAPILLARY_CRON_HOOK, $args);
                }
            }
        }
    }
    
    /**
     * Schedule WP-Cron jobs for listings needing Mapillary images
     */
    private function schedule_mapillary_cron_jobs($table_name, $total_count) {
        global $wpdb;
        
        $chunk_size = 1000;
        $scheduled = 0;
        $offset = 0;
        
        while ($offset < $total_count) {
            $listings = $wpdb->get_results($wpdb->prepare("
                SELECT id 
                FROM $table_name 
                WHERE latitude IS NOT NULL 
                AND longitude IS NOT NULL 
                AND latitude != 0 AND longitude != 0
                AND (mapillary_image_url IS NULL OR mapillary_image_url = '')
                ORDER BY id ASC
                LIMIT %d OFFSET %d
            ", $chunk_size, $offset));
            
            if (empty($listings)) break;
            
            foreach ($listings as $listing) {
                $base_delay = 5 + ($offset / $chunk_size) * 60;
                $delay = $base_delay + wp_rand(0, 30);
                wp_schedule_single_event(time() + $delay, TURNKEYDIR_Listing_Core::MAPILLARY_CRON_HOOK, array($listing->id));
                $scheduled++;
            }
            
            $offset += $chunk_size;
        }
        
        return $scheduled;
    }

    /**
     * Clean non-Mapillary URL entries from mapillary_image_url field
     * This removes any non-Mapillary URLs from the field completely
     * 
     * @return int Number of cleaned entries
     */
    public function fix_mapillary_urls() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get all entries with mapillary_image_url that are not actually from Mapillary
        // SECURITY NOTE: Static query with hardcoded LIKE pattern, no user input
        $results = $wpdb->get_results(
            "SELECT id, mapillary_image_url FROM $table_name 
             WHERE mapillary_image_url IS NOT NULL 
             AND mapillary_image_url != '' 
             AND mapillary_image_url NOT LIKE '%mapillary.com%'"
        );
        
        if (empty($results)) {
            return 0;
        }
        
        $fixed = 0;
        
        foreach ($results as $row) {
            // Remove any non-Mapillary URL completely
            $cleared = $wpdb->update(
                $table_name,
                array('mapillary_image_url' => null),
                array('id' => $row->id)
            );
            
            if ($cleared) {
                $fixed++;
                
                // Clear the cache for this listing
                require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-directory.php';
                TURNKEYDIR_Directory::clear_listing_cache($row->id);
            }
        }
        
        // Clear all caches as we made database changes
        TURNKEYDIR_Directory::clear_cache();
        
        return $fixed;
    }

    // The bulk-import provider key-save AJAX handler moved to the Pro add-on
    // (it registers its own wp_ajax_* hook there) - Phase 3, step 4.

    /**
     * AJAX handler for regenerating sitemap
     */
    public function ajax_regenerate_sitemap() {
        check_ajax_referer('turnkeydir_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
            return;
        }

        if (class_exists('TURNKEYDIR_Sitemap')) {
            // Ensure rewrite rules are flushed
            update_option('turnkeydir_sitemap_flush_rules', true);
            flush_rewrite_rules(false);
            
            $sitemap = TURNKEYDIR_Sitemap::generate_sitemap();
            
            if ($sitemap) {
                wp_send_json_success(array(
                    'message' => __('Sitemap regenerated successfully.', 'turnkey-directories'),
                    'sitemap_url' => home_url('/sitemap.xml')
                ));
            } else {
                wp_send_json_error( esc_html__('Failed to generate sitemap.', 'turnkey-directories'));
            }
        } else {
            wp_send_json_error( esc_html__('Sitemap class not available.', 'turnkey-directories'));
        }
    }

    /**
     * AJAX handler for submitting sitemap to search engines
     */
    public function ajax_submit_sitemap() {
        check_ajax_referer('turnkeydir_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
            return;
        }

        if (!class_exists('TURNKEYDIR_Sitemap')) {
            wp_send_json_error( esc_html__('Sitemap class not available.', 'turnkey-directories'));
            return;
        }

        $sitemap_url = home_url('/sitemap.xml');
        $results = TURNKEYDIR_Sitemap::submit_to_search_engines($sitemap_url);

        // No network submission happens here (Google retired the sitemap
        // ping endpoint): discovery status per engine is reported below.
        wp_send_json_success(array(
            'engines' => $results,
            'message' => __('Discovery status checked — see details below. Search engines find the sitemap via robots.txt and Search Console.', 'turnkey-directories'),
        ));
    }

    /**
     * AJAX handler for saving sitemap settings (robots.txt toggle, auto-regenerate)
     */
    public function ajax_save_sitemap_settings() {
        check_ajax_referer('turnkeydir_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
            return;
        }

        $robots_txt = isset($_POST['robots_txt']) && $_POST['robots_txt'] === 'true';
        $auto_regenerate = isset($_POST['auto_regenerate']) && $_POST['auto_regenerate'] === 'true';

        update_option('turnkeydir_sitemap_robots_txt', $robots_txt);
        update_option('turnkeydir_sitemap_auto_regenerate', $auto_regenerate);

        wp_send_json_success(array(
            'message' => __('Sitemap settings saved.', 'turnkey-directories'),
        ));
    }

    /**
     * AJAX handler for restarting wizard
     * Clears ALL wizard data including credentials and connections
     */
    public function ajax_restart_wizard() {
        check_ajax_referer('turnkeydir_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
            return;
        }

        // Use the comprehensive reset method from Installation Wizard
        if (method_exists('TURNKEYDIR_Installation_Wizard', 'reset_wizard')) {
            TURNKEYDIR_Installation_Wizard::reset_wizard();
        } else {
            // Fallback: clear basic wizard options
            delete_option('turnkeydir_wizard_completed');
            delete_option('turnkeydir_wizard_step');
        }
        
        wp_send_json_success(array(
            'message' => __('Wizard reset successfully. All progress and credentials cleared.', 'turnkey-directories')
        ));
    }

    /**
     * Save screen options
     * 
     * @param mixed $status Screen option value
     * @param string $option Option name
     * @param mixed $value Option value
     * @return mixed
     */
    public function save_screen_options($status, $option, $value) {
        if ($option === 'listings_per_page') {
            return $value;
        }
        return $status;
    }
} 