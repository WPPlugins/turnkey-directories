<?php

/**
 * Business Meta Class
 * 
 * Provides a flexible metadata system for business listings, similar to WordPress
 * post meta but optimized for the plugin's custom database structure.
 * 
 * @package TurnkeyDir
 * @since 1.0.3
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
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_value

class TURNKEYDIR_Business_Meta {

    /**
     * Meta table name (without prefix)
     */
    const META_TABLE = 'turnkeydir_business_meta';

    /**
     * Cache group for meta data
     */
    const CACHE_GROUP = 'turnkeydir_business_meta';

    /**
     * Get meta value for a listing
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key to retrieve
     * @param bool $single Whether to return a single value
     * @return mixed Meta value(s) or false if not found
     */
    public static function get($listing_id, $meta_key, $single = false) {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        // Check cache first
        $cache_key = self::get_cache_key($listing_id, $meta_key);
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        
        if (false !== $cached) {
            return $single ? (is_array($cached) ? $cached[0] : $cached) : $cached;
        }
        
        // Query database
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        if ($single) {
            $value = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$table_name} 
                 WHERE listing_id = %d AND meta_key = %s 
                 LIMIT 1",
                $listing_id,
                $meta_key
            ));
            
            $value = maybe_unserialize($value);
            
            // Cache the result
            wp_cache_set($cache_key, $value, self::CACHE_GROUP, HOUR_IN_SECONDS);
            
            return $value;
        } else {
            $values = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_value FROM {$table_name} 
                 WHERE listing_id = %d AND meta_key = %s",
                $listing_id,
                $meta_key
            ));
            
            // Unserialize values
            $values = array_map('maybe_unserialize', $values);
            
            // Cache the result
            wp_cache_set($cache_key, $values, self::CACHE_GROUP, HOUR_IN_SECONDS);
            
            return $values;
        }
    }

    /**
     * Add meta value for a listing
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key
     * @param mixed $meta_value Meta value
     * @param bool $unique Whether the key should be unique
     * @return int|false Meta ID on success, false on failure
     */
    public static function add($listing_id, $meta_key, $meta_value, $unique = false) {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        // Check if key should be unique
        if ($unique && self::exists($listing_id, $meta_key)) {
            return false;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        // Serialize if needed
        $meta_value = maybe_serialize($meta_value);
        
        // Insert into database
        $result = $wpdb->insert(
            $table_name,
            array(
                'listing_id' => $listing_id,
                'meta_key' => $meta_key,
                'meta_value' => $meta_value,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            ),
            array('%d', '%s', '%s', '%s', '%s')
        );
        
        if ($result === false) {
            return false;
        }
        
        $meta_id = $wpdb->insert_id;
        
        // Clear cache
        self::clear_cache($listing_id, $meta_key);
        
        // Fire action hook
        do_action('turnkeydir_added_business_meta', $meta_id, $listing_id, $meta_key, $meta_value);
        
        return $meta_id;
    }

    /**
     * Update meta value for a listing
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key
     * @param mixed $meta_value Meta value
     * @param mixed $prev_value Previous value to match (optional)
     * @return bool|int True on success, false on failure
     */
    public static function update($listing_id, $meta_key, $meta_value, $prev_value = '') {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        // Serialize values if needed
        $meta_value = maybe_serialize($meta_value);
        
        // Check if meta exists
        if (!self::exists($listing_id, $meta_key)) {
            return self::add($listing_id, $meta_key, $meta_value);
        }
        
        // Build WHERE clause
        $where = array(
            'listing_id' => $listing_id,
            'meta_key' => $meta_key
        );
        $where_format = array('%d', '%s');
        
        // Add previous value to WHERE if specified
        if ($prev_value !== '') {
            $where['meta_value'] = maybe_serialize($prev_value);
            $where_format[] = '%s';
        }
        
        // Update database
        $result = $wpdb->update(
            $table_name,
            array(
                'meta_value' => $meta_value,
                'updated_at' => current_time('mysql')
            ),
            $where,
            array('%s', '%s'),
            $where_format
        );
        
        if ($result === false) {
            return false;
        }
        
        // Clear cache
        self::clear_cache($listing_id, $meta_key);
        
        // Fire action hook
        do_action('turnkeydir_updated_business_meta', $listing_id, $meta_key, $meta_value, $prev_value);
        
        return true;
    }

    /**
     * Delete meta value for a listing
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key
     * @param mixed $meta_value Meta value to match (optional)
     * @return bool True on success, false on failure
     */
    public static function delete($listing_id, $meta_key, $meta_value = '') {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        // Build WHERE clause
        $where = array(
            'listing_id' => $listing_id,
            'meta_key' => $meta_key
        );
        $where_format = array('%d', '%s');
        
        // Add value to WHERE if specified
        if ($meta_value !== '') {
            $where['meta_value'] = maybe_serialize($meta_value);
            $where_format[] = '%s';
        }
        
        // Delete from database
        $result = $wpdb->delete($table_name, $where, $where_format);
        
        if ($result === false) {
            return false;
        }
        
        // Clear cache
        self::clear_cache($listing_id, $meta_key);
        
        // Fire action hook
        do_action('turnkeydir_deleted_business_meta', $listing_id, $meta_key, $meta_value);
        
        return true;
    }

    /**
     * Check if meta key exists for a listing
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key
     * @return bool True if exists, false otherwise
     */
    public static function exists($listing_id, $meta_key) {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} 
             WHERE listing_id = %d AND meta_key = %s",
            $listing_id,
            $meta_key
        ));
        
        return $count > 0;
    }

    /**
     * Get all meta for a listing
     * 
     * @param int $listing_id Listing ID
     * @return array Associative array of meta key => meta value
     */
    public static function get_all($listing_id) {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return array();
        }
        
        // Check cache first
        $cache_key = 'all_meta_' . $listing_id;
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        
        if (false !== $cached) {
            return $cached;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$table_name} 
             WHERE listing_id = %d 
             ORDER BY meta_key ASC",
            $listing_id
        ), ARRAY_A);
        
        // Build associative array
        $meta = array();
        foreach ($results as $row) {
            $key = $row['meta_key'];
            $value = maybe_unserialize($row['meta_value']);
            
            // Handle multiple values for same key
            if (isset($meta[$key])) {
                if (!is_array($meta[$key])) {
                    $meta[$key] = array($meta[$key]);
                }
                $meta[$key][] = $value;
            } else {
                $meta[$key] = $value;
            }
        }
        
        // Cache the result
        wp_cache_set($cache_key, $meta, self::CACHE_GROUP, HOUR_IN_SECONDS);
        
        return $meta;
    }

    /**
     * Delete all meta for a listing
     * 
     * @param int $listing_id Listing ID
     * @return bool True on success, false on failure
     */
    public static function delete_all($listing_id) {
        global $wpdb;
        
        $listing_id = absint($listing_id);
        if ($listing_id <= 0) {
            return false;
        }
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        $result = $wpdb->delete(
            $table_name,
            array('listing_id' => $listing_id),
            array('%d')
        );
        
        // Clear all cache for this listing
        self::clear_cache($listing_id);
        
        // Fire action hook
        do_action('turnkeydir_deleted_all_business_meta', $listing_id);
        
        return $result !== false;
    }

    /**
     * Get cache key for meta
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key (optional)
     * @return string Cache key
     */
    private static function get_cache_key($listing_id, $meta_key = '') {
        if ($meta_key) {
            return 'listing_' . $listing_id . '_' . md5($meta_key);
        }
        return 'listing_' . $listing_id . '_all';
    }

    /**
     * Clear cache for listing meta
     * 
     * @param int $listing_id Listing ID
     * @param string $meta_key Meta key (optional, clears all if not specified)
     */
    private static function clear_cache($listing_id, $meta_key = '') {
        if ($meta_key) {
            $cache_key = self::get_cache_key($listing_id, $meta_key);
            wp_cache_delete($cache_key, self::CACHE_GROUP);
        }
        
        // Always clear the "all meta" cache
        $all_cache_key = 'all_meta_' . $listing_id;
        wp_cache_delete($all_cache_key, self::CACHE_GROUP);
        
        // Fire action hook for cache clearing
        do_action('turnkeydir_cleared_business_meta_cache', $listing_id, $meta_key);
    }

    /**
     * Create the meta table
     * 
     * @return bool True on success, false on failure
     */
    public static function create_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            listing_id bigint(20) NOT NULL,
            meta_key varchar(255) NOT NULL,
            meta_value longtext DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY listing_id (listing_id),
            KEY meta_key (meta_key),
            KEY listing_meta (listing_id, meta_key)
        ) {$charset_collate};";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Check if table was created
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        
        if ($table_exists === $table_name) {
            do_action('turnkeydir_business_meta_table_created');
            return true;
        }
        
        return false;
    }

    /**
     * Get meta statistics
     * 
     * @return array Statistics about meta usage
     */
    public static function get_stats() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        if (!$table_exists) {
            return array(
                'total_rows' => 0,
                'unique_keys' => 0,
                'listings_with_meta' => 0
            );
        }
        
        $stats = array(
            'total_rows' => $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}"),
            'unique_keys' => $wpdb->get_var("SELECT COUNT(DISTINCT meta_key) FROM {$table_name}"),
            'listings_with_meta' => $wpdb->get_var("SELECT COUNT(DISTINCT listing_id) FROM {$table_name}")
        );
        
        return $stats;
    }

    /**
     * Get all meta keys in use
     * 
     * @return array Array of meta keys
     */
    public static function get_all_keys() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        if (!$table_exists) {
            return array();
        }
        
        $keys = $wpdb->get_col(
            "SELECT DISTINCT meta_key FROM {$table_name} ORDER BY meta_key ASC"
        );
        
        return $keys ? $keys : array();
    }

    /**
     * Search meta values
     * 
     * @param string $search_term Search term
     * @param string $meta_key Specific meta key to search (optional)
     * @return array Array of listing IDs
     */
    public static function search($search_term, $meta_key = '') {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::META_TABLE;
        
        if ($meta_key) {
            $listing_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT listing_id FROM {$table_name} 
                 WHERE meta_key = %s AND meta_value LIKE %s",
                $meta_key,
                '%' . $wpdb->esc_like($search_term) . '%'
            ));
        } else {
            $listing_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT listing_id FROM {$table_name} 
                 WHERE meta_value LIKE %s",
                '%' . $wpdb->esc_like($search_term) . '%'
            ));
        }
        
        return $listing_ids ? $listing_ids : array();
    }
}

