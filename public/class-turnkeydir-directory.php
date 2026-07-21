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
     * Display the directory page
     */
    public static function display_directory($template) {
        global $wp_query;
        
        // Set page title
        add_filter('document_title_parts', function($title_parts) {
            $title_parts['title'] = 'Business Directory';
            return $title_parts;
        });
        
        // Get current page
        $paged = get_query_var('paged') ? absint(get_query_var('paged')) : 1;
        
        // Get directory data using the cached function
        $directory_data = self::get_paginated_listings($paged, 50);
        
        // Store directory data in query for template use
        $wp_query->turnkeydir_directory = $directory_data;
        
        // Load template
        $template_file = 'directory.php';
        $template_path = locate_template($template_file);
        
        // Use plugin template if theme doesn't have one
        if (!$template_path) {
            $template_path = TURNKEYDIR_PLUGIN_DIR . 'public/templates/' . $template_file;
        }
        
        if (file_exists($template_path)) {
            return $template_path;
        }
        
        return $template;
    }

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
     * Get paginated directory listings
     */
    public static function get_paginated_listings($page = 1, $per_page = 50) {
        $page = max(1, intval($page));
        $offset = ($page - 1) * $per_page;
        
        // Use new TURNKEYDIR_Cache class with remember() pattern.
        $cache_key = 'directory_page_' . $page . '_' . $per_page;

        return TURNKEYDIR_Cache::remember($cache_key, function() use ($page, $per_page, $offset) {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            // Get total count with optimization
            $total_query = "SELECT COUNT(*) FROM $table_name";
            $total_listings = $wpdb->get_var($total_query);

            // Get listings for current page
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT id, business_name, business_niche, country, state, city, slug
                 FROM $table_name
                 ORDER BY business_name ASC
                 LIMIT %d OFFSET %d",
                $per_page, $offset
            ));
            
            $total_pages = ceil($total_listings / $per_page);
            
            return array(
                'listings' => $listings,
                'paged' => $page,
                'total_pages' => $total_pages,
                'total_listings' => $total_listings
            );
        }, HOUR_IN_SECONDS);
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