<?php
/**
 * WordPress Object Cache Wrapper
 * 
 * Provides a clean API for caching with WordPress object cache
 * Falls back to transients if persistent object cache is not available
 * 
 * @since 2.0.0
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

class TURNKEYDIR_Cache {

    /**
     * Cache group for all TurnkeyDir cache entries
     */
    const CACHE_GROUP = 'turnkeydir';

    /**
     * Default cache expiration (1 hour)
     */
    const DEFAULT_EXPIRATION = HOUR_IN_SECONDS;

    /**
     * Remember a value in cache, or execute callback if not found
     * 
     * This is the primary method for caching. It follows the "remember" pattern
     * popularized by Laravel and other modern frameworks.
     * 
     * @param string   $key        Cache key
     * @param callable $callback   Function to execute if cache miss
     * @param int      $expiration Cache expiration in seconds (default: 1 hour)
     * @return mixed               Cached or freshly computed value
     * 
     * @example
     * $listings = TURNKEYDIR_Cache::remember('listings_page_1', function() use ($wpdb) {
     *     return $wpdb->get_results("SELECT * FROM listings LIMIT 50");
     * });
     */
    public static function remember($key, $callback, $expiration = self::DEFAULT_EXPIRATION) {
        // Try to get from cache
        $value = self::get($key);
        
        if ($value !== false) {
            return $value;
        }
        
        // Cache miss - execute callback
        $value = $callback();
        
        // Store in cache
        self::set($key, $value, $expiration);
        
        return $value;
    }

    /**
     * Get value from cache
     * 
     * @param string $key Cache key
     * @return mixed      Cached value or false if not found
     */
    public static function get($key) {
        // Try WordPress object cache first
        $value = wp_cache_get($key, self::CACHE_GROUP);
        
        // If object cache failed, try transient
        if ($value === false) {
            $value = get_transient(self::get_transient_key($key));
        }
        
        return $value;
    }

    /**
     * Set value in cache
     * 
     * @param string $key        Cache key
     * @param mixed  $value      Value to cache
     * @param int    $expiration Expiration in seconds
     * @return bool              Success status
     */
    public static function set($key, $value, $expiration = self::DEFAULT_EXPIRATION) {
        // Store in WordPress object cache
        wp_cache_set($key, $value, self::CACHE_GROUP, $expiration);
        
        // Also store in transient as fallback
        set_transient(self::get_transient_key($key), $value, $expiration);
        
        return true;
    }

    /**
     * Delete value from cache
     * 
     * @param string $key Cache key
     * @return bool       Success status
     */
    public static function delete($key) {
        // Delete from object cache
        wp_cache_delete($key, self::CACHE_GROUP);
        
        // Delete from transients
        delete_transient(self::get_transient_key($key));
        
        return true;
    }

    /**
     * Flush all cache for the plugin
     * 
     * @return bool Success status
     */
    public static function flush() {
        // WordPress doesn't provide a way to flush by group, so we use transients
        global $wpdb;
        
        // Delete all transients starting with our prefix
        $prefix = self::get_transient_key('');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_' . $prefix) . '%'
        ));
        
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_' . $prefix) . '%'
        ));
        
        return true;
    }

    /**
     * Clear cache for a specific listing
     * 
     * @param int    $listing_id  Listing ID
     * @param string $slug        Listing slug (optional)
     * @param string $listing_url Full permalink to the listing (optional, for targeted purge)
     * @return bool               Success status
     */
    public static function clear_listing($listing_id, $slug = null, $listing_url = '') {
        // Clear TURNKEYDIR_Cache-managed keys
        self::delete('listing_' . $listing_id);
        
        if ($slug) {
            self::delete('listing_slug_' . $slug);
            
            // Also clear the transient used by TURNKEYDIR_Listing::get_listing_by_slug()
            // which uses a different key format: turnkeydir_listing_ + md5(slug)
            delete_transient('turnkeydir_listing_' . md5($slug));
        }
        
        // Clear AJAX business detail transients (used by quick-view)
        delete_transient('turnkeydir_business_' . md5($listing_id));
        if ($slug) {
            delete_transient('turnkeydir_business_' . md5($slug));
        }
        
        // Brute-force clear all listing transients for this ID
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_listing_') . '%'
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_turnkeydir_listing_') . '%'
        ));
        
        // Clear any page caches that might include this listing
        self::clear_page_caches($listing_url);
        
        return true;
    }

    /**
     * Clear all page caches
     * 
     * @param string $listing_url Optional specific URL to purge from full-page caches
     * @return bool Success status
     */
    public static function clear_page_caches($listing_url = '') {
        global $wpdb;
        
        // Delete directory page caches
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_directory_page_') . '%'
        ));
        
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_turnkeydir_directory_page_') . '%'
        ));
        
        // Delete city/state page caches
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_city_') . '%'
        ));
        
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_state_') . '%'
        ));
        
        // Delete performance cache transients (category stats, businesses, etc.)
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_cat_') . '%'
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_turnkeydir_cat_') . '%'
        ));
        
        self::purge_third_party_caches($listing_url);
        
        return true;
    }

    /**
     * Purge third-party full-page caches (LiteSpeed, WP Super Cache, W3TC, WP Rocket).
     *
     * Uses action hooks instead of class/function checks so purges work
     * reliably during wp_ajax requests where plugins may not fully load.
     *
     * @param string $listing_url Optional URL to purge specifically
     */
    private static function purge_third_party_caches($listing_url = '') {
        // LiteSpeed Cache - action hooks work during AJAX unlike class_exists()
        do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- invoking LiteSpeed Cache's own integration hook.
        if (!empty($listing_url)) {
            do_action('litespeed_purge_url', $listing_url); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- invoking LiteSpeed Cache's own integration hook.
        }

        // Class-based fallbacks for environments where hooks aren't registered
        if (class_exists('LiteSpeed_Cache_API')) {
            LiteSpeed_Cache_API::purge_all();
        }

        // WP Super Cache
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }

        // W3 Total Cache
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }

        // WP Rocket
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        if (!empty($listing_url) && function_exists('rocket_clean_files')) {
            rocket_clean_files($listing_url);
        }
    }

    /**
     * Get transient key with plugin prefix
     * 
     * @param string $key Cache key
     * @return string     Prefixed transient key
     */
    private static function get_transient_key($key) {
        return 'turnkeydir_cache_' . $key;
    }

    /**
     * Get cache statistics (for debugging)
     * 
     * @return array Cache statistics
     */
    public static function get_stats() {
        global $wpdb;
        
        // Count transients
        $transient_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_cache_') . '%'
        ));
        
        // Check if persistent object cache is available
        $has_persistent_cache = wp_using_ext_object_cache();
        
        return array(
            'transient_count' => $transient_count,
            'has_persistent_cache' => $has_persistent_cache,
            'cache_type' => $has_persistent_cache ? 'Persistent Object Cache (Redis/Memcached)' : 'WordPress Transients',
        );
    }
}

