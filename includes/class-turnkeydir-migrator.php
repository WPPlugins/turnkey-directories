<?php

/**
 * Migration framework + durable audit trail + snapshot helper.
 *
 * Why this exists (audit Section 10, PR-12):
 *   The previous migration story was: `TURNKEYDIR_Activator::check_database_upgrades`
 *   ran a long if/else version-compare ladder, called `error_log` /
 *   `turnkeydir_debug_log` for status, and did not durably log what migrations
 *   ran when. The audit's High/Medium findings called for:
 *     - A versioned migration system tracked in `wp_options`
 *     - A v1 → v2 migration script with detailed logging
 *     - A rollback procedure (keep backup tables for 30 days)
 *     - A backup recommendation shown before destructive steps
 *     - A durable migration audit trail
 *   This class provides the framework that future migrations (v2.5+)
 *   plug into and back-fills the audit trail for the existing
 *   `check_database_upgrades` step bumps.
 *
 * Public surface for callers:
 *   - `TURNKEYDIR_Migrator::snapshot_table($table)` — copy `wp_turnkeydir_<x>` into
 *     `wp_turnkeydir_bak_<x>_<YYYYMMDD_HHmmss>` so the next 30 days hold
 *     a recoverable copy. Returns the snapshot table name on success
 *     or false on failure.
 *   - `TURNKEYDIR_Migrator::log($from, $to, $status, $message = '')` — append
 *     a row to `wp_turnkeydir_migration_log` so the future health page +
 *     support can answer "what migration ran when?".
 *   - `TURNKEYDIR_Migrator::history($limit = 50)` — read recent rows for the
 *     admin UI / health page.
 *   - `TURNKEYDIR_Migrator::has_destructive_pending()` — used by the
 *     `TURNKEYDIR_Admin_Notice` integration to decide whether to show a
 *     pre-migration backup banner.
 *
 * @since 2.4.0
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// PR-22 (audit §6 — WP.org Plugin Check pass): the queries in this
// file interpolate WordPress's ${wpdb}->prefix . 'turnkeydir_x' table
// names directly into the SQL string. PCP cannot trace that
// interpolation back to a constant safe value, so it raises false
// positives for several rules. The actual user-supplied parameters
// in every query are passed through ${wpdb}->prepare() with %s/%d
// placeholders, so the queries are safe from injection.
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange

class TURNKEYDIR_Migrator {

    /** Snapshot retention before the daily prune deletes old copies. */
    const SNAPSHOT_RETENTION_DAYS = 30;

    /** Daily cron hook name for snapshot pruning. */
    const PRUNE_CRON_HOOK = 'turnkeydir_migration_snapshots_prune';

    /** Snapshot table prefix (after `$wpdb->prefix`). Kept short: MySQL
     * caps identifiers at 64 chars and the snapshot name also carries the
     * source table, a tag and a timestamp. */
    const SNAPSHOT_TABLE_PREFIX = 'turnkeydir_bak_';

    public static function init() {
        add_action(self::PRUNE_CRON_HOOK, array(__CLASS__, 'prune_old_snapshots'));
        if (!wp_next_scheduled(self::PRUNE_CRON_HOOK)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::PRUNE_CRON_HOOK);
        }
    }

    // ─── Snapshot helper ───────────────────────────────────────────────

    /**
     * Copy the full contents of a TurnkeyDir table into a timestamped backup.
     *
     * Used by destructive migrations (DROP COLUMN, DROP TABLE, mass
     * UPDATE that loses information). The snapshot's timestamp is a
     * compact ISO-like string so `prune_old_snapshots()` can read the
     * timestamp back from the table name.
     *
     * Permission model: snapshots are stored in the same DB schema
     * the plugin already owns; nothing here writes outside `wp_turnkeydir_*`.
     *
     * @param string $source_table Source table name *with* the
     *                             `$wpdb->prefix` already applied
     *                             (e.g. `wp_turnkeydir_listings`). Refuses to
     *                             snapshot tables that do not start
     *                             with the configured prefix, since
     *                             this is the only data the plugin
     *                             owns.
     * @param string $tag          Optional human label appended to the
     *                             snapshot name (sanitized to a-z0-9_).
     *                             Use to tag snapshots by migration
     *                             version, e.g. 'pre_v2_5'.
     * @return string|false The snapshot table name on success, false
     *                      on failure (failure cases are logged).
     */
    public static function snapshot_table($source_table, $tag = '') {
        global $wpdb;

        $source_table = (string) $source_table;
        $turnkeydir_prefix   = $wpdb->prefix . 'turnkeydir_';
        if (strncmp($source_table, $turnkeydir_prefix, strlen($turnkeydir_prefix)) !== 0) {
            self::log_internal('snapshot_table refused: source not in turnkeydir_ namespace', $source_table);
            return false;
        }

        // Verify the source table actually exists; we don't want
        // snapshot calls to silently succeed against a typo.
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $source_table));
        if ($exists !== $source_table) {
            self::log_internal('snapshot_table: source does not exist', $source_table);
            return false;
        }

        // Tag is purely cosmetic; sanitize aggressively so it can't
        // break the SQL identifier.
        $tag = preg_replace('/[^a-z0-9_]/i', '_', (string) $tag);
        if ($tag !== '') {
            $tag = '_' . strtolower(substr($tag, 0, 32));
        }

        $base       = substr($source_table, strlen($wpdb->prefix . 'turnkeydir_'));
        $stamp      = gmdate('Ymd_His');

        // MySQL caps identifiers at 64 chars; trim the cosmetic middle
        // (base + tag) so the prefixed, timestamped name always fits.
        $fixed = strlen($wpdb->prefix . self::SNAPSHOT_TABLE_PREFIX) + strlen('_' . $stamp);
        $mid   = $base . $tag;
        if (strlen($mid) > 64 - $fixed) {
            $mid = substr($mid, 0, max(1, 64 - $fixed));
        }
        $snap_table = $wpdb->prefix . self::SNAPSHOT_TABLE_PREFIX . $mid . '_' . $stamp;

        // Identifiers are built from a sanitized tag + timestamp;
        // wrap in backticks for DDL safety.
        $src   = '`' . esc_sql($source_table) . '`';
        $dest  = '`' . esc_sql($snap_table)   . '`';

        // CREATE TABLE LIKE copies schema (indexes, defaults); the
        // INSERT copies all rows. Both are guarded with $wpdb->query
        // so any error surfaces in the migration log.
        $created = $wpdb->query("CREATE TABLE {$dest} LIKE {$src}");
        if ($created === false) {
            self::log_internal('snapshot_table: CREATE TABLE LIKE failed', $wpdb->last_error);
            return false;
        }
        $copied = $wpdb->query("INSERT INTO {$dest} SELECT * FROM {$src}");
        if ($copied === false) {
            // Roll back the empty snapshot so we don't leave a junk
            // table behind.
            $wpdb->query("DROP TABLE IF EXISTS {$dest}");
            self::log_internal('snapshot_table: INSERT failed', $wpdb->last_error);
            return false;
        }

        return $snap_table;
    }

    /**
     * Cron callback. Drops every backup table older than
     * SNAPSHOT_RETENTION_DAYS based on the timestamp encoded in the
     * table name. Safe to run multiple times per day.
     */
    public static function prune_old_snapshots() {
        global $wpdb;

        $like = $wpdb->prefix . self::SNAPSHOT_TABLE_PREFIX . '%';
        $tables = $wpdb->get_col($wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $like
        ));
        if (empty($tables)) {
            return;
        }

        $cutoff = time() - (self::SNAPSHOT_RETENTION_DAYS * DAY_IN_SECONDS);

        foreach ($tables as $table) {
            // Table name format: <prefix>turnkeydir_bak_<base>[_<tag>]_<YYYYMMDD>_<HHMMSS>
            // Pull the trailing _<YYYYMMDD>_<HHMMSS> using a permissive
            // regex so a tag like 'pre_v2_5' doesn't trip detection.
            if (!preg_match('/_(\d{8})_(\d{6})$/', $table, $m)) {
                continue;
            }
            $ts = strtotime($m[1] . 'T' . substr($m[2], 0, 2) . ':' . substr($m[2], 2, 2) . ':' . substr($m[2], 4, 2) . 'Z');
            if (!$ts || $ts >= $cutoff) {
                continue;
            }
            $safe = '`' . esc_sql($table) . '`';
            $wpdb->query("DROP TABLE IF EXISTS {$safe}");
        }
    }

    // ─── Audit trail ───────────────────────────────────────────────────

    /**
     * Append a row to the migration log.
     *
     * @param string $from_version Pre-migration `turnkeydir_db_version`.
     * @param string $to_version   Post-migration `turnkeydir_db_version`.
     * @param string $status       'success' | 'failure' | 'skipped'
     * @param string $message      Free-form note (truncated at 500 chars).
     * @return bool
     */
    public static function log($from_version, $to_version, $status = 'success', $message = '') {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_migration_log';

        // Defend against the log table itself not existing yet
        // (e.g. during the initial activation that creates it).
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if ($exists !== $table) {
            self::log_internal('migration log table missing; skipping log row', $to_version);
            return false;
        }

        $inserted = $wpdb->insert(
            $table,
            array(
                'logged_at'    => current_time('mysql'),
                'from_version' => substr((string) $from_version, 0, 32),
                'to_version'   => substr((string) $to_version, 0, 32),
                'status'       => substr((string) $status, 0, 16),
                'message'      => substr((string) $message, 0, 500),
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
        return $inserted !== false;
    }

    /**
     * Read recent migration log rows.
     *
     * @param int $limit
     * @return array<int,object>
     */
    public static function history($limit = 50) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_migration_log';

        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if ($exists !== $table) {
            return array();
        }

        $limit = max(1, min(500, (int) $limit));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d",
            $limit
        ));
    }

    /**
     * List active snapshot tables (for the future health page so
     * admins can see what's recoverable).
     *
     * @return array<int,array{table:string,timestamp:int}>
     */
    public static function list_snapshots() {
        global $wpdb;
        $like   = $wpdb->prefix . self::SNAPSHOT_TABLE_PREFIX . '%';
        $tables = $wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s", $like));

        $out = array();
        foreach ((array) $tables as $table) {
            if (!preg_match('/_(\d{8})_(\d{6})$/', $table, $m)) {
                continue;
            }
            $ts = strtotime($m[1] . 'T' . substr($m[2], 0, 2) . ':' . substr($m[2], 2, 2) . ':' . substr($m[2], 4, 2) . 'Z');
            $out[] = array(
                'table'     => $table,
                'timestamp' => $ts ?: 0,
            );
        }
        return $out;
    }

    /**
     * Does the next pending migration drop a column / table / mass-
     * delete data? Used by `TURNKEYDIR_Admin_Notice` to decide whether to
     * surface a "back up your DB first" banner ahead of the next
     * `check_database_upgrades` run.
     *
     * For now this is a forward-looking helper; the existing 1.x and
     * 2.x in-place migrations are already-deployed and additive, so
     * we return false. Future destructive migrations should declare
     * themselves here.
     *
     * @return bool
     */
    public static function has_destructive_pending() {
        return false;
    }

    // ─── Internals ─────────────────────────────────────────────────────

    /**
     * Internal logger that goes to turnkeydir_debug_log when WP_DEBUG/
     * TURNKEYDIR_DEBUG is on. Used for failures inside this class itself
     * (e.g. snapshot SQL errors) where we cannot use the migration
     * log table because the failure may BE in the migration log.
     */
    private static function log_internal($message, $context = '') {
        if (!function_exists('turnkeydir_debug_log')) {
            return;
        }
        turnkeydir_debug_log('TURNKEYDIR_Migrator: ' . $message, $context);
    }
}
