<?php
/**
 * Main Admin Tabs Interface
 * Rank Math-style layout: left sidebar nav + right content panel
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Admin::render_dashboard(), so every variable in this file is method-local, never global.

// Check if wizard is completed
$wizard_completed = get_option('turnkeydir_wizard_completed', false);
// Default to setup wizard if not completed, otherwise settings.
// Read-only view routing (which tab body to render) — no state change.
$current_tab = isset($_GET['tab']) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ($wizard_completed ? 'settings' : 'setup-wizard'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.

// Core tabs. Add-ons register additional tabs via the `turnkeydir_admin_tabs`
// filter below; when no add-on is active they simply don't appear.
$free_tabs = array(
    'setup-wizard' => array(
        'label' => __('Setup Wizard', 'turnkey-directories'),
        'icon'  => 'dashicons-admin-settings',
    ),
    'settings' => array(
        'label' => __('Settings', 'turnkey-directories'),
        'icon'  => 'dashicons-admin-generic',
    ),
    'compatibility' => array(
        'label' => __('Compatibility', 'turnkey-directories'),
        'icon'  => 'dashicons-admin-appearance',
    ),
    'analytics' => array(
        'label' => __('Analytics', 'turnkey-directories'),
        'icon'  => 'dashicons-chart-area',
    ),
    'sitemap' => array(
        'label' => __('Sitemap', 'turnkey-directories'),
        'icon'  => 'dashicons-media-spreadsheet',
    ),
    'listings' => array(
        'label' => __('Manage Listings', 'turnkey-directories'),
        'icon'  => 'dashicons-list-view',
    ),
    // Health folded in from its own submenu page in 3.0.7 so the plugin
    // keeps a single Dashboard menu entry. Body rendered by
    // TURNKEYDIR_Health_Page::render() in the switch below.
    'health' => array(
        'label' => __('Health', 'turnkey-directories'),
        'icon'  => 'dashicons-heart',
    ),
);

// The Upgrade tab is a plain informational page about the separate,
// optional Pro add-on. Add-ons can hide it via the filter.
if ( apply_filters( 'turnkeydir_show_upgrade_tab', true ) ) {
    $free_tabs['upgrade'] = array(
        'label' => __( 'Upgrade', 'turnkey-directories' ),
        'icon'  => 'dashicons-star-filled',
    );
}

/**
 * Filter: turnkeydir_admin_tabs — register additional admin tabs (slug => [label, icon]).
 */
$tabs = apply_filters('turnkeydir_admin_tabs', $free_tabs);

// Normalize tab entries so a filter may register either an array
// (['label' => ..., 'icon' => ...]) or a bare string label without breaking
// the nav. Anything else is dropped. This keeps the admin from white-screening
// if an add-on registers a malformed tab.
if ( is_array( $tabs ) ) {
    foreach ( $tabs as $tab_key => $tab_def ) {
        if ( is_string( $tab_def ) ) {
            $tabs[ $tab_key ] = array( 'label' => $tab_def, 'icon' => 'dashicons-admin-generic' );
        } elseif ( is_array( $tab_def ) ) {
            $tabs[ $tab_key ] = array(
                'label'  => isset( $tab_def['label'] ) ? $tab_def['label'] : ucfirst( str_replace( array( '-', '_' ), ' ', (string) $tab_key ) ),
                'icon'   => isset( $tab_def['icon'] ) ? $tab_def['icon'] : 'dashicons-admin-generic',
            );
        } else {
            unset( $tabs[ $tab_key ] );
        }
    }
} else {
    $tabs = $free_tabs;
}

