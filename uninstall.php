<?php
/**
 * TurnKey Directories — Uninstall handler.
 *
 * Fired by WordPress when the user clicks "Delete" on the plugin row in
 * wp-admin/plugins.php (NOT on plain deactivation; deactivation cleanup
 * is handled by includes/class-turnkeydir-deactivator.php).
 *
 * Behavior (audit Section 1, 10 — PR-2):
 *   - **Default: data preserved.** A user who deletes the plugin to
 *     reinstall a fresh copy must not lose their listings, settings,
 *     or analytics history. The
 *     destructive purge therefore requires an explicit opt-in:
 *     `update_option('turnkeydir_purge_on_uninstall', '1')` from the
 *     "Danger Zone" admin setting (see admin/class-turnkeydir-admin-settings.php).
 *   - **When opt-in is set**: drop every wp_turnkeydir_* table, delete every
 *     `turnkeydir_*` option, clear all `_transient_turnkeydir_*` and
 *     `_transient_timeout_turnkeydir_*` rows, unschedule every TurnkeyDir cron, and
 *     remove the upload directories created by the plugin.
 *
 * Multisite: WordPress runs this file once; the steps below run for every
 * site of the network (each site keeps its own opt-in setting).
 *
 * @since 2.0.8
 */

// Hard guard: WordPress sets this constant before requiring uninstall.php.
// Direct execution (curl /wp-content/plugins/.../uninstall.php) MUST exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
// PR-22 (audit §6 — WP.org Plugin Check pass): uninstall.php drops every
// wp_turnkeydir_* table and clears every turnkeydir_* option. PCP can't trace the table
// names since they're constructed at runtime from $wpdb->prefix; queries
// here either use $wpdb->prepare() (for option/transient deletes that
// match user-controllable names) or do bulk SQL on internal table names
// only. SchemaChange is intentional (we are uninstalling).
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Uninstall steps for the current site.
 *
 * @return bool Whether this site's data was purged (opt-in).
 */
