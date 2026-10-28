<?php
/**
 * Plugin cache API.
 *
 * One small wrapper used by every directory query cache in the plugin.
 *
 * - Keys carry a generation number (option `turnkeydir_cache_gen`). Clearing
 *   the whole directory cache is a single counter bump, which works the same
 *   on plain database transients and on persistent object caches
 *   (Redis/Memcached) — the previous `DELETE … LIKE '_transient_…'` approach
 *   silently did nothing on object-cache hosts, so edits stayed invisible
 *   until the entries expired. Stale generations simply expire on their TTL
 *   (WordPress removes expired transients daily).
 * - Values are stored wrapped, so a legitimately cached `false`/empty result
 *   is a hit, not a miss.
 * - Without a persistent object cache, only "bounded" keys (a fixed set per
 *   site: niche/location lists, route aggregates) are persisted as
 *   transients. Keys derived from visitor input (search terms, coordinates,
 *   filters, per-listing lookups) are kept for the current request only, so
 *   anonymous traffic can't grow the options table.
 * - Full-page cache purges (LiteSpeed, WP Rocket, W3TC, WP Super Cache) are
 *   queued and run once, at shutdown, instead of once per changed listing.
 *
 * @since 2.0.0
 * @since 3.1.4 Generation-based invalidation, bounded persistence, debounced purges.
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Cache {

    /**
     * Object-cache group for all plugin entries.
     */
    const CACHE_GROUP = 'turnkeydir';

    /**
     * Default cache expiration (1 hour).
     */
    const DEFAULT_EXPIRATION = HOUR_IN_SECONDS;

    /**
     * Option holding the current cache generation.
     */
    const GEN_OPTION = 'turnkeydir_cache_gen';

    /**
     * Current generation (per-request memo).
     *
     * @var int|null
     */
    private static $generation = null;

    /**
     * URLs queued for a full-page-cache purge at shutdown.
     *
     * @var string[]
     */
    private static $purge_urls = array();

    /**
     * Whether a site-wide full-page-cache purge is queued.
     *
     * @var bool
     */
    private static $purge_all = false;

    /**
     * Whether the shutdown purge handler is registered.
     *
     * @var bool
     */
    private static $purge_hooked = false;

    /**
     * Open defer_flush() calls; flush() only notes that one is due meanwhile.
     *
     * @var int
     */
    private static $defer_depth = 0;

    /**
     * Whether flush() was asked for while deferred.
     *
     * @var bool
     */
    private static $flush_due = false;

    /**
     * Remember a value: return the cached copy or compute, store and return it.
     *
     * @param string   $key        Cache key (plugin-scoped, no prefix needed).
     * @param callable $callback   Computes the value on a miss.
     * @param int      $expiration TTL in seconds.
     * @param bool     $bounded    True when the key space is small and fixed
     *                             (safe to persist in the options table).
     *                             Pass false for keys built from visitor input.
     * @return mixed
     */
    public static function remember($key, $callback, $expiration = self::DEFAULT_EXPIRATION, $bounded = true) {
        $found = false;
        $value = self::fetch($key, $bounded, $found);
        if ($found) {
            return $value;
        }

        $value = call_user_func($callback);
        self::set($key, $value, $expiration, $bounded);

        return $value;
    }

    /**
     * Get a value. Returns false on a miss (use remember() when a cached
     * false must be distinguishable from a miss).
     *
     * @param string $key     Cache key.
     * @param bool   $bounded See remember().
     * @return mixed
     */
    public static function get($key, $bounded = true) {
        $found = false;
        $value = self::fetch($key, $bounded, $found);
        return $found ? $value : false;
    }

    /**
     * Store a value.
     *
     * @param string $key        Cache key.
     * @param mixed  $value      Value.
     * @param int    $expiration TTL in seconds.
     * @param bool   $bounded    See remember().
     * @return bool
     */
    public static function set($key, $value, $expiration = self::DEFAULT_EXPIRATION, $bounded = true) {
        $storage_key = self::storage_key($key);
        $wrapped     = array('v' => $value);

        wp_cache_set($storage_key, $wrapped, self::CACHE_GROUP, (int) $expiration);

        if ($bounded && !wp_using_ext_object_cache()) {
            set_transient($storage_key, $wrapped, (int) $expiration);
        }

        return true;
    }

    /**
     * Delete a value.
     *
     * @param string $key Cache key.
     * @return bool
     */
    public static function delete($key) {
        $storage_key = self::storage_key($key);
        wp_cache_delete($storage_key, self::CACHE_GROUP);
        delete_transient($storage_key);
        return true;
    }

    /**
     * Invalidate every plugin cache entry (bumps the generation).
     *
     * @return bool
     */
    public static function flush() {
        if (self::$defer_depth > 0) {
            // Bulk work: once, at end_deferred_flush().
            self::$flush_due = true;
            return true;
        }
        $next = self::generation() + 1;
        update_option(self::GEN_OPTION, $next, true);
        self::$generation = $next;

        /**
         * Fires after the plugin's directory cache was invalidated.
         *
         * @since 3.1.4
         * @param int $generation The new cache generation.
         */
        do_action('turnkeydir_cache_flushed', $next);

        return true;
    }

    /**
     * Bulk work (many listings changed in one request, each change asking
     * for a flush): until end_deferred_flush(), flush() only notes that one
     * is due, so the autoloaded generation option is written once instead
     * of once or twice per listing. Every call must be paired with
     * end_deferred_flush(), also when the work fails.
     *
     * @since 3.1.4
     */
    public static function defer_flush() {
        self::$defer_depth++;
    }

    /**
     * End a defer_flush() and flush once if a flush was asked for meanwhile.
     *
     * @since 3.1.4
     */
    public static function end_deferred_flush() {
        self::$defer_depth = max(0, self::$defer_depth - 1);
        if (0 === self::$defer_depth && self::$flush_due) {
            self::$flush_due = false;
            self::flush();
        }
    }

    /**
     * Current cache generation.
     *
     * @return int
     */
    public static function generation() {
        if (null === self::$generation) {
            $stored = get_option(self::GEN_OPTION, false);
            if (false === $stored) {
                // Store it (autoloaded) so reading it never costs a query.
                add_option(self::GEN_OPTION, 1, '', true);
                $stored = 1;
            }
            self::$generation = max(1, (int) $stored);
        }
        return self::$generation;
    }

    /**
     * Clear caches after a single listing changed.
     *
     * Directory aggregates (counts, ratings, location lists) all depend on
     * the listing set, so the whole directory cache is invalidated; the
     * listing's own URL is purged from full-page caches.
     *
     * @param int    $listing_id  Listing ID.
     * @param string $slug        Listing slug (optional, kept for back-compat).
     * @param string $listing_url Listing permalink (optional).
     * @return bool
     */
    public static function clear_listing($listing_id, $slug = null, $listing_url = '') {
        self::flush();
        self::queue_purge($listing_url ? array($listing_url) : array());
        return true;
    }

    /**
     * Clear all directory caches and queue a full-page-cache purge.
     *
     * Public API used by the Pro add-on.
     *
     * @param string $listing_url Optional URL; when given only that URL is
     *                            purged from full-page caches.
     * @return bool
     */
    public static function clear_page_caches($listing_url = '') {
        self::flush();
        self::queue_purge($listing_url ? array($listing_url) : array());
        return true;
    }

    /**
     * Queue a full-page-cache purge; runs once at shutdown.
     *
     * @param string[] $urls URLs to purge. Empty = purge everything.
     */
    public static function queue_purge($urls = array()) {
        $urls = array_filter(array_map('strval', (array) $urls));
        if (empty($urls)) {
            self::$purge_all = true;
        } else {
            foreach ($urls as $url) {
                self::$purge_urls[$url] = true;
            }
        }

        if (!self::$purge_hooked) {
            self::$purge_hooked = true;
            add_action('shutdown', array(__CLASS__, 'run_queued_purge'), 5);
        }
    }

    /**
     * Shutdown handler: purge third-party full-page caches once.
     *
     * Uses the cache plugins' own action hooks where they exist (they work
     * during AJAX/cron requests, where class checks can fail).
     */
    public static function run_queued_purge() {
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- invoking third-party cache plugins' own integration hooks.
        if (self::$purge_all) {
            do_action('litespeed_purge_all');
            if (function_exists('wp_cache_clear_cache')) {
                wp_cache_clear_cache();
            }
            if (function_exists('w3tc_flush_all')) {
                w3tc_flush_all();
            }
            if (function_exists('rocket_clean_domain')) {
                rocket_clean_domain();
            }
        } else {
            foreach (array_keys(self::$purge_urls) as $url) {
                do_action('litespeed_purge_url', $url);
                if (function_exists('rocket_clean_files')) {
                    rocket_clean_files(array($url));
                }
                if (function_exists('w3tc_flush_url')) {
                    w3tc_flush_url($url);
                }
                if (function_exists('wpsc_delete_url_cache')) {
                    wpsc_delete_url_cache($url);
                }
            }
        }
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

        self::$purge_all  = false;
        self::$purge_urls = array();
    }

    /**
     * Read a wrapped value from the object cache, then (for bounded keys
     * without a persistent object cache) from the transient store.
     *
     * @param string $key     Cache key.
     * @param bool   $bounded Whether the key may live in a transient.
     * @param bool   $found   Set to true on a hit.
     * @return mixed
     */
    private static function fetch($key, $bounded, &$found) {
        $storage_key = self::storage_key($key);

        $hit     = false;
        $wrapped = wp_cache_get($storage_key, self::CACHE_GROUP, false, $hit);
        if ($hit && is_array($wrapped) && array_key_exists('v', $wrapped)) {
            $found = true;
            return $wrapped['v'];
        }

        if ($bounded && !wp_using_ext_object_cache()) {
            $wrapped = get_transient($storage_key);
            if (is_array($wrapped) && array_key_exists('v', $wrapped)) {
                // Memoize for the rest of the request.
                wp_cache_set($storage_key, $wrapped, self::CACHE_GROUP, MINUTE_IN_SECONDS);
                $found = true;
                return $wrapped['v'];
            }
        }

        $found = false;
        return null;
    }

    /**
     * Generation-scoped storage key (also used as the transient name, so it
     * stays well under the 172-character transient limit).
     *
     * @param string $key Cache key.
     * @return string
     */
    private static function storage_key($key) {
        $key = (string) $key;
        if (strlen($key) > 100) {
            $key = md5($key);
        }
        return 'turnkeydir_c' . self::generation() . '_' . $key;
    }
}