// Breadcrumb label for the active tab
$active_label = isset($tabs[$current_tab]) ? $tabs[$current_tab]['label'] : __('Dashboard', 'turnkey-directories');
?>
<div class="tkd-admin-wrapper tkd-app-mode">
    <!-- Header with breadcrumb -->
    <div class="tkd-admin-header">
        <div class="tkd-header-left">
            <?php // Mobile drawer trigger — hidden on desktop via CSS. ?>
            <button type="button"
                    class="tkd-mobile-menu-toggle"
                    aria-label="<?php esc_attr_e('Open navigation menu', 'turnkey-directories'); ?>"
                    aria-controls="tkd-sidebar-nav"
                    aria-expanded="false">
                <span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
            </button>
            <a href="<?php echo esc_url( admin_url() ); ?>" class="tkd-back-wp" title="<?php esc_attr_e('Back to WP Admin', 'turnkey-directories'); ?>">
                <span class="dashicons dashicons-arrow-left-alt2"></span>
            </a>
            <h1 class="tkd-admin-title">
                <?php // Brand lockup (logo-kit svg/lockup-color.svg — the kit's
                      // default for light headers). The alt text doubles as the
                      // accessible name and the broken-image text fallback. ?>
                <span class="tkd-logo-icon">
                    <img src="<?php echo esc_url( TURNKEYDIR_PLUGIN_URL . 'admin/images/turnkeydir-lockup.svg' ); ?>"
                         alt="<?php esc_attr_e( 'TurnKey Directories', 'turnkey-directories' ); ?>" />
                </span>
            </h1>
            <span class="tkd-breadcrumb">
                <span class="tkd-breadcrumb-sep">/</span>
                <span class="tkd-breadcrumb-current"><?php echo esc_html($active_label); ?></span>
            </span>
        </div>
        <?php
        // "View Directory" opens the public niche landing page (the polished
        // directory a visitor actually sees), not the bare /directory/ fallback
        // list. Mirrors wizard-complete.php; falls back to the site home when no
        // niche page exists yet.
        $turnkeydir_niche_info   = class_exists( 'TURNKEYDIR_Niche_Page_Manager' ) ? TURNKEYDIR_Niche_Page_Manager::get_current_niche_info() : array();
        $turnkeydir_view_dir_url = ! empty( $turnkeydir_niche_info['page_url'] ) ? $turnkeydir_niche_info['page_url'] : home_url( '/' );
        ?>
        <div class="tkd-header-right">
            <a href="<?php echo esc_url( $turnkeydir_view_dir_url ); ?>" target="_blank" class="tkd-btn-compact tkd-btn-view-dir" aria-label="<?php esc_attr_e('View Directory', 'turnkey-directories'); ?>">
                <span class="dashicons dashicons-external" aria-hidden="true"></span>
                <span class="tkd-btn-label"><?php esc_html_e('View Directory', 'turnkey-directories'); ?></span>
            </a>
        </div>
    </div>

    <!-- Single card: sidebar + content panel (data-current-tab for JS to enforce single active state on load) -->
    <div class="tkd-tabs-wrapper" data-current-tab="<?php echo esc_attr( $current_tab ); ?>">
        <!-- Left sidebar navigation -->
        <nav class="tkd-sidebar-nav" id="tkd-sidebar-nav" aria-label="<?php esc_attr_e('Dashboard sections', 'turnkey-directories'); ?>">
            <?php foreach ($tabs as $tab_key => $tab): ?>
                <a href="<?php echo esc_url( admin_url('admin.php?page=turnkeydir-dashboard&tab=' . $tab_key) ); ?>"
                   class="tkd-tab <?php echo $current_tab === $tab_key ? 'active' : ''; ?>"
                   data-tab="<?php echo esc_attr($tab_key); ?>">
                    <span class="dashicons <?php echo esc_attr($tab['icon']); ?>"></span>
                    <span class="tkd-tab-label"><?php echo esc_html($tab['label']); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Right content panel -->
        <div class="tkd-tab-panel">
            <?php
            // Core tab bodies. Add-ons render the bodies of any tabs they
            // register via the `turnkeydir_render_admin_tab` action below.
            switch ($current_tab) {
                case 'setup-wizard':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/setup-wizard.php';
                    break;
                case 'settings':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/settings.php';
                    break;
                case 'compatibility':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/compatibility.php';
                    break;
                case 'analytics':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/analytics.php';
                    break;
                case 'sitemap':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/sitemap.php';
                    break;
                case 'listings':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/listings.php';
                    break;
                case 'health':
                    // TURNKEYDIR_Health_Page collects the data and includes
                    // admin/partials/health.php (loaded from the main file
                    // in every admin request; guarded for robustness).
                    if ( class_exists( 'TURNKEYDIR_Health_Page' ) ) {
                        TURNKEYDIR_Health_Page::render();
                    }
                    break;
                case 'upgrade':
                    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/upgrade.php';
                    break;
                default:
                    /**
                     * Action: turnkeydir_render_admin_tab — add-ons render the body of
                     * any tab slug they registered. An unknown tab falls back to
                     * the Upgrade page, then the wizard as a last resort.
                     */
                    if ( has_action( 'turnkeydir_render_admin_tab' ) ) {
                        do_action( 'turnkeydir_render_admin_tab', $current_tab );
                    } elseif ( file_exists( TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/upgrade.php' ) ) {
                        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/upgrade.php';
                    } else {
                        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/tabs/setup-wizard.php';
                    }
            }
            ?>
        </div>
    </div>
</div>