function turnkeydir_uninstall_site() {
    global $wpdb;

    // ---------------------------------------------------------------------------
    // 1) Always-run: unschedule WP-Cron events (so they do not orphan).
    // ---------------------------------------------------------------------------
    //
    // Cron unscheduling is non-destructive and always runs on uninstall to
    // avoid stale entries in the WordPress `cron` option even when the user
    // chose to preserve their data.
    $turnkeydir_cron_registry = __DIR__ . '/includes/class-turnkeydir-cron-registry.php';
    if (file_exists($turnkeydir_cron_registry)) {
        require_once $turnkeydir_cron_registry;
        if (class_exists('TURNKEYDIR_Cron_Registry')) {
            TURNKEYDIR_Cron_Registry::unschedule_all();
        }
    }

    // Working state of the fast street-view search (progress, loopback
    // times, the job token): not user data, and a reinstall must not pick
    // up a search left half-way. Always removed, like the cron events.
    foreach (array(
        'turnkeydir_mapillary_fast',
        'turnkeydir_mapillary_fast_loopback',
        'turnkeydir_mapillary_fast_no_token',
        'turnkeydir_mapillary_lookup_wait',
    ) as $turnkeydir_runtime_option) {
        delete_option($turnkeydir_runtime_option);
    }

    // ---------------------------------------------------------------------------
    // 2) Opt-in destructive purge.
    // ---------------------------------------------------------------------------
    $turnkeydir_purge = get_option('turnkeydir_purge_on_uninstall');
    if ($turnkeydir_purge !== '1' && $turnkeydir_purge !== 1 && $turnkeydir_purge !== true) {
        // Data preservation is the default. Cron events are already cleared
        // above; nothing else to do.
        return false;
    }

    // 2a) Drop every TurnkeyDir custom table.
    //
    // Listed explicitly (no LIKE 'wp_turnkeydir_%' wildcard) so we can audit exactly
    // what is being removed. Order does not matter for DROP; foreign keys are
    // not used.
    $turnkeydir_tables_to_drop = array(
        // Tables owned by THIS plugin only. Any add-on-owned tables are dropped
        // by that add-on's own uninstall.php, so deleting one plugin never
        // removes the other's data.
        $wpdb->prefix . 'turnkeydir_listings',
        $wpdb->prefix . 'turnkeydir_listing_overrides',
        // turnkeydir_listing_photos belongs to the Pro add-on (photo gallery).
        $wpdb->prefix . 'turnkeydir_business_meta',
        $wpdb->prefix . 'turnkeydir_migration_log',
        $wpdb->prefix . 'turnkeydir_analytics_daily',
        $wpdb->prefix . 'turnkeydir_analytics_queries',
        $wpdb->prefix . 'turnkeydir_analytics_pages',
        $wpdb->prefix . 'turnkeydir_analytics_countries',
    );

    foreach ($turnkeydir_tables_to_drop as $turnkeydir_table) {
        // Each table name is built from $wpdb->prefix + a hard-coded literal,
        // so SQL identifier injection is not possible. esc_sql is belt-and-
        // suspenders for the prefix.
        $turnkeydir_safe = esc_sql($turnkeydir_table);
        $wpdb->query("DROP TABLE IF EXISTS `{$turnkeydir_safe}`");
    }

    // PR-12: also drop any TURNKEYDIR_Migrator snapshot tables created by
    // destructive-migration backups. Names are dynamic
    // (`wp_turnkeydir_bak_<table>_<YYYYMMDD>_<HHMMSS>`), so we use SHOW TABLES
    // LIKE to enumerate before DROP.
    $turnkeydir_snapshot_like   = $wpdb->esc_like($wpdb->prefix . 'turnkeydir_bak_') . '%';
    $turnkeydir_snapshot_tables = $wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s", $turnkeydir_snapshot_like));
    if (is_array($turnkeydir_snapshot_tables)) {
        foreach ($turnkeydir_snapshot_tables as $turnkeydir_snap) {
            $wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($turnkeydir_snap) . "`");
        }
    }

    // 2b) Delete every plugin option (turnkeydir_* prefix).
    //
    // LIKE pattern uses esc_like + prepare to keep the % literal in the user
    // input position; the leading `turnkeydir_` is plugin-controlled.
    // Options the Pro add-on owns (its licence, Stripe connection, network
    // membership...) are kept: the add-on removes them with its own
    // uninstall. Pro lists them as LIKE patterns in turnkeydir_pro_owned_options.
    $turnkeydir_option_like = $wpdb->esc_like('turnkeydir_') . '%';
    $turnkeydir_keep_sql    = '';
    $turnkeydir_keep        = get_option('turnkeydir_pro_owned_options');
    if (is_array($turnkeydir_keep) && $turnkeydir_keep) {
        $turnkeydir_keep[] = 'turnkeydir\\_pro\\_owned\\_options';
        foreach ($turnkeydir_keep as $turnkeydir_pattern) {
            $turnkeydir_pattern = (string) $turnkeydir_pattern;
            if (preg_match('/^turnkeydir[a-z0-9_%\\\\]*$/', $turnkeydir_pattern)) {
                $turnkeydir_keep_sql .= $wpdb->prepare(' AND option_name NOT LIKE %s', $turnkeydir_pattern);
            }
        }
    }
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s" . $turnkeydir_keep_sql,
        $turnkeydir_option_like
    ));

    // The niche-search widget stores its instances under WordPress's own
    // widget_{id_base} naming, which the turnkeydir_% sweep above doesn't match.
    delete_option('widget_turnkeydir_niche_widget');

    // 2b-ii) Delete plugin post meta and the pages the plugin created.
    //
    // The niche-page manager stamps every page it creates with
    // `_turnkeydir_is_niche_page` (+ `_turnkeydir_niche_category`). Under the destructive
    // purge those pages are removed (force-delete: the user explicitly chose
    // to erase all plugin data), then all remaining _turnkeydir_* meta rows go.
    $turnkeydir_page_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
        '_turnkeydir_is_niche_page'
    ));
    if (is_array($turnkeydir_page_ids)) {
        foreach ($turnkeydir_page_ids as $turnkeydir_page_id) {
            wp_delete_post((int) $turnkeydir_page_id, true);
        }
    }
    $turnkeydir_meta_like = $wpdb->esc_like('_turnkeydir_') . '%';
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
        $turnkeydir_meta_like
    ));

    // 2c) Clear all turnkeydir_* transients (both site and network where applicable).
    $turnkeydir_transient_prefixes = array(
        '_transient_turnkeydir_',
        '_transient_timeout_turnkeydir_',
    );
    foreach ($turnkeydir_transient_prefixes as $turnkeydir_prefix) {
        $turnkeydir_like = $wpdb->esc_like($turnkeydir_prefix) . '%';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $turnkeydir_like
        ));
    }

    // Site transients on multisite (harmless on single site — table exists).
    if (is_multisite() && isset($wpdb->sitemeta)) {
        $turnkeydir_site_transient_prefixes = array(
            '_site_transient_turnkeydir_',
            '_site_transient_timeout_turnkeydir_',
        );
        foreach ($turnkeydir_site_transient_prefixes as $turnkeydir_prefix) {
            $turnkeydir_like = $wpdb->esc_like($turnkeydir_prefix) . '%';
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
                $turnkeydir_like
            ));
        }
    }

    // 2d) Remove plugin-owned upload directories.
    //
    // Paths created by the plugin:
    //   - {uploads}/turnkeydir-imports   (CSV exports + working files; also used by
    //                              the separate Pro add-on's importer)
    //   - {uploads}/turnkeydir-listings  (per-listing image attachments uploaded
    //                              outside the WP media library)
    //   - {uploads}/turnkeydir-exports   (temporary CSV export downloads)
    $turnkeydir_upload_dir = wp_upload_dir(null, false);
    if (!empty($turnkeydir_upload_dir['basedir']) && empty($turnkeydir_upload_dir['error'])) {
        foreach (array('turnkeydir-imports', 'turnkeydir-listings', 'turnkeydir-exports') as $turnkeydir_subdir) {
            $turnkeydir_path = trailingslashit($turnkeydir_upload_dir['basedir']) . $turnkeydir_subdir;
            if (is_dir($turnkeydir_path)) {
                turnkeydir_uninstall_recursive_rmdir($turnkeydir_path);
            }
        }
    }

    return true;
}

