<?php
/**
 * TurnkeyDir AJAX Handlers for Performance and Lazy Loading
 * Handles AJAX requests for business data, lazy loading, and infinite scroll
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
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

class TURNKEYDIR_Ajax_Handlers {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Cache-safe nonce policy for these read-only public endpoints.
     * Logged-in requests must carry a valid nonce. Anonymous requests are
     * deliberately NOT nonce-gated: with page caching active the nonce baked
     * into cached HTML never matches the visitor's session, and these
     * endpoints only read public directory data (no state change). Abuse
     * prevention for anonymous traffic is the per-IP rate limiting each
     * handler applies via TURNKEYDIR_Security::check_rate_limit().
     */
    private function verify_public_nonce() {
        if (is_user_logged_in()) {
            if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'turnkeydir_ajax_nonce')) {
                wp_send_json_error(__('Security check failed', 'turnkey-directories'));
                return false;
            }
        }
        return true;
    }
    
    public function __construct() {
        // Register AJAX handlers for both logged in and non-logged in users
        add_action('wp_ajax_turnkeydir_get_business_details', array($this, 'handle_get_business_details'));
        add_action('wp_ajax_nopriv_turnkeydir_get_business_details', array($this, 'handle_get_business_details'));
        
        add_action('wp_ajax_turnkeydir_load_more_businesses', array($this, 'handle_load_more_businesses'));
        add_action('wp_ajax_nopriv_turnkeydir_load_more_businesses', array($this, 'handle_load_more_businesses'));

        // Add missing search functionality handlers
        add_action('wp_ajax_turnkeydir_search_suggestions', array($this, 'handle_search_suggestions'));
        add_action('wp_ajax_nopriv_turnkeydir_search_suggestions', array($this, 'handle_search_suggestions'));
        
        add_action('wp_ajax_turnkeydir_get_states', array($this, 'handle_get_states'));
        add_action('wp_ajax_nopriv_turnkeydir_get_states', array($this, 'handle_get_states'));
        
        add_action('wp_ajax_turnkeydir_get_cities', array($this, 'handle_get_cities'));
        add_action('wp_ajax_nopriv_turnkeydir_get_cities', array($this, 'handle_get_cities'));
        
        // Script enqueue handled by TURNKEYDIR_Public::enqueue_scripts() to avoid duplication
        
        // Mapillary image loading for business cards
    }
    
    /**
     * Handle AJAX request for business details
     */
    public function handle_get_business_details() {
        if (!$this->verify_public_nonce()) return;
        
        // Rate limiting check
        if (!TURNKEYDIR_Security::check_rate_limit('ajax_business_details', 30, 60)) {
            wp_send_json_error(__('Too many requests. Please wait a moment.', 'turnkey-directories'));
            return;
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $business_id = isset( $_POST['business_id'] ) ? sanitize_text_field( wp_unslash( $_POST['business_id'] ) ) : '';
        
        if (empty($business_id)) {
            wp_send_json_error(__('Business ID is required', 'turnkey-directories'));
            return;
        }
        
        try {
            $business = $this->get_business_by_id_or_slug($business_id);

            if (!$business) {
                wp_send_json_error(__('Business not found', 'turnkey-directories'));
                return;
            }

            // Return the same whitelisted field set as the load-more handler
            // (format_business_for_ajax) rather than the raw row, so an
            // anonymous request never receives columns the cards/quick view
            // don't render.
            wp_send_json_success($this->format_business_for_ajax($business));
            
        } catch (Exception $e) {
            turnkeydir_debug_log('AJAX Error - Business Details', $e->getMessage());
            wp_send_json_error(__('Failed to load business details', 'turnkey-directories'));
        }
    }
    
    /**
     * Handle AJAX request for loading more businesses (infinite scroll)
     */
    public function handle_load_more_businesses() {
        if (!$this->verify_public_nonce()) return;
        
        // Rate limiting check
        if (!TURNKEYDIR_Security::check_rate_limit('ajax_load_more', 20, 60)) {
            wp_send_json_error(__('Too many requests. Please wait a moment.', 'turnkey-directories'));
            return;
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $page = isset( $_POST['page'] ) && is_scalar( $_POST['page'] ) ? max( 1, (int) $_POST['page'] ) : 1;
        $per_page = 20;
        
        // Get current filters
        $filters = $this->extract_filters_from_request();
        
        // Get current category from filters or URL
        $category = $this->get_current_category($filters);
        
        if (empty($category)) {
            wp_send_json_error(__('Category is required', 'turnkey-directories'));
            return;
        }
        
        try {
            // Use proper pagination instead of loading ALL businesses.
            // get_category_businesses() sorts in the database exactly like the
            // niche page (paid placement, image tier, chosen sort, listing ID:
            // TURNKEYDIR_Listing_Image::order_by()), so page N continues page
            // N-1 without repeating or skipping a listing. After the last page
            // there is nothing more: no query with a page number that is too high.
            $total       = (int) TURNKEYDIR_Dynamic_Routing::get_category_count($category, $filters);
            $total_pages = (int) ceil($total / $per_page);
            $businesses  = $page <= $total_pages
                ? TURNKEYDIR_Dynamic_Routing::get_category_businesses($category, $per_page, ($page - 1) * $per_page, $filters)
                : array();
            
            // Format businesses for frontend
            $formatted_businesses = array_map(array($this, 'format_business_for_ajax'), $businesses);
            
            wp_send_json_success(array(
                'businesses' => $formatted_businesses,
                'has_more' => $page < $total_pages,
                'page' => $page,
                'total_loaded' => $page < $total_pages ? $page * $per_page : $total
            ));
            
        } catch (Exception $e) {
            if (defined('TURNKEYDIR_DEBUG') && TURNKEYDIR_DEBUG) {
                turnkeydir_debug_log('AJAX Error - Load More', $e->getMessage());
            }
            wp_send_json_error(__('Failed to load more businesses', 'turnkey-directories'));
        }
    }
    
    /**
     * Get business by ID or slug with caching and overrides applied
     */
    private function get_business_by_id_or_slug($identifier) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Check cache first
        $cache_key = 'business_' . md5((string) $identifier);
        $cached_business = TURNKEYDIR_Cache::get($cache_key);
        
        if ($cached_business !== false) {
            return $cached_business;
        }
        
        // Determine if identifier is numeric (ID) or string (slug)
        if (is_numeric($identifier)) {
            $business = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table_name} WHERE id = %d",
                $identifier
            ));
        } else {
            $business = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table_name} WHERE slug = %s",
                $identifier
            ));
        }
        
        if ($business) {
            // Apply any manual overrides so edited fields show correctly
            if (class_exists('TURNKEYDIR_Listing')) {
                $business = TURNKEYDIR_Listing::apply_overrides($business);
            }

            // Cache for 30 minutes (only rows that exist, so the key space is
            // bounded by the listing count).
            TURNKEYDIR_Cache::set($cache_key, $business, 30 * MINUTE_IN_SECONDS);
        }
        
        return $business;
    }
    
    /**
     * Extract and validate filters from AJAX request
     */
    private function extract_filters_from_request() {
        $filters = array();
        
        // Rating filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['rating'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $rating = floatval($_POST['rating']);
            if ($rating >= 0 && $rating <= 5) {
                $filters['rating_filter'] = $rating;
            }
        }
        
        // Search term
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['search'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['search_term'] = sanitize_text_field( wp_unslash( $_POST['search'] ) );
        }
        
        // Location filters
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['country'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['country_filter'] = sanitize_text_field( wp_unslash( $_POST['country'] ) );
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['state'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['state_filter'] = sanitize_text_field( wp_unslash( $_POST['state'] ) );
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['city'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['city_filter'] = sanitize_text_field( wp_unslash( $_POST['city'] ) );
        }
        
        // Sort by
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['sort'])) {
            // The niche page sends 'featured' (its default); city, state and
            // country pages call it 'sponsored'. Both are the default order.
            $allowed_sorts = array('featured', 'sponsored', 'rating', 'reviews', 'name', 'newest', 'distance');
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $sort = sanitize_text_field( wp_unslash( $_POST['sort'] ) );
            if (in_array($sort, $allowed_sorts)) {
                $filters['sort_by'] = $sort;
            }
        }
        
        // Geolocation for distance sorting
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['user_lat']) && !empty($_POST['user_lng'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $lat = floatval($_POST['user_lat']);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $lng = floatval($_POST['user_lng']);
            
            // Basic validation for realistic coordinates
            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                $filters['user_lat'] = $lat;
                $filters['user_lng'] = $lng;
            }
        }
        
        // Verified filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (isset($_POST['verified'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['verified'] = intval($_POST['verified']);
        }
        
        // Open Now filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (isset($_POST['open_now'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['open_now'] = intval($_POST['open_now']);
        }
        
        // Min Reviews filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['min_reviews'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['min_reviews'] = intval($_POST['min_reviews']);
        }
        
        // Distance filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['distance'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['distance'] = intval($_POST['distance']);
        }
        
        // Service Type filter
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (!empty($_POST['service_type'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $filters['service_type'] = sanitize_text_field( wp_unslash( $_POST['service_type'] ) );
        }
        
        return $filters;
    }
    
    /**
     * Get current category from filters or query vars
     */
    private function get_current_category($filters) {
        // First try to get from current query vars
        $category = get_query_var('turnkeydir_category');
        
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        if (empty($category) && isset($_POST['category'])) {
            // Try to get from POST data
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
            $category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        }
        
        if (empty($category)) {
            // Try to extract from referrer URL
            $referer = wp_get_referer();
            if ($referer) {
                $path_parts = explode('/', trim(wp_parse_url($referer, PHP_URL_PATH), '/'));
                if (!empty($path_parts[0])) {
                    $category = $path_parts[0];
                }
            }
        }
        
        return $category;
    }
    
    /**
     * Format business object for AJAX response
     */
    private function format_business_for_ajax($business) {
        if (!$business) {
            return null;
        }
        
        // Image: the same choice as the page's cards (TURNKEYDIR_Listing_Image),
        // from stored values only - no API call during a visitor's request.
        // image_url is always a picture, never a viewer page; embed_url is
        // the street-view viewer; mapillary_image_url is set only for a
        // street-view picture. Expired photo links and markers are never sent.
        $image = TURNKEYDIR_Listing_Image::resolve($business, 'json');

        return array(
            'id' => $business->id,
            'business_name' => $business->business_name,
            'business_niche' => $business->business_niche,
            'slug' => $business->slug,
            'rating' => $business->rating,
            'reviews' => $business->reviews,
            'sponsored' => $business->sponsored,
            'claimed' => $business->claimed ?? 0,
            'verified' => $business->verified ?? 0,
            'country' => $business->country,
            'state' => $business->state,
            'city' => $business->city,
            'address' => $business->address ?? '',
            // Ready for the cards: turnkeydirFullAddress() in turnkeydir-bundle.js.
            'full_address' => turnkeydir_full_address($business),
            'phone' => $business->phone ?? '',
            'site' => $business->site ?? '',
            'about' => $business->about ?? '',
            'working_hours' => $business->working_hours ?? '',
            // The quick view's hours table, read like the listing page's
            // (null only when the hours reader is missing: the JS then
            // falls back to working_hours), and the business's own time
            // zone ('' = the site's).
            'hours_rows' => $this->format_hours_rows_for_ajax($business->working_hours ?? ''),
            'time_zone' => (class_exists('TURNKEYDIR_Timezone') && method_exists('TURNKEYDIR_Timezone', 'for_listing')) ? TURNKEYDIR_Timezone::for_listing($business) : '',
            'latitude' => $business->latitude ?? '',
            'longitude' => $business->longitude ?? '',
            'photo' => TURNKEYDIR_Listing_Image::imported_photo_url($business),
            'mapillary_image_url' => 'mapillary' === $image['source'] ? $image['url'] : '',
            'image_url' => $image['url'],
            'image_source' => $image['source'],
            'image_tier' => $image['tier'],
            'embed_url' => $image['embed_url'],
        );
    }

    /**
     * Hours rows for the quick view, Monday first: list of array( 'day' =>
     * ISO day (1 = Monday … 7 = Sunday), 'hours' => text to show ). Read by
     * TURNKEYDIR_Hours::display_rows(), so every stored format (Outscraper
     * JSON lists, the csv format, text, portal JSON) shows as on the listing
     * page. Days without hours are left out; an empty list means no
     * readable hours (no hours box). Hours that couldn't be read are shown
     * as written. Null when the hours reader is not available.
     *
     * @param mixed $working_hours Stored working hours.
     * @return array|null
     */
    private function format_hours_rows_for_ajax($working_hours) {
        if (!class_exists('TURNKEYDIR_Hours') || !method_exists('TURNKEYDIR_Hours', 'display_rows')) {
            return null;
        }
        if (!is_scalar($working_hours)) {
            return array();
        }
        // Nothing readable (only text such as "Hours might differ"): no
        // hours box, as on the listing page (turnkeydir_listing_hours_state()).
        if (!TURNKEYDIR_Hours::parse((string) $working_hours)) {
            return array();
        }

        $rows = array();
        foreach (TURNKEYDIR_Hours::display_rows((string) $working_hours) as $row) {
            if (!is_array($row) || !isset($row['day'], $row['text'])) {
                continue;
            }
            $text = (string) $row['text'];
            if (empty($row['raw'])) {
                if ('Closed' === $text) {
                    $text = __('Closed', 'turnkey-directories');
                } elseif ('24/7' === $text) {
                    $text = __('Open 24 hours', 'turnkey-directories');
                } elseif (function_exists('turnkeydir_format_hours_ampm')) {
                    $text = (string) turnkeydir_format_hours_ampm($text, true);
                }
            }
            $rows[] = array(
                'day' => (int) $row['day'],
                'hours' => $text,
            );
        }
        return $rows;
    }

    /**
     * Handle search suggestions AJAX request
     */
    public function handle_search_suggestions() {
        if (!$this->verify_public_nonce()) return;

        // Rate limiting check
        if (!TURNKEYDIR_Security::check_rate_limit('ajax_search_suggestions', 30, 60)) {
            wp_send_json_error(__('Too many requests. Please wait a moment.', 'turnkey-directories'));
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        
        if (empty($query) || strlen($query) < 2) {
            wp_send_json_error(__('Query too short', 'turnkey-directories'));
            return;
        }
        
        try {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            
            // Get suggestions from business names
            $suggestions = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT business_name 
                 FROM {$table_name} 
                 WHERE business_niche = %s 
                 AND business_name LIKE %s 
                 ORDER BY business_name ASC 
                 LIMIT 5",
                TURNKEYDIR_Route_Registry::value('niche', $category),
                '%' . $wpdb->esc_like($query) . '%'
            ));
            
            // Add generic suggestions if not enough results
            if (count($suggestions) < 3) {
                $generic_suggestions = array(
                    $query . ' near me',
                    'best ' . $query,
                    $query . ' services'
                );
                
                foreach ($generic_suggestions as $suggestion) {
                    if (!in_array($suggestion, $suggestions)) {
                        $suggestions[] = $suggestion;
                    }
                }
            }
            
            wp_send_json_success(array_slice($suggestions, 0, 5));
            
        } catch (Exception $e) {
            turnkeydir_debug_log('AJAX Error - Search Suggestions', $e->getMessage());
            wp_send_json_error(__('Failed to get suggestions', 'turnkey-directories'));
        }
    }
    
    /**
     * Handle get states AJAX request
     */
    public function handle_get_states() {
        if (!$this->verify_public_nonce()) return;

        // Rate limiting check
        if (!TURNKEYDIR_Security::check_rate_limit('ajax_get_states', 30, 60)) {
            wp_send_json_error(__('Too many requests. Please wait a moment.', 'turnkey-directories'));
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        
        if (empty($country)) {
            wp_send_json_error(__('Country is required', 'turnkey-directories'));
            return;
        }
        
        try {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            
            $states = $wpdb->get_results($wpdb->prepare(
                "SELECT state, COUNT(*) as count 
                 FROM {$table_name} 
                 WHERE country = %s 
                 AND business_niche = %s 
                 AND state IS NOT NULL 
                 AND state != '' 
                 GROUP BY state 
                 ORDER BY state ASC",
                $country,
                TURNKEYDIR_Route_Registry::value('niche', $category)
            ));
            
            wp_send_json_success($states);
            
        } catch (Exception $e) {
            turnkeydir_debug_log('AJAX Error - Get States', $e->getMessage());
            wp_send_json_error(__('Failed to load states', 'turnkey-directories'));
        }
    }
    
    /**
     * Handle get cities AJAX request
     */
    public function handle_get_cities() {
        if (!$this->verify_public_nonce()) return;

        // Rate limiting check
        if (!TURNKEYDIR_Security::check_rate_limit('ajax_get_cities', 30, 60)) {
            wp_send_json_error(__('Too many requests. Please wait a moment.', 'turnkey-directories'));
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (registered wp_ajax_nopriv; a nonce cannot gate anonymous visitors); logged-in requests are nonce-checked in verify_public_nonce(); every value is sanitized/validated here.
        $category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
        
        if (empty($country) || empty($state)) {
            wp_send_json_error(__('Country and state are required', 'turnkey-directories'));
            return;
        }
        
        try {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            
            $cities = $wpdb->get_results($wpdb->prepare(
                "SELECT city, COUNT(*) as count 
                 FROM {$table_name} 
                 WHERE country = %s 
                 AND state = %s 
                 AND business_niche = %s 
                 AND city IS NOT NULL 
                 AND city != '' 
                 GROUP BY city 
                 ORDER BY city ASC",
                $country,
                $state,
                TURNKEYDIR_Route_Registry::value('niche', $category)
            ));
            
            wp_send_json_success($cities);
            
        } catch (Exception $e) {
            turnkeydir_debug_log('AJAX Error - Get Cities', $e->getMessage());
            wp_send_json_error(__('Failed to load cities', 'turnkey-directories'));
        }
    }
    
    /**
     * Clear cached location / business data after a bulk import.
     */
    public static function clear_location_caches() {
        TURNKEYDIR_Cache::flush();
    }
}

// Initialize AJAX handlers
TURNKEYDIR_Ajax_Handlers::get_instance();