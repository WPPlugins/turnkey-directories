<?php

/**
 * Central registry of every WP-Cron hook the plugin schedules.
 *
 * Why this exists (audit Section 1, PR-2):
 *   The previous deactivator only unscheduled `turnkeydir_sync_analytics`,
 *   leaving 11+ other crons orphaned in the `cron` option after the
 *   plugin was deactivated. Reactivation could double-schedule, and
 *   uninstall would never clear them. Centralizing the list here keeps
 *   the lifecycle predictable: any new cron MUST be added to one of
 *   the two arrays below or it will leak.
 *
 * Two categories:
 *   - RECURRING_HOOKS  : registered via wp_schedule_event(); always have
 *                        exactly one scheduled instance and are cleared
 *                        with wp_clear_scheduled_hook().
 *   - SINGLE_EVENT_HOOKS: registered via wp_schedule_single_event(); may
 *                        have many pending instances at any time (one per
 *                        listing, per job, etc). All instances are cleared
 *                        with wp_clear_scheduled_hook(), which iterates.
 *
 * @since 2.0.8
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Cron_Registry {

    /**
     * Recurring crons owned by this plugin. Each entry: hook name => human label.
     *
     * Add-ons register and unschedule their own crons on their own
     * activation/deactivation, so this plugin neither lists nor
     * references them.
     */
    const RECURRING_HOOKS = array(
        'turnkeydir_migration_snapshots_prune'    => 'Migration snapshot table prune (daily, 30-day retention)',
        'turnkeydir_preload_caches'               => 'Performance cache preload (daily)',
        'turnkeydir_cleanup_old_caches'           => 'Performance cache cleanup (weekly)',
        'turnkeydir_sync_analytics'               => 'GSC + GA4 analytics sync (daily)',
        'turnkeydir_mapillary_refresh'            => 'Street-view photo link renewal (hourly)',
    );

    /**
     * Single-event crons. Each entry: hook name => human label.
     * wp_clear_scheduled_hook() removes ALL pending instances of a hook.
     */
    const SINGLE_EVENT_HOOKS = array(
        'turnkeydir_fetch_mapillary_image'    => 'Per-listing Mapillary image fetch (one-shot)',
        'turnkeydir_mapillary_warm'           => 'Mapillary background lookups for directory pages (one-shot)',
        'turnkeydir_mapillary_refresh_more'   => 'Street-view photo link renewal, follow-up run (one-shot)',
        'turnkeydir_image_tiers'              => 'Listing image sort keys: one-time 3.1.4 update, catch-up runs, delayed page-cache purge (one-shot)',
        'turnkeydir_mapillary_fast_watchdog'  => 'Fast street-view search after an import: keeps it going when background requests are blocked (one-shot, every minute while it runs)',
    );

    /**
     * Cron hooks that PAST releases scheduled but the current code no longer
     * does. Never scheduled here and never reported as active — unschedule_all()
     * simply clears them so a site upgraded in place from an older build does
     * not leave an orphaned recurring event behind.
     *   - turnkeydir_cleanup_sessions: removed in v3.0.8 with the unused session subsystem.
     *   - turnkeydir_process_mapillary_batch: removed in 3.1.4 (the batch
     *     processor could never be started).
     */
    const LEGACY_HOOKS = array(
        'turnkeydir_cleanup_sessions',
        'turnkeydir_process_mapillary_batch',
    );

    /**
     * Return every TurnkeyDir cron hook name (recurring + single).
     *
     * @return string[]
     */
    public static function all_hooks() {
        return array_merge(
            array_keys(self::RECURRING_HOOKS),
            array_keys(self::SINGLE_EVENT_HOOKS)
        );
    }

    /**
     * Unschedule every TurnkeyDir cron — used by deactivator and uninstall.
     *
     * wp_unschedule_hook() clears ALL pending events for a hook regardless
     * of their args (wp_clear_scheduled_hook without args only clears
     * no-arg events, which left per-listing turnkeydir_fetch_mapillary_image
     * events — scheduled with array($listing_id) — behind). Idempotent.
     */
    public static function unschedule_all() {
        foreach (self::all_hooks() as $hook) {
            wp_unschedule_hook($hook);
        }
        // Clear any orphaned cron from a removed feature on upgraded sites.
        foreach (self::LEGACY_HOOKS as $hook) {
            wp_unschedule_hook($hook);
        }
    }

    /**
     * Diagnostic: return next-run timestamp (or null) for every hook.
     * Consumed by the health-check admin page (PR-18).
     *
     * For recurring hooks we also include the cron schedule (the
     * recurrence interval) and any pending-instance count for
     * single-event hooks so the Health page can spot a runaway
     * single-event backlog (e.g. 50,000 queued Mapillary fetches).
     *
     * @return array<string,array{label:string,next_run:?int,recurring:bool,schedule:?string,pending_count:int}>
     */
    public static function status() {
        $status = array();
        foreach (self::RECURRING_HOOKS as $hook => $label) {
            $status[$hook] = array(
                'label'         => $label,
                'next_run'      => wp_next_scheduled($hook) ?: null,
                'recurring'     => true,
                'schedule'      => wp_get_schedule($hook) ?: null,
                'pending_count' => self::pending_instance_count($hook),
            );
        }
        foreach (self::SINGLE_EVENT_HOOKS as $hook => $label) {
            $status[$hook] = array(
                'label'         => $label,
                'next_run'      => wp_next_scheduled($hook) ?: null,
                'recurring'     => false,
                'schedule'      => null,
                'pending_count' => self::pending_instance_count($hook),
            );
        }
        return $status;
    }

    /**
     * Count how many pending instances of a given hook exist in the
     * cron table. PR-18 (audit §14 High): the Health page surfaces
     * this so a runaway scheduling storm (e.g. one-shot Mapillary
     * fetches piling up faster than they drain) is visible without
     * having to inspect `wp_options.cron` directly.
     *
     * @param string $hook
     * @return int
     */
    public static function pending_instance_count($hook) {
        $crons = _get_cron_array();
        if (!is_array($crons)) {
            return 0;
        }
        $count = 0;
        foreach ($crons as $events) {
            if (!is_array($events)) {
                continue;
            }
            if (isset($events[$hook]) && is_array($events[$hook])) {
                $count += count($events[$hook]);
            }
        }
        return $count;
    }
}