/**
 * Recursively remove a directory and all of its contents.
 *
 * Defined locally because plugin classes are not autoloaded inside
 * uninstall.php. Hardened against directory traversal: refuses to
 * descend out of $base_root if `realpath` reveals an escape.
 *
 * @param string $turnkeydir_path Absolute directory path to remove.
 * @return void
 */
function turnkeydir_uninstall_recursive_rmdir($path) {
    $real = realpath($path);
    if ($real === false || !is_dir($real)) {
        return;
    }

    // Defensive: only proceed if the resolved path lives under the WP
    // uploads directory. If a symlink redirected us elsewhere we abort.
    $upload_dir = wp_upload_dir(null, false);
    $uploads_root = isset($upload_dir['basedir']) ? realpath($upload_dir['basedir']) : false;
    if ($uploads_root === false || strpos($real, $uploads_root) !== 0) {
        return;
    }

    $items = @scandir($real);
    if (!is_array($items)) {
        return;
    }

    // PR-20 (audit §6, unlink_unlink + file_system_operations_rmdir):
    // The uninstall purge runs in a context where WP_Filesystem may not
    // be initialised (uninstall.php is loaded outside the normal admin
    // bootstrap). We use WordPress's high-level wp_delete_file() helper
    // for the file deletes — it wraps the same `unlink()` PCP wants
    // hidden behind a WP API — and lazy-initialise WP_Filesystem to
    // remove the now-empty directory.
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $item_path = $real . DIRECTORY_SEPARATOR . $item;
        if (is_dir($item_path) && !is_link($item_path)) {
            turnkeydir_uninstall_recursive_rmdir($item_path);
        } else {
            wp_delete_file($item_path);
        }
    }

    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    WP_Filesystem();
    global $wp_filesystem;
    if ($wp_filesystem) {
        $wp_filesystem->rmdir($real);
    }
}

$turnkeydir_all_purged = true;
if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $turnkeydir_site_id) {
        switch_to_blog((int) $turnkeydir_site_id);
        $turnkeydir_all_purged = turnkeydir_uninstall_site() && $turnkeydir_all_purged;
        restore_current_blog();
    }
} else {
    $turnkeydir_all_purged = turnkeydir_uninstall_site();
}

// Per-user "notice dismissed" flags (user meta is shared by all sites):
// removed only when every site opted in to the purge.
if ($turnkeydir_all_purged) {
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('turnkeydir_admin_notice_dismissed_') . '%'
    ));
}
