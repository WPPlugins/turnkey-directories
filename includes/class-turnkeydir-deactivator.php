<?php

/**
 * Plugin deactivation cleanup.
 *
 * Responsibilities (PR-2, audit Section 1):
 *   1. Unschedule every TurnkeyDir cron via TURNKEYDIR_Cron_Registry. The previous
 *      version only cleared one hook (turnkeydir_sync_analytics), leaving 11+
 *      orphaned entries in the WordPress `cron` option. The
 *      registry-driven approach guarantees parity with whatever crons
 *      the rest of the codebase schedules.
 *   2. Flush rewrite rules so the directory URLs do not 404 ambiguously.
 *
 * Note: this runs on *deactivation*, not uninstall. Custom tables,
 * options, and customer data are preserved so users can re-enable the
 * plugin without data loss. Full purge is in `uninstall.php` and is
 * gated on the `turnkeydir_purge_on_uninstall` option (opt-in).
 *
 * @since 2.0.0
 * @updated 2.0.8 PR-2 - Centralized cron unscheduling
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Deactivator {

    /**
     * Plugin deactivation hook callback.
     */
    public static function deactivate() {
        // Defensive: registry is loaded by the entrypoint before
        // register_deactivation_hook fires, but guard anyway in case
        // the file was missing on disk during deactivation.
        if (class_exists('TURNKEYDIR_Cron_Registry')) {
            TURNKEYDIR_Cron_Registry::unschedule_all();
        }

        // The Pro add-on owns its search-engine verification-key lifecycle:
        // it removes its own site-root key on its own deactivation. The Free
        // engine ships none of that code, so there is nothing to clean here.

        // Drop the stored rewrite rules; WordPress rebuilds them on the next
        // request without this plugin. (flush_rewrite_rules() here would
        // re-save the rules this request registered, keeping them alive
        // after deactivation.)
        delete_option('rewrite_rules');
    }
}
