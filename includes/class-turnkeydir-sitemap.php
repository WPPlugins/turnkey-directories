<?php

/**
 * Sitemap Generation Class
 * Generates XML sitemap for all business listings
 * 
 * @since 2.0.0
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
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

class TURNKEYDIR_Sitemap {

    /**
     * Initialize sitemap functionality
     */
    public static function init() {
        $instance = new self();
        add_action('init', array($instance, 'add_sitemap_rewrite_rule'));
        add_filter('query_vars', array($instance, 'register_query_vars'));
        add_action('template_redirect', array($instance, 'render_sitemap'), 0);
        add_action('turnkeydir_listing_created', array($instance, 'regenerate_sitemap'));
        // Saves fire 'turnkeydir_after_listing_update' (see TURNKEYDIR_Listing_Editor);
        // 'turnkeydir_listing_updated' stays registered for add-ons that fire it.
        add_action('turnkeydir_after_listing_update', array($instance, 'regenerate_sitemap'));
        add_action('turnkeydir_listing_updated', array($instance, 'regenerate_sitemap'));
        add_action('turnkeydir_listing_deleted', array($instance, 'regenerate_sitemap'));

        if (get_option('turnkeydir_sitemap_robots_txt', true)) {
            add_filter('robots_txt', array($instance, 'add_sitemap_to_robots_txt'), 10, 2);
        }

        return $instance;
    }

    /**
     * Add sitemap URL to WordPress robots.txt output.
     * This is the primary method search engines use to discover sitemaps
     * since Google deprecated the ping endpoint.
     */
    public function add_sitemap_to_robots_txt($output, $public) {
        if ($public) {
            $sitemap_url = home_url('/sitemap.xml');
            if (strpos($output, $sitemap_url) === false) {
                $output .= "\nSitemap: " . esc_url($sitemap_url) . "\n";
            }
        }
        return $output;
    }

    /**
     * Register query vars for sitemap
     */
    public function register_query_vars($vars) {
        $vars[] = 'turnkeydir_sitemap';
        return $vars;
    }

    /**
     * Add rewrite rules for sitemap (HTML and XML)
     */
    public function add_sitemap_rewrite_rule() {
        // Add rewrite rule for sitemap.xml (XML only)
        add_rewrite_rule('^sitemap\.xml/?$', 'index.php?turnkeydir_sitemap=xml', 'top');
        // Add rewrite rule for sitemap.html (HTML view)
        add_rewrite_rule('^sitemap\.html/?$', 'index.php?turnkeydir_sitemap=html', 'top');
        
        // Flush rewrite rules if needed (only once)
        if (get_option('turnkeydir_sitemap_flush_rules', false)) {
            flush_rewrite_rules(false);
            delete_option('turnkeydir_sitemap_flush_rules');
        }
    }

    /**
     * Render sitemap XML or HTML view
     * Must run BEFORE dynamic routing to avoid conflicts
     */
    public function render_sitemap() {
        // Check request URI FIRST (before query vars, as it's more reliable)
        $request_uri = turnkeydir_request_uri();
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
        $sitemap_type = false;
        
        // Check for sitemap.xml (XML only)
        if ($request_path === '/sitemap.xml' || $request_path === '/sitemap.xml/') {
            $sitemap_type = 'xml';
        }
        // Check for sitemap.html (HTML view)
        elseif ($request_path === '/sitemap.html' || $request_path === '/sitemap.html/') {
            $sitemap_type = 'html';
        }
        
        // Also check query var (for rewrite rules)
        if (!$sitemap_type) {
            $sitemap_request = get_query_var('turnkeydir_sitemap');
            if ($sitemap_request === 'xml' || $sitemap_request === 'html') {
                $sitemap_type = $sitemap_request;
            }
            // Legacy support: turnkeydir_sitemap=1 means XML (for bots)
            elseif (!empty($sitemap_request) && $sitemap_request == '1') {
                $sitemap_type = 'xml';
            }
        }
        
        // Check GET parameter (fallback)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!$sitemap_type && isset($_GET['turnkeydir_sitemap'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            $sitemap_request = sanitize_text_field( wp_unslash( $_GET['turnkeydir_sitemap'] ) );
            if ($sitemap_request === 'xml' || $sitemap_request === 'html') {
                $sitemap_type = $sitemap_request;
            }
        }
        
        // Legacy: format=xml parameter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if (!$sitemap_type && isset($_GET['format']) && $_GET['format'] === 'xml') {
            $sitemap_type = 'xml';
        }
        
        if (!$sitemap_type) {
            return;
        }

        // Render based on type
        if ($sitemap_type === 'xml') {
            $this->render_sitemap_xml();
        } else {
            $this->render_sitemap_html();
        }
        exit;
    }

    /**
     * Render sitemap as formatted HTML page
     * Completely server-side, no AJAX, no loading screens, no JavaScript
     */
    private function render_sitemap_html() {
        // Stop WordPress from processing further - prevent theme, plugins, etc.
        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        nocache_headers();
        
        // Prevent any other hooks from running
        remove_all_actions('wp_head');
        remove_all_actions('wp_footer');
        remove_all_actions('wp_enqueue_scripts');
        
        // Get statistics
        $stats = self::get_statistics();
        
        // Get URLs for display (paginated) - server-side only
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $per_page = isset($_GET['per_page']) ? max(20, min(100, intval($_GET['per_page']))) : 50;
        $urls_data = self::get_urls($page, $per_page, '');
        
        // Ensure we have valid data
        if (!is_array($urls_data)) {
            $urls_data = array('urls' => array(), 'total' => 0, 'page' => 1, 'per_page' => $per_page, 'total_pages' => 1);
        }
        
        // Ensure stats is valid
        if (!is_array($stats)) {
            $stats = array('total_urls' => 0, 'last_generated' => 0);
        }
        
        $template_path = TURNKEYDIR_PLUGIN_DIR . 'public/templates/sitemap-html.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            // Fallback if template doesn't exist
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Sitemap</title></head><body>';
            echo '<h1>Sitemap</h1><p>Template file not found at: ' . esc_html($template_path) . '</p>';
            echo '</body></html>';
        }
    }

    /**
     * Render sitemap as XML
     */
    private function render_sitemap_xml() {
        // Stop WordPress from processing further
        status_header(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex');
        nocache_headers();
        
        // Prevent any other hooks from running
        remove_all_actions('wp_head');
        remove_all_actions('wp_footer');
        remove_all_actions('wp_enqueue_scripts');
        
        // Allow browser caching for sitemap (but check server-side cache first)
        $last_generated = get_option('turnkeydir_sitemap_last_generated', 0);
        if ($last_generated) {
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $last_generated) . ' GMT');
            header('Cache-Control: public, max-age=3600'); // Cache for 1 hour
        }
        
        // Try to get cached sitemap first (this should be fast)
        $cached = self::get_cached_sitemap();
        if ($cached !== false) {
            // PR-21: $cached is the previously-generated sitemap XML body
            // (Content-Type: application/xml). Escaping it as HTML would
            // corrupt the XML payload. Safe to emit verbatim.
            echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cached XML payload
            exit;
        }

        // If no cache, generate new sitemap (this will be slow on first load)
        // But it will be cached for subsequent requests
        $sitemap = self::generate_sitemap();
        // PR-21: same as above — sitemap XML body, not HTML.
        echo $sitemap; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated XML payload
        exit;
    }

    /**
     * Generate sitemap XML
     * Optimized for large datasets using chunked processing
     * 
     * @return string Sitemap XML
     */
    public static function generate_sitemap() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Start building XML
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        // Add directory main page
        $directory_slug = get_option('turnkeydir_directory_slug', 'directory');
        $xml .= self::sitemap_url(home_url('/' . $directory_slug . '/'), time(), 'weekly', '1.0');
        
        // Process listings in chunks to avoid memory issues with large datasets
        $chunk_size = 1000; // Process 1000 at a time
        $offset = 0;
        $processed = 0;
        
        // Get total count first (for progress tracking if needed)
        // SECURITY NOTE: Static aggregate query, no user input - table name from constant
        $total_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");

        // Process in chunks
        while (true) {
            // Get chunk of listings
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT id, slug, updated_at FROM $table_name ORDER BY id ASC LIMIT %d OFFSET %d",
                $chunk_size,
                $offset
            ));
            
            // If no more listings, break
            if (empty($listings)) {
                break;
            }
            
            // Process this chunk
            foreach ($listings as $listing) {
                $url = home_url('/' . $listing->slug . '/');
                $lastmod = !empty($listing->updated_at) ? strtotime($listing->updated_at) : time();
                $xml .= self::sitemap_url($url, $lastmod, 'weekly', '0.8');
                $processed++;
            }
            
            // Move to next chunk
            $offset += $chunk_size;
            
            // If we got fewer results than chunk size, we're done
            if (count($listings) < $chunk_size) {
                break;
            }
            
            // Prevent timeout on very large datasets by allowing script
            // to continue. PCP discourages set_time_limit but it is the
            // only reliable way to keep large-directory sitemap builds
            // from getting killed by shared-host max_execution_time.
            if (function_exists('set_time_limit')) {
                // Reset time limit for each chunk.
                @set_time_limit(30); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- needed for large sitemaps
            }
        }
        
        $xml .= '</urlset>';
        
        // Cache the sitemap (this might be large, but it's stored in options table)
        // For very large sitemaps, consider using transients with longer expiration
        update_option('turnkeydir_sitemap_cache', $xml);
        update_option('turnkeydir_sitemap_last_generated', time());
        update_option('turnkeydir_sitemap_total_urls', $processed + 1); // +1 for directory page
        
        return $xml;
    }

    /**
     * Generate sitemap URL entry
     * 
     * @param string $url URL
     * @param int $lastmod Last modified timestamp
     * @param string $changefreq Change frequency
     * @param string $priority Priority
     * @return string URL entry XML
     */
    private static function sitemap_url($url, $lastmod, $changefreq, $priority) {
        $xml = "\t<url>\n";
        $xml .= "\t\t<loc>" . esc_url($url) . "</loc>\n";
        $xml .= "\t\t<lastmod>" . wp_date('c', $lastmod) . "</lastmod>\n";
        $xml .= "\t\t<changefreq>" . $changefreq . "</changefreq>\n";
        $xml .= "\t\t<priority>" . $priority . "</priority>\n";
        $xml .= "\t</url>\n";
        return $xml;
    }

    /**
     * Regenerate sitemap (called on listing changes)
     */
    public function regenerate_sitemap() {
        // Bulk operations (multi-delete) fire the lifecycle hook once per
        // listing; regenerating the whole sitemap once per request suffices.
        static $regenerated_this_request = false;

        delete_option('turnkeydir_sitemap_cache');
        wp_cache_delete('turnkeydir_sitemap_total_count', 'turnkeydir_sitemap');

        if (!$regenerated_this_request && get_option('turnkeydir_sitemap_auto_regenerate', true)) {
            self::generate_sitemap();
            $regenerated_this_request = true;
        }
    }

    /**
     * Get cached sitemap
     * 
     * @return string|false Cached sitemap or false
     */
    public static function get_cached_sitemap() {
        $cache = get_option('turnkeydir_sitemap_cache', '');
        $last_generated = get_option('turnkeydir_sitemap_last_generated', 0);
        
        // Cache for 7 days (sitemaps don't need to be regenerated that often)
        // Only regenerate when listings are added/updated/deleted
        if (!empty($cache) && (time() - $last_generated) < (7 * DAY_IN_SECONDS)) {
            return $cache;
        }
        
        return false;
    }

    /**
     * Submit sitemap to search engines and return per-engine results.
     * Both Google and Bing deprecated their anonymous sitemap ping endpoints
     * (Google in 2023, Bing in 2023); discovery now relies on robots.txt and
     * Search Console.
     *
     * @param string $sitemap_url Sitemap URL
     * @return array Per-engine submission results
     */
    public static function submit_to_search_engines($sitemap_url) {
        $results = array();

        $robots_enabled = get_option('turnkeydir_sitemap_robots_txt', true);
        // 'none' = the wizard's GSC step was skipped; a deep link with
        // resource_id=none would dead-end inside Search Console.
        $gsc_site = get_option('turnkeydir_gsc_verified_site_url', '');
        if ('none' === $gsc_site) {
            $gsc_site = '';
        }
        $gsc_url  = $gsc_site
            ? 'https://search.google.com/search-console/sitemaps?resource_id=' . urlencode($gsc_site)
            : 'https://search.google.com/search-console/sitemaps';

        $results['google'] = array(
            'success' => $robots_enabled,
            'message' => $robots_enabled
                ? __('Discoverable via robots.txt.', 'turnkey-directories')
                : __('Enable "Add to robots.txt" so Google can find your sitemap.', 'turnkey-directories'),
            'link'    => $gsc_url,
            'link_label' => __('Open Google Search Console', 'turnkey-directories'),
        );

        update_option('turnkeydir_sitemap_last_submitted', time());
        return $results;
    }

    /**
     * Get sitemap statistics
     * 
     * @return array Statistics array
     */
    public static function get_statistics() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $total_listings = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
        $total_urls = $total_listings + 1;
        $last_generated = get_option('turnkeydir_sitemap_last_generated', 0);
        $last_submitted = get_option('turnkeydir_sitemap_last_submitted', 0);

        $sitemap_xml = get_option('turnkeydir_sitemap_cache', '');
        $sitemap_size = !empty($sitemap_xml) ? strlen($sitemap_xml) : 0;

        return array(
            'total_urls'       => $total_urls,
            'total_listings'   => $total_listings,
            'last_generated'   => $last_generated,
            'last_submitted'   => $last_submitted,
            'sitemap_size'     => $sitemap_size,
            'sitemap_url'      => home_url('/sitemap.xml'),
            'sitemap_html_url' => home_url('/sitemap.html'),
            'robots_txt'       => get_option('turnkeydir_sitemap_robots_txt', true),
            'auto_regenerate'  => get_option('turnkeydir_sitemap_auto_regenerate', true),
        );
    }

    /**
     * Get sitemap URLs with pagination
     * OPTIMIZED: Uses cached count to avoid slow COUNT(*) queries
     * 
     * @param int $page Page number (1-based)
     * @param int $per_page Items per page
     * @param string $search Search term
     * @return array URLs array with pagination info
     */
    public static function get_urls($page = 1, $per_page = 20, $search = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $urls = array();
        $directory_slug = get_option('turnkeydir_directory_slug', 'directory');
        $directory_url = home_url('/' . $directory_slug . '/');
        
        // Build the escaped search term once; both the count query below and
        // the paginated listing query further down consume it through their
        // own single $wpdb->prepare() call (no pre-prepared SQL fragments).
        if (!empty($search)) {
            $search_escaped = '%' . $wpdb->esc_like($search) . '%';
        }
        
        // OPTIMIZATION: Use cached total count instead of COUNT(*) query
        // This avoids slow COUNT(*) on tables with 50,000+ rows
        $cache_key = 'turnkeydir_sitemap_total_count' . (empty($search) ? '' : '_' . md5($search));
        $total_listings = wp_cache_get($cache_key, 'turnkeydir_sitemap');
        
        if ($total_listings === false) {
            // Only do COUNT(*) if not cached (cache expires when listings change)
            // For empty search, try to use stored total from sitemap generation
            if (empty($search)) {
                $stored_total = get_option('turnkeydir_sitemap_total_urls', false);
                if ($stored_total !== false) {
                    // Subtract 1 for directory page
                    $total_listings = max(0, $stored_total - 1);
                } else {
                    // SECURITY NOTE: Static aggregate query, no user input
                    $total_listings = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
                }
            } else {
                $total_listings = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_name} WHERE slug LIKE %s OR business_name LIKE %s",
                    $search_escaped,
                    $search_escaped
                ));
            }
            // Cache for 1 hour (or until listings are updated)
            wp_cache_set($cache_key, $total_listings, 'turnkeydir_sitemap', 3600);
        }
        
        // Check if directory should be included
        $include_directory = (empty($search) || stripos($directory_url, $search) !== false);
        
        // Add directory page only on page 1
        if ($include_directory && $page == 1) {
            $urls[] = array(
                'url' => $directory_url,
                'title' => __('Directory Home', 'turnkey-directories'),
                'lastmod' => time(),
                'priority' => '1.0',
                'changefreq' => 'weekly',
                'type' => 'directory'
            );
        }
        
        // Calculate listings to fetch
        // On page 1, if directory is included, we need one less listing slot
        $listings_to_fetch = $per_page;
        $offset = ($page - 1) * $per_page;
        
        if ($include_directory && $page == 1) {
            $listings_to_fetch = $per_page - 1;
            $offset = 0;
        } else if ($include_directory) {
            // On subsequent pages, account for the directory page
            $offset = ($page - 1) * $per_page - 1;
        }
        
        $photo_column_exists = wp_cache_get('turnkeydir_photo_col_exists', 'turnkeydir_sitemap');
        if ($photo_column_exists === false) {
            $columns = $wpdb->get_col("SHOW COLUMNS FROM $table_name LIKE 'photo'");
            $photo_column_exists = !empty($columns);
            wp_cache_set('turnkeydir_photo_col_exists', $photo_column_exists, 'turnkeydir_sitemap', DAY_IN_SECONDS);
        }
        
        // Build image priority CASE statement (same as dashboard)
        // Priority 1: Mapillary images (mapillary.com, fbcdn.net, scontent)
        // Priority 2: User-uploaded images (turnkeydir-listings, turnkeydir-imports, or photo field)
        // Priority 3: No images
        // Use %% to escape % for LIKE in CASE statement (will be used in prepare())
        $image_priority_case = "CASE 
            WHEN mapillary_image_url IS NOT NULL 
                 AND mapillary_image_url != '' 
                 AND (mapillary_image_url LIKE '%%mapillary.com%%' 
                      OR mapillary_image_url LIKE '%%fbcdn.net%%' 
                      OR mapillary_image_url LIKE '%%scontent%%') 
            THEN 1
            WHEN (mapillary_image_url IS NOT NULL 
                  AND mapillary_image_url != '' 
                  AND (mapillary_image_url LIKE '%%turnkeydir-listings%%' 
                       OR mapillary_image_url LIKE '%%turnkeydir-imports%%'))";
        
        if ($photo_column_exists) {
            $image_priority_case .= " OR (photo IS NOT NULL AND photo != '' AND photo != 'null' AND photo != '{}')";
        }
        
        $image_priority_case .= " THEN 2
            ELSE 3
        END AS image_priority";
        
        // Build query with image priority ordering (same as dashboard)
        $photo_select = $photo_column_exists ? ', photo' : ', NULL as photo';
        
        // Build WHERE clause for search if needed
        $where_clause = "WHERE 1=1";
        $prepare_values = array();
        
        if (!empty($search)) {
            $where_clause .= " AND (slug LIKE %s OR business_name LIKE %s)";
            $search_escaped = '%' . $wpdb->esc_like($search) . '%';
            $prepare_values[] = $search_escaped;
            $prepare_values[] = $search_escaped;
        }
        
        // Add LIMIT and OFFSET to prepare values
        $prepare_values[] = $listings_to_fetch;
        $prepare_values[] = max(0, $offset);
        
        // Query with image priority ordering (matches dashboard: image_priority ASC, is_edited DESC, business_name ASC)
        $query = "SELECT id, slug, business_name, updated_at, mapillary_image_url, is_edited $photo_select,
                  $image_priority_case
                  FROM $table_name 
                  $where_clause
                  ORDER BY image_priority ASC, is_edited DESC, business_name ASC
                  LIMIT %d OFFSET %d";
        
        $listings = $wpdb->get_results($wpdb->prepare($query, $prepare_values));
        
        foreach ($listings as $listing) {
            $url = home_url('/' . $listing->slug . '/');
            $lastmod = !empty($listing->updated_at) ? strtotime($listing->updated_at) : time();
            
            // Create a better title from business name
            $title = !empty($listing->business_name) ? $listing->business_name : $listing->slug;
            
            $urls[] = array(
                'url' => $url,
                'title' => $title,
                'lastmod' => $lastmod,
                'priority' => '0.8',
                'changefreq' => 'weekly',
                'type' => 'listing',
                'listing_id' => $listing->id
            );
        }
        
        // Total URLs includes directory page if it matches search
        $total_urls = $total_listings;
        if ($include_directory) {
            $total_urls += 1;
        }
        
        return array(
            'urls' => $urls,
            'total' => $total_urls,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total_urls / $per_page)
        );
    }
}
