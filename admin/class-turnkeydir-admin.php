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
     * SQL: the listing has a usable location (the street-view search needs
     * one). Manage Listings' "No location" filter is NOT (this).
     */
    private const LISTING_COORDS_SQL = 'latitude IS NOT NULL AND longitude IS NOT NULL AND latitude != 0 AND longitude != 0';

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
            // The dashboard tab being rendered ('' off the dashboard page),
            // by the same rule admin-tabs.php uses, so a tab's assets load
            // whenever that tab is shown (e.g. ?tab=Analytics).
            $current_tab = turnkeydir_admin_current_tab();

            // Our own files are versioned by plugin version + file time
            // (turnkeydir_asset_version) so a rebuilt file is never served
            // stale from a browser or page cache; bundled vendor files keep
            // their library version.
            // PR-20 (audit §6, OffloadedContent ERROR): Inter is bundled
            // under public/vendor/inter/ and served locally; no external
            // font host is contacted on any admin pageview.
            wp_enqueue_style('turnkeydir-inter-font', TURNKEYDIR_PLUGIN_URL . 'public/vendor/inter/inter.css', array(), '4.0.0');
            wp_enqueue_style('turnkeydir-admin', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin.css', array('turnkeydir-inter-font'), turnkeydir_asset_version('admin/css/turnkeydir-admin.css'));
            wp_enqueue_style('turnkeydir-admin-tabs', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-tabs.css', array('turnkeydir-admin'), turnkeydir_asset_version('admin/css/turnkeydir-admin-tabs.css'));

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
            wp_enqueue_style('turnkeydir-ui-components', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-ui-components.css', array('turnkeydir-admin-tabs'), turnkeydir_asset_version('admin/css/turnkeydir-ui-components.css'));

            // wp.org Plugin Check (NoInlineStyles): static CSS that previously
            // lived as inline style blocks inside the admin partials
            // (security-logs, tabs/upgrade, tabs/compatibility, tabs/setup-wizard,
            // wizard-mapillary) is consolidated into this
            // single cacheable stylesheet. Loaded on every TurnkeyDir admin page; the
            // class selectors are scoped to each partial's markup so the unused
            // rules are inert where that partial isn't rendered.
            wp_enqueue_style('turnkeydir-admin-extracted', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-extracted.css', array('turnkeydir-admin-tabs'), turnkeydir_asset_version('admin/css/turnkeydir-admin-extracted.css'));

            // Mobile / tablet polish — loads last so it can override base layout rules.
            wp_enqueue_style('turnkeydir-admin-mobile', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-admin-mobile.css', array('turnkeydir-admin-tabs', 'turnkeydir-ui-components'), turnkeydir_asset_version('admin/css/turnkeydir-admin-mobile.css'));

            // (Wizard styles: TURNKEYDIR_Installation_Wizard::enqueue_wizard_assets().)

            // Analytics dashboard styles
            if ($current_tab === 'analytics') {
                wp_enqueue_style('turnkeydir-analytics-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-analytics-dashboard.css', array('turnkeydir-admin'), turnkeydir_asset_version('admin/css/turnkeydir-analytics-dashboard.css'));
            }

            // Listings dashboard styles
            if ($current_tab === 'listings') {
                wp_enqueue_style('turnkeydir-listings-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-listings-dashboard.css', array('turnkeydir-admin'), turnkeydir_asset_version('admin/css/turnkeydir-listings-dashboard.css'));
            }
            
            // Edit listing page styles
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-edit-listing') {
                // PR-20 (audit §6, OffloadedContent ERROR): Leaflet is now
                // bundled under public/vendor/leaflet/. We upgraded the version
                // to 1.9.4 (the latest stable BSD-2-licensed release) at the
                // same time. The map renderer in admin/js/turnkeydir-edit-listing.js
                // is forward-compatible.
                wp_enqueue_style('turnkeydir-leaflet', TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css', array(), '1.9.4');
                wp_enqueue_style('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-edit-listing.css', array('turnkeydir-admin', 'turnkeydir-leaflet'), turnkeydir_asset_version('admin/css/turnkeydir-edit-listing.css'));
            }

            // Add New Listing page styles — reuse the edit-listing stylesheet so
            // the create form matches the edit form's look.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-add-listing') {
                wp_enqueue_style('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-edit-listing.css', array('turnkeydir-admin'), turnkeydir_asset_version('admin/css/turnkeydir-edit-listing.css'));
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

            // The dashboard tab being rendered ('' off the dashboard page);
            // same rule as admin-tabs.php.
            $current_tab = turnkeydir_admin_current_tab();

            // Add tabs script for dashboard
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            if (isset($_GET['page']) && $_GET['page'] === 'turnkeydir-dashboard') {
                wp_enqueue_script('turnkeydir-admin-tabs', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-admin-tabs.js', array('jquery'), turnkeydir_asset_version('admin/js/turnkeydir-admin-tabs.js'), true);
                // Drawer + responsive toggles for tablets/phones.
                wp_enqueue_script('turnkeydir-admin-mobile', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-admin-mobile.js', array('jquery', 'turnkeydir-admin-tabs'), turnkeydir_asset_version('admin/js/turnkeydir-admin-mobile.js'), true);

                // Keywords dashboard scripts moved to the Pro add-on
                // (TURNKEYDIR_Keywords_Admin::enqueue_assets) — Phase 3, step 5.

                // Analytics dashboard scripts (only on analytics tab)
                if ($current_tab === 'analytics') {
                    // PR-20 (audit §6, OffloadedContent ERROR): Chart.js +
                    // jsvectormap are now bundled under public/vendor/.
                    wp_enqueue_script('turnkeydir-chartjs', TURNKEYDIR_PLUGIN_URL . 'public/vendor/chartjs/chart.umd.min.js', array(), '4.5.1', true);

                    // jsvectormap for the world traffic map.
                    wp_enqueue_style('turnkeydir-jsvectormap', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/jsvectormap.min.css', array(), '1.7.0');
                    wp_enqueue_script('turnkeydir-jsvectormap', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/jsvectormap.min.js', array(), '1.7.0', true);
                    wp_enqueue_script('turnkeydir-jsvectormap-world', TURNKEYDIR_PLUGIN_URL . 'public/vendor/jsvectormap/maps/world.js', array('turnkeydir-jsvectormap'), '1.7.0', true);

                    wp_enqueue_script('turnkeydir-analytics-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-analytics-dashboard.js', array('jquery', 'turnkeydir-chartjs'), turnkeydir_asset_version('admin/js/turnkeydir-analytics-dashboard.js'), true);
                    wp_enqueue_script('turnkeydir-analytics-map', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-analytics-map.js', array('turnkeydir-analytics-dashboard', 'turnkeydir-jsvectormap-world'), turnkeydir_asset_version('admin/js/turnkeydir-analytics-map.js'), true);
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
                if ($current_tab === 'listings') {
                    wp_enqueue_script('turnkeydir-listings-dashboard', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-listings-dashboard.js', array('jquery'), turnkeydir_asset_version('admin/js/turnkeydir-listings-dashboard.js'), true);
                    wp_localize_script('turnkeydir-listings-dashboard', 'turnkeydir_listings_params', array(
                        'ajax_url'     => admin_url('admin-ajax.php'),
                        'nonce'        => wp_create_nonce('turnkeydir_listings_nonce'),
                        'export_nonce' => wp_create_nonce('turnkeydir_export_nonce'),
                        'delete_nonce' => wp_create_nonce('turnkeydir_delete_nonce'),
                        'delete_all_nonce' => wp_create_nonce('turnkeydir_delete_all_listings'),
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
                wp_enqueue_script('turnkeydir-edit-listing', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-edit-listing.js', array('jquery', 'turnkeydir-leaflet'), turnkeydir_asset_version('admin/js/turnkeydir-edit-listing.js'), true);
                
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
                    // Featured Image panel: where the image shown comes from
                    // (TURNKEYDIR_Listing_Image::resolve() source), Remove, Look up now.
                    'image_labels' => array(
                        'owner'     => __('Owner image', 'turnkey-directories'),
                        'mapillary' => __('Street view', 'turnkey-directories'),
                        'photo'     => __('Imported photo', 'turnkey-directories'),
                        'none'      => __('Placeholder', 'turnkey-directories'),
                        // A street view stored as a viewer link whose picture isn't cached yet
                        // (fetched with the Mapillary token: without one it never arrives).
                        'mapillary_pending' => TURNKEYDIR_Mapillary_API::has_token()
                            ? __('Street view (picture not ready yet)', 'turnkey-directories')
                            : __('Street view (no picture until Mapillary is set up)', 'turnkey-directories'),
                    ),
                    'remove_confirm' => __('Remove the custom image? The listing shows its street-view photo, imported photo or placeholder again.', 'turnkey-directories'),
                    'remove_error'   => __('The image could not be removed.', 'turnkey-directories'),
                    'lookup_busy'    => __('Looking up...', 'turnkey-directories'),
                    'lookup_error'   => __('Mapillary could not be reached. Try again later.', 'turnkey-directories'),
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
                wp_enqueue_script('turnkeydir-add-listing', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-add-listing.js', array('jquery'), turnkeydir_asset_version('admin/js/turnkeydir-add-listing.js'), true);
                // Wizard mode (?from=wizard): a saved listing offers
                // "Continue setup", "Add another" and "Edit this listing"
                // instead of jumping to the editor.
                $wizard_context = $this->add_listing_wizard_context();
                wp_localize_script('turnkeydir-add-listing', 'turnkeydir_add_params', array(
                    'ajax_url'            => admin_url('admin-ajax.php'),
                    'nonce'               => wp_create_nonce('turnkeydir_nonce'),
                    'create_in_progress'  => __('Creating listing...', 'turnkey-directories'),
                    'create_complete'     => __('Listing created successfully!', 'turnkey-directories'),
                    'create_error'        => __('An error occurred while creating the listing', 'turnkey-directories'),
                    'wizard_mode'         => $wizard_context['active'] ? '1' : '',
                    'wizard_continue_url' => $wizard_context['continue_url'],
                    'listing_created'     => __('Listing created', 'turnkey-directories'),
                    'continue_setup'      => $wizard_context['to_dashboard'] ? __('Back to dashboard', 'turnkey-directories') : __('Continue setup →', 'turnkey-directories'),
                    'add_another'         => __('Add another', 'turnkey-directories'),
                    'edit_listing'        => __('Edit this listing', 'turnkey-directories'),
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
            // A dashboard URL without ?tab= (the WP menu item, the wizard's
            // skip / finish links) is redirected once to the same URL with
            // the default tab added, so every tab-keyed asset loader —
            // including add-on versions that read ?tab= directly — sees it.
            add_action('load-' . $turnkeydir_dashboard_hook, array($this, 'redirect_to_default_tab'));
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
            // Never cached: the Back button must not restore a stale form
            // (or a half-finished "Creating listing..." state).
            add_action('load-' . $turnkeydir_add_hook, 'turnkeydir_admin_send_nocache');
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
     * Emit no-cache headers for the TurnkeyDir dashboard page (wired to the
     * load-{hook} action in add_admin_menu). Prevents any caching layer from
     * storing or serving a stale/truncated copy of the dashboard tabs.
     *
     * Since 3.1.4 the work lives in turnkeydir_admin_send_nocache() (also
     * used by the setup wizard and Add Listing pages); this method stays for
     * anything that hooked or called it.
     */
    public function dashboard_no_cache() {
        turnkeydir_admin_send_nocache();
    }

    /**
     * Send a dashboard request without ?tab= (or with an empty one) to the
     * same URL with the default tab added (load-{hook} of the dashboard).
     *
     * The dashboard renders a default tab when ?tab= is missing, but asset
     * loaders that read ?tab= directly (add-on versions that predate
     * turnkeydir_admin_current_tab()) then load nothing — e.g. the Pro Ad
     * Banners panel showed as plain text on the default Settings tab. After
     * this redirect the URL always names the tab that is shown. Plain GET
     * page views only; every other query argument is kept, and the target
     * always carries a non-empty tab, so it can never redirect again.
     *
     * @since 3.1.4
     */
    public function redirect_to_default_tab() {
        if (headers_sent() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : '';
        if ('GET' !== $method) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view routing; the redirect only adds the default tab to the same URL.
        if (isset($_GET['tab']) && is_scalar($_GET['tab']) && '' !== sanitize_key(wp_unslash($_GET['tab']))) {
            return;
        }
        $tab = turnkeydir_admin_current_tab();
        if ('' === $tab) {
            return; // Not the dashboard page.
        }

        // Every other query argument exactly as received (keys and values
        // are re-encoded by http_build_query); 'tab' replaces any empty or
        // malformed one in place, or is appended.
        $args = wp_unslash($_GET); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only re-encoded into the same-site redirect URL below (wp_safe_redirect validates it); never output or stored.
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $args['tab'] = $tab;

        // Relative to the requested admin.php (wp_validate_redirect() adds
        // the path), so the browser stays on the host it used — admin_url()
        // could name a different host, which wp_safe_redirect() would reject
        // and send to the WordPress dashboard instead. If a wp_redirect
        // filter cancels the redirect, the default tab simply renders.
        if (wp_safe_redirect('admin.php?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986), 302, 'TurnKey Directories')) {
            exit;
        }
    }

    /**
     * Render the dashboard page
     */
    public function render_dashboard() {
        // Include the tabbed interface (each tab loads its own data).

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
        // Opened from the setup wizard's data step (?from=wizard): the
        // breadcrumb and Cancel go back there.
        $wizard_context = $this->add_listing_wizard_context();
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/add-listing.php';
    }

    /**
     * Wizard mode of the Add New Listing page (?from=wizard, set by the
     * wizard's "Add a Listing Manually" card).
     *
     * @return array active (bool), back_url (the wizard's data step),
     *               continue_url (the step after it, or the dashboard's
     *               Setup tab when the wizard was opened from there) and
     *               to_dashboard (bool).
     */
    private function add_listing_wizard_context() {
        $context = array(
            'active'       => false,
            'back_url'     => '',
            'continue_url' => '',
            'to_dashboard' => false,
        );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display routing; no state change.
        $from   = isset($_GET['from']) && is_scalar($_GET['from']) ? sanitize_key(wp_unslash($_GET['from'])) : '';
        $return = isset($_GET['return']) && is_scalar($_GET['return']) && 'dashboard' === sanitize_key(wp_unslash($_GET['return']));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ('wizard' !== $from || !method_exists('TURNKEYDIR_Installation_Wizard', 'instance')) {
            return $context;
        }

        $wizard = TURNKEYDIR_Installation_Wizard::instance();
        $args   = $return ? array('return' => 'dashboard') : array();
        $next   = $wizard->get_next_slug('data-import');

        $context['active']       = true;
        $context['to_dashboard'] = $return;
        $context['back_url']     = $wizard->get_step_url('data-import', $args);
        $context['continue_url'] = ($return || '' === $next) ? $wizard->get_dashboard_url() : $wizard->get_step_url($next);
        return $context;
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
        add_action('wp_ajax_turnkeydir_clear_listing_image', array('TURNKEYDIR_Listing_Editor', 'ajax_clear_listing_image'));
        // Edit Listing's "Look up now" (street-view photo of one listing).
        add_action('wp_ajax_turnkeydir_mapillary_check_listing', array('TURNKEYDIR_Listing_Editor', 'ajax_mapillary_check_listing'));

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

        // The listing's own image, stored in the main table (up to 3.1.3 it
        // became an override of the street-view column, which directory
        // cards and the order of listings never saw).
        $save_result = TURNKEYDIR_Listing_Image::set_custom_image($listing_id, $url, 'admin');

        if (is_wp_error($save_result)) {
            if (!empty($movefile['file'])) {
                wp_delete_file($movefile['file']);
            }
            wp_send_json_error($save_result->get_error_message());
        }

        wp_send_json_success(array(
            'message' => __('Image uploaded successfully.', 'turnkey-directories'),
            'url' => $url,
            // The image the listing shows now (TURNKEYDIR_Listing_Image::resolve(), admin).
            'image' => TURNKEYDIR_Listing_Image::resolve(TURNKEYDIR_Listing_Editor::get_listing($listing_id), 'admin'),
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

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing check (which plugin screen or AJAX action is running); no state change; the AJAX handlers verify their own nonces.
        if (wp_doing_ajax()) {
            $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
            $is_turnkeydir_context = (strpos($action, 'turnkeydir_') === 0);
        } elseif (is_admin()) {
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            $is_turnkeydir_context = (strpos($page, 'turnkeydir-') === 0);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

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
        // Default: the order of the directory pages (paid placement, image
        // tier, claimed, rating, reviews, name). Column sorts keep paid
        // placement and the image tier first.
        $orderby  = isset($_POST['orderby']) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'recommended';
        $order    = isset($_POST['order']) && 'DESC' === strtoupper(sanitize_text_field(wp_unslash($_POST['order']))) ? 'DESC' : 'ASC';

        $allowed_orderby = array('recommended', 'business_name', 'business_niche', 'city', 'state', 'country', 'is_edited', 'has_image');
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'recommended';
        }

        // The listing's image tier (stored, or worked out while the one-time
        // image update of 3.1.4 runs): 0 owner image, 1 street view,
        // 2 imported photo, 3 none.
        $tier_sql   = TURNKEYDIR_Listing_Image::tier_sql();
        $coords_sql = self::LISTING_COORDS_SQL;

        // Search box and filters (the same conditions "Select all" + Delete
        // or Export use).
        $conditions     = $this->listing_filter_conditions();
        $where_prepared = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        // Total count
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_name $where_prepared");

        // Paginated data, in the order of the directory pages (paid
        // placement, then image tier) — TURNKEYDIR_Listing_Image::order_by()
        // for the default order, column_order_by() for a column header.
        $pg_offset = ($page - 1) * $per_page;
        $order_sql = 'recommended' === $orderby
            ? TURNKEYDIR_Listing_Image::order_by('recommended')
            : TURNKEYDIR_Listing_Image::column_order_by($orderby, $order);

        // The image columns TURNKEYDIR_Listing_Image needs for the image icon.
        $image_columns = 'mapillary_image_url, custom_featured_image, photo'
            . (TURNKEYDIR_Mapillary_API::has_key_column() ? ', mapillary_image_key' : '');

        $data_sql = "SELECT id, business_name, business_niche, country, state, city, slug, {$image_columns}, is_edited
                     FROM $table_name $where_prepared
                     ORDER BY {$order_sql}
                     LIMIT " . (int) $per_page . ' OFFSET ' . (int) $pg_offset;

        $listings_raw = $wpdb->get_results($data_sql);

        $listings = array();
        foreach ((array) $listings_raw as $l) {
            // The same image the site shows for the listing (owner image,
            // street view, imported photo or none) and its sort group.
            $image      = TURNKEYDIR_Listing_Image::resolve($l, 'admin');
            $image_type = 'none';
            if (TURNKEYDIR_Listing_Image::TIER_OWNER === $image['tier']) {
                $image_type = 'uploaded';
            } elseif (TURNKEYDIR_Listing_Image::TIER_STREET === $image['tier']) {
                $image_type = 'mapillary';
            } elseif (TURNKEYDIR_Listing_Image::TIER_PHOTO === $image['tier']) {
                $image_type = 'photo';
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
                'image_source'   => $image['source'],
                'image_tier'     => $image['tier'],
                'view_url'       => home_url('/' . $l->slug . '/'),
                'edit_url'       => admin_url('admin.php?page=turnkeydir-edit-listing&id=' . $l->id),
            );
        }

        // KPI stats and the counts next to the Image filter (whole directory).
        $kpis = (array) $wpdb->get_row("SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN is_edited = 1 THEN 1 ELSE 0 END), 0) AS edited,
            COALESCE(SUM(CASE WHEN {$coords_sql} THEN 0 ELSE 1 END), 0) AS no_coords,
            COUNT(DISTINCT business_niche) AS categories
            FROM $table_name", ARRAY_A);

        // Listings per image tier, worked out once per row. "With images" =
        // owner image, street view or imported photo; listings whose tier
        // isn't worked out yet (9, for a minute or so after bulk changes)
        // count in no group.
        $tier_counts = array_fill_keys(array(TURNKEYDIR_Listing_Image::TIER_OWNER, TURNKEYDIR_Listing_Image::TIER_STREET, TURNKEYDIR_Listing_Image::TIER_PHOTO, TURNKEYDIR_Listing_Image::TIER_NONE), 0);
        foreach ((array) $wpdb->get_results("SELECT {$tier_sql} AS image_group, COUNT(*) AS listings FROM $table_name GROUP BY image_group", ARRAY_A) as $group) {
            $group_tier = (int) $group['image_group'];
            if (isset($tier_counts[$group_tier])) {
                $tier_counts[$group_tier] = (int) $group['listings'];
            }
        }
        $kpis['img_owner']   = $tier_counts[TURNKEYDIR_Listing_Image::TIER_OWNER];
        $kpis['street_view'] = $tier_counts[TURNKEYDIR_Listing_Image::TIER_STREET];
        $kpis['img_street']  = $kpis['street_view']; // Keyed like the Image filter options.
        $kpis['img_photo']   = $tier_counts[TURNKEYDIR_Listing_Image::TIER_PHOTO];
        $kpis['img_none']    = $tier_counts[TURNKEYDIR_Listing_Image::TIER_NONE];
        $kpis['with_images'] = $kpis['img_owner'] + $kpis['street_view'] + $kpis['img_photo'];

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
     * The Manage Listings search box and filters sent with this request
     * (search, category, country, state, city, status, image) as SQL
     * conditions on the listings table. The table, "Select all" + Delete and
     * "Select all" + Export all use them, so they act on the same listings.
     *
     * Values go through $wpdb->prepare() (LIKE patterns as placeholder
     * values); the Image filter is built from constants and int-cast values,
     * without a % sign. Unknown values are ignored. Callers check the nonce
     * and the capability first.
     *
     * @return string[] Conditions to join with AND (empty: no filter set).
     */
    private function listing_filter_conditions() {
        global $wpdb;

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- every caller verifies its nonce and manage_options before calling this.
        $search   = isset($_POST['search']) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $category = isset($_POST['category']) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        $country  = isset($_POST['country']) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
        $state_f  = isset($_POST['state']) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
        $city     = isset($_POST['city']) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
        $status   = isset($_POST['status']) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
        $image_f  = isset($_POST['image']) ? sanitize_key( wp_unslash( $_POST['image'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $where = array();

        if ($search !== '') {
            $like    = '%' . $wpdb->esc_like($search) . '%';
            $where[] = $wpdb->prepare('(business_name LIKE %s OR business_niche LIKE %s OR city LIKE %s)', $like, $like, $like);
        }
        if ($category !== '') {
            $where[] = $wpdb->prepare('business_niche = %s', $category);
        }
        if ($country !== '') {
            $where[] = $wpdb->prepare('country = %s', $country);
        }
        if ($state_f !== '') {
            $where[] = $wpdb->prepare('state = %s', $state_f);
        }
        if ($city !== '') {
            $where[] = $wpdb->prepare('city = %s', $city);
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

        // Image filter (image tier: stored, or worked out while the one-time
        // image update of 3.1.4 runs).
        $image_tiers = array(
            'img_owner'  => TURNKEYDIR_Listing_Image::TIER_OWNER,
            'img_street' => TURNKEYDIR_Listing_Image::TIER_STREET,
            'img_photo'  => TURNKEYDIR_Listing_Image::TIER_PHOTO,
            'img_none'   => TURNKEYDIR_Listing_Image::TIER_NONE,
        );
        if (isset($image_tiers[$image_f])) {
            $where[] = TURNKEYDIR_Listing_Image::tier_sql() . ' = ' . (int) $image_tiers[$image_f];
        } elseif ('no_coords' === $image_f) {
            // No usable location: the street-view search can never run.
            $where[] = 'NOT (' . self::LISTING_COORDS_SQL . ')';
        }

        return $where;
    }

    /**
     * Get cached filter dropdown values for listings dashboard
     */
    private function get_cached_listing_filters() {
        // Cleared with every listing change (TURNKEYDIR_Cache generation).
        return TURNKEYDIR_Cache::remember('admin_listing_filters', function () {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            return array(
                'categories' => $wpdb->get_col("SELECT DISTINCT business_niche FROM $table_name WHERE business_niche != '' ORDER BY business_niche ASC"),
                'countries'  => $wpdb->get_col("SELECT DISTINCT country FROM $table_name WHERE country != '' ORDER BY country ASC"),
                'states'     => $wpdb->get_col("SELECT DISTINCT state FROM $table_name WHERE state != '' ORDER BY state ASC"),
                'cities'     => $wpdb->get_col("SELECT DISTINCT city FROM $table_name WHERE city != '' ORDER BY city ASC"),
            );
        }, HOUR_IN_SECONDS);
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
            
            $listing_ids = array_values(array_unique(array_filter(array_map('intval', $_POST['listing_ids']))));
            
            if (empty($listing_ids)) {
                wp_send_json_error( esc_html__('No valid listings selected for deletion.', 'turnkey-directories'));
                return;
            }

            if (!$this->listings_table_exists()) {
                wp_send_json_error( esc_html__('Listings table does not exist. Please deactivate and reactivate the plugin.', 'turnkey-directories'));
                return;
            }

            try {
                $result = $this->delete_listing_ids($listing_ids);
            } catch (Exception $e) {
                turnkeydir_debug_log("Delete Error", $e->getMessage());
                wp_send_json_error( esc_html__('An error occurred while deleting listings.', 'turnkey-directories') . ' ' . $e->getMessage());
                return;
            }

            if (empty($result['ids'])) {
                wp_send_json_error(
                    _n(
                        'This listing is protected and was not deleted (for example, its owner has an active paid subscription).',
                        'These listings are protected and were not deleted (for example, their owners have an active paid subscription).',
                        count($listing_ids),
                        'turnkey-directories'
                    )
                );
                return;
            }

            wp_send_json_success(array(
                'message' => $this->listings_deleted_message($result['deleted'], $result['kept']),
                'kept'    => $result['kept'],
            ));
        } catch (Exception $outer_e) {
            turnkeydir_debug_log("Critical Error", $outer_e->getMessage());
            wp_send_json_error( esc_html__('A critical error occurred during deletion.', 'turnkey-directories') . ' ' . $outer_e->getMessage());
        }
    }

    /**
     * Whether the listings table exists.
     *
     * @return bool
     */
    private function listings_table_exists() {
        global $wpdb;
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $listings_table)) === $listings_table;
    }

    /**
     * Delete listings by ID, the way the Delete bulk action does: listings
     * an add-on protects (turnkeydir_deletable_listing_ids, e.g. an owner
     * with an active paid subscription) are kept; the others are deleted
     * with their overrides in one transaction, caches are cleared and the
     * per-listing hooks fire.
     *
     * @param int[] $listing_ids Listing IDs (positive integers).
     * @param bool  $bulk        Part of a long run (delete_filtered_listings()):
     *                           no page-cache purge per listing; the caller
     *                           asks for one full purge per step instead.
     * @return array{deleted:int, kept:int, ids:int[]} ids: the listings that
     *               could be deleted (empty: all of them are protected).
     * @throws Exception On a database error (the transaction is rolled back).
     */
    private function delete_listing_ids($listing_ids, $bulk = false) {
        global $wpdb;

        /**
         * Filters which of the selected listings may be deleted. Add-ons
         * remove listings that must be kept, e.g. listings whose owner
         * has an active paid subscription.
         *
         * @since 3.1.4
         * @param int[] $listing_ids Selected listing ids.
         */
        $deletable = array_values(array_intersect($listing_ids, array_map('intval', (array) apply_filters('turnkeydir_deletable_listing_ids', $listing_ids))));
        $kept      = count($listing_ids) - count($deletable);
        if (empty($deletable)) {
            return array('deleted' => 0, 'kept' => $kept, 'ids' => array());
        }
        $listing_ids = $deletable;

        /**
         * Fires before listings are deleted, while their rows still exist.
         *
         * @since 3.1.4
         * @param int[] $listing_ids Listing ids about to be deleted.
         */
        do_action('turnkeydir_before_listings_delete', $listing_ids);

        $listings_table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        $overrides_table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table;

        // Start transaction
        $wpdb->query('START TRANSACTION');

        try {
            // Prepare placeholders for the IN clause
            $placeholders = implode(',', array_fill(0, count($listing_ids), '%d'));

            // Get slugs for cache clearing (with error handling)
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT id, slug FROM $listings_table WHERE id IN ($placeholders)",
                $listing_ids
            ));
            if ($wpdb->last_error) {
                throw new Exception("Database error fetching listings: " . $wpdb->last_error);
            }

            // Delete from overrides table first if it exists
            if ($overrides_table_exists) {
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM $overrides_table WHERE listing_id IN ($placeholders)",
                    $listing_ids
                ));
                if ($wpdb->last_error) {
                    throw new Exception("Database error deleting from overrides: " . $wpdb->last_error);
                }
            }

            // Delete from listings table
            $deleted = (int) $wpdb->query($wpdb->prepare(
                "DELETE FROM $listings_table WHERE id IN ($placeholders)",
                $listing_ids
            ));
            if ($wpdb->last_error) {
                throw new Exception("Database error deleting listings: " . $wpdb->last_error);
            }

            // Commit transaction
            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            // Rollback on error
            $wpdb->query('ROLLBACK');
            throw $e;
        }

        // Clear cache for deleted listings if the Directory class exists
        // (each one queues a full page-cache purge; a bulk run purges once
        // per step instead).
        if (class_exists('TURNKEYDIR_Directory') && is_array($listings)) {
            if (!$bulk) {
                foreach ($listings as $listing) {
                    if (isset($listing->id) && isset($listing->slug)) {
                        TURNKEYDIR_Directory::clear_listing_cache($listing->id, $listing->slug);
                    }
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

        return array('deleted' => $deleted, 'kept' => $kept, 'ids' => $listing_ids);
    }

    /**
     * "N listings deleted successfully." plus the number of protected
     * listings that were kept.
     *
     * @param int $deleted Listings deleted.
     * @param int $kept    Protected listings kept.
     * @return string
     */
    private function listings_deleted_message($deleted, $kept) {
        $message = sprintf(
            /* translators: %d: number of listings deleted */
            _n( '%d listing deleted successfully.', '%d listings deleted successfully.', $deleted, 'turnkey-directories' ),
            $deleted
        );
        if ($kept > 0) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of listings kept */
                _n( '%d protected listing was kept (for example, its owner has an active paid subscription).', '%d protected listings were kept (for example, their owners have an active paid subscription).', $kept, 'turnkey-directories' ),
                $kept
            );
        }
        return $message;
    }

    /**
     * AJAX handler for deleting ALL listings (select-all-global)
     */
    public function ajax_delete_all_listings() {
        // Own nonce action: a nonce leaked for single-row deletes must not
        // authorise wiping the whole directory.
        if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_delete_all_listings')) {
            wp_send_json_error( esc_html__('Security check failed.', 'turnkey-directories'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
        }

        // "Select all N listings" while a search or filter is active: delete
        // only the listings that match (never the whole directory). The
        // script sends scope=filtered then; if the filters can't be read,
        // nothing is deleted.
        $conditions = $this->listing_filter_conditions();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
        $scope = isset($_POST['scope']) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
        if ('filtered' === $scope || !empty($conditions)) {
            if (empty($conditions)) {
                wp_send_json_error( esc_html__('Nothing was deleted: the filters could not be read. Reload the page and try again.', 'turnkey-directories'));
            }
            $this->delete_filtered_listings($conditions);
            return;
        }

        try {
            global $wpdb;
            $listings_table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';

            /**
             * Filters listings that "delete all" must keep, e.g. listings
             * whose owner has an active paid subscription.
             *
             * @since 3.1.4
             * @param int[] $listing_ids Protected listing ids.
             */
            $protected = array_values(array_unique(array_filter(array_map('intval', (array) apply_filters('turnkeydir_protected_listing_ids', array())))));
            $keep_sql  = $protected ? ' WHERE id NOT IN (' . implode(',', $protected) . ')' : '';

            $wpdb->query('START TRANSACTION');

            $overrides_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table;
            if ($overrides_exists) {
                $wpdb->query("DELETE FROM $overrides_table" . ($protected ? ' WHERE listing_id NOT IN (' . implode(',', $protected) . ')' : ''));
                if ($wpdb->last_error) {
                    throw new Exception($wpdb->last_error);
                }
            }

            $deleted = $wpdb->query("DELETE FROM $listings_table" . $keep_sql);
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

            $message = sprintf(
                /* translators: %d: number of listings deleted */
                _n( '%d listing deleted successfully.', '%d listings deleted successfully.', $deleted, 'turnkey-directories' ),
                $deleted
            );
            if ($protected) {
                $message .= ' ' . sprintf(
                    /* translators: %d: number of listings kept */
                    _n( '%d protected listing was kept (for example, its owner has an active paid subscription).', '%d protected listings were kept (for example, their owners have an active paid subscription).', count($protected), 'turnkey-directories' ),
                    count($protected)
                );
            }
            wp_send_json_success(array(
                'message' => $message,
                'kept'    => count($protected),
            ));
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error( esc_html__('An error occurred while deleting listings.', 'turnkey-directories') . ' ' . $e->getMessage());
        }
    }

    /**
     * "Select all" + Delete with a search or filter active: delete the
     * listings that match, 200 at a time in ID order, like the Delete bulk
     * action (protected listings are kept; per-listing hooks fire). Stops
     * after about 15 seconds; the script then calls again with the returned
     * cursor until done is true. deleted_total / kept_total count over all
     * calls (the script sends back what it was given).
     *
     * @param string[] $conditions From listing_filter_conditions() (not empty).
     * @return void Sends the JSON response.
     */
    private function delete_filtered_listings($conditions) {
        global $wpdb;
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        if (!$this->listings_table_exists()) {
            wp_send_json_error( esc_html__('Listings table does not exist. Please deactivate and reactivate the plugin.', 'turnkey-directories'));
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the caller verified the nonce and manage_options.
        $cursor  = isset($_POST['cursor']) ? absint($_POST['cursor']) : 0;
        $deleted = isset($_POST['deleted_total']) ? absint($_POST['deleted_total']) : 0;
        $kept    = isset($_POST['kept_total']) ? absint($_POST['kept_total']) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $where    = implode(' AND ', $conditions);
        $deadline = microtime(true) + 15;
        $done     = false;
        $error    = '';
        $removed  = 0; // In this step.

        // Directory caches are invalidated once per step, not once or twice
        // per listing (each deleted listing's hooks ask for it again).
        TURNKEYDIR_Cache::defer_flush();
        try {
            do {
                // The conditions were prepared in listing_filter_conditions().
                $ids = array_map('intval', (array) $wpdb->get_col(
                    "SELECT id FROM $listings_table WHERE ($where) AND id > " . (int) $cursor . ' ORDER BY id ASC LIMIT 200'
                ));
                if ($wpdb->last_error) {
                    throw new Exception($wpdb->last_error);
                }
                if (empty($ids)) {
                    $done = true;
                    break;
                }
                // Protected listings stay behind the cursor: never read twice.
                $cursor = max($ids);
                $result = $this->delete_listing_ids($ids, true);
                $deleted += $result['deleted'];
                $kept    += $result['kept'];
                $removed += $result['deleted'];
            } while (microtime(true) < $deadline);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        if ($removed > 0 && class_exists('TURNKEYDIR_Listing_Image')) {
            // The whole page cache, at most once every 10 minutes (a purge
            // asked for sooner runs when the 10 minutes are up).
            TURNKEYDIR_Listing_Image::purge_all_pages();
        }
        TURNKEYDIR_Cache::end_deferred_flush();

        if ('' !== $error) {
            turnkeydir_debug_log("Delete Error", $error);
            wp_send_json_error( esc_html__('An error occurred while deleting listings.', 'turnkey-directories') . ' ' . $error
                . ($deleted > 0 ? ' ' . $this->listings_deleted_message($deleted, $kept) : ''));
        }

        wp_send_json_success(array(
            'done'          => $done,
            'cursor'        => $cursor,
            'deleted_total' => $deleted,
            'kept_total'    => $kept,
            'kept'          => $kept,
            'message'       => $done ? $this->listings_deleted_message($deleted, $kept) : '',
        ));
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

            // "Select all N listings" while a search or filter is active
            // sends the filters: export only the listings that match.
            $conditions = $this->listing_filter_conditions();
            $where      = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

            $batch_size     = 1000;
            $offset         = 0;
            $all_listings   = array();
            $total_listings = (int) $wpdb->get_var("SELECT COUNT(*) FROM $listings_table $where");
            $overrides_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $overrides_table)) === $overrides_table);

            while (true) {
                // The conditions were prepared in listing_filter_conditions().
                $batch_listings = $wpdb->get_results(
                    "SELECT * FROM $listings_table $where ORDER BY id ASC LIMIT " . (int) $batch_size . ' OFFSET ' . (int) $offset,
                    ARRAY_A
                );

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
            $filename = ($conditions ? 'listings-export-' : 'all-listings-export-') . gmdate('Y-m-d') . '.csv';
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
        $export_dir = TURNKEYDIR_Utils::export_dir();
        if ('' === $export_dir) {
            wp_send_json_error( esc_html__('Could not write export file.', 'turnkey-directories'));
        }
        TURNKEYDIR_Utils::cleanup_exports();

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
        // The stored image tier is worked out from the image columns: not data.
        $selected_fields = array_values(array_diff($selected_fields, array('image_tier')));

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
     * AJAX handler for saving settings from the dashboard Settings tab.
     * Accepts form-serialized data, sanitizes each known option, and saves it.
     */
    public function ajax_save_settings() {
        check_ajax_referer('turnkeydir_save_settings', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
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
            // Front-end opt-ins (hidden-0 + checkbox-1 pairs in the form).
            'turnkeydir_show_powered_by',
            'turnkeydir_schema_imported_ratings',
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
        // Every checkbox is paired with a hidden 0 field, so a setting that
        // is missing from the request was not on the submitted form and
        // keeps its value.
        foreach ($bool_options as $key) {
            if (isset($_POST[$key])) {
                update_option($key, !empty($_POST[$key]) ? 1 : 0);
            }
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
            update_option('turnkeydir_mapillary_view_mode', $mode);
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
     * Repair listing slugs after an update (admin_init, once per version).
     *
     * Only empty slugs are filled and duplicate slugs de-duplicated
     * (-2, -3, …), in batches of up to 500 rows per admin page load until
     * done. Existing, unique slugs are never rewritten: they are the listing
     * URLs search engines have indexed. (Up to 3.1.3 this rebuilt every slug
     * from name/location after each update, which bypassed the
     * turnkeydir_listing_slug filter and stripped de-duplication suffixes,
     * making same-named businesses unreachable.)
     *
     * @param bool $force Run even if this version already completed (the
     *                    repair itself is unchanged).
     * @return int Number of listings updated.
     */
    public function update_all_slugs($force = false) {
        if (!current_user_can('manage_options')) {
            return 0;
        }
        if (!$force && get_option('turnkeydir_slugs_migrated_version') === TURNKEYDIR_VERSION) {
            return 0;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $updated    = 0;
        $batch      = 500;

        // 1. Listings without a slug.
        $missing = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE slug IS NULL OR slug = '' LIMIT %d",
            $batch
        ));
        foreach ((array) $missing as $listing) {
            $slug = TURNKEYDIR_Listing_Core::unique_slug(TURNKEYDIR_Listing_Core::generate_slug($listing), $listing->id);
            if (false !== $wpdb->update($table_name, array('slug' => $slug), array('id' => (int) $listing->id), array('%s'), array('%d'))) {
                $updated++;
            }
        }

        // 2. Duplicate slugs: the oldest listing keeps the URL, later ones get a suffix.
        $duplicates = $wpdb->get_col($wpdb->prepare(
            "SELECT slug FROM {$table_name} WHERE slug IS NOT NULL AND slug != '' GROUP BY slug HAVING COUNT(*) > 1 LIMIT %d",
            $batch
        ));
        foreach ((array) $duplicates as $slug) {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$table_name} WHERE slug = %s ORDER BY id ASC", $slug));
            array_shift($ids);
            foreach ($ids as $id) {
                $new_slug = TURNKEYDIR_Listing_Core::unique_slug($slug, (int) $id);
                if (false !== $wpdb->update($table_name, array('slug' => $new_slug), array('id' => (int) $id), array('%s'), array('%d'))) {
                    $updated++;
                }
            }
        }

        // Finished when nothing was left to repair in this pass.
        if (count((array) $missing) < $batch && count((array) $duplicates) < $batch) {
            update_option('turnkeydir_slugs_migrated_version', TURNKEYDIR_VERSION, false);
        }

        if ($updated > 0) {
            TURNKEYDIR_Cache::flush();
            turnkeydir_debug_log("Repaired $updated listing slugs");
        }

        return $updated;
    }

    /**
     * AJAX handler (turnkeydir_refresh_mapillary): Settings > Refresh Images
     * of 3.1.3 and earlier. Since 3.1.4 it starts the fast street-view
     * search (TURNKEYDIR_Mapillary_API::start_fast_pass()), which the
     * Settings card now calls through turnkeydir_mapillary_fast_control:
     *   - mode=reset (default): every listing with a location is searched
     *     again in place (mode recheck). Stored photos are never emptied
     *     first; a photo that is shown is only replaced by a newer one.
     *   - mode=missing: listings that were never checked.
     * Answers as before (total = listings left to check, stats) plus pass
     * (TURNKEYDIR_Mapillary_API::fast_payload()).
     */
    public function ajax_refresh_mapillary() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }

        $mode    = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'reset';
        $recheck = 'missing' !== $mode;
        $started = TURNKEYDIR_Mapillary_API::start_fast_pass($recheck ? 'refresh' : 'manual', $recheck ? 'recheck' : 'missing');
        if (is_wp_error($started)) {
            wp_send_json_error($started->get_error_message());
            return;
        }
        if ('nothing' !== $started) {
            // Per-listing lookups still queued are part of the search now.
            $this->clear_mapillary_cron_events();
        }

        $pass = TURNKEYDIR_Mapillary_API::fast_payload(false);
        wp_send_json_success(array(
            'total' => 'nothing' === $started ? 0 : max(0, (int) $pass['total'] - (int) $pass['checked']),
            'stats' => self::get_mapillary_stats(),
            'pass'  => $pass,
        ));
    }

    /**
     * Lightweight status-only endpoint (Settings card of 3.1.3 and earlier):
     * the card's numbers. Never calls the API. Always answers running =
     * false: a Settings page still open from 3.1.3 sends a request every
     * 300 ms (and asks for these numbers every 2 s) until it reads that,
     * while the street-view search now runs in the background without it.
     * The Settings card of 3.1.4 follows the search through
     * turnkeydir_mapillary_fast_status instead.
     */
    public function ajax_mapillary_status() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }

        wp_send_json_success(array(
            'running' => false,
            'stats'   => self::get_mapillary_stats(),
        ));
    }

    /**
     * Processing endpoint of the Settings card of 3.1.3 and earlier (one
     * listing per browser request). Kept for a page still open from before
     * the update; it does nothing now: the fast street-view search works in
     * the background. Answers done = true once the search is no longer
     * running.
     */
    public function ajax_process_mapillary_one() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }

        wp_send_json_success(array(
            'done'     => !TURNKEYDIR_Mapillary_API::fast_running(),
            'retrying' => false,
        ));
    }

    /**
     * AJAX endpoint to stop the street-view search (Settings card of 3.1.3
     * and earlier): pauses the fast search; also stops a "Refresh Images"
     * run left over from 3.1.3.
     */
    public function ajax_stop_mapillary() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }

        $queue = get_option('turnkeydir_mapillary_queue', array());
        if (!empty($queue)) {
            $queue['status'] = 'stopped';
            update_option('turnkeydir_mapillary_queue', $queue, false);
        }
        TURNKEYDIR_Mapillary_API::pause_fast_pass();

        wp_send_json_success(array(
            'stats' => self::get_mapillary_stats(),
            'queue' => $queue,
        ));
    }

    /**
     * Street-view statistics for the Mapillary card on the Settings tab
     * (shown when the page loads and refreshed while Refresh Images runs).
     *
     * with_images: listings with a street-view photo found: those that show
     * it (image tier 1) and those whose owner image is shown instead (tier 0)
     * that have one stored too. checked: every listing the street-view
     * search has looked at (anything stored, also expired links it will
     * renew), so the progress reaches 100% once all are done.
     *
     * @since 3.1.4 Static, so the Settings tab can show the same numbers.
     * @return array{total_with_coords:int, with_images:int, no_coverage:int, errors:int, pending:int, checked:int, coverage:float|int}
     */
    public static function get_mapillary_stats() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $coords_where = self::LISTING_COORDS_SQL;

        $total_with_coords = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where"
        );

        // Street view found: shown (tier 1), or kept behind an owner image
        // (tier 0 with a value stored in the street-view column).
        $with_images = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where
             AND mapillary_image_url IS NOT NULL AND TRIM(mapillary_image_url) NOT IN ('', '0', 'err', 'err2')
             AND " . TURNKEYDIR_Listing_Image::tier_sql() . ' IN (' . (int) TURNKEYDIR_Listing_Image::TIER_OWNER . ', ' . (int) TURNKEYDIR_Listing_Image::TIER_STREET . ')'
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
        $pending = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE $coords_where
             AND (mapillary_image_url IS NULL OR TRIM(mapillary_image_url) = '')"
        );

        $coverage = $total_with_coords > 0 ? round(($with_images / $total_with_coords) * 100, 1) : 0;

        return array(
            'total_with_coords' => $total_with_coords,
            'with_images'       => $with_images,
            'no_coverage'       => $no_coverage,
            'errors'            => $errors,
            'pending'           => $pending,
            'checked'           => max(0, $total_with_coords - $pending),
            'coverage'          => $coverage,
        );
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
                TURNKEYDIR_Listing_Image::touch(array((int) $row->id), false);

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
            // Make sure the sitemap URLs are routed.
            flush_rewrite_rules(false);
            
            $sitemap = TURNKEYDIR_Sitemap::generate_sitemap();
            
            if ($sitemap) {
                wp_send_json_success(array(
                    'message' => __('Sitemap regenerated successfully.', 'turnkey-directories'),
                    'sitemap_url' => TURNKEYDIR_Sitemap::index_url()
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

        $sitemap_url = TURNKEYDIR_Sitemap::index_url();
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

        // (The sitemap is always current: it is generated on request.)
        update_option('turnkeydir_sitemap_robots_txt', $robots_txt);

        wp_send_json_success(array(
            'message' => __('Sitemap settings saved.', 'turnkey-directories'),
        ));
    }

    /**
     * AJAX handler for "Run full setup again" (dashboard Setup tab).
     *
     * Clears the setup progress only, so the wizard starts again from the
     * first step. The Google connection, Mapillary key, listings and scrape
     * results are kept (reset_wizard(), which deleted them, is deprecated).
     */
    public function ajax_restart_wizard() {
        check_ajax_referer('turnkeydir_restart_wizard', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error( esc_html__('Permission denied.', 'turnkey-directories'));
            return;
        }

        if (method_exists('TURNKEYDIR_Installation_Wizard', 'reset_progress')) {
            TURNKEYDIR_Installation_Wizard::reset_progress();
        } else {
            // Fallback: clear the progress options only.
            delete_option('turnkeydir_wizard_completed');
            delete_option('turnkeydir_wizard_step');
            delete_option('turnkeydir_wizard_resume');
        }

        $redirect = method_exists('TURNKEYDIR_Installation_Wizard', 'instance')
            ? TURNKEYDIR_Installation_Wizard::instance()->get_step_url('welcome')
            : admin_url('admin.php?page=turnkeydir-wizard');

        wp_send_json_success(array(
            'message'  => __('Setup starts again from the first step. Your connections, listings and scrape results are kept.', 'turnkey-directories'),
            'redirect' => $redirect,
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