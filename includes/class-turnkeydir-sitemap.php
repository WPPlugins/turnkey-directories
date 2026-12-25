<?php

/**
 * XML and HTML sitemaps.
 *
 * The XML sitemap is a sitemap index pointing at files of up to 10,000
 * URLs each (search engines accept at most 50,000 per file):
 *
 *   /turnkeydir-sitemap.xml                 index (always available)
 *   /sitemap.xml                            same index, unless an SEO plugin
 *                                           (Yoast, Rank Math, AIOSEO,
 *                                           SEOPress, Jetpack) serves it
 *   /turnkeydir-sitemap-pages-N.xml         niche, country, state and city
 *                                           pages + the landing page
 *   /turnkeydir-sitemap-listings-N.xml      business listings
 *   /sitemap.html                           human-readable listing index
 *
 * Files are generated on request from the listings table (a single
 * indexed query per file) and cached, so nothing is rebuilt when a listing
 * is saved. Up to 3.1.3 the whole sitemap was one XML string stored in an
 * autoloaded option (≈10 MB at 50,000 listings), rebuilt synchronously on
 * every listing save, and it contained only listing URLs.
 *
 * @since 2.0.0
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// The queries in this file interpolate $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
// every variable value goes through $wpdb->prepare().
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Sitemap {

    /**
     * URLs per sitemap file.
     */
    const URLS_PER_FILE = 10000;

    /**
     * Timestamp of the last listing change (non-autoloaded option).
     */
    const MODIFIED_OPTION = 'turnkeydir_sitemap_modified';

    /**
     * Initialize sitemap functionality
     */
    public static function init() {
        $instance = new self();
        add_action('init', array($instance, 'add_sitemap_rewrite_rule'));
        add_filter('query_vars', array($instance, 'register_query_vars'));
        add_action('template_redirect', array($instance, 'render_sitemap'), 0);
        add_filter('posts_pre_query', array(__CLASS__, 'skip_main_query'), 10, 2);
        add_filter('pre_handle_404', array(__CLASS__, 'not_a_404'), 10, 2);

        // Listing lifecycle: only record that the content changed.
        foreach (array('turnkeydir_listing_created', 'turnkeydir_after_listing_update', 'turnkeydir_listing_updated', 'turnkeydir_listing_deleted', 'turnkeydir_after_listing_delete', 'turnkeydir_post_import_complete') as $hook) {
            add_action($hook, array($instance, 'regenerate_sitemap'));
        }

        add_filter('robots_txt', array($instance, 'add_sitemap_to_robots_txt'), 10, 2);

        // List our sitemap files in the SEO plugins' own sitemap index.
        add_filter('wpseo_sitemap_index', array(__CLASS__, 'seo_plugin_index_entries'));
        add_filter('rank_math/sitemap/index', array(__CLASS__, 'seo_plugin_index_entries'));

        return $instance;
    }

    /**
     * Add the sitemap index to robots.txt (the way search engines discover
     * sitemaps since Google and Bing retired their ping endpoints).
     *
     * @param string $output robots.txt content.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function add_sitemap_to_robots_txt($output, $public) {
        if ($public && get_option('turnkeydir_sitemap_robots_txt', true)) {
            $sitemap_url = self::index_url();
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
     * Rewrite rules for the sitemap URLs. /sitemap.xml is only claimed when
     * no SEO plugin serves it (a 'top' rule would otherwise hide theirs).
     */
    public function add_sitemap_rewrite_rule() {
        if (self::owns_sitemap_xml()) {
            add_rewrite_rule('^sitemap\.xml$', 'index.php?turnkeydir_sitemap=index', 'top');
        }
        add_rewrite_rule('^turnkeydir-sitemap\.xml$', 'index.php?turnkeydir_sitemap=index', 'top');
        add_rewrite_rule('^turnkeydir-sitemap-(listings|pages)-([0-9]+)\.xml$', 'index.php?turnkeydir_sitemap=$matches[1]-$matches[2]', 'top');
        add_rewrite_rule('^sitemap\.html$', 'index.php?turnkeydir_sitemap=html', 'top');
    }

    /**
     * Whether this plugin answers /sitemap.xml.
     *
     * @return bool
     */
    public static function owns_sitemap_xml() {
        $other_provider = defined('WPSEO_VERSION')
            || class_exists('RankMath')
            || defined('AIOSEO_VERSION')
            || defined('SEOPRESS_VERSION')
            || (class_exists('Jetpack') && method_exists('Jetpack', 'is_module_active') && Jetpack::is_module_active('sitemaps'));

        /**
         * Filters whether TurnKey Directories serves /sitemap.xml.
         *
         * @since 3.1.4
         * @param bool $serve True when no known SEO plugin serves it.
         */
        return (bool) apply_filters('turnkeydir_serve_sitemap_xml', !$other_provider);
    }

    /**
     * Public URL of the sitemap index.
     *
     * @return string
     */
    public static function index_url() {
        return self::owns_sitemap_xml() ? home_url('/sitemap.xml') : home_url('/turnkeydir-sitemap.xml');
    }

    /**
     * URL of one sitemap file.
     *
     * @param string $type 'pages' or 'listings'.
     * @param int    $n    1-based file number.
     * @return string
     */
    public static function file_url($type, $n) {
        return home_url('/turnkeydir-sitemap-' . $type . '-' . (int) $n . '.xml');
    }

    /**
     * The requested sitemap, or null.
     *
     * @return array|null array(type, n) with type 'index', 'pages',
     *                    'listings' or 'html'.
     */
    private function requested_sitemap() {
        $path      = trim((string) wp_parse_url(turnkeydir_request_uri(), PHP_URL_PATH), '/');
        $home_path = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ('' !== $home_path && 0 === strpos($path . '/', $home_path . '/')) {
            $path = ltrim(substr($path, strlen($home_path)), '/');
        }

        if ('sitemap.xml' === $path) {
            return self::owns_sitemap_xml() ? array('index', 0) : null;
        }
        if ('turnkeydir-sitemap.xml' === $path) {
            return array('index', 0);
        }
        if (preg_match('#^turnkeydir-sitemap-(listings|pages)-([0-9]+)\.xml$#', $path, $m)) {
            return array($m[1], (int) $m[2]);
        }
        if ('sitemap.html' === $path) {
            return array('html', 0);
        }

        // Query var (plain permalinks, or the rewrite rules above).
        $var = (string) get_query_var('turnkeydir_sitemap');
        if (in_array($var, array('index', 'xml', '1'), true)) {
            return array('index', 0);
        }
        if ('html' === $var) {
            return array('html', 0);
        }
        if (preg_match('#^(listings|pages)-([0-9]+)$#', $var, $m)) {
            return array($m[1], (int) $m[2]);
        }
        return null;
    }

    /**
     * Skip the (unused) main posts query on sitemap requests.
     *
     * @param array|null $posts Short-circuit value.
     * @param WP_Query   $query Query.
     * @return array|null
     */
    public static function skip_main_query($posts, $query) {
        if ($query instanceof WP_Query && $query->is_main_query() && '' !== (string) $query->get('turnkeydir_sitemap')) {
            return array();
        }
        return $posts;
    }

    /**
     * Sitemap requests are not 404s (the main query is skipped).
     *
     * @param bool     $preempt Whether to short-circuit.
     * @param WP_Query $query   Main query.
     * @return bool
     */
    public static function not_a_404($preempt, $query) {
        if ($query instanceof WP_Query && '' !== (string) $query->get('turnkeydir_sitemap')) {
            return true;
        }
        return $preempt;
    }

    /**
     * Render the requested sitemap.
     */
    public function render_sitemap() {
        $requested = $this->requested_sitemap();
        if (!$requested) {
            return;
        }
        list($type, $n) = $requested;

        if ('html' === $type) {
            $this->render_sitemap_html();
            exit;
        }

        if ('index' === $type) {
            $xml = self::build_index();
        } else {
            $xml = self::build_file($type, $n);
            if (null === $xml) {
                // No such file: a real 404 (not a redirect guess).
                global $wp_query;
                $wp_query->set_404();
                status_header(404);
                nocache_headers();
                add_filter('redirect_canonical', '__return_false');
                return;
            }
        }

        $modified = self::last_modified();
        if (!headers_sent()) {
            header_remove('Expires');
            header_remove('Pragma');
        }
        status_header(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
        header('Cache-Control: public, max-age=3600');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared as a date only.
        $since = isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? strtotime(wp_unslash($_SERVER['HTTP_IF_MODIFIED_SINCE'])) : false;
        if ($since && $since >= $modified) {
            status_header(304);
            exit;
        }

        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with esc_url()/esc_xml()-safe values.
        exit;
    }

    /**
     * Render sitemap as formatted HTML page
     */
    private function render_sitemap_html() {
        status_header(200);
        header('Content-Type: text/html; charset=utf-8');

        // Prevent any other hooks from running
        remove_all_actions('wp_head');
        remove_all_actions('wp_footer');
        remove_all_actions('wp_enqueue_scripts');

        $stats = self::get_statistics();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $per_page = isset($_GET['per_page']) ? max(20, min(100, intval($_GET['per_page']))) : 50;
        // At most the last page there is.
        $last_page = max(1, (int) ceil(self::listing_count() / $per_page));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $page = isset($_GET['page']) ? max(1, min($last_page, intval($_GET['page']))) : 1;
        $urls_data = self::get_urls($page, $per_page, '');

        $template_path = TURNKEYDIR_PLUGIN_DIR . 'public/templates/sitemap-html.php';
        if (file_exists($template_path)) {
            include $template_path;
        }
    }

    /**
     * The sitemap index XML.
     *
     * @return string
     */
    public static function build_index() {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::files() as $file) {
            $xml .= "\t<sitemap>\n";
            $xml .= "\t\t<loc>" . esc_url(self::file_url($file['type'], $file['n'])) . "</loc>\n";
            if (!empty($file['lastmod'])) {
                $xml .= "\t\t<lastmod>" . gmdate('c', (int) $file['lastmod']) . "</lastmod>\n";
            }
            $xml .= "\t</sitemap>\n";
        }
        $xml .= '</sitemapindex>';
        return $xml;
    }

    /**
     * One sitemap file's XML, or null when it doesn't exist.
     *
     * @param string $type 'pages' or 'listings'.
     * @param int    $n    1-based file number.
     * @return string|null
     */
    public static function build_file($type, $n) {
        $n = (int) $n;
        if ($n < 1) {
            return null;
        }

        $entries = array();
        if ('pages' === $type) {
            $entries = array_slice(self::location_urls(), ($n - 1) * self::URLS_PER_FILE, self::URLS_PER_FILE);
        } elseif ('listings' === $type) {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, slug, updated_at FROM {$table_name}
                 WHERE slug IS NOT NULL AND slug != ''
                 ORDER BY id ASC LIMIT %d OFFSET %d",
                self::URLS_PER_FILE,
                ($n - 1) * self::URLS_PER_FILE
            ));
            foreach ((array) $rows as $row) {
                $entries[] = array(
                    'url'     => TURNKEYDIR_Listing::get_listing_permalink($row),
                    'lastmod' => !empty($row->updated_at) ? strtotime($row->updated_at . ' UTC') : 0,
                );
            }
        }

        if (empty($entries)) {
            return null;
        }

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($entries as $entry) {
            $xml .= "\t<url>\n\t\t<loc>" . esc_url($entry['url']) . "</loc>\n";
            if (!empty($entry['lastmod'])) {
                $xml .= "\t\t<lastmod>" . gmdate('c', (int) $entry['lastmod']) . "</lastmod>\n";
            }
            $xml .= "\t</url>\n";
        }
        $xml .= '</urlset>';
        return $xml;
    }

    /**
     * The sitemap files: pages first, then listings.
     *
     * @return array[] Each: type, n, lastmod.
     */
    public static function files() {
        return TURNKEYDIR_Cache::remember('sitemap_files', function () {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            $files     = array();
            $locations = self::location_urls();
            $pages     = (int) ceil(count($locations) / self::URLS_PER_FILE);
            $newest    = 0;
            foreach ($locations as $location) {
                $newest = max($newest, (int) $location['lastmod']);
            }
            for ($i = 1; $i <= $pages; $i++) {
                $files[] = array('type' => 'pages', 'n' => $i, 'lastmod' => $newest);
            }

            $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name} WHERE slug IS NOT NULL AND slug != ''");
            $chunks = (int) ceil($count / self::URLS_PER_FILE);
            for ($i = 1; $i <= $chunks; $i++) {
                $lastmod = $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(updated_at) FROM (
                        SELECT updated_at FROM {$table_name}
                        WHERE slug IS NOT NULL AND slug != ''
                        ORDER BY id ASC LIMIT %d OFFSET %d
                     ) AS chunk",
                    self::URLS_PER_FILE,
                    ($i - 1) * self::URLS_PER_FILE
                ));
                $files[] = array('type' => 'listings', 'n' => $i, 'lastmod' => $lastmod ? strtotime($lastmod . ' UTC') : 0);
            }
            return $files;
        }, 12 * HOUR_IN_SECONDS);
    }

    /**
     * Directory pages: the landing page plus every niche, niche/country,
     * niche/country/state and niche/country/state/city page that has
     * listings — the same addresses the directory links to.
     *
     * @return array[] Each: url, lastmod.
     */
    public static function location_urls() {
        // Grows with the number of locations: memory/object cache only.
        return TURNKEYDIR_Cache::remember('sitemap_locations', function () {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            $rows = $wpdb->get_results(
                "SELECT business_niche AS n, country AS c, state AS s, city AS ci, MAX(updated_at) AS m
                 FROM {$table_name}
                 WHERE business_niche IS NOT NULL AND business_niche != ''
                 GROUP BY business_niche, country, state, city"
            );

            // The landing page stands in for its niche's root page.
            $landing_url   = class_exists('TURNKEYDIR_Router') ? TURNKEYDIR_Router::landing_page_url() : '';
            $landing_niche = sanitize_title((string) get_option('turnkeydir_niche_page_category', ''));

            $paths = array();
            foreach ((array) $rows as $row) {
                $lastmod  = !empty($row->m) ? strtotime($row->m . ' UTC') : 0;
                $segments = array();
                foreach (array($row->n, $row->c, $row->s, $row->ci) as $value) {
                    $segment = sanitize_title((string) $value);
                    if ('' === $segment) {
                        break;
                    }
                    $segments[] = $segment;
                    $path       = implode('/', $segments);
                    $paths[$path] = isset($paths[$path]) ? max($paths[$path], $lastmod) : $lastmod;
                }
            }
            ksort($paths);

            $urls = array();
            if ($landing_url) {
                $urls[] = array('url' => $landing_url, 'lastmod' => $landing_niche && isset($paths[$landing_niche]) ? $paths[$landing_niche] : 0);
            }
            foreach ($paths as $path => $lastmod) {
                if ($landing_url && $path === $landing_niche) {
                    continue;
                }
                $urls[] = array('url' => home_url(user_trailingslashit($path)), 'lastmod' => $lastmod);
            }
            return $urls;
        }, 12 * HOUR_IN_SECONDS, false);
    }

    /**
     * <sitemap> entries for Yoast / Rank Math's sitemap index.
     *
     * @param string $xml Extra index entries.
     * @return string
     */
    public static function seo_plugin_index_entries($xml) {
        foreach (self::files() as $file) {
            $xml .= '<sitemap><loc>' . esc_url(self::file_url($file['type'], $file['n'])) . '</loc>';
            if (!empty($file['lastmod'])) {
                $xml .= '<lastmod>' . gmdate('c', (int) $file['lastmod']) . '</lastmod>';
            }
            $xml .= "</sitemap>\n";
        }
        return $xml;
    }

    /**
     * When the listings last changed (for Last-Modified / "Last updated").
     *
     * @return int
     */
    private static function last_modified() {
        $modified = (int) get_option(self::MODIFIED_OPTION, 0);
        return $modified > 0 ? $modified : time();
    }

    /**
     * Record that listings changed (hooked on the listing lifecycle).
     * Nothing is rebuilt here: files are generated on request.
     */
    public function regenerate_sitemap() {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        update_option(self::MODIFIED_OPTION, time(), false);
    }

    /**
     * Refresh the sitemap now (Settings button, setup wizard). Kept for
     * back-compat: returns the index XML.
     *
     * @return string
     */
    public static function generate_sitemap() {
        TURNKEYDIR_Cache::delete('sitemap_files');
        TURNKEYDIR_Cache::delete('sitemap_locations');
        update_option(self::MODIFIED_OPTION, time(), false);
        return self::build_index();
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

        update_option('turnkeydir_sitemap_last_submitted', time(), false);
        return $results;
    }

    /**
     * Get sitemap statistics
     *
     * @return array Statistics array
     */
    public static function get_statistics() {
        $files     = self::files();
        $locations = count(self::location_urls());
        $listings  = self::listing_count();

        return array(
            'total_urls'       => $listings + $locations,
            'total_listings'   => $listings,
            'location_pages'   => $locations,
            'sitemap_files'    => count($files),
            'last_generated'   => self::last_modified(),
            'last_submitted'   => (int) get_option('turnkeydir_sitemap_last_submitted', 0),
            'sitemap_url'      => self::index_url(),
            'sitemap_html_url' => home_url('/sitemap.html'),
            'robots_txt'       => get_option('turnkeydir_sitemap_robots_txt', true),
            'auto_regenerate'  => true,
        );
    }

    /**
     * Number of listings with an address (cached).
     *
     * @return int
     */
    private static function listing_count() {
        return (int) TURNKEYDIR_Cache::remember('sitemap_listing_count', function () {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name} WHERE slug IS NOT NULL AND slug != ''");
        }, HOUR_IN_SECONDS);
    }

    /**
     * Listing URLs for the HTML sitemap, alphabetical, paginated.
     *
     * @param int    $page     Page number (1-based).
     * @param int    $per_page Items per page.
     * @param string $search   Search term (matches name or address).
     * @return array urls, total, page, per_page, total_pages.
     */
    public static function get_urls($page = 1, $per_page = 20, $search = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $page       = max(1, (int) $page);
        $per_page   = max(1, min(100, (int) $per_page));
        $offset     = ($page - 1) * $per_page;

        $where  = "slug IS NOT NULL AND slug != ''";
        $params = array();
        if ('' !== (string) $search) {
            $like     = '%' . $wpdb->esc_like((string) $search) . '%';
            $where   .= ' AND (slug LIKE %s OR business_name LIKE %s)';
            $params[] = $like;
            $params[] = $like;
        }

        $fetch = function () use ($wpdb, $table_name, $where, $params, $per_page, $offset) {
            $total = $params
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- the %s placeholders are in $where.
                ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_name} WHERE {$where}", $params))
                : self::listing_count();

            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- the %s placeholders are in $where.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, slug, business_name, updated_at FROM {$table_name}
                 WHERE {$where} ORDER BY business_name ASC, id ASC LIMIT %d OFFSET %d",
                array_merge($params, array($per_page, $offset))
            ));

            $urls = array();
            foreach ((array) $rows as $row) {
                $urls[] = array(
                    'url'        => TURNKEYDIR_Listing::get_listing_permalink($row),
                    'title'      => '' !== (string) $row->business_name ? $row->business_name : $row->slug,
                    'lastmod'    => !empty($row->updated_at) ? strtotime($row->updated_at . ' UTC') : 0,
                    'priority'   => '0.8',
                    'changefreq' => 'weekly',
                    'type'       => 'listing',
                    'listing_id' => $row->id,
                );
            }
            return array('urls' => $urls, 'total' => $total);
        };

        // Only the plain (no search) pages are cached; searches vary freely.
        $data = $params
            ? $fetch()
            : TURNKEYDIR_Cache::remember('sitemap_html_' . $per_page . '_' . $page, $fetch, HOUR_IN_SECONDS, $page <= 100);

        return array(
            'urls'        => $data['urls'],
            'total'       => $data['total'],
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => max(1, (int) ceil($data['total'] / $per_page)),
        );
    }
}
