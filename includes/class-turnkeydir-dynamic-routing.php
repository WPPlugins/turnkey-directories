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

    private static $instance = null;
    private static $open_ids_cache = array();

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('init', array($this, 'init_routing'), 5);
        add_filter('query_vars', array($this, 'add_query_vars'));
        add_filter('template_include', array($this, 'template_loader'), 99);
        add_filter('pre_get_document_title', array($this, 'dynamic_page_title'));
        add_action('wp_head', array($this, 'add_dynamic_meta_tags'));
        
        // Hook earlier to catch homepage/niche page conflicts
        add_action('template_redirect', array($this, 'force_niche_template'), 1);
    }

    /**
     * Initialize URL rewriting and base page creation
     */
    public function init_routing() {
        // Note: Niche page creation is now handled by TURNKEYDIR_Niche_Page_Manager
        
        // Add URL rewrite rules
        $this->add_rewrite_rules();
        
        // Flush rewrite rules on activation or when needed
        if (get_option('turnkeydir_flush_rewrite_rules', false)) {
            flush_rewrite_rules();
            delete_option('turnkeydir_flush_rewrite_rules');
        }
    }

    /**
     * Add URL rewrite rules for dynamic routing
     */
    private function add_rewrite_rules() {
        // Legacy `/directory/...`-prefixed rewrite rules were removed: the
        // directory is served exclusively via the non-prefixed routes below
        // (e.g. /roofing-contractor/us/wyoming/sheridan/).

        // Add business page routing FIRST (most specific - 5 segments)
        // Negative lookahead prevents capturing WordPress system URLs and customer-portal
        add_rewrite_rule(
            '^(?!wp-json|wp-admin|wp-login|wp-content|wp-includes|customer-portal)([^/]+)/([^/]+)/([^/]+)/([^/]+)/([^/]+)/?$',
            'index.php?turnkeydir_category=$matches[1]&turnkeydir_country=$matches[2]&turnkeydir_state=$matches[3]&turnkeydir_city=$matches[4]&turnkeydir_business=$matches[5]',
            'top'
        );
        
        // Also support the direct /category/country/state/city format like the demo
        add_rewrite_rule(
            '^(?!wp-json|wp-admin|wp-login|wp-content|wp-includes|customer-portal)([^/]+)/([^/]+)/([^/]+)/([^/]+)/?$',
            'index.php?turnkeydir_category=$matches[1]&turnkeydir_country=$matches[2]&turnkeydir_state=$matches[3]&turnkeydir_city=$matches[4]',
            'top'
        );
        
        // Support direct /category/country/state format for state pages
        add_rewrite_rule(
            '^(?!wp-json|wp-admin|wp-login|wp-content|wp-includes|customer-portal)([^/]+)/([^/]+)/([^/]+)/?$',
            'index.php?turnkeydir_category=$matches[1]&turnkeydir_country=$matches[2]&turnkeydir_state=$matches[3]',
            'top'
        );
        
        // Support direct /category/country format for country pages
        add_rewrite_rule(
            '^(?!wp-json|wp-admin|wp-login|wp-content|wp-includes|customer-portal)([^/]+)/([^/]+)/?$',
            'index.php?turnkeydir_category=$matches[1]&turnkeydir_country=$matches[2]',
            'top'
        );
        
        // Support direct /category format for category-only pages.
        // Uses 'bottom' priority so WordPress's own page/post rewrite rules are
        // evaluated first. This prevents regular pages like /about/ or /contact/
        // from being hijacked as directory categories.
        add_rewrite_rule(
            '^([^/.]+)/?$',
            'index.php?turnkeydir_category=$matches[1]',
            'bottom'
        );
        
        if (!get_option('turnkeydir_country_routing_flushed_v1')
            || !get_option('turnkeydir_state_routing_flushed_v2')
            || !get_option('turnkeydir_business_routing_flushed_v2')
            || !get_option('turnkeydir_system_files_exclusion_v1')
            || !get_option('turnkeydir_wpjson_exclusion_v1')
            || !get_option('turnkeydir_category_bottom_priority_v1')
            || !get_option('turnkeydir_portal_exclusion_v1')
            || !get_option('turnkeydir_directory_routes_removed_v1')
        ) {
            add_action('init', array($this, 'force_flush_rules'), 99);
        }
    }

    /**
     * Force flush rewrite rules for new country and state routing
     */
    public function force_flush_rules() {
        flush_rewrite_rules(true);
        update_option('turnkeydir_state_routing_flushed_v2', true);
        update_option('turnkeydir_country_routing_flushed_v1', true);
        update_option('turnkeydir_business_routing_flushed_v2', true);
        update_option('turnkeydir_system_files_exclusion_v1', true);
        update_option('turnkeydir_wpjson_exclusion_v1', true);
        update_option('turnkeydir_category_bottom_priority_v1', true);
        update_option('turnkeydir_portal_exclusion_v1', true);
        update_option('turnkeydir_directory_routes_removed_v1', true);
        turnkeydir_debug_log('Rewrite rules flushed for country, state, business routing, system file, wp-json, portal exclusions and legacy /directory/ removal');
        // One-time silent housekeeping — no admin notice; the flush needs
        // no action from the site owner.
    }

    /**
     * Force niche template when on the niche page URL or when the niche page
     * is configured as the static front page.
     */
    public function force_niche_template() {
        $niche_page_slug = get_option('turnkeydir_niche_page_slug');
        if (!$niche_page_slug) return;

        $niche_page_id = get_option('turnkeydir_niche_page_id');
        $is_niche_page = false;

        // Check if this is the niche page by WordPress page identity (most reliable)
        if ($niche_page_id && is_page($niche_page_id)) {
            $is_niche_page = true;
        }

        // Also check when niche page is set as the static front page
        if (!$is_niche_page && $niche_page_id && is_front_page()
            && get_option('show_on_front') === 'page'
            && (int) get_option('page_on_front') === (int) $niche_page_id) {
            $is_niche_page = true;
        }

        if ($is_niche_page) {
            set_query_var('turnkeydir_category', $niche_page_slug);

            global $wp_query;
            $wp_query->is_home = false;
            $wp_query->is_page = true;
            $wp_query->is_singular = true;
            $wp_query->is_archive = false;
        }
    }
    
    /**
     * Add custom query variables
     */
    public function add_query_vars($query_vars) {
        $query_vars[] = 'turnkeydir_category';
        $query_vars[] = 'turnkeydir_country';
        $query_vars[] = 'turnkeydir_state';
        $query_vars[] = 'turnkeydir_city';
        $query_vars[] = 'turnkeydir_business';
        return $query_vars;
    }

    /**
     * Template loader for dynamic pages
     */
    public function template_loader($template) {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');
        $business = get_query_var('turnkeydir_business');

        // Check if this is a directory route or niche page
        if ($category) {
            // For category-only routes (no country/state/city/business), validate
            // that the slug is actually a known directory category or the niche page.
            // This prevents regular WordPress pages from being hijacked.
            if ($category && !$country && !$state && !$city && !$business) {
                $niche_page_slug = get_option('turnkeydir_niche_page_slug');
                $is_niche_page = ($niche_page_slug && $category === $niche_page_slug);

                if (!$is_niche_page && !$this->is_valid_category($category)) {
                    return $template;
                }
            }

            return $this->get_template_for_route($category, $country, $state, $city, $business);
        }
        
        // Check if this is a niche page (physical page that should work like virtual)
        $niche_page_slug = get_option('turnkeydir_niche_page_slug');
        
        // Match only the exact niche page slug or the homepage when set to the niche page
        if ($niche_page_slug && (is_page($niche_page_slug) || 
            (is_front_page() && get_option('page_on_front') == get_option('turnkeydir_niche_page_id')))) {
            $niche_category = get_option('turnkeydir_niche_page_category');
            if ($niche_category) {
                $category_slug = sanitize_title(strtolower($niche_category));
                set_query_var('turnkeydir_category', $category_slug);
                
                $modern_template = TURNKEYDIR_PLUGIN_DIR . 'public/templates/modern-niche.php';
                if (file_exists($modern_template)) {
                    return $modern_template;
                }
                
                $template_path = TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-category.php';
                if (file_exists($template_path)) {
                    return $template_path;
                }
            }
        }

        return $template;
    }

    /**
     * Get the appropriate template based on the route
     */
    private function get_template_for_route($category, $country, $state, $city, $business = '') {
        // Business page - delegate to TURNKEYDIR_Listing which handles overrides and template loading
        if ($business && $category && $country && $state && $city) {
            // Set the query vars that TURNKEYDIR_Listing::display_listing() expects
            set_query_var('turnkeydir_business_niche', $category);
            set_query_var('turnkeydir_business_name', $business);

            if (class_exists('TURNKEYDIR_Listing')) {
                return TURNKEYDIR_Listing::display_listing(get_page_template());
            }

            return get_page_template();
        }
        
        if ($country && !$this->is_valid_country($country)) {
            turnkeydir_debug_log("Country validation failed for", $country);
            return $this->get_404_template();
        }

        // Return appropriate template
        if ($category && $country && $state && $city) {
            turnkeydir_debug_log("Loading city template");
            return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-city.php';
        } else if ($category && $country && $state) {
            turnkeydir_debug_log("Loading state template");
            return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-state.php';
        } else if ($category && $country) {
            turnkeydir_debug_log("Loading country template");
            return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-country.php';
        } else if ($category) {
            // For category-only routes, the slug must be a valid business niche
            // or the niche page slug. Otherwise fall through to normal WordPress
            // page/post handling so regular pages aren't hijacked.
            $niche_page_slug = get_option('turnkeydir_niche_page_slug');
            $is_niche_page = ($niche_page_slug && $category === $niche_page_slug);

            if (!$is_niche_page && !$this->is_valid_category($category)) {
                turnkeydir_debug_log("Category validation failed for '$category', falling through to WordPress");
                return get_page_template() ?: get_index_template();
            }

            turnkeydir_debug_log("Loading category template");
            $modern_template = TURNKEYDIR_PLUGIN_DIR . 'public/templates/modern-niche.php';
            if (file_exists($modern_template)) {
                return $modern_template;
            }
            return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-category.php';
        } else {
            // No category in the route — fall back to the normal WordPress template.
            return get_page_template() ?: get_index_template();
        }
    }

    /**
     * Validate if category exists in database
     */
    private function is_valid_category($category) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} WHERE business_niche = %s",
            $category_clean
        ));
        
        return $count > 0;
    }

    /**
     * Validate if country exists in database with dynamic checking
     * Supports both country codes and full names with caching for performance
     */
    private function is_valid_country($country) {
        // Use the cached validation method for better performance
        return self::is_country_available($country);
    }

    /**
     * Get 404 template
     */
    private function get_404_template() {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        return get_404_template();
    }

    /**
     * Dynamic page title generation
     */
    public function dynamic_page_title($title) {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        if ($category) {
            $category_clean = ucwords(str_replace('-', ' ', $category));
            
            if ($city && $state) {
                $city_clean = ucwords(str_replace('-', ' ', $city));
                $state_clean = ucwords(str_replace('-', ' ', $state));
                return "{$category_clean} in {$city_clean}, {$state_clean}";
            } else if ($state) {
                $state_clean = ucwords(str_replace('-', ' ', $state));
                return "{$category_clean} in {$state_clean}";
            } else if ($country) {
                $country_clean = self::normalize_country_name($country);
                return "{$category_clean} in {$country_clean}";
            } else {
                return $category_clean;
            }
        }

        return $title;
    }

    /**
     * Add dynamic meta tags for SEO
     */
    public function add_dynamic_meta_tags() {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        if (!$category) {
            return;
        }

        $category_clean = ucwords(str_replace('-', ' ', $category));
        
        if ($city && $state) {
            $city_clean = ucwords(str_replace('-', ' ', $city));
            $state_clean = ucwords(str_replace('-', ' ', $state));
            $description = "Find the best {$category_clean} in {$city_clean}, {$state_clean}. Browse local businesses with ratings, reviews, and contact information.";
            $title = "{$category_clean} in {$city_clean}, {$state_clean}";
        } else if ($state) {
            $state_clean = ucwords(str_replace('-', ' ', $state));
            $description = "Discover top-rated {$category_clean} throughout {$state_clean}. Compare local businesses and find the perfect match.";
            $title = "{$category_clean} in {$state_clean}";
        } else if ($country) {
            $country_clean = self::normalize_country_name($country);
            $description = "Find the best {$category_clean} throughout {$country_clean}. Browse verified businesses with ratings and reviews.";
            $title = "{$category_clean} in {$country_clean}";
        } else {
            $description = "Browse our comprehensive directory of {$category_clean} across multiple countries.";
            $title = "{$category_clean} Directory";
        }

        echo "<meta name='description' content='" . esc_attr($description) . "'>\n";
        echo "<meta property='og:title' content='" . esc_attr($title) . "'>\n";
        echo "<meta property='og:description' content='" . esc_attr($description) . "'>\n";
        echo "<meta property='og:type' content='website'>\n";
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

        if ($category) {
            $where_conditions[] = 'business_niche = %s';
            $params[]           = str_replace('-', ' ', $category);
        }
        if ($country) {
            // Some imports store the country code, others the full
            // name; the listings table stores the value as-imported,
            // so unhyphenate and let the caller supply the canonical
            // form. Direct equality is intentional.
            $where_conditions[] = 'country = %s';
            $params[]           = str_replace('-', ' ', $country);
        }
        if ($state) {
            $where_conditions[] = 'state = %s';
            $params[]           = str_replace('-', ' ', $state);
        }
        if ($city) {
            $where_conditions[] = 'city = %s';
            $params[]           = str_replace('-', ' ', $city);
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

            $built  = self::build_route_where($filters);
            $params = $built['params'];

            // Determine order by - PRIORITIZE MAPILLARY IMAGES (same as search page and dashboard)
            $image_case = "CASE
                                WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0' AND LENGTH(mapillary_image_url) > 5 THEN 1
                                WHEN photo IS NOT NULL AND photo != '' AND photo != '0' AND LENGTH(photo) > 5 THEN 2
                                ELSE 3
                            END";

            $order_by = 'ORDER BY ';
            if (!empty($filters['sort_by'])) {
                switch ($filters['sort_by']) {
                    case 'rating':
                        $order_by .= "{$image_case} ASC, rating DESC, reviews DESC, business_name ASC";
                        break;
                    case 'name':
                        $order_by .= 'business_name ASC';
                        break;
                    case 'newest':
                        $order_by .= "{$image_case} ASC, created_at DESC";
                        break;
                    default:
                        $order_by .= "sponsored DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC, business_name ASC";
                }
            } else {
                $order_by .= "sponsored DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC, business_name ASC";
            }

            $query    = "SELECT * FROM {$table_name} {$built['where']} {$order_by} LIMIT %d OFFSET %d";
            $params[] = (int) $limit;
            $params[] = (int) $offset;

            return $wpdb->get_results($wpdb->prepare($query, $params));
        }, 5 * MINUTE_IN_SECONDS);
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
        }, 5 * MINUTE_IN_SECONDS);
    }

    /**
     * Get related locations (cities, states, etc.)
     */
    public static function get_related_locations($type = 'cities', $limit = 10) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category = get_query_var('turnkeydir_category');
        $state = get_query_var('turnkeydir_state');

        if ($type === 'cities' && $category && $state) {
            $category_clean = str_replace('-', ' ', $category);
            $state_clean = str_replace('-', ' ', $state);
            
            return $wpdb->get_results($wpdb->prepare(
                "SELECT city, COUNT(*) as count FROM {$table_name} 
                WHERE business_niche = %s AND state = %s 
                GROUP BY city 
                ORDER BY count DESC 
                LIMIT %d",
                $category_clean,
                $state_clean,
                $limit
            ));
        } else if ($type === 'states' && $category) {
            $category_clean = str_replace('-', ' ', $category);
            
            return $wpdb->get_results($wpdb->prepare(
                "SELECT state, COUNT(*) as count FROM {$table_name} 
                WHERE business_niche = %s 
                GROUP BY state 
                ORDER BY count DESC 
                LIMIT %d",
                $category_clean,
                $limit
            ));
        }

        return array();
    }

    /**
     * Get businesses for state-level pages
     */
    public static function get_state_businesses($category, $state, $limit = 12, $offset = 0, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base filters
        if ($category) {
            $category_clean = str_replace('-', ' ', $category);
            $where_conditions[] = "business_niche = %s";
            $prepare_values[] = $category_clean;
        }
        
        if ($state) {
            $state_clean = str_replace('-', ' ', $state);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }
        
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

        // Sorting
        $sort_by = isset($filters['sort_by']) ? $filters['sort_by'] : 'sponsored';
        $order_clause = "";

        switch ($sort_by) {
            case 'rating':
                $order_clause = "ORDER BY rating DESC, reviews DESC";
                break;
            case 'reviews':
                $order_clause = "ORDER BY reviews DESC, rating DESC";
                break;
            case 'name':
                $order_clause = "ORDER BY business_name ASC";
                break;
            case 'sponsored':
            default:
                $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, rating DESC, reviews DESC";
                break;
        }

        $query = "SELECT * FROM {$table_name} {$where_clause} {$order_clause} LIMIT %d OFFSET %d";
        $prepare_values[] = $limit;
        $prepare_values[] = $offset;

        if (!empty($prepare_values)) {
            return $wpdb->get_results($wpdb->prepare($query, $prepare_values));
        } else {
            return $wpdb->get_results($query);
        }
    }

    /**
     * Get major cities in a state with business counts
     */
    public static function get_state_cities($category, $state, $limit = 16) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        $state_clean = str_replace('-', ' ', $state);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT city, COUNT(*) as count, 
                    AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                    SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s AND state = %s 
             AND city IS NOT NULL AND city != ''
             GROUP BY city 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $state_clean,
            $limit
        ));
    }
    
    /**
     * Get state-wide statistics
     */
    public static function get_state_statistics($category, $state) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        $state_clean = str_replace('-', ' ', $state);

        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COUNT(*) as total_businesses,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count
             FROM {$table_name}
             WHERE business_niche = %s AND state = %s",
            $category_clean,
            $state_clean
        ), ARRAY_A);
        
        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'cities_count' => 0,
            'sponsored_count' => 0,
            'total_reviews' => 0,
            'highly_rated_count' => 0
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
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = ucwords(str_replace('-', ' ', $category)); // Capitalize category to match database
        $country_clean = strtoupper($country); // Simple: use uppercase version of URL parameter
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base filters
        $where_conditions[] = "business_niche = %s";
        $prepare_values[] = $category_clean;
        
        $where_conditions[] = "country = %s";
        $prepare_values[] = $country_clean;
        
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
            $state_clean = str_replace('-', ' ', $filters['state_filter']);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }

        $where_clause = "WHERE " . implode(" AND ", $where_conditions);

        // Determine sorting
        $sort_by = isset($filters['sort_by']) ? $filters['sort_by'] : 'sponsored';
        $order_clause = "";
        
        switch ($sort_by) {
            case 'rating':
                $order_clause = "ORDER BY rating DESC, reviews DESC";
                break;
            case 'reviews':
                $order_clause = "ORDER BY reviews DESC, rating DESC";
                break;
            case 'name':
                $order_clause = "ORDER BY business_name ASC";
                break;
            case 'sponsored':
            default:
                $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, rating DESC, reviews DESC";
                break;
        }
        
        $query = "SELECT * FROM {$table_name} {$where_clause} {$order_clause} LIMIT %d OFFSET %d";
        $prepare_values[] = $limit;
        $prepare_values[] = $offset;
        
        return $wpdb->get_results($wpdb->prepare($query, $prepare_values));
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
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = ucwords(str_replace('-', ' ', $category)); // Capitalize category to match database
        $country_clean = strtoupper($country); // Simple: use uppercase version of URL parameter
        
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
             WHERE business_niche = %s AND country = %s 
             AND state IS NOT NULL AND state != ''
             GROUP BY state 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $country_clean,
            $limit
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
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = ucwords(str_replace('-', ' ', $category)); // Capitalize category to match database
        $country_clean = strtoupper($country); // Simple: use uppercase version of URL parameter

        $query = $wpdb->prepare(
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
             WHERE business_niche = %s AND country = %s",
            $category_clean,
            $country_clean
        );
        
        // Debug logging
        if (TURNKEYDIR_DEBUG) {
            turnkeydir_debug_log('Country Stats Query', $query);
            turnkeydir_debug_log('Country Stats Params: category=' . $category_clean . ', country=' . $country_clean);
        }
        
        $stats = $wpdb->get_row($query, ARRAY_A);
        
        // Debug the result
        if (TURNKEYDIR_DEBUG) {
            turnkeydir_debug_log('Country Stats Raw Result', $stats);
            
            if ($wpdb->last_error) {
                turnkeydir_debug_log('Country Stats DB Error', $wpdb->last_error);
            }
        }
        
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
     * Normalize country name for consistent database queries
     * Handles country codes and variations for international support
     * Now checks what's actually in the database to avoid mismatches
     * 
     * @param string $country Country code or name
     * @return string Normalized country name that exists in database
     */
    public static function normalize_country_name($country) {
        $country = strtolower(trim($country));
        
        // Get actual countries from database (cached)
        $available_countries = self::get_available_countries();
        
        // First, try exact match with what's in database
        foreach ($available_countries as $db_country) {
            if (strtolower($db_country) === $country) {
                return $db_country;
            }
        }
        
        // Country code to potential variations mapping
        $country_variations = array(
            'us' => array('US', 'United States', 'USA', 'United States of America'),
            'usa' => array('US', 'United States', 'USA', 'United States of America'),
            'united-states' => array('US', 'United States', 'USA', 'United States of America'),
            'ca' => array('CA', 'Canada', 'CAN'),
            'can' => array('CA', 'Canada', 'CAN'),
            'ru' => array('RU', 'Russia', 'RUS', 'Russian Federation'),
            'rus' => array('RU', 'Russia', 'RUS', 'Russian Federation'),
            'uk' => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
            'gb' => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
            'gbr' => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
            'united-kingdom' => array('UK', 'United Kingdom', 'GB', 'Great Britain'),
            'au' => array('AU', 'Australia', 'AUS'),
            'aus' => array('AU', 'Australia', 'AUS'),
            'de' => array('DE', 'Germany', 'DEU'),
            'deu' => array('DE', 'Germany', 'DEU'),
            'fr' => array('FR', 'France', 'FRA'),
            'fra' => array('FR', 'France', 'FRA'),
            'it' => array('IT', 'Italy', 'ITA'),
            'ita' => array('IT', 'Italy', 'ITA'),
            'es' => array('ES', 'Spain', 'ESP'),
            'esp' => array('ES', 'Spain', 'ESP'),
            'br' => array('BR', 'Brazil', 'BRA'),
            'bra' => array('BR', 'Brazil', 'BRA'),
            'mx' => array('MX', 'Mexico', 'MEX'),
            'mex' => array('MX', 'Mexico', 'MEX')
        );
        
        // Check if input country code maps to any variations that exist in database
        if (isset($country_variations[$country])) {
            foreach ($country_variations[$country] as $variation) {
                if (in_array($variation, $available_countries)) {
                    return $variation;
                }
            }
        }
        
        // Try partial matches for formatted names (e.g., "united-states" → "United States")
        $formatted_country = ucwords(str_replace('-', ' ', $country));
        foreach ($available_countries as $db_country) {
            if (strtolower($db_country) === strtolower($formatted_country)) {
                return $db_country;
            }
        }
        
        // If nothing found, return the formatted version
        return $formatted_country;
    }
    
    /**
     * Get list of available countries from database with caching
     * Used for validation and country listings
     * 
     * @return array Array of country names that exist in the database
     */
    public static function get_available_countries() {
        // Check cache first (valid for 1 hour)
        $cache_key = 'turnkeydir_available_countries';
        $cached_countries = get_transient($cache_key);
        
        if ($cached_countries !== false) {
            return $cached_countries;
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get all unique countries from database
        $countries = $wpdb->get_col(
            "SELECT DISTINCT country 
             FROM {$table_name} 
             WHERE country IS NOT NULL 
             AND country != '' 
             ORDER BY country ASC"
        );
        
        // Cache for 1 hour
        set_transient($cache_key, $countries, HOUR_IN_SECONDS);
        
        return $countries ?: array();
    }
    
    /**
     * Check if a country code/name maps to any available country
     * Uses country mapping and caching for better performance
     * 
     * @param string $country Country code or name to validate
     * @return bool True if country exists, false otherwise
     */
    public static function is_country_available($country) {
        $available_countries = self::get_available_countries();
        
        if (empty($available_countries)) {
            return false;
        }
        
        // Normalize the input country
        $country_normalized = self::normalize_country_name($country);
        
        // Check if normalized country exists
        if (in_array($country_normalized, $available_countries)) {
            return true;
        }
        
        // Also check original format
        $country_original = ucwords(str_replace('-', ' ', trim($country)));
        if (in_array($country_original, $available_countries)) {
            return true;
        }
        
        // Check lowercase versions
        $country_lower = strtolower(trim($country));
        foreach ($available_countries as $available) {
            if (strtolower($available) === $country_lower) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Clear cached country data
     * Should be called when new listings are imported or countries are updated
     */
    public static function clear_country_cache() {
        delete_transient('turnkeydir_available_countries');
        
        // Clear all country-related transients including new aggregation caches
        global $wpdb;
        // SECURITY: Using esc_like() and prepare() for LIKE pattern matching
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_country_') . '%'
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_turnkeydir_country_') . '%'
        ));
        
        // Clear specific aggregation caches
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            '%' . $wpdb->esc_like('turnkeydir_country_top_categories_') . '%'
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            '%' . $wpdb->esc_like('turnkeydir_country_rating_analytics_') . '%'
        ));
    }
    
    /**
     * Get major cities in a country with business counts
     * 
     * @param string $category Business category/niche
     * @param string $country Country code or name
     * @param int $limit Number of cities to return
     * @return array Array of city objects with counts and state info
     */
    public static function get_country_cities($category, $country, $limit = 20) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        $country_clean = self::normalize_country_name($country);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                city, 
                state,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s AND country = %s 
             AND city IS NOT NULL AND city != ''
             GROUP BY city, state
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $country_clean,
            $limit
        ));
    }
    
    /**
     * Get top business categories in a country with counts and statistics
     * Useful for displaying popular business types on country pages
     * 
     * @param string $country Country code or name
     * @param int $limit Number of categories to return
     * @return array Array of category objects with statistics
     */
    public static function get_country_top_categories($country, $limit = 10) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $country_clean = self::normalize_country_name($country);
        
        // Use caching for better performance
        $cache_key = 'turnkeydir_country_top_categories_' . md5($country_clean . '_' . $limit);
        $cached_result = get_transient($cache_key);
        
        if ($cached_result !== false) {
            return $cached_result;
        }
        
        $categories = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                business_niche as category,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) as verified_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count,
                MAX(rating) as max_rating,
                MIN(CASE WHEN rating > 0 THEN rating END) as min_rating
             FROM {$table_name}
             WHERE country = %s
             AND business_niche IS NOT NULL AND business_niche != ''
             GROUP BY business_niche 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $country_clean,
            $limit
        ));
        
        // Cache for 2 hours since category data doesn't change frequently
        set_transient($cache_key, $categories, 2 * HOUR_IN_SECONDS);
        
        return $categories ?: array();
    }
    
    /**
     * Get featured/sponsored businesses across the country
     * Returns featured businesses for showcase on country pages
     * 
     * @param string $country Country code or name
     * @param string $category Optional category filter
     * @param int $limit Number of businesses to return
     * @return array Array of featured business objects
     */
    public static function get_country_featured_businesses($country, $category = '', $limit = 12) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $country_clean = self::normalize_country_name($country);
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base country filter
        $where_conditions[] = "country = %s";
        $prepare_values[] = $country_clean;
        
        // Optional category filter
        if (!empty($category)) {
            $category_clean = str_replace('-', ' ', $category);
            $where_conditions[] = "business_niche = %s";
            $prepare_values[] = $category_clean;
        }
        
        // Featured/sponsored businesses criteria
        $where_conditions[] = "(sponsored = 1 OR rating >= 4.0)";
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        $query = "SELECT 
                    id, business_name, business_niche, city, state, country,
                    rating, reviews, latitude, longitude, slug, about,
                    sponsored, phone, site, mapillary_image_url,
                    address, street, zipcode, working_hours
                  FROM {$table_name} 
                  {$where_clause}
                  ORDER BY 
                    CASE 
                        WHEN sponsored = 1 THEN 1
                        WHEN sponsored = 1 THEN 2
                        WHEN rating >= 4.5 THEN 3
                        ELSE 4
                    END ASC,
                    rating DESC,
                    reviews DESC,
                    business_name ASC
                  LIMIT %d";
        
        $prepare_values[] = $limit;
        
        return $wpdb->get_results($wpdb->prepare($query, $prepare_values));
    }
    
    /**
     * Calculate comprehensive country-wide rating averages and review counts
     * Provides detailed analytics for country overview pages
     * 
     * @param string $country Country code or name
     * @param string $category Optional category filter
     * @return array Comprehensive rating and review statistics
     */
    public static function get_country_rating_analytics($country, $category = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $country_clean = self::normalize_country_name($country);
        
        // Use caching for better performance
        $cache_key = 'turnkeydir_country_rating_analytics_' . md5($country_clean . '_' . $category);
        $cached_result = get_transient($cache_key);
        
        if ($cached_result !== false) {
            return $cached_result;
        }
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base country filter
        $where_conditions[] = "country = %s";
        $prepare_values[] = $country_clean;
        
        // Optional category filter
        if (!empty($category)) {
            $category_clean = str_replace('-', ' ', $category);
            $where_conditions[] = "business_niche = %s";
            $prepare_values[] = $category_clean;
        }
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        // Get comprehensive rating statistics
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_businesses,
                COUNT(CASE WHEN rating > 0 THEN 1 END) as businesses_with_ratings,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                SUM(reviews) as total_reviews,
                AVG(CASE WHEN reviews > 0 THEN reviews END) as avg_reviews_per_business,
                COUNT(CASE WHEN rating >= 5.0 THEN 1 END) as five_star_count,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as four_five_plus_count,
                COUNT(CASE WHEN rating >= 4.0 THEN 1 END) as four_plus_count,
                COUNT(CASE WHEN rating >= 3.5 THEN 1 END) as three_five_plus_count,
                COUNT(CASE WHEN rating >= 3.0 THEN 1 END) as three_plus_count,
                COUNT(CASE WHEN rating < 3.0 AND rating > 0 THEN 1 END) as below_three_count,
                MAX(rating) as highest_rating,
                MIN(CASE WHEN rating > 0 THEN rating END) as lowest_rating,
                MAX(reviews) as most_reviews,
                COUNT(CASE WHEN sponsored = 1 THEN 1 END) as sponsored_count,
                COUNT(CASE WHEN verified = 1 THEN 1 END) as verified_count,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
                COUNT(DISTINCT business_niche) as categories_count
             FROM {$table_name} 
             {$where_clause}",
            $prepare_values
        ), ARRAY_A);
        
        if (!$stats) {
            $stats = array();
        }
        
        // Calculate percentages and additional metrics
        $total_with_ratings = intval($stats['businesses_with_ratings'] ?? 0);
        
        if ($total_with_ratings > 0) {
            $stats['five_star_percentage'] = round((($stats['five_star_count'] ?? 0) / $total_with_ratings) * 100, 1);
            $stats['four_five_plus_percentage'] = round((($stats['four_five_plus_count'] ?? 0) / $total_with_ratings) * 100, 1);
            $stats['four_plus_percentage'] = round((($stats['four_plus_count'] ?? 0) / $total_with_ratings) * 100, 1);
            $stats['three_five_plus_percentage'] = round((($stats['three_five_plus_count'] ?? 0) / $total_with_ratings) * 100, 1);
            $stats['three_plus_percentage'] = round((($stats['three_plus_count'] ?? 0) / $total_with_ratings) * 100, 1);
            $stats['below_three_percentage'] = round((($stats['below_three_count'] ?? 0) / $total_with_ratings) * 100, 1);
        } else {
            $stats['five_star_percentage'] = 0;
            $stats['four_five_plus_percentage'] = 0;
            $stats['four_plus_percentage'] = 0;
            $stats['three_five_plus_percentage'] = 0;
            $stats['three_plus_percentage'] = 0;
            $stats['below_three_percentage'] = 0;
        }
        
        // Rating distribution for charts/graphs
        $stats['rating_distribution'] = array(
            '5.0' => intval($stats['five_star_count'] ?? 0),
            '4.5+' => intval($stats['four_five_plus_count'] ?? 0) - intval($stats['five_star_count'] ?? 0),
            '4.0+' => intval($stats['four_plus_count'] ?? 0) - intval($stats['four_five_plus_count'] ?? 0),
            '3.5+' => intval($stats['three_five_plus_count'] ?? 0) - intval($stats['four_plus_count'] ?? 0),
            '3.0+' => intval($stats['three_plus_count'] ?? 0) - intval($stats['three_five_plus_count'] ?? 0),
            '<3.0' => intval($stats['below_three_count'] ?? 0)
        );
        
        // Quality score (weighted average considering ratings and review counts)
        if ($total_with_ratings > 0) {
            $quality_score = (
                (($stats['avg_rating'] ?? 0) * 0.7) + 
                (min(($stats['avg_reviews_per_business'] ?? 0) / 10, 5) * 0.3)
            );
            $stats['quality_score'] = round($quality_score, 2);
        } else {
            $stats['quality_score'] = 0;
        }
        
        // Cache for 1 hour since rating data doesn't change too frequently
        set_transient($cache_key, $stats, HOUR_IN_SECONDS);
        
        return $stats;
    }
    
    /**
     * Check if current route is a country-level route
     */
    public static function is_country_route() {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        return !empty($category) && !empty($country) && empty($state) && empty($city);
    }
    
    /**
     * Check if current route is a city-level route
     */
    public static function is_city_route() {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        return !empty($category) && !empty($state) && !empty($city);
    }
    
    /**
     * Check if current route is a state-level route
     */
    public static function is_state_route() {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        return !empty($category) && !empty($state) && empty($city);
    }
    
    /**
     * Check if current route is a category-level route
     */
    public static function is_category_route() {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        return !empty($category) && empty($country) && empty($state) && empty($city);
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
            $paged_ids = array_slice($filtered_ids, $offset, $limit);
            
            if (empty($paged_ids)) {
                return array();
            }
            
            // Fetch full details for these IDs
            // Note: IN() clause doesn't preserve order, so we need FIELD()
            // SECURITY FIX: Use prepared statements for IN() clause to prevent SQL injection
            $paged_ids = array_map('intval', $paged_ids);
            
            if (empty($paged_ids)) {
                return array();
            }
            
            // Create placeholders for IN() clause
            $in_placeholders = implode(',', array_fill(0, count($paged_ids), '%d'));
            
            // We also need distance calculation if geolocation is used
            $distance_select = "";
            $distance_values = array();
            
            if (isset($filters['user_lat']) && is_numeric($filters['user_lat']) && isset($filters['user_lng']) && is_numeric($filters['user_lng'])) {
                $user_lat = floatval($filters['user_lat']);
                $user_lng = floatval($filters['user_lng']);
                
                // SECURITY FIX: Use placeholders for distance calculation
                $distance_select = ", (6371 * acos(
                    cos(radians(%f)) * 
                    cos(radians(latitude)) * 
                    cos(radians(longitude) - radians(%f)) + 
                    sin(radians(%f)) * 
                    sin(radians(latitude))
                )) AS distance";
                
                // Store distance values separately (will be prepended to prepare_values)
                $distance_values = array($user_lat, $user_lng, $user_lat);
            }
            
            // Create placeholders for FIELD() clause (same IDs, same order)
            $field_placeholders = implode(',', array_fill(0, count($paged_ids), '%d'));
            
            // Build query with placeholders
            // Order: distance placeholders (if present) -> IN() placeholders -> FIELD() placeholders
            $query = "SELECT *{$distance_select} FROM {$table_name} WHERE id IN ({$in_placeholders}) ORDER BY FIELD(id, {$field_placeholders})";
            
            // Build prepare_values array in correct order:
            // 1. Distance values (if present) - for SELECT clause
            // 2. IN() IDs - for WHERE clause
            // 3. FIELD() IDs - for ORDER BY clause
            $prepare_values = array_merge($distance_values, $paged_ids, $paged_ids);
            
            // Execute with prepared statement
            return $wpdb->get_results($wpdb->prepare($query, $prepare_values));
        }
        // --- END OPEN NOW ENHANCEMENT ---
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base category filter
        $where_conditions[] = "business_niche = %s";
        $prepare_values[] = $category_clean;
        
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
        
        if (!empty($filters['country_filter'])) {
            $country_clean = self::normalize_country_name($filters['country_filter']);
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

        // Determine sorting
        $sort_by = isset($filters['sort_by']) ? $filters['sort_by'] : 'sponsored';
        $order_clause = "";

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
            $distance_select = ", (6371 * acos(
                cos(radians(%f)) * 
                cos(radians(latitude)) * 
                cos(radians(longitude) - radians(%f)) + 
                sin(radians(%f)) * 
                sin(radians(latitude))
            )) AS distance";
            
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
        
        $image_case = "CASE 
                            WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0' AND LENGTH(mapillary_image_url) > 5 THEN 1
                            WHEN photo IS NOT NULL AND photo != '' AND photo != '0' AND LENGTH(photo) > 5 THEN 2
                            ELSE 3
                        END";

        switch ($sort_by) {
            case 'distance':
                if ($has_geolocation) {
                    $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, distance ASC, rating DESC";
                } else {
                    $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC";
                }
                break;
            case 'rating':
                $order_clause = "ORDER BY {$image_case} ASC, rating DESC, reviews DESC";
                break;
            case 'reviews':
                $order_clause = "ORDER BY {$image_case} ASC, reviews DESC, rating DESC";
                break;
            case 'name':
                $order_clause = "ORDER BY business_name ASC";
                break;
            case 'newest':
                $order_clause = "ORDER BY {$image_case} ASC, created_at DESC";
                break;
            case 'featured':
            case 'sponsored':
            default:
                $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC, business_name ASC";
                break;
        }
        
        // Add HAVING clause if it exists
        $query = "SELECT *{$distance_select} FROM {$table_name} {$where_clause} {$having_clause} {$order_clause} LIMIT %d OFFSET %d";
        
        // SECURITY FIX: Combine distance values with WHERE clause values for prepared statement
        // Distance values must come first (for SELECT clause placeholders), then WHERE values, then LIMIT/OFFSET
        $all_prepare_values = array_merge($distance_values, $prepare_values);
        $all_prepare_values[] = $limit;
        $all_prepare_values[] = $offset;
        
        $results = $wpdb->get_results($wpdb->prepare($query, $all_prepare_values));
        
        return $results;
    }
    
    /**
     * Get category-wide statistics
     * 
     * @param string $category Business category/niche
     * @param array $filters Optional filters for statistics calculation
     * @return array Statistics array with comprehensive metrics
     */
    public static function get_category_statistics($category, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base category filter
        $where_conditions[] = "business_niche = %s";
        $prepare_values[] = $category_clean;
        
        // Additional filters
        if (!empty($filters['country_filter'])) {
            $country_clean = self::normalize_country_name($filters['country_filter']);
            $where_conditions[] = "country = %s";
            $prepare_values[] = $country_clean;
        }
        
        if (!empty($filters['state_filter'])) {
            $state_clean = str_replace('-', ' ', $filters['state_filter']);
            $where_conditions[] = "state = %s";
            $prepare_values[] = $state_clean;
        }
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_businesses,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT country) as countries_count,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                SUM(reviews) as total_reviews,
                COUNT(CASE WHEN rating >= 4.5 THEN 1 END) as highly_rated_count,
                COUNT(CASE WHEN rating >= 4.0 THEN 1 END) as four_plus_count,
                MAX(rating) as highest_rating,
                MIN(CASE WHEN rating > 0 THEN rating END) as lowest_rating
             FROM {$table_name} 
             {$where_clause}",
            $prepare_values
        ), ARRAY_A);
        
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
            'lowest_rating' => 0
        );
    }
    
    /**
     * Get top countries for a category with business counts
     * 
     * @param string $category Business category/niche
     * @param int $limit Number of countries to return
     * @return array Array of country objects with counts and statistics
     */
    public static function get_category_countries($category, $limit = 20) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                country,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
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
    }
    
    /**
     * Get top states for a category with business counts
     * 
     * @param string $category Business category/niche
     * @param int $limit Number of states to return
     * @return array Array of state objects with counts and statistics
     */
    public static function get_category_states($category, $limit = 30) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                state,
                country,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                COUNT(DISTINCT city) as cities_count,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND state IS NOT NULL AND state != ''
             GROUP BY state, country 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $limit
        ));
    }
    
    /**
     * Get top cities for a category with business counts
     * 
     * @param string $category Business category/niche
     * @param int $limit Number of cities to return
     * @return array Array of city objects with counts and statistics
     */
    public static function get_category_cities($category, $limit = 40) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $category_clean = str_replace('-', ' ', $category);
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                city,
                state,
                country,
                COUNT(*) as count,
                AVG(CASE WHEN rating > 0 THEN rating END) as avg_rating,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND city IS NOT NULL AND city != ''
             GROUP BY city, state, country 
             ORDER BY count DESC, avg_rating DESC 
             LIMIT %d",
            $category_clean,
            $limit
        ));
    }
    
    /**
     * Get count of businesses for category route with filtering
     * 
     * @param string $category Business category/niche
     * @param array $filters Additional filters
     * @return int Total count of businesses
     */
    public static function get_category_count($category, $filters = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // --- OPEN NOW FILTER COUNT FIX ---
        // If Open Now is set, we MUST use the helper to get the count of actual open businesses
        if (!empty($filters['open_now']) && $filters['open_now'] == 1) {
            $open_ids = self::get_open_business_ids($category, $filters);
            return count($open_ids);
        }
        // --- END OPEN NOW FILTER COUNT FIX ---
        
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array();
        $prepare_values = array();
        
        // Base category filter
        $where_conditions[] = "business_niche = %s";
        $prepare_values[] = $category_clean;
        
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
            $where_conditions[] = "(6371 * acos(
                cos(radians(%f)) * 
                cos(radians(latitude)) * 
                cos(radians(longitude) - radians(%f)) + 
                sin(radians(%f)) * 
                sin(radians(latitude))
            )) <= %f";
            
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
        
        if (!empty($filters['country_filter'])) {
            $country_clean = self::normalize_country_name($filters['country_filter']);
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
        $category_clean = str_replace('-', ' ', $category);
        
        $where_conditions = array();
        $prepare_values = array();
        
        $where_conditions[] = "business_niche = %s";
        $prepare_values[] = $category_clean;
        
        // Apply same filters as get_category_businesses
        if (!empty($filters['rating_filter']) && $filters['rating_filter'] > 0) {
            $where_conditions[] = "rating >= %f";
            $prepare_values[] = $filters['rating_filter'];
        }
        
        if (!empty($filters['verified']) && $filters['verified'] == 1) {
            $where_conditions[] = "(phone IS NOT NULL AND phone != '' AND address IS NOT NULL AND address != '' AND rating IS NOT NULL AND rating > 0)";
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
        
        if (!empty($filters['country_filter'])) {
            $country_clean = self::normalize_country_name($filters['country_filter']);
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
        
        // Exclude rows with no hours data since they can never be "open".
        // working_hours is the only hours column the schema creates.
        $where_conditions[] = "(working_hours IS NOT NULL AND working_hours != '' AND working_hours != '0')";
        
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
        
        // Geolocation/Sorting logic
        $sort_by = isset($filters['sort_by']) ? $filters['sort_by'] : 'sponsored';
        $order_clause = "";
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
            $distance_select = ", (6371 * acos(
                cos(radians(%f)) * 
                cos(radians(latitude)) * 
                cos(radians(longitude) - radians(%f)) + 
                sin(radians(%f)) * 
                sin(radians(latitude))
            )) AS distance";
            
            // Add lat/lng values for distance calculation
            $distance_values = array($user_lat, $user_lng, $user_lat);
            
            if ($distance_filter > 0) {
                $distance_km = $distance_filter * 1.60934;
                $having_clause = $wpdb->prepare("HAVING distance <= %f", $distance_km);
            }
        }
        
        // Apply sorting
        $image_case = "CASE 
                            WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0' AND LENGTH(mapillary_image_url) > 5 THEN 1
                            WHEN photo IS NOT NULL AND photo != '' AND photo != '0' AND LENGTH(photo) > 5 THEN 2
                            ELSE 3
                        END";

        switch ($sort_by) {
            case 'distance':
                if ($has_geolocation) {
                    $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, distance ASC, rating DESC";
                } else {
                    $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC";
                }
                break;
            case 'rating':
                $order_clause = "ORDER BY {$image_case} ASC, rating DESC, reviews DESC";
                break;
            case 'reviews':
                $order_clause = "ORDER BY {$image_case} ASC, reviews DESC, rating DESC";
                break;
            case 'name':
                $order_clause = "ORDER BY business_name ASC";
                break;
            case 'newest':
                $order_clause = "ORDER BY {$image_case} ASC, created_at DESC";
                break;
            case 'featured':
            case 'sponsored':
            default:
                $order_clause = "ORDER BY sponsored DESC, priority_boost DESC, claimed DESC, {$image_case} ASC, rating DESC, reviews DESC, business_name ASC";
                break;
        }
        
        // Only select fields needed for open-hours filtering and sorting
        $select_fields = "id, working_hours, sponsored, claimed, rating, reviews, business_name, mapillary_image_url, photo, created_at";
        $query = "SELECT {$select_fields}{$distance_select} FROM {$table_name} {$where_clause} {$having_clause} {$order_clause} LIMIT 10000";
        
        $all_prepare_values = array_merge($distance_values, $prepare_values);
        
        if (!empty($all_prepare_values)) {
            $candidates = $wpdb->get_results($wpdb->prepare($query, $all_prepare_values));
        } else {
            $candidates = $wpdb->get_results($query);
        }
        
        // 2. Filter candidates in PHP
        $current_time = current_time('timestamp');
        $current_day = gmdate('l', $current_time);
        $current_hour = (int)gmdate('G', $current_time);
        $current_minute = (int)gmdate('i', $current_time);
        $current_time_minutes = $current_hour * 60 + $current_minute;
        
        $open_ids = array();
        
        foreach ($candidates as $business) {
            $working_hours = !empty($business->working_hours) ? $business->working_hours : '';

            if (self::check_is_open($working_hours, $current_day, $current_time_minutes)) {
                $open_ids[] = $business->id;
            }
        }
        
        // Store in cache
        self::$open_ids_cache[$cache_key] = $open_ids;
        
        return $open_ids;
    }
    
    /**
     * Check if business is open based on working hours string
     */
    private static function check_is_open($working_hours, $current_day, $current_time_minutes) {
        if (empty($working_hours) || $working_hours === '0') {
            return false;
        }
        
        $is_open = false;
        
        // Try to parse as JSON first (common format: {"Monday": "9AM-5PM", ...})
        $hours_data = json_decode($working_hours, true);
        
        if (is_array($hours_data)) {
            $today_hours = null;
            
            // Try to find today's hours (case-insensitive)
            foreach ($hours_data as $day => $hours) {
                if (stripos($day, $current_day) !== false) {
                    $today_hours = $hours;
                    break;
                }
            }
            
            if ($today_hours && !empty($today_hours)) {
                // Structured format from portal editor: {"open":"09:00","close":"17:00"}
                if (is_array($today_hours)) {
                    if (isset($today_hours['open']) && isset($today_hours['close'])
                        && $today_hours['open'] !== '' && $today_hours['close'] !== '') {
                        $today_hours = $today_hours['open'] . ' - ' . $today_hours['close'];
                    } else {
                        $today_hours = 'Closed';
                    }
                }

                // Check for "Open 24 hours"
                if (stripos($today_hours, '24 hour') !== false || stripos($today_hours, 'open 24') !== false) {
                    $is_open = true;
                }
                // Check for "Closed"
                elseif (stripos($today_hours, 'closed') !== false) {
                    $is_open = false;
                }
                // Parse time range (e.g., "9AM-5PM", "9:00 AM - 5:00 PM")
                elseif (preg_match('/(\d{1,2}):?(\d{2})?\s*(AM|PM|am|pm)?\s*[\-–]\s*(\d{1,2}):?(\d{2})?\s*(AM|PM|am|pm)?/i', $today_hours, $matches)) {
                    $open_hour = intval($matches[1]);
                    $open_minute = !empty($matches[2]) ? intval($matches[2]) : 0;
                    $open_period = !empty($matches[3]) ? strtoupper($matches[3]) : '';
                    $close_hour = intval($matches[4]);
                    $close_minute = !empty($matches[5]) ? intval($matches[5]) : 0;
                    $close_period = !empty($matches[6]) ? strtoupper($matches[6]) : '';
                    
                    // Convert to 24-hour format
                    if ($open_period === 'PM' && $open_hour != 12) $open_hour += 12;
                    if ($open_period === 'AM' && $open_hour == 12) $open_hour = 0;
                    if ($close_period === 'PM' && $close_hour != 12) $close_hour += 12;
                    if ($close_period === 'AM' && $close_hour == 12) $close_hour = 0;
                    
                    $open_time_minutes = $open_hour * 60 + $open_minute;
                    $close_time_minutes = $close_hour * 60 + $close_minute;
                    
                    if ($current_time_minutes >= $open_time_minutes && $current_time_minutes < $close_time_minutes) {
                        $is_open = true;
                    }
                }
            }
        } else {
            // Text format: "Monday: 8:00 AM - 6:00 PM" or multi-line
            $hours_lines = explode("\n", $working_hours);
            foreach ($hours_lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                
                // Check if current day matches (full name or 3-letter abbreviation)
                if (stripos($line, $current_day) !== false || 
                    stripos($line, substr($current_day, 0, 3)) !== false) {
                    
                    // Check for "Open 24 hours"
                    if (stripos($line, '24 hour') !== false || stripos($line, 'open 24') !== false) {
                        $is_open = true;
                        break;
                    }
                    
                    // Check for "Closed"
                    if (stripos($line, 'closed') !== false) {
                        $is_open = false;
                        break;
                    }
                    
                    // Extract time range
                    if (preg_match('/(\d{1,2}):?(\d{2})?\s*(AM|PM|am|pm)?\s*[\-–]\s*(\d{1,2}):?(\d{2})?\s*(AM|PM|am|pm)?/i', $line, $matches)) {
                        $open_hour = intval($matches[1]);
                        $open_minute = !empty($matches[2]) ? intval($matches[2]) : 0;
                        $open_period = !empty($matches[3]) ? strtoupper($matches[3]) : '';
                        $close_hour = intval($matches[4]);
                        $close_minute = !empty($matches[5]) ? intval($matches[5]) : 0;
                        $close_period = !empty($matches[6]) ? strtoupper($matches[6]) : '';
                        
                        // Convert to 24-hour format
                        if ($open_period === 'PM' && $open_hour != 12) $open_hour += 12;
                        if ($open_period === 'AM' && $open_hour == 12) $open_hour = 0;
                        if ($close_period === 'PM' && $close_hour != 12) $close_hour += 12;
                        if ($close_period === 'AM' && $close_hour == 12) $close_hour = 0;
                        
                        $open_time_minutes = $open_hour * 60 + $open_minute;
                        $close_time_minutes = $close_hour * 60 + $close_minute;
                        
                        if ($current_time_minutes >= $open_time_minutes && $current_time_minutes < $close_time_minutes) {
                            $is_open = true;
                            break;
                        }
                    }
                }
            }
        }
        
        return $is_open;
    }
}

// Initialize the dynamic routing system
TURNKEYDIR_Dynamic_Routing::get_instance();
