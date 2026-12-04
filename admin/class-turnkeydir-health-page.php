<?php

/**
 * Unified plugin health / observability page.
 *
 * Why this exists (PR-18, audit §14 High):
 *   The plugin integrates with a number of third-party services
 *   (Google APIs, Mapillary). Each one writes its own state into
 *   wp_options or its own table; support previously had no single
 *   screen to triage "is the plugin healthy on this install".
 *
 *   This class collects the per-integration state and renders the
 *   Health tab of the TurnkeyDir Dashboard (admin.php?page=turnkeydir-dashboard
 *   &tab=health — folded from its own submenu page in 3.0.7 to keep
 *   the admin menu to a single Dashboard entry). Every collector is
 *   a static method so the same data shape can be re-used by a
 *   future REST endpoint or wp-cli command without touching the UI.
 *
 *   Performance: every collector either reads from local options /
 *   transients or runs a single bounded SQL query. There are NO
 *   outbound HTTP calls — the page must render quickly even on
 *   under-provisioned hosts. Live API checks (e.g. re-fetch GSC)
 *   belong on the per-integration page.
 *
 * @since 2.10.0
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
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

class TURNKEYDIR_Health_Page {

    /**
     * Wire the screen-specific styles. The tab body itself is rendered
     * by the dashboard tab switch in admin/partials/admin-tabs.php,
     * which calls self::render() for the 'health' tab.
     */
    public static function init() {
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }

    /**
     * Enqueue styles only when the dashboard is showing the Health tab
     * so we don't touch other admin pages.
     */
    public static function enqueue_assets($hook_suffix) {
        if ($hook_suffix !== 'toplevel_page_turnkeydir-dashboard') {
            return;
        }
        // Same tab rule admin-tabs.php renders by.
        if (turnkeydir_admin_current_tab() === 'health') {
            wp_enqueue_style(
                'turnkeydir-health-page',
                TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-health-page.css',
                array(),
                turnkeydir_asset_version('admin/css/turnkeydir-health-page.css')
            );
        }
    }

    /**
     * Render the Health tab body by including the partial. The partial
     * pulls each section's data via `self::collect_*()` so the
     * presentation layer stays declarative.
     */
    public static function render() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'turnkey-directories'));
        }
        $data = self::collect_all();
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/health.php';
    }

    /**
     * Collect every section's data into one struct so the partial
     * stays small and a future REST endpoint can serialize the same
     * shape.
     *
     * @return array
     */
    public static function collect_all() {
        // 'google' comes after 'gsc'/'ga4' on purpose: their verified
        // connection check is what records a connection Google ended.
        return array(
            'gsc'          => self::collect_gsc(),
            'ga4'          => self::collect_ga4(),
            'google'       => self::collect_google(),
            'mapillary'    => self::collect_mapillary(),
            'crons'        => self::collect_crons(),
            'migrations'   => self::collect_migrations(),
            'security'     => self::collect_security_log(),
            'hooks'        => self::collect_hooks_summary(),
        );
    }

    // ─── Per-integration collectors ─────────────────────────────────

    /**
     * Google Search Console connectivity + last keyword sync.
     */
    public static function collect_gsc() {
        $oauth_connected = false;
        if (class_exists('TURNKEYDIR_Google_OAuth')) {
            // Verified: dead tokens auto-disconnect instead of reading as
            // "Connected" forever (see TURNKEYDIR_Google_OAuth::is_connected_verified).
            $oauth = new TURNKEYDIR_Google_OAuth();
            $oauth_connected = $oauth->is_connected_verified();
        }

        // Keyword-snapshot fields are empty here; the separate Pro add-on
        // (which owns keyword tracking) supplies them through this filter.
        return apply_filters('turnkeydir_health_gsc_data', array(
            'configured'       => $oauth_connected,
            'verified_site'    => (string) get_option('turnkeydir_gsc_verified_site_url', ''),
            'last_snapshot'    => '',
            'snapshot_count'   => 0,
            'recent_sync_log'  => self::collect_analytics_sync_log(10),
        ));
    }

    /**
     * The newest entries of the Search Console / Analytics sync log
     * (turnkeydir_analytics_sync_log: a list of status / message /
     * timestamp entries, oldest first, at most 50), newest first.
     *
     * @param int $limit Entries to return.
     * @return array
     */
    public static function collect_analytics_sync_log($limit = 10) {
        $log = get_option('turnkeydir_analytics_sync_log', array());
        if (!is_array($log)) {
            return array();
        }
        $entries = array();
        foreach (array_reverse($log) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $entries[] = array(
                'status'    => isset($entry['status']) && is_scalar($entry['status']) ? (string) $entry['status'] : 'info',
                'message'   => isset($entry['message']) && is_scalar($entry['message']) ? (string) $entry['message'] : '',
                'timestamp' => isset($entry['timestamp']) && is_scalar($entry['timestamp']) ? (string) $entry['timestamp'] : '',
            );
            if (count($entries) >= max(1, (int) $limit)) {
                break;
            }
        }
        return $entries;
    }

    /**
     * Google connection problems: why Google ended the connection (or
     * the last failed token refresh), plus the flag set when saved keys
     * or tokens can no longer be decrypted (the WordPress AUTH_KEY /
     * AUTH_SALT changed). The method_exists() guards keep this working
     * with an OAuth class that predates these methods.
     *
     * @return array
     */
    public static function collect_google() {
        $data = array(
            'ended'              => false,
            'ended_message'      => '',
            'show_audience'      => false,
            'last_refresh_error' => '',
            'reconnect_url'      => admin_url('admin.php?page=turnkeydir-wizard&section=google'),
            'audience_url'       => 'https://console.cloud.google.com/auth/audience',
            'decrypt_failed'     => (int) get_option('turnkeydir_secret_decrypt_failed', 0),
        );
        if (!class_exists('TURNKEYDIR_Google_OAuth')) {
            return $data;
        }
        $oauth = new TURNKEYDIR_Google_OAuth();
        if (method_exists($oauth, 'get_reconnect_url')) {
            $data['reconnect_url'] = (string) $oauth->get_reconnect_url();
        }
        if (method_exists($oauth, 'get_audience_url')) {
            $data['audience_url'] = (string) $oauth->get_audience_url();
        }
        if (!$oauth->is_connected() && method_exists($oauth, 'get_ended_connection') && method_exists($oauth, 'get_ended_message')) {
            $ended = $oauth->get_ended_connection();
            if (!empty($ended) && is_array($ended)) {
                $data['ended']         = true;
                $data['ended_message'] = (string) $oauth->get_ended_message($ended);
                // Point at the Audience page when the 7-day "Testing" limit
                // fits, or when the connect date is unknown.
                $data['show_audience'] = !empty($ended['testing']) || empty($ended['connected_at']);
            }
        }
        if (!$data['ended'] && method_exists($oauth, 'get_last_refresh_error')) {
            $data['last_refresh_error'] = (string) $oauth->get_last_refresh_error();
        }
        return $data;
    }

    /**
     * Google Analytics 4 connectivity. Reuses the same OAuth client
     * as GSC; the property ID is stored separately.
     */
    public static function collect_ga4() {
        $oauth_connected = false;
        if (class_exists('TURNKEYDIR_Google_OAuth')) {
            $oauth = new TURNKEYDIR_Google_OAuth();
            $oauth_connected = $oauth->is_connected_verified();
        }
        return array(
            'configured'  => $oauth_connected,
            'property_id' => (string) get_option('turnkeydir_ga4_property_id', ''),
            'last_sync'   => (string) get_option('turnkeydir_analytics_last_sync', ''),
        );
    }

    /**
     * Mapillary state — token configured + last batch heartbeat.
     */
    public static function collect_mapillary() {
        // turnkeydir_mapillary_client_token is the key every Mapillary read/write
        // path uses (class-turnkeydir-mapillary-api.php). The collector previously
        // checked a turnkeydir_mapillary_access_token option that nothing writes,
        // so the card said "no token" while street view worked.
        $has_token = function_exists('turnkeydir_get_secret')
            ? !empty(turnkeydir_get_secret('turnkeydir_mapillary_client_token', ''))
            : !empty(get_option('turnkeydir_mapillary_client_token', ''));

        return array(
            'configured'        => $has_token,
            'last_batch_run'    => (string) get_option('turnkeydir_mapillary_last_batch_run', ''),
            'pending_jobs'      => class_exists('TURNKEYDIR_Cron_Registry')
                ? TURNKEYDIR_Cron_Registry::pending_instance_count('turnkeydir_fetch_mapillary_image')
                : 0,
        );
    }

    /**
     * Cron snapshot from the registry. Consumer of
     * TURNKEYDIR_Cron_Registry::status().
     */
    public static function collect_crons() {
        return class_exists('TURNKEYDIR_Cron_Registry')
            ? TURNKEYDIR_Cron_Registry::status()
            : array();
    }

    /**
     * Recent migration log + active snapshot tables (for the
     * post-migration recovery panel).
     */
    public static function collect_migrations() {
        if (!class_exists('TURNKEYDIR_Migrator')) {
            return array('loaded' => false);
        }
        return array(
            'loaded'            => true,
            'recent'            => TURNKEYDIR_Migrator::history(20),
            'snapshots'         => TURNKEYDIR_Migrator::list_snapshots(),
            'destructive_pending' => TURNKEYDIR_Migrator::has_destructive_pending(),
        );
    }

    /**
     * Latest 50 entries from the security audit log.
     */
    public static function collect_security_log() {
        $log = get_option('turnkeydir_security_log', array());
        if (!is_array($log)) {
            return array();
        }
        return array_slice(array_reverse($log), 0, 50);
    }

    /**
     * Hook-registry summary (debug sites only).
     */
    public static function collect_hooks_summary() {
        if (!class_exists('TURNKEYDIR_Hooks')) {
            return array('loaded' => false);
        }
        return array(
            'loaded'           => true,
            'action_count'     => count(TURNKEYDIR_Hooks::get_action_hooks()),
            'filter_count'     => count(TURNKEYDIR_Hooks::get_filter_hooks()),
            'registry_class'   => 'includes/class-turnkeydir-hooks.php',
        );
    }
}
