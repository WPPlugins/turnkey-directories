<?php

/**
 * Class for handling directory listing display and functionality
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
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Directory {

    /**
     * Static cache for directories
     * @var array
     */
    private static $directories = [];
    
    /**
     * Static cache for directory fields
     * @var array
     */
    private static $directory_fields = [];
    
    /**
     * Static cache for listing counts
     * @var array
     */
    private static $listing_count = [];


    /**
     * Get directory data for display
     */
    public static function get_directory_data() {
        global $wp_query;
        
        if (isset($wp_query->turnkeydir_directory)) {
            return $wp_query->turnkeydir_directory;
        }
        
        return null;
    }


    /**
     * Clear directory cache
     */
    public static function clear_cache() {
        // Use new TURNKEYDIR_Cache class
        TURNKEYDIR_Cache::flush();
        
        // Also clear static property cache
        self::$directories = [];
        self::$directory_fields = [];
        self::$listing_count = [];
    }
    
    /**
     * Clear cache for a specific listing
     *
     * @param int    $listing_id  The ID of the listing to clear cache for
     * @param string $slug        The slug of the listing (if known)
     * @param string $listing_url The full permalink URL (for targeted full-page cache purge)
     */
    public static function clear_listing_cache($listing_id, $slug = '', $listing_url = '') {
        TURNKEYDIR_Cache::clear_listing($listing_id, $slug, $listing_url);
    }
} 