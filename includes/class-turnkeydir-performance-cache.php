<?php
/**
 * TurnkeyDir Performance and Caching System
 * Handles caching, query optimization, and performance monitoring for 50k+ business listings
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
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Performance_Cache {
    
    private static $instance = null;
    private static $query_cache = array();
    
    // Cache durations (in seconds)
    const CACHE_SHORT = 300;      // 5 minutes
    const CACHE_MEDIUM = 1800;    // 30 minutes  
    const CACHE_LONG = 3600;      // 1 hour
    const CACHE_VERY_LONG = 21600; // 6 hours
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function __construct() {
        // Clear all caches when a Pro bulk import completes
        // ('turnkeydir_post_import_complete' is the hook the Pro importer fires).
        add_action('turnkeydir_post_import_complete', array($this, 'clear_all_caches'));

        // The listing editor fires 'turnkeydir_after_listing_update' on save with ($listing_id, $data);
        // the listing lifecycle also fires 'turnkeydir_listing_updated' (see TURNKEYDIR_Listing_Editor).
        add_action('turnkeydir_after_listing_update', array($this, 'clear_related_caches'), 10, 2);
        add_action('turnkeydir_listing_updated', array($this, 'clear_related_caches'), 10, 2);
        
        // Add performance monitoring
        if (defined('WP_DEBUG') && WP_DEBUG) {
            add_action('wp_footer', array($this, 'display_performance_stats'));
        }
    }
    
    /**
     * Get cached category statistics with intelligent caching
     * 
     * @param string $category Business category
     * @param array $filters Optional filters for statistics
     * @return array Cached statistics
     */
    public static function get_cached_category_stats($category, $filters = array()) {
        // Create cache key based on category and filters
        $cache_key = 'turnkeydir_cat_stats_' . md5($category . serialize($filters));
        $cached_stats = get_transient($cache_key);
        
        if ($cached_stats !== false) {
            return $cached_stats;
        }
        
        // Get fresh stats from database with optimized query
        $stats = self::get_optimized_category_stats($category, $filters);
        
        // Cache for 30 minutes (shorter for filtered results)
        $cache_duration = empty($filters) ? self::CACHE_LONG : self::CACHE_MEDIUM;
        set_transient($cache_key, $stats, $cache_duration);
        
        return $stats;
    }
    
    /**
     * Optimized category statistics query that runs efficiently on 50k+ records
     * 
     * @param string $category Business category
     * @param array $filters Optional filters
     * @return array Statistics array
     */
    private static function get_optimized_category_stats($category, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array("business_niche = %s");
        $prepare_values = array($category_clean);
        
        // Add filters to where clause
        if (!empty($filters['country_filter'])) {
            $country_clean = TURNKEYDIR_Dynamic_Routing::normalize_country_name($filters['country_filter']);
            $where_conditions[] = "country = %s";
            $prepare_values[] = $country_clean;
        }
        
        if (!empty($filters['state_filter'])) {
            $state_clean = str_replace('-', ' ', $filters['state_filter']);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        // Single optimized query to get all statistics at once
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_businesses,
                COALESCE(AVG(NULLIF(CAST(rating AS DECIMAL(3,2)), 0)), 0) as avg_rating,
                COUNT(DISTINCT NULLIF(country, '')) as countries_count,
                COUNT(DISTINCT NULLIF(state, '')) as states_count,
                COUNT(DISTINCT NULLIF(city, '')) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(COALESCE(CAST(reviews AS UNSIGNED), 0)) as total_reviews,
                COUNT(CASE WHEN CAST(rating AS DECIMAL(3,2)) >= 4.5 THEN 1 END) as highly_rated_count,
                COUNT(CASE WHEN CAST(rating AS DECIMAL(3,2)) >= 4.0 THEN 1 END) as four_plus_count,
                MAX(CAST(rating AS DECIMAL(3,2))) as highest_rating,
                MIN(CASE WHEN CAST(rating AS DECIMAL(3,2)) > 0 THEN CAST(rating AS DECIMAL(3,2)) END) as lowest_rating,
                COUNT(CASE WHEN verified = 1 THEN 1 END) as verified_count
             FROM {$table_name}
             {$where_clause}",
            $prepare_values
        ), ARRAY_A);
        
        // Ensure we return sensible defaults if query fails
        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'countries_count' => 0,
            'states_count' => 0,
            'cities_count' => 0,
            'sponsored_count' => 0,
            'total_reviews' => 0,
            'highly_rated_count' => 0,
            'four_plus_count' => 0,
            'highest_rating' => 0,
            'lowest_rating' => 0,
            'verified_count' => 0
        );
    }
    
    /**
     * Get cached business count for category with filters
     * 
     * @param string $category Business category
     * @param array $filters Applied filters
     * @return int Business count
     */
    public static function get_cached_category_count($category, $filters = array()) {
        // For count queries, we can use a more aggressive caching strategy
        $cache_key = 'turnkeydir_cat_count_' . md5($category . serialize($filters));
        $cached_count = get_transient($cache_key);
        
        if ($cached_count !== false) {
            return intval($cached_count);
        }
        
        // Get count using optimized query
        $count = self::get_optimized_category_count($category, $filters);
        
        // Cache count for longer since it changes less frequently
        $cache_duration = empty($filters) ? self::CACHE_VERY_LONG : self::CACHE_LONG;
        set_transient($cache_key, $count, $cache_duration);
        
        return intval($count);
    }
    
    /**
     * Optimized count query for category businesses
     * 
     * @param string $category Business category
     * @param array $filters Applied filters
     * @return int Business count
     */
    private static function get_optimized_category_count($category, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array("business_niche = %s");
        $prepare_values = array($category_clean);
        
        // Add filters
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "CAST(rating AS DECIMAL(3,2)) >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['search_term'])) {
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        if (!empty($filters['country_filter'])) {
            $country_clean = TURNKEYDIR_Dynamic_Routing::normalize_country_name($filters['country_filter']);
            $where_conditions[] = "country = %s";
            $prepare_values[] = $country_clean;
        }
        
        if (!empty($filters['state_filter'])) {
            $state_clean = str_replace('-', ' ', $filters['state_filter']);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }
        
        if (!empty($filters['city_filter'])) {
            $city_clean = str_replace('-', ' ', $filters['city_filter']);
            $where_conditions[] = "city = %s";
            $prepare_values[] = $city_clean;
        }
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        // Use SELECT COUNT(1) for better performance on large tables
        $query = "SELECT COUNT(1) FROM {$table_name} {$where_clause}";
        
        return $wpdb->get_var($wpdb->prepare($query, $prepare_values));
    }
    
    /**
     * Get cached popular countries for category
     * 
     * @param string $category Business category
     * @param int $limit Number of countries to return
     * @return array Popular countries with statistics
     */
    public static function get_cached_popular_countries($category, $limit = 16) {
        $cache_key = 'turnkeydir_pop_countries_' . md5($category . '_' . $limit);
        $cached_countries = get_transient($cache_key);
        
        if ($cached_countries !== false) {
            return $cached_countries;
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $category_clean = str_replace('-', ' ', $category);
        
        // Optimized query with proper grouping and aggregation
        $countries = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                country, 
                COUNT(*) as count,
                COALESCE(AVG(NULLIF(CAST(rating AS DECIMAL(3,2)), 0)), 0) as avg_rating,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND country IS NOT NULL AND country != '' 
             GROUP BY country 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $limit
        ));
        
        // Cache for 6 hours since country data changes infrequently
        set_transient($cache_key, $countries, self::CACHE_VERY_LONG);
        
        return $countries;
    }
    
    /**
     * Get cached business listings with lazy loading support
     * 
     * @param string $category Business category
     * @param int $limit Number of businesses to return
     * @param int $offset Pagination offset
     * @param array $filters Applied filters
     * @return array Business listings
     */
    public static function get_cached_category_businesses($category, $limit = 15, $offset = 0, $filters = array()) {
        // For business listings, use shorter cache times since they're more dynamic
        $cache_key = 'turnkeydir_cat_biz_' . md5($category . '_' . $limit . '_' . $offset . serialize($filters));
        $cached_businesses = get_transient($cache_key);
        
        if ($cached_businesses !== false) {
            return $cached_businesses;
        }
        
        // Get businesses using optimized query
        $businesses = self::get_optimized_category_businesses($category, $limit, $offset, $filters);

        // Apply overrides so manually edited listings reflect changes on archive pages
        $businesses = self::apply_overrides_batch($businesses);
        
        // Cache for 10 minutes for dynamic data
        set_transient($cache_key, $businesses, 600);
        
        return $businesses;
    }
    
    /**
     * Optimized business listing query with proper indexing hints
     * 
     * @param string $category Business category
     * @param int $limit Number of businesses to return
     * @param int $offset Pagination offset
     * @param array $filters Applied filters
     * @return array Business objects
     */
    private static function get_optimized_category_businesses($category, $limit = 15, $offset = 0, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array("business_niche = %s");
        $prepare_values = array($category_clean);
        
        // Build WHERE clause efficiently
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "CAST(rating AS DECIMAL(3,2)) >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['search_term'])) {
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        if (!empty($filters['country_filter'])) {
            $country_clean = TURNKEYDIR_Dynamic_Routing::normalize_country_name($filters['country_filter']);
            $where_conditions[] = "country = %s";
            $prepare_values[] = $country_clean;
        }
        
        if (!empty($filters['state_filter'])) {
            $state_clean = str_replace('-', ' ', $filters['state_filter']);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }
        
        if (!empty($filters['city_filter'])) {
            $city_clean = str_replace('-', ' ', $filters['city_filter']);
            $where_conditions[] = "city = %s";
            $prepare_values[] = $city_clean;
        }
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        $sort_by = isset($filters['sort_by']) ? $filters['sort_by'] : 'sponsored';
        $order_result = self::get_optimized_order_clause($sort_by, $filters);
        $order_clause = $order_result['clause'];
        
        $query = "SELECT 
                    id, business_name, business_niche, country, state, city, 
                    rating, reviews, latitude, longitude, slug, about,
                    sponsored, claimed, phone, site, address, working_hours,
                    mapillary_image_url, photo
                  FROM {$table_name} 
                  {$where_clause} 
                  {$order_clause} 
                  LIMIT %d OFFSET %d";
        
        $prepare_values = array_merge($prepare_values, $order_result['values']);
        $prepare_values[] = $limit;
        $prepare_values[] = $offset;
        
        return $wpdb->get_results($wpdb->prepare($query, $prepare_values));
    }
    
    /**
     * Get optimized ORDER BY clause based on sort preference.
     * Returns an array with 'clause' (SQL string) and 'values' (prepare params).
     * 
     * @param string $sort_by Sorting preference
     * @param array $filters Applied filters
     * @return array ['clause' => string, 'values' => array]
     */
    private static function get_optimized_order_clause($sort_by, $filters = array()) {
        $has_geolocation = !empty($filters['user_lat']) && !empty($filters['user_lng']);
        
        if ($has_geolocation && $sort_by === 'distance') {
            return array(
                'clause' => "ORDER BY 
                     CASE WHEN sponsored = 1 THEN 0 WHEN claimed = 1 THEN 1 ELSE 2 END,
                     POW(latitude - %f, 2) + POW(longitude - %f, 2),
                     CAST(rating AS DECIMAL(3,2)) DESC",
                'values' => array(floatval($filters['user_lat']), floatval($filters['user_lng']))
            );
        }
        
        switch ($sort_by) {
            case 'rating':
                $clause = "ORDER BY CAST(rating AS DECIMAL(3,2)) DESC, CAST(reviews AS UNSIGNED) DESC";
                break;
            case 'reviews':
                $clause = "ORDER BY CAST(reviews AS UNSIGNED) DESC, CAST(rating AS DECIMAL(3,2)) DESC";
                break;
            case 'name':
                $clause = "ORDER BY business_name ASC";
                break;
            case 'newest':
                $clause = "ORDER BY id DESC";
                break;
            case 'sponsored':
            default:
                $clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, CAST(rating AS DECIMAL(3,2)) DESC, CAST(reviews AS UNSIGNED) DESC";
                break;
        }
        
        return array('clause' => $clause, 'values' => array());
    }
    
    /**
     * Apply overrides from turnkeydir_listing_overrides to a batch of listings in a single query.
     *
     * @param array $businesses Array of listing objects from the main table
     * @return array The same array with override values merged in
     */
    private static function apply_overrides_batch($businesses) {
        if (empty($businesses)) {
            return $businesses;
        }

        $ids = array();
        foreach ($businesses as $biz) {
            if (isset($biz->id)) {
                $ids[] = intval($biz->id);
            }
        }

        if (empty($ids)) {
            return $businesses;
        }

        global $wpdb;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT listing_id, field_name, field_value FROM {$overrides_table} WHERE listing_id IN ({$placeholders})",
                $ids
            )
        );

        if (empty($rows)) {
            return $businesses;
        }

        // Group overrides by listing_id for fast lookup
        $override_map = array();
        foreach ($rows as $row) {
            $override_map[$row->listing_id][$row->field_name] = $row->field_value;
        }

        foreach ($businesses as $biz) {
            if (isset($override_map[$biz->id])) {
                foreach ($override_map[$biz->id] as $field => $value) {
                    $biz->$field = $value;
                }
            }
        }

        return $businesses;
    }

    /**
     * Create database indexes for performance optimization
     * Should be called once during plugin activation or update
     */
    public static function create_performance_indexes() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Check if indexes already exist
        $existing_indexes = $wpdb->get_results("SHOW INDEX FROM {$table_name}");
        $index_names = array_column($existing_indexes, 'Key_name');
        
        $indexes_to_create = array();
        
        // Primary indexes for common queries
        if (!in_array('idx_business_niche', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_business_niche ON {$table_name} (business_niche)";
        }
        
        if (!in_array('idx_location', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_location ON {$table_name} (country, state, city)";
        }
        
        if (!in_array('idx_rating_sponsored', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_rating_sponsored ON {$table_name} (sponsored, rating, reviews)";
        }
        
        if (!in_array('idx_niche_country', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_niche_country ON {$table_name} (business_niche, country)";
        }
        
        if (!in_array('idx_niche_location', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_niche_location ON {$table_name} (business_niche, country, state, city)";
        }
        
        // Geolocation index
        if (!in_array('idx_coordinates', $index_names)) {
            $indexes_to_create[] = "CREATE INDEX idx_coordinates ON {$table_name} (latitude, longitude)";
        }
        
        // Execute index creation
        foreach ($indexes_to_create as $index_sql) {
            try {
                $wpdb->query($index_sql);
                turnkeydir_debug_log("Performance: Created index - " . $index_sql);
            } catch (Exception $e) {
                turnkeydir_debug_log("Performance: Failed to create index", $e->getMessage());
            }
        }
    }
    
    /**
     * Clear all plugin-related caches.
     *
     * PR-4 (audit Section 3 High): the previous version called
     * `wp_cache_flush()` which on a site running an external object
     * cache (Redis, Memcached) wipes the ENTIRE site cache — every
     * other plugin and the theme — collateral damage that took down
     * cache hit rates for unrelated code.
     *
     * Now: only DELETE the plugin's own transient rows, and target the
     * `turnkeydir` cache group via `wp_cache_delete_group()` when supported
     * (Redis ≥ 6.2, recent Memcached). On older object caches the
     * group-delete is a no-op and the transient prefix sweep still
     * catches the stored values via the transient fallback layer.
     */
    public function clear_all_caches() {
        global $wpdb;

        // Transient prefixes owned by this plugin. Note: TURNKEYDIR_Cache uses
        // `_transient_turnkeydir_cache_` for its general-purpose remember()
        // pattern; including it here means edits also evict the route
        // query cache added in PR-4.
        $prefixes = array(
            '_transient_turnkeydir_cat_stats_',
            '_transient_timeout_turnkeydir_cat_stats_',
            '_transient_turnkeydir_cat_count_',
            '_transient_timeout_turnkeydir_cat_count_',
            '_transient_turnkeydir_pop_countries_',
            '_transient_timeout_turnkeydir_pop_countries_',
            '_transient_turnkeydir_cat_biz_',
            '_transient_timeout_turnkeydir_cat_biz_',
            '_transient_turnkeydir_country_',
            '_transient_timeout_turnkeydir_country_',
            '_transient_turnkeydir_cache_',
            '_transient_timeout_turnkeydir_cache_',
        );

        foreach ($prefixes as $prefix) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like($prefix) . '%'
            ));
        }

        // Targeted object-cache invalidation. Group-delete is supported
        // by recent Redis and Memcached drop-ins; on older caches this
        // is a no-op (the transient delete above still does the work).
        if (function_exists('wp_cache_delete_group')) {
            wp_cache_delete_group('turnkeydir');
        }
        // We deliberately do NOT call wp_cache_flush() here; it would
        // also wipe every other plugin's cache.

        turnkeydir_debug_log('Performance: TurnkeyDir caches cleared (object-cache group + transient prefixes); other plugins unaffected.');
    }
    
    /**
     * Clear caches related to a specific listing
     * 
     * @param int   $listing_id Listing ID that was updated
     * @param array $data       Optional changed field data (unused, accepted for hook compat)
     */
    public function clear_related_caches($listing_id, $data = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get listing details to determine which caches to clear
        $listing = $wpdb->get_row($wpdb->prepare(
            "SELECT business_niche, country, state, city FROM {$table_name} WHERE id = %d",
            $listing_id
        ));
        
        if ($listing) {
            // Clear category-specific caches
            $category_pattern = '_transient_turnkeydir_cat_%' . md5($listing->business_niche) . '%';
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $category_pattern
            ));
            
            // Clear country-specific caches
            if ($listing->country) {
                $country_pattern = '_transient_turnkeydir_%' . md5($listing->country) . '%';
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $country_pattern
                ));
            }
        }
    }
    
    /**
     * Display performance statistics in footer (debug mode only)
     */
    public function display_performance_stats() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        $query_count = $wpdb->num_queries;
        $cache_hits = count(self::$query_cache);
        
        printf( '<!-- TurnkeyDir Performance Stats: %d queries, %d cache hits -->', (int) $query_count, (int) $cache_hits );
    }
    
    /**
     * Preload critical caches for better user experience
     * Should be called during low-traffic periods
     */
    public static function preload_critical_caches() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get top 10 most popular categories
        $popular_categories = $wpdb->get_results(
            "SELECT business_niche, COUNT(*) as count 
             FROM {$table_name} 
             WHERE business_niche IS NOT NULL AND business_niche != ''
             GROUP BY business_niche 
             ORDER BY count DESC 
             LIMIT 10"
        );
        
        foreach ($popular_categories as $category) {
            $category_slug = sanitize_title(strtolower($category->business_niche));
            
            // Preload category statistics
            self::get_cached_category_stats($category_slug);
            
            // Preload category count
            self::get_cached_category_count($category_slug);
            
            // Preload popular countries for this category
            self::get_cached_popular_countries($category_slug, 16);
            
            // Preload first page of businesses
            self::get_cached_category_businesses($category_slug, 15, 0);
        }
        
        turnkeydir_debug_log("Performance: Preloaded caches for " . count($popular_categories) . " categories");
    }
}

// Initialize the performance cache system
TURNKEYDIR_Performance_Cache::get_instance();
