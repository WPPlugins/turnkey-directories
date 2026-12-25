<?php
/**
 * TurnkeyDir Dynamic Routing System
 * Handles URL routing for category/country/state/city without physical pages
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

class TURNKEYDIR_Dynamic_Routing {

    /**
     * "Open now" reads the hours of this many listings at a time.
     */
    const HOURS_BATCH = 2000;

    private static $instance = null;
    private static $open_ids_cache = array();
    private static $count_cache = array();

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        // URL claiming, 404s, redirects and template selection live in
        // TURNKEYDIR_Router (3.1.4); this class keeps the directory data
        // queries used by the templates.
        // Titles, descriptions and canonical URLs: TURNKEYDIR_SEO.
    }

    /**
     * Build the shared WHERE-clause + bound parameter list for route
     * queries. PR-4 (audit Section 3 High):
     *   - The previous `get_route_businesses` / `get_route_count`
     *     correctly read `$country = get_query_var('turnkeydir_country')` but
     *     never used it in the WHERE clause. Cities sharing names
     *     across countries (e.g. "Springfield" appears in many
     *     countries) leaked across — wrong listings shown and wrong
     *     counts emitted into schema. Country is now applied.
     *   - Pulled out into a single helper so the two callers stay in
     *     lock-step and the cache key (built below) covers the same
     *     inputs the WHERE clause uses.
     *
     * @param array $filters
     * @return array{where:string, params:array} `where` includes the
     *         leading "WHERE " (or empty string), `params` is the
     *         positional-parameter list for $wpdb->prepare().
     */
    private static function build_route_where($filters) {
        global $wpdb;

        $category = get_query_var('turnkeydir_category');
        $country  = get_query_var('turnkeydir_country');
        $state    = get_query_var('turnkeydir_state');
        $city     = get_query_var('turnkeydir_city');

        $where_conditions = array();
        $params           = array();
        $scope            = array();

        // Resolve each URL slug to the value(s) actually stored in the
        // table ("st-louis" → "St. Louis"), scoped to the parent levels.
        if ($category) {
            TURNKEYDIR_Route_Registry::add_condition($where_conditions, $params, 'niche', $category, $scope);
        }
        if ($country) {
            TURNKEYDIR_Route_Registry::add_condition($where_conditions, $params, 'country', $country, $scope);
        }
        if ($state) {
            TURNKEYDIR_Route_Registry::add_condition($where_conditions, $params, 'state', $state, $scope);
        }
        if ($city) {
            TURNKEYDIR_Route_Registry::add_condition($where_conditions, $params, 'city', $city, $scope);
        }

        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = 'rating >= %f';
            $params[]           = (float) $filters['rating_filter'];
        }

        if (!empty($filters['search_term'])) {
            $where_conditions[] = '(business_name LIKE %s OR about LIKE %s)';
            $like               = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $params[]           = $like;
            $params[]           = $like;
        }

        return array(
            'where'  => empty($where_conditions) ? '' : 'WHERE ' . implode(' AND ', $where_conditions),
            'params' => $params,
        );
    }

    /**
     * Append niche / country / state / city conditions for URL slugs,
     * resolved to the stored values (see TURNKEYDIR_Route_Registry).
     *
     * @param array  $where    WHERE fragments (by reference).
     * @param array  $params   Prepared values (by reference).
     * @param string $category Niche slug.
     * @param string $country  Country slug (optional).
     * @param string $state    State slug (optional).
     * @param string $city     City slug (optional).
     * @return array Resolved scope (level => values), for further conditions.
     */
    private static function add_location_conditions(&$where, &$params, $category, $country = '', $state = '', $city = '') {
        $scope = array();
        foreach (array('niche' => $category, 'country' => $country, 'state' => $state, 'city' => $city) as $level => $slug) {
            if ('' !== (string) $slug) {
                TURNKEYDIR_Route_Registry::add_condition($where, $params, $level, $slug, $scope);
            }
        }
        return $scope;
    }

    /**
     * Compute a stable, route-aware cache key that incorporates every
     * dimension affecting the WHERE clause and the ordering. Anything
     * that changes the result set must be in this key.
     */
    private static function route_cache_key($prefix, $limit, $offset, $filters) {
        $signature = array(
            'cat'    => get_query_var('turnkeydir_category'),
            'cou'    => get_query_var('turnkeydir_country'),
            'st'     => get_query_var('turnkeydir_state'),
            'ci'     => get_query_var('turnkeydir_city'),
            'limit'  => (int) $limit,
            'offset' => (int) $offset,
            'rating' => isset($filters['rating_filter']) ? (float) $filters['rating_filter'] : 0,
            'search' => isset($filters['search_term'])   ? (string) $filters['search_term']  : '',
            'sort'   => isset($filters['sort_by'])       ? (string) $filters['sort_by']      : '',
        );
        return $prefix . md5(wp_json_encode($signature));
    }

    /**
     * Run one of the *_uncached() data methods through the shared cache.
     *
     * Results for searches are kept in memory only (never written to the
     * options table), since the key space grows with visitor input.
     *
     * @param string $method Public method name.
     * @param array  $args   Arguments.
     * @return mixed
     */
    private static function cached_call($method, $args) {
        $bounded = true;
        foreach ($args as $arg) {
            if (is_array($arg) && !empty($arg['search_term'])) {
                $bounded = false;
            }
        }
        // The state methods also scope by the country in the current route.
        $signature = array($args, (string) get_query_var('turnkeydir_country'));
        return TURNKEYDIR_Cache::remember(
            'dr_' . $method . '_' . md5(wp_json_encode($signature)),
            function () use ($method, $args) {
                return call_user_func_array(array(__CLASS__, $method . '_uncached'), $args);
            },
            15 * MINUTE_IN_SECONDS,
            $bounded
        );
    }

    /**
     * Get businesses for current route with filtering support.
     *
     * PR-4: wrapped in TURNKEYDIR_Cache::remember with a 5-minute TTL so a
     * burst of visitors to the same city page hits the database once
     * per filter combination instead of N times. TURNKEYDIR_Cache uses the
     * object cache (Redis/Memcached) when available and falls back to
     * transients, so this works on both managed and shared hosts.
     */
    public static function get_route_businesses($limit = 10, $offset = 0, $filters = array()) {
        $cache_key = self::route_cache_key('route_biz_', $limit, $offset, $filters);

        return TURNKEYDIR_Cache::remember($cache_key, function () use ($limit, $offset, $filters) {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            $built = self::build_route_where($filters);
            $query = "SELECT * FROM {$table_name} {$built['where']}";
            if (!empty($built['params'])) {
                $query = $wpdb->prepare($query, $built['params']);
            }

            // Paid placement, then the image tier, then the chosen sort
            // (TURNKEYDIR_Listing_Image::order_by(); added after prepare()).
            // City pages don't know the visitor's location: "nearest" falls
            // back to the default order. 'top_rated': ratings only.
            $sort = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'featured';
            $query .= ' ORDER BY ' . self::listing_order_sql($sort)
                . ' LIMIT ' . max(0, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);

            return $wpdb->get_results($query);
        }, 5 * MINUTE_IN_SECONDS, empty($filters['search_term']));
    }

    /**
     * Get total count for current route with filtering support.
     *
     * PR-4: wrapped in TURNKEYDIR_Cache::remember with a 5-minute TTL.
     * Same key shape as get_route_businesses (without limit/offset)
     * so a single edit invalidates both with one cache_key prefix.
     */
    public static function get_route_count($filters = array()) {
        // limit/offset are irrelevant to count; use 0/0 for stable key.
        $cache_key = self::route_cache_key('route_cnt_', 0, 0, $filters);

        return TURNKEYDIR_Cache::remember($cache_key, function () use ($filters) {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            $built = self::build_route_where($filters);

            $query = "SELECT COUNT(*) FROM {$table_name} {$built['where']}";

            if (!empty($built['params'])) {
                return (int) $wpdb->get_var($wpdb->prepare($query, $built['params']));
            }
            return (int) $wpdb->get_var($query);
        }, 5 * MINUTE_IN_SECONDS, empty($filters['search_term']));
    }

    /**
     * Get businesses for state-level pages
     */
    public static function get_state_businesses($category, $state, $limit = 12, $offset = 0, $filters = array()) {
        return self::cached_call('get_state_businesses', array($category, $state, $limit, $offset, $filters));
    }

    /**
     * Uncached query behind get_state_businesses().
     */
    private static function get_state_businesses_uncached($category, $state, $limit = 12, $offset = 0, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where_conditions = array();
        $prepare_values = array();

        // Base filters (slugs resolved to stored values; scoped to the
        // current route's country so same-named states don't mix).
        self::add_location_conditions($where_conditions, $prepare_values, $category, get_query_var('turnkeydir_country'), $state);
        
        // Additional filters
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['search_term'])) {
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }

        $where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

        $query = "SELECT * FROM {$table_name} {$where_clause}";
        if (!empty($prepare_values)) {
            $query = $wpdb->prepare($query, $prepare_values);
        }

        // Paid placement, then the image tier, then the chosen sort
        // (TURNKEYDIR_Listing_Image::order_by(); added after prepare()).
        // 'top_rated': ratings only.
        $sort_by = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'featured';
        $query  .= ' ORDER BY ' . self::listing_order_sql($sort_by)
            . ' LIMIT ' . max(0, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);

        return $wpdb->get_results($query);
    }

    /**
     * ORDER BY list (without the keyword) for get_route_businesses(),
     * get_state_businesses() and get_country_businesses().
     *
     * 'top_rated' is the "Top Rated" box of city and state pages: it says
     * it shows the highest-rated businesses, so only the rating, then the
     * number of reviews, the name and the listing ID decide there (paid
     * placement and images don't). Every other value is the directory's
     * own order (TURNKEYDIR_Listing_Image::order_by(): paid placement,
     * image tier, the chosen sort, listing ID).
     *
     * @param string $sort Sort value ('top_rated', or one order_by() knows).
     * @return string No % sign; added to the query after prepare().
     */
    private static function listing_order_sql($sort) {
        if ('top_rated' === $sort) {
            return 'rating DESC, reviews DESC, business_name ASC, id ASC';
        }
        return TURNKEYDIR_Listing_Image::order_by($sort);
    }

    /**
     * Get major cities in a state with business counts
     */
    public static function get_state_cities($category, $state, $limit = 16) {
        return self::cached_call('get_state_cities', array($category, $state, $limit));
    }

    /**
     * Uncached query behind get_state_cities().
     */
    private static function get_state_cities_uncached($category, $state, $limit = 16) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where  = array();
        $params = array();
        self::add_location_conditions($where, $params, $category, get_query_var('turnkeydir_country'), $state);
        $params[] = (int) $limit;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT city, COUNT(*) as count,
                    AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                    SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name}
             WHERE " . implode(' AND ', $where) . "
             AND city IS NOT NULL AND city != ''
             GROUP BY city
             ORDER BY count DESC, avg_rating DESC
             LIMIT %d",
            $params
        ));
    }
    
    /**
     * Get state-wide statistics
     */
    public static function get_state_statistics($category, $state) {
        return self::cached_call('get_state_statistics', array($category, $state));
    }

    /**
     * Uncached query behind get_state_statistics().
     */
    private static function get_state_statistics_uncached($category, $state) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where  = array();
        $params = array();
        self::add_location_conditions($where, $params, $category, get_query_var('turnkeydir_country'), $state);

        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COUNT(*) as total_businesses,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN claimed = 1 THEN 1 END) as claimed_count,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count
             FROM {$table_name}
             WHERE " . implode(' AND ', $where),
            $params
        ), ARRAY_A);
        
        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'claimed_count' => 0,
            'cities_count' => 0,
            'sponsored_count' => 0,
            'total_reviews' => 0,
            'highly_rated_count' => 0
        );
    }
    
    /**
     * Get city-wide statistics (every listing in the city, whatever page,
     * search or star filter the visitor has chosen).
     *
     * @since 3.1.12
     * @param string $category Niche slug.
     * @param string $state    State slug.
     * @param string $city     City slug.
     * @return array total_businesses, avg_rating (rated listings only),
     *               total_reviews, claimed_count.
     */
    public static function get_city_statistics($category, $state, $city) {
        return self::cached_call('get_city_statistics', array($category, $state, $city));
    }

    /**
     * Uncached query behind get_city_statistics().
     */
    private static function get_city_statistics_uncached($category, $state, $city) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $where  = array();
        $params = array();
        self::add_location_conditions($where, $params, $category, get_query_var('turnkeydir_country'), $state, $city);

        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COUNT(*) as total_businesses,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN claimed = 1 THEN 1 END) as claimed_count
             FROM {$table_name}
             WHERE " . implode(' AND ', $where),
            $params
        ), ARRAY_A);

        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'total_reviews' => 0,
            'claimed_count' => 0
        );
    }

    /**
     * Get businesses for country-level pages
     * 
     * @param string $category Business category/niche
     * @param string $country Country code or name
     * @param int $limit Number of businesses to return
     * @param int $offset Offset for pagination
     * @param array $filters Additional filters (rating_filter, search_term, sort_by, state_filter)
     * @return array Array of business objects
     */
    public static function get_country_businesses($category, $country, $limit = 12, $offset = 0, $filters = array()) {
        return self::cached_call('get_country_businesses', array($category, $country, $limit, $offset, $filters));
    }

    /**
     * Uncached query behind get_country_businesses().
     */
    private static function get_country_businesses_uncached($category, $country, $limit = 12, $offset = 0, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where_conditions = array();
        $prepare_values = array();

        // Base filters (slugs resolved to the stored niche/country values).
        $scope = self::add_location_conditions($where_conditions, $prepare_values, $category, $country);
        
        // Additional filters
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['search_term'])) {
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        if (!empty($filters['state_filter'])) {
            TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, 'state', $filters['state_filter'], $scope);
        }

        $where_clause = "WHERE " . implode(" AND ", $where_conditions);

        // Paid placement, then the image tier, then the chosen sort
        // (TURNKEYDIR_Listing_Image::order_by(); added after prepare()).
        $query = "SELECT * FROM {$table_name} {$where_clause}";
        if (!empty($prepare_values)) {
            $query = $wpdb->prepare($query, $prepare_values);
        }
        $sort_by = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'featured';
        $query  .= ' ORDER BY ' . self::listing_order_sql($sort_by)
            . ' LIMIT ' . max(0, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);

        return $wpdb->get_results($query);
    }

    /**
     * Get all states within a country with business counts
     * 
     * @param string $category Business category/niche
     * @param string $country Country code or name
     * @param int $limit Number of states to return
     * @return array Array of state objects with counts and statistics
     */
    public static function get_country_states($category, $country, $limit = 50) {
        return self::cached_call('get_country_states', array($category, $country, $limit));
    }

    /**
     * Uncached query behind get_country_states().
     */
    private static function get_country_states_uncached($category, $country, $limit = 50) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where  = array();
        $params = array();
        self::add_location_conditions($where, $params, $category, $country);
        $params[] = (int) $limit;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT
                state,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count
             FROM {$table_name}
             WHERE " . implode(' AND ', $where) . "
             AND state IS NOT NULL AND state != ''
             GROUP BY state
             ORDER BY count DESC, avg_rating DESC
             LIMIT %d",
            $params
        ));
    }
    
    /**
     * Get country-wide statistics
     * 
     * @param string $category Business category/niche
     * @param string $country Country code or name
     * @return array Statistics array with comprehensive metrics
     */
    public static function get_country_statistics($category, $country) {
        return self::cached_call('get_country_statistics', array($category, $country));
    }

    /**
     * Uncached query behind get_country_statistics().
     */
    private static function get_country_statistics_uncached($category, $country) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where  = array();
        $params = array();
        self::add_location_conditions($where, $params, $category, $country);

        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COUNT(*) as total_businesses,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) as verified_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count
             FROM {$table_name}
             WHERE " . implode(' AND ', $where),
            $params
        ), ARRAY_A);
        
        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'states_count' => 0,
            'cities_count' => 0,
            'sponsored_count' => 0,
            'total_reviews' => 0,
            'highly_rated_count' => 0,
            'verified_count' => 0
        );
    }
    
    /**
     * The stored spelling of a country for a URL slug, code or name
     * ("us" → "US", "united-kingdom" → "United Kingdom", "usa" → "US").
     *
     * @param string $country Country slug, code or name.
     * @return string Stored value, or a humanised form when unknown.
     */
    public static function normalize_country_name($country) {
        $values = TURNKEYDIR_Route_Registry::values('country', $country);
        if (!empty($values)) {
            return $values[0];
        }
        return ucwords(str_replace('-', ' ', strtolower(trim((string) $country))));
    }



    /**
     * Invalidate cached directory data after listings were added, changed
     * or removed. Public API: the Pro importer calls this after an import.
     */
    public static function clear_country_cache() {
        TURNKEYDIR_Cache::flush();
    }

    /**
     * Get businesses for category-level pages (all locations)
     * 
     * @param string $category Business category/niche
     * @param int $limit Number of businesses to return
     * @param int $offset Offset for pagination
     * @param array $filters Additional filters (rating_filter, search_term, sort_by, country_filter, state_filter)
     * @return array Array of business objects
     */
    public static function get_category_businesses($category, $limit = 15, $offset = 0, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // --- OPEN NOW FILTER ENHANCEMENT ---
        // If Open Now is requested, we need to fetch ALL matching candidates, filter them in PHP,
        // and then slice them for pagination to avoid "empty pages" where all DB results are closed.
        if (!empty($filters['open_now']) && $filters['open_now'] == 1) {
            // Get filtered IDs (sorted)
            $filtered_ids = self::get_open_business_ids($category, $filters);

            // If no open businesses, return empty
            if (empty($filtered_ids)) {
                return array();
            }
            
            // Slice for pagination
            return self::get_businesses_by_ids(array_slice($filtered_ids, $offset, $limit), $filters);
        }
        // --- END OPEN NOW ENHANCEMENT ---
        
        $where_conditions = array();
        $prepare_values = array();
        $scope = array();

        // Base category filter (slug resolved to the stored niche value)
        TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, 'niche', $category, $scope);
        
        // Additional filters
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        // Verified filter - only show businesses with verified = 1
        if (!empty($filters['verified']) && $filters['verified'] == 1) {
            $where_conditions[] = "verified = 1";
        }
        
        // Minimum reviews filter (using reviews column)
        if (!empty($filters['min_reviews']) && $filters['min_reviews'] > 0) {
            $where_conditions[] = "reviews >= %d";
            $prepare_values[] = intval($filters['min_reviews']);
        }
        
        // Service type filter (search in about or business_name)
        if (!empty($filters['service_type'])) {
            $service_type = sanitize_text_field($filters['service_type']);
            if ($service_type === 'emergency') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%emergency%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'residential') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%residential%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'commercial') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%commercial%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            }
        }
        
        if (!empty($filters['search_term'])) {
            // Enhanced search: business names, descriptions, and services
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s OR working_hours LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        foreach (array('country' => 'country_filter', 'state' => 'state_filter', 'city' => 'city_filter') as $level => $filter_key) {
            if (!empty($filters[$filter_key])) {
                TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, $level, $filters[$filter_key], $scope);
            }
        }

        $where_clause = "WHERE " . implode(" AND ", $where_conditions);

        // Determine sorting
        $sort_by = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'featured';

        // Handle geolocation sorting and distance filtering
        $has_geolocation = isset($filters['user_lat']) && is_numeric($filters['user_lat']) && isset($filters['user_lng']) && is_numeric($filters['user_lng']);
        $distance_filter = !empty($filters['distance']) ? intval($filters['distance']) : 0;
        $distance_select = "";
        $having_clause = "";

        // Always calculate distance if geolocation is available (for distance filtering or sorting)
        // Only calculate distance if we actually need it (distance filter active or distance sorting)
        if ($has_geolocation) {
            $user_lat = floatval($filters['user_lat']);
            $user_lng = floatval($filters['user_lng']);

            // SECURITY FIX: Use placeholders for distance calculation to prevent SQL injection
            // Add distance calculation to SELECT (result in kilometers)
            $distance_select = ', ' . self::distance_sql() . ' AS distance';

            // Add lat/lng values to prepare_values for distance calculation (will be inserted before WHERE values)
            // We'll need to prepend these to prepare_values later
            $distance_values = array($user_lat, $user_lng, $user_lat);

            // Filter by distance if set (using HAVING since distance is an alias)
            if ($distance_filter > 0) {
                // Distance filter is in miles, convert to km
                $distance_km = $distance_filter * 1.60934;
                $having_clause = $wpdb->prepare("HAVING distance <= %f", $distance_km);
            }
        } else {
            $distance_values = array();
        }

        // SECURITY FIX: Combine distance values with WHERE clause values for prepared statement
        // Distance values must come first (for SELECT clause placeholders), then WHERE values
        $query = $wpdb->prepare(
            "SELECT id{$distance_select} FROM {$table_name} {$where_clause} {$having_clause}",
            array_merge($distance_values, $prepare_values)
        );

        // Paid placement, then the image tier, then the chosen sort, then
        // the listing ID (TURNKEYDIR_Listing_Image::order_by(); added after
        // prepare()). The niche page and "load more" use the same order, so
        // pages never repeat or skip a listing.
        $query .= ' ORDER BY ' . TURNKEYDIR_Listing_Image::order_by($sort_by, $has_geolocation)
            . ' LIMIT ' . max(0, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);

        // Only the IDs first: sorting 50,000 full rows to show the 20 on the
        // last page takes about twice as long.
        return self::get_businesses_by_ids($wpdb->get_col($query), $filters);
    }

    /**
     * Full rows for listing IDs, in the order of the IDs.
     *
     * @since 3.1.12
     * @param array $ids     Listing IDs.
     * @param array $filters Filters: with the visitor's location, each row
     *                       gets its distance.
     * @return array Array of business objects
     */
    private static function get_businesses_by_ids($ids, $filters) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $ids = array_map('intval', $ids);
        if (empty($ids)) {
            return array();
        }

        $distance_select = "";
        $distance_values = array();
        if (isset($filters['user_lat']) && is_numeric($filters['user_lat']) && isset($filters['user_lng']) && is_numeric($filters['user_lng'])) {
            $user_lat = floatval($filters['user_lat']);
            $user_lng = floatval($filters['user_lng']);
            $distance_select = ', ' . self::distance_sql() . ' AS distance';
            $distance_values = array($user_lat, $user_lng, $user_lat);
        }

        // IN() doesn't keep the order, so FIELD() with the same IDs does.
        // Values in the order of the placeholders: distance, IN(), FIELD().
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT *{$distance_select} FROM {$table_name} WHERE id IN ({$placeholders}) ORDER BY FIELD(id, {$placeholders})",
            array_merge($distance_values, $ids, $ids)
        ));
    }

    /**
     * Great-circle distance in km from the visitor (placeholders: latitude,
     * longitude, latitude) to a listing. NULL when the listing has no
     * location; rounding can't push the arc cosine out of range (which
     * would give NULL for a listing at the visitor's own spot).
     *
     * @return string SQL with three %f placeholders.
     */
    private static function distance_sql() {
        return '(6371 * acos(LEAST(1, GREATEST(-1,
                cos(radians(%f)) *
                cos(radians(latitude)) *
                cos(radians(longitude) - radians(%f)) +
                sin(radians(%f)) *
                sin(radians(latitude))
            ))))';
    }

    /**
     * Get count of businesses for category route with filtering
     *
     * Counted once per request: the page, its canonical address and its
     * title all need the number of pages.
     * 
     * @param string $category Business category/niche
     * @param array $filters Additional filters
     * @return int Total count of businesses
     */
    public static function get_category_count($category, $filters = array()) {
        $cache_key = md5($category . serialize($filters));
        if (!isset(self::$count_cache[$cache_key])) {
            self::$count_cache[$cache_key] = (int) self::get_category_count_uncached($category, $filters);
        }
        return self::$count_cache[$cache_key];
    }

    /**
     * Uncached query behind get_category_count().
     */
    private static function get_category_count_uncached($category, $filters) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // --- OPEN NOW FILTER COUNT FIX ---
        // If Open Now is set, we MUST use the helper to get the count of actual open businesses
        if (!empty($filters['open_now']) && $filters['open_now'] == 1) {
            $open_ids = self::get_open_business_ids($category, $filters);
            return count($open_ids);
        }
        // --- END OPEN NOW FILTER COUNT FIX ---
        
        $where_conditions = array();
        $prepare_values = array();
        $scope = array();

        // Base category filter (slug resolved to the stored niche value)
        TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, 'niche', $category, $scope);
        
        // Additional filters
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        // Verified filter - only show businesses with verified = 1
        if (!empty($filters['verified']) && $filters['verified'] == 1) {
            $where_conditions[] = "verified = 1";
        }
        
        // Minimum reviews filter (using reviews column)
        if (!empty($filters['min_reviews']) && $filters['min_reviews'] > 0) {
            $where_conditions[] = "reviews >= %d";
            $prepare_values[] = intval($filters['min_reviews']);
        }
        
        // Service type filter (search in about or business_name)
        if (!empty($filters['service_type'])) {
            $service_type = sanitize_text_field($filters['service_type']);
            if ($service_type === 'emergency') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%emergency%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'residential') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%residential%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'commercial') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%commercial%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            }
        }
        
        // Distance filter logic
        $has_geolocation = isset($filters['user_lat']) && is_numeric($filters['user_lat']) && isset($filters['user_lng']) && is_numeric($filters['user_lng']);
        $distance_filter = !empty($filters['distance']) ? intval($filters['distance']) : 0;
        
        if ($has_geolocation && $distance_filter > 0) {
            $where_conditions[] = "latitude IS NOT NULL AND longitude IS NOT NULL";
            
            $user_lat = floatval($filters['user_lat']);
            $user_lng = floatval($filters['user_lng']);
            $distance_km = $distance_filter * 1.60934; // Convert miles to km
            
            // SECURITY FIX: Use placeholders in formula that will be prepared with the full query
            // Use Haversine formula in WHERE clause since we can't use aliases here
            // (the same formula as the listings query's distance column).
            $where_conditions[] = self::distance_sql() . ' <= %f';
            
            // Add values for the formula (lat, lng, lat again, distance_km)
            $prepare_values[] = $user_lat;
            $prepare_values[] = $user_lng;
            $prepare_values[] = $user_lat;
            $prepare_values[] = $distance_km;
        }
        
        if (!empty($filters['search_term'])) {
            // Enhanced search: business names, descriptions, and services
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s OR working_hours LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        foreach (array('country' => 'country_filter', 'state' => 'state_filter', 'city' => 'city_filter') as $level => $filter_key) {
            if (!empty($filters[$filter_key])) {
                TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, $level, $filters[$filter_key], $scope);
            }
        }

        $where_clause = "WHERE " . implode(" AND ", $where_conditions);

        $query = "SELECT COUNT(*) FROM {$table_name} {$where_clause}";
        
        if (!empty($prepare_values)) {
            return $wpdb->get_var($wpdb->prepare($query, $prepare_values));
        } else {
            return $wpdb->get_var($query);
        }
    }
    
    /**
     * Get all business IDs that are currently open
     * Helper method to support pagination with Open Now filter
     */
    private static function get_open_business_ids($category, $filters) {
        // Check request-level cache to avoid double querying (count + results)
        $cache_key = md5($category . serialize($filters));
        if (isset(self::$open_ids_cache[$cache_key])) {
            return self::$open_ids_cache[$cache_key];
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // 1. Build query similar to get_category_businesses but select only needed fields
        $where_conditions = array();
        $prepare_values = array();
        $scope = array();

        // Base category filter (slug resolved to the stored niche value)
        TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, 'niche', $category, $scope);
        
        // Apply same filters as get_category_businesses
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['verified']) && $filters['verified'] == 1) {
            $where_conditions[] = "verified = 1";
        }
        
        if (!empty($filters['min_reviews']) && $filters['min_reviews'] > 0) {
            $where_conditions[] = "reviews >= %d";
            $prepare_values[] = intval($filters['min_reviews']);
        }
        
        if (!empty($filters['service_type'])) {
            $service_type = sanitize_text_field($filters['service_type']);
            if ($service_type === 'emergency') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%emergency%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'residential') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%residential%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            } elseif ($service_type === 'commercial') {
                $where_conditions[] = "(about LIKE %s OR business_name LIKE %s)";
                $service_term = '%commercial%';
                $prepare_values[] = $service_term;
                $prepare_values[] = $service_term;
            }
        }
        
        if (!empty($filters['search_term'])) {
            $where_conditions[] = "(business_name LIKE %s OR about LIKE %s OR working_hours LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($filters['search_term']) . '%';
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
            $prepare_values[] = $search_term;
        }
        
        foreach (array('country' => 'country_filter', 'state' => 'state_filter', 'city' => 'city_filter') as $level => $filter_key) {
            if (!empty($filters[$filter_key])) {
                TURNKEYDIR_Route_Registry::add_condition($where_conditions, $prepare_values, $level, $filters[$filter_key], $scope);
            }
        }
        
        // Exclude rows with no hours data since they can never be "open".
        // working_hours is the only hours column the schema creates.
        $where_conditions[] = "(working_hours IS NOT NULL AND working_hours != '' AND working_hours != '0')";
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        // Geolocation/Sorting logic
        $sort_by = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'featured';
        $distance_select = "";
        $having_clause = "";

        $has_geolocation = isset($filters['user_lat']) && is_numeric($filters['user_lat']) && isset($filters['user_lng']) && is_numeric($filters['user_lng']);
        $distance_filter = !empty($filters['distance']) ? intval($filters['distance']) : 0;

        // Initialize distance values array
        $distance_values = array();

        if ($has_geolocation) {
            $user_lat = floatval($filters['user_lat']);
            $user_lng = floatval($filters['user_lng']);

            // SECURITY FIX: Use placeholders for distance calculation to prevent SQL injection
            // We need distance in select for HAVING and ORDER BY
            $distance_select = ', ' . self::distance_sql() . ' AS distance';

            // Add lat/lng values for distance calculation
            $distance_values = array($user_lat, $user_lng, $user_lat);

            if ($distance_filter > 0) {
                $distance_km = $distance_filter * 1.60934;
                $having_clause = $wpdb->prepare("HAVING distance <= %f", $distance_km);
            }
        }

        // Only the IDs of all candidates, sorted: a niche can have 50,000
        // listings, too many to load with their hours at once. The order is
        // the directory's (TURNKEYDIR_Listing_Image::order_by(), added after
        // prepare()): paid placement, image tier, chosen sort, ID.
        $query = "SELECT id{$distance_select} FROM {$table_name} {$where_clause} {$having_clause}";

        $all_prepare_values = array_merge($distance_values, $prepare_values);

        if (!empty($all_prepare_values)) {
            $query = $wpdb->prepare($query, $all_prepare_values);
        }
        $query .= ' ORDER BY ' . TURNKEYDIR_Listing_Image::order_by($sort_by, $has_geolocation);
        $candidate_ids = array_map('intval', $wpdb->get_col($query));
        
        // 2. Keep the ones that are open, in the same order.
        $is_open  = self::open_ids_among($category, $candidate_ids);
        $open_ids = array();
        foreach ($candidate_ids as $id) {
            if (isset($is_open[$id])) {
                $open_ids[] = $id;
            }
        }
        
        // Store in cache
        self::$open_ids_cache[$cache_key] = $open_ids;
        
        return $open_ids;
    }

    /**
     * Which of these listings are open now.
     *
     * Reading the hours of tens of thousands of listings takes seconds, so
     * on a long list the answer for each listing is kept until the next
     * five-minute mark of the clock. Opening hours begin and end on those
     * marks, so the kept answer is still right. One stored entry per niche,
     * whatever page or filters the visitors ask for.
     *
     * @since 3.1.12
     * @param string $category Niche slug.
     * @param int[]  $ids      Listing IDs.
     * @return array Listing ID => anything, for the open ones (it can hold
     *               open listings that are not in $ids).
     */
    private static function open_ids_among($category, $ids) {
        $open   = array();
        $closed = array();
        $now    = time();
        $slot   = (int) floor($now / (5 * MINUTE_IN_SECONDS));
        $keep   = count($ids) > self::HOURS_BATCH;

        if ($keep) {
            // Not through TURNKEYDIR_Cache: there every changed listing would
            // leave an old entry behind. Here the same one is written again.
            $scope      = array();
            $key        = 'turnkeydir_open_ids_' . md5(wp_json_encode(TURNKEYDIR_Route_Registry::values('niche', $category, $scope)));
            $generation = TURNKEYDIR_Cache::generation();
            $kept       = get_transient($key);
            if (is_array($kept) && isset($kept['slot'], $kept['generation'], $kept['open'], $kept['closed']) && $kept['slot'] === $slot && $kept['generation'] === $generation) {
                $open   = '' === $kept['open'] ? array() : array_flip(explode(',', $kept['open']));
                $closed = '' === $kept['closed'] ? array() : array_flip(explode(',', $kept['closed']));
            }
        }

        $unknown = array_keys(array_diff_key(array_flip($ids), $open, $closed));
        if (empty($unknown)) {
            return $open;
        }

        foreach (self::read_open_status($unknown, $now) as $id => $is_open) {
            if ($is_open) {
                $open[$id] = true;
            } else {
                $closed[$id] = true;
            }
        }
        if ($keep) {
            set_transient($key, array(
                'slot'       => $slot,
                'generation' => $generation,
                'open'       => implode(',', array_keys($open)),
                'closed'     => implode(',', array_keys($closed)),
            ), 5 * MINUTE_IN_SECONDS);
        }
        return $open;
    }

    /**
     * Open or closed for each listing, each on the business's own clock (its
     * time zone, else the site's; overnight ranges included).
     *
     * @since 3.1.12
     * @param int[] $ids Listing IDs.
     * @param int   $now Unix time, the same for all: so the local day and
     *                   minute are worked out once per time zone.
     * @return array Listing ID => bool.
     */
    private static function read_open_status($ids, $now) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // country, state, latitude, longitude and time_zone (DB 3.1) give
        // each business's own time zone (TURNKEYDIR_Timezone::for_listing()).
        $has_timezone  = class_exists('TURNKEYDIR_Timezone') && method_exists('TURNKEYDIR_Timezone', 'for_listing');
        $select_fields = 'id, working_hours, country, state, latitude, longitude'
            . ($has_timezone && method_exists('TURNKEYDIR_Timezone', 'has_column') && TURNKEYDIR_Timezone::has_column() ? ', time_zone' : '');
        $status = array_fill_keys($ids, false);

        // In batches, to keep memory low.
        foreach (array_chunk($ids, self::HOURS_BATCH) as $batch) {
            foreach ($wpdb->get_results("SELECT {$select_fields} FROM {$table_name} WHERE id IN (" . implode(',', array_map('intval', $batch)) . ')') as $business) {
                $status[(int) $business->id] = (bool) ($has_timezone
                    ? TURNKEYDIR_Hours::is_open_now($business->working_hours, $now, TURNKEYDIR_Timezone::for_listing($business))
                    : TURNKEYDIR_Hours::is_open_now($business->working_hours, $now));
            }
        }
        return $status;
    }
}

// Initialize the dynamic routing system
TURNKEYDIR_Dynamic_Routing::get_instance();
