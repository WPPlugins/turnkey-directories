<?php
/**
 * Directory URL router.
 *
 * Directory pages are virtual: /{niche}/{country}/{state}/{city}/{business}/.
 * Up to 3.1.3 they were matched by top-priority catch-all rewrite rules for
 * every 2-, 3-, 4- and 5-segment path, which captured ordinary WordPress URLs
 * site-wide (category, tag, author and date archives, comment feeds, child
 * pages, WooCommerce products …) and turned them into 404s.
 *
 * The plugin now registers no directory rewrite rules. WordPress parses every
 * request natively; a late `request` filter then *claims* a path only when its
 * first segment is a niche that exists in the listings table and its second
 * segment is a country listed under that niche (or, for a single segment, when
 * WordPress found nothing else at that path). Anything else is left exactly as
 * WordPress resolved it.
 *
 * Also handled here:
 *  - route query vars supplied in the query string are always discarded
 *    (they used to turn any page into a directory page);
 *  - unknown states / cities / businesses return a real 404;
 *  - alias and legacy URLs 301 to the canonical URL (never rewriting data);
 *  - the niche landing page (a real WP page) paginates with ?tkd_page=N.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix + constant; values are prepared placeholders.

class TURNKEYDIR_Router {

    /**
     * Query vars that describe a directory route. None of them can be set
     * from the query string.
     */
    const ROUTE_VARS = array(
        'turnkeydir_category',
        'turnkeydir_country',
        'turnkeydir_state',
        'turnkeydir_city',
        'turnkeydir_business',
        'turnkeydir_business_niche',
        'turnkeydir_business_name',
        'turnkeydir_directory',
    );

    /**
     * Route types by number of path segments.
     */
    const TYPES = array(1 => 'niche', 2 => 'country', 3 => 'state', 4 => 'city', 5 => 'listing');

    /**
     * The claimed route for the current request, or null.
     *
     * Keys: type, segments (sanitized slugs), scope (resolved stored values),
     *       listing (row, listing routes), redirect (URL), exists (bool).
     *
     * @var array|null
     */
    private static $route = null;

    /**
     * Pending redirect decided before the query ran (legacy/pagination).
     *
     * @var string
     */
    private static $early_redirect = '';

    /**
     * Whether the current request is the configured niche landing page.
     *
     * @var bool
     */
    private static $is_niche_page = false;

    /**
     * Register hooks.
     */
    public static function init() {
        add_filter('query_vars', array(__CLASS__, 'query_vars'));
        add_filter('request', array(__CLASS__, 'claim_request'), 20);
        add_action('parse_query', array(__CLASS__, 'parse_query'));
        add_filter('posts_pre_query', array(__CLASS__, 'posts_pre_query'), 10, 2);
        add_filter('pre_handle_404', array(__CLASS__, 'pre_handle_404'), 10, 2);
        add_filter('redirect_canonical', array(__CLASS__, 'redirect_canonical'), 10, 1);
        add_action('template_redirect', array(__CLASS__, 'template_redirect'), 1);
        add_filter('template_include', array(__CLASS__, 'template_include'), 99);
        add_action('init', array(__CLASS__, 'maybe_flush_legacy_rules'), 99);
    }

    /**
     * Register the route query vars (+ the niche-page pagination var).
     *
     * @param array $vars Public query vars.
     * @return array
     */
    public static function query_vars($vars) {
        foreach (self::ROUTE_VARS as $var) {
            $vars[] = $var;
        }
        $vars[] = 'tkd_page';
        return $vars;
    }

    /**
     * The claimed route for this request (null when not a directory route).
     *
     * @return array|null
     */
    public static function current() {
        return self::$route;
    }

    /**
     * The route type ('niche', 'country', 'state', 'city', 'listing'),
     * 'niche_page' for the landing page, or '' when not a directory page.
     *
     * @return string
     */
    public static function route_type() {
        if (self::$route) {
            return self::$route['type'];
        }
        return self::$is_niche_page ? 'niche_page' : '';
    }

    /**
     * The listing row resolved for a listing route.
     *
     * @return object|null
     */
    public static function current_listing() {
        return (self::$route && !empty(self::$route['listing'])) ? self::$route['listing'] : null;
    }

    /**
     * Resolved stored values for the current route (level => values).
     *
     * @return array
     */
    public static function scope() {
        return self::$route ? self::$route['scope'] : array();
    }

    /**
     * `request` filter: decide whether this path is a directory route.
     *
     * @param array $query_vars Query vars WordPress parsed.
     * @return array
     */
    public static function claim_request($query_vars) {
        self::$route          = null;
        self::$early_redirect = '';
        self::$is_niche_page  = false;

        // Route vars can only legitimately come from this filter. Anything
        // already present was supplied in the query string.
        foreach (self::ROUTE_VARS as $var) {
            unset($query_vars[$var]);
        }

        if (!isset($GLOBALS['wp']) || !is_object($GLOBALS['wp'])) {
            return $query_vars;
        }

        $path = trim((string) $GLOBALS['wp']->request, '/');

        // Niche landing page pagination: WordPress 404s ?page=N on a page
        // without <!--nextpage-->, so move it to tkd_page before that happens.
        // The target is the landing page's own address: /landing-page/2/
        // must go to /landing-page/?tkd_page=2, not back to /landing-page/2/
        // (up to 3.1.7 it redirected to itself in a loop).
        if (isset($query_vars['page']) && '' !== $query_vars['page'] && self::is_niche_page_request($query_vars, $path)) {
            $page = (int) $query_vars['page']; // -5 is page 1, not page 5
            unset($query_vars['page']);
            $landing = self::landing_page_url();
            if ($page > 1 && $landing) {
                self::$early_redirect = add_query_arg('tkd_page', $page, remove_query_arg('page', self::with_query_string($landing)));
            }
        }

        if ('' === $path) {
            // Landing page set as the static front page: WordPress only treats
            // "/" as the front page when no other public query var is present,
            // so "/?tkd_page=2" or the search form's "/?search=..." would show
            // the blog index. The directory template reads both values from
            // $_GET, so they are dropped from the main query here.
            if (self::is_niche_page_request($query_vars, $path)) {
                unset($query_vars['tkd_page'], $query_vars['search']);
            }
            return $query_vars;
        }

        $raw_segments = explode('/', $path);
        if (count($raw_segments) > 5) {
            return $query_vars;
        }
        $segments = array();
        foreach ($raw_segments as $segment) {
            $segments[] = sanitize_title(rawurldecode($segment));
        }
        if (in_array('', $segments, true)) {
            return $query_vars;
        }

        // Legacy /directory/ (and /directory/page/N/) → the niche landing page.
        if ('directory' === $segments[0] && (1 === count($segments) || (3 === count($segments) && 'page' === $segments[1]))
            && !self::wordpress_resolves($query_vars)) {
            $target = self::landing_page_url();
            if ($target) {
                self::$early_redirect = self::with_query_string($target);
            }
            return $query_vars;
        }

        $niche_values = TURNKEYDIR_Route_Registry::values('niche', $segments[0]);
        if (empty($niche_values) || self::is_reserved_slug($segments[0])) {
            return $query_vars;
        }

        $count = count($segments);
        $scope = array('niche' => $niche_values);

        if (1 === $count) {
            // A niche root is claimed only when WordPress found nothing real
            // at this path (the main niche's landing page is a real WP page).
            if (self::wordpress_resolves($query_vars)) {
                return $query_vars;
            }
        } else {
            $country_values = TURNKEYDIR_Route_Registry::values('country', $segments[1], $scope);
            $unknown_country = empty($country_values) && 5 === $count && 'unknown-country' === $segments[1];
            if (empty($country_values) && !$unknown_country) {
                return $query_vars; // not a directory URL — leave it to WordPress
            }
            if (!$unknown_country) {
                $scope['country'] = $country_values;
            }
        }

        $new = array('turnkeydir_category' => $segments[0]);
        if ($count >= 2) {
            $new['turnkeydir_country'] = $segments[1];
        }
        if ($count >= 3) {
            $new['turnkeydir_state'] = $segments[2];
        }
        if ($count >= 4) {
            $new['turnkeydir_city'] = $segments[3];
        }
        if (5 === $count) {
            // Both names are read by templates and by the Pro add-on.
            $new['turnkeydir_business']       = $segments[4];
            $new['turnkeydir_business_niche'] = $segments[0];
            $new['turnkeydir_business_name']  = $segments[4];
        }
        if (isset($query_vars['tkd_page'])) {
            $new['tkd_page'] = absint($query_vars['tkd_page']);
        }

        self::$route = array(
            'type'     => self::TYPES[$count],
            'segments' => $segments,
            'raw'      => $raw_segments,
            'scope'    => $scope,
            'listing'  => null,
            'redirect' => '',
            'exists'   => null,
        );

        return $new;
    }

    /**
     * `parse_query`: a virtual directory page is not the blog home.
     *
     * @param WP_Query $query Query.
     */
    public static function parse_query($query) {
        if (!self::$route || !$query->is_main_query()) {
            return;
        }
        $query->is_home       = false;
        $query->is_archive    = false;
        $query->is_singular   = false;
        $query->is_page       = false;
        $query->is_single     = false;
        $query->is_posts_page = false;
    }

    /**
     * Skip the (pointless) main posts query on virtual routes.
     *
     * @param array|null $posts Posts or null.
     * @param WP_Query   $query Query.
     * @return array|null
     */
    public static function posts_pre_query($posts, $query) {
        if (self::$route && $query->is_main_query()) {
            $query->found_posts   = 0;
            $query->max_num_pages = 0;
            return array();
        }
        return $posts;
    }

    /**
     * Decide 200 vs 404 for claimed routes (WordPress would 404 them for
     * having no posts).
     *
     * @param bool     $preempt  Whether to short-circuit.
     * @param WP_Query $wp_query Main query.
     * @return bool
     */
    public static function pre_handle_404($preempt, $wp_query) {
        if (!self::$route) {
            return $preempt;
        }

        if (self::route_exists()) {
            status_header(200);
            return true;
        }

        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        return true;
    }

    /**
     * WordPress must not "guess" a redirect for directory URLs.
     *
     * @param string|false $redirect_url Proposed redirect.
     * @return string|false
     */
    public static function redirect_canonical($redirect_url) {
        if (self::$route || self::$is_niche_page) {
            return false;
        }
        return $redirect_url;
    }

    /**
     * Redirects + niche landing page detection.
     */
    public static function template_redirect() {
        if (self::$early_redirect) {
            wp_safe_redirect(self::$early_redirect, 301);
            exit;
        }

        if (self::$route) {
            if (!empty(self::$route['redirect']) && !is_404()) {
                wp_safe_redirect(self::$route['redirect'], 301);
                exit;
            }
            return;
        }

        // The configured niche landing page is a real WordPress page that
        // renders the directory template.
        $niche_page_id = (int) get_option('turnkeydir_niche_page_id');
        if (!$niche_page_id) {
            return;
        }
        $is_front = is_front_page() && 'page' === get_option('show_on_front') && (int) get_option('page_on_front') === $niche_page_id;
        if (!is_page($niche_page_id) && !$is_front) {
            return;
        }

        self::$is_niche_page = true;
        $category = get_option('turnkeydir_niche_page_category');
        $slug     = $category ? sanitize_title($category) : (string) get_option('turnkeydir_niche_page_slug');
        set_query_var('turnkeydir_category', $slug);

        if ($is_front) {
            global $wp_query;
            $wp_query->is_home     = false;
            $wp_query->is_page     = true;
            $wp_query->is_singular = true;
            $wp_query->is_archive  = false;
        }
    }

    /**
     * Pick the directory template for claimed routes / the landing page.
     *
     * @param string $template Template WordPress chose.
     * @return string
     */
    public static function template_include($template) {
        if (is_404()) {
            return $template;
        }

        $type = self::route_type();
        if ('' === $type) {
            return $template;
        }

        switch ($type) {
            case 'listing':
                if (!class_exists('TURNKEYDIR_Listing')) {
                    require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-listing.php';
                }
                return TURNKEYDIR_Listing::display_listing($template);
            case 'city':
                return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-city.php';
            case 'state':
                return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-state.php';
            case 'country':
                return TURNKEYDIR_PLUGIN_DIR . 'public/templates/dynamic-country.php';
            case 'niche':
            case 'niche_page':
            default:
                return TURNKEYDIR_PLUGIN_DIR . 'public/templates/modern-niche.php';
        }
    }

    /**
     * The URL of the niche landing page (target for legacy /directory/).
     *
     * @return string
     */
    public static function landing_page_url() {
        $page_id = (int) get_option('turnkeydir_niche_page_id');
        if ($page_id && 'publish' === get_post_status($page_id)) {
            return (string) get_permalink($page_id);
        }
        $slug = (string) get_option('turnkeydir_niche_page_slug');
        return $slug ? home_url(user_trailingslashit($slug)) : '';
    }

    /**
     * One-time flush of the rewrite rules stored by 3.1.3 and earlier,
     * which still contain the site-wide catch-all directory rules.
     */
    public static function maybe_flush_legacy_rules() {
        $rules = get_option('rewrite_rules');
        if (!is_array($rules)) {
            return;
        }
        foreach (array_keys($rules) as $regex) {
            if (0 === strpos($regex, '^(?!wp-json|wp-admin|wp-login|wp-content|wp-includes')) {
                flush_rewrite_rules(false);
                return;
            }
        }
    }

    /**
     * Does the claimed route point at data that exists? Also records the
     * canonical-URL redirect for alias / legacy URLs.
     *
     * @return bool
     */
    private static function route_exists() {
        if (null !== self::$route['exists']) {
            return self::$route['exists'];
        }

        $segments = self::$route['segments'];
        $scope    = self::$route['scope'];
        $type     = self::$route['type'];
        $exists   = true;

        if ('listing' === $type) {
            $exists = self::resolve_listing();
        } else {
            $levels = array('state' => 2, 'city' => 3);
            foreach ($levels as $level => $index) {
                if (!isset($segments[$index])) {
                    break;
                }
                $values = TURNKEYDIR_Route_Registry::values($level, $segments[$index], $scope);
                if (empty($values)) {
                    $exists = false;
                    break;
                }
                $scope[$level] = $values;
            }
            self::$route['scope'] = $scope;

            // Canonical form (e.g. /roofing/usa/ → /roofing/us/, upper-case
            // or percent-encoded segments → the lower-case slug).
            if ($exists) {
                $canonical = self::canonical_path($segments, $scope);
                if ($canonical !== implode('/', self::$route['raw'])) {
                    self::$route['redirect'] = self::with_query_string(home_url(user_trailingslashit($canonical)));
                }
            }
        }

        self::$route['exists'] = $exists;
        return $exists;
    }

    /**
     * Resolve the listing for a 5-segment route: exact stored slug, or a
     * strict component match (then 301 to the canonical permalink).
     *
     * @return bool
     */
    private static function resolve_listing() {
        global $wpdb;
        $table    = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $segments = self::$route['segments'];
        $slug     = implode('/', $segments);

        $listing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE slug = %s LIMIT 1", $slug));

        if (!$listing) {
            // Legacy or stale URL: same niche/country/state/city values and a
            // business name whose slug matches. Never guesses across
            // locations and never writes to the database.
            $where  = array();
            $params = array();
            $scope  = array();
            $ok     = true;
            foreach (array('niche' => 0, 'country' => 1, 'state' => 2, 'city' => 3) as $level => $index) {
                $values = TURNKEYDIR_Route_Registry::values($level, $segments[$index], $scope);
                if (empty($values)) {
                    $ok = false;
                    break;
                }
                TURNKEYDIR_Route_Registry::add_condition($where, $params, $level, $segments[$index], $scope);
            }
            if ($ok) {
                // Every listing of the city, 2,000 names at a time (a large
                // city can have thousands). Of two with the same name, the
                // one with the lowest ID.
                $last_id = 0;
                $found   = 0;
                do {
                    $candidates = (array) $wpdb->get_results($wpdb->prepare(
                        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the %s placeholders are inside $where (built by add_condition()).
                        "SELECT id, business_name FROM {$table} WHERE " . implode(' AND ', $where) . ' AND id > %d ORDER BY id ASC LIMIT 2000',
                        array_merge($params, array($last_id))
                    ));
                    foreach ($candidates as $candidate) {
                        $last_id = (int) $candidate->id;
                        if (sanitize_title($candidate->business_name) === $segments[4]) {
                            $found = $last_id;
                            break;
                        }
                    }
                } while (!$found && 2000 === count($candidates));
                if ($found) {
                    $listing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $found));
                }
            }
            if (!$listing) {
                /**
                 * Filters the listing an unknown listing URL now belongs to,
                 * e.g. after the business owner renamed the listing.
                 *
                 * @since 3.1.4
                 * @param int|null $listing_id Listing id, or null when unknown.
                 * @param string   $slug       Requested slug.
                 */
                $moved = (int) apply_filters('turnkeydir_listing_redirect_slug', null, $slug);
                if ($moved > 0) {
                    $listing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $moved));
                }
            }
            if ($listing) {
                self::$route['redirect'] = self::with_query_string(TURNKEYDIR_Listing::get_listing_permalink($listing));
            }
        } elseif ($slug !== implode('/', self::$route['raw'])) {
            // Upper-case / encoded variant of the stored slug.
            self::$route['redirect'] = self::with_query_string(TURNKEYDIR_Listing::get_listing_permalink($listing));
        }

        self::$route['listing'] = $listing ?: null;
        return (bool) $listing;
    }

    /**
     * Canonical path for a non-listing route (stored values → slugs).
     *
     * @param array $segments Sanitized segments.
     * @param array $scope    Resolved values per level.
     * @return string
     */
    private static function canonical_path($segments, $scope) {
        $parts = array($segments[0]);
        foreach (array('country' => 1, 'state' => 2, 'city' => 3) as $level => $index) {
            if (!isset($segments[$index])) {
                break;
            }
            $values = isset($scope[$level]) ? $scope[$level] : array();
            $slug   = $values ? TURNKEYDIR_Route_Registry::slug($values[0]) : $segments[$index];
            // Keep the requested slug when it already names one of the stored values.
            foreach ($values as $value) {
                if (TURNKEYDIR_Route_Registry::slug($value) === $segments[$index]) {
                    $slug = $segments[$index];
                    break;
                }
            }
            $parts[] = $slug;
        }
        return implode('/', $parts);
    }

    /**
     * Whether WordPress's own parse found real content for these vars.
     *
     * @param array $query_vars Parsed query vars.
     * @return bool
     */
    private static function wordpress_resolves($query_vars) {
        if (!empty($query_vars['error'])) {
            return false;
        }
        if (!empty($query_vars['pagename'])) {
            return (bool) get_page_by_path($query_vars['pagename']);
        }
        if (!empty($query_vars['name'])) {
            $post_type = !empty($query_vars['post_type']) ? $query_vars['post_type'] : 'any';
            $found     = get_posts(array(
                'name'             => $query_vars['name'],
                'post_type'        => $post_type,
                'post_status'      => 'publish',
                'posts_per_page'   => 1,
                'fields'           => 'ids',
                'no_found_rows'    => true,
            )); // get_posts() skips query filters by default.
            return !empty($found);
        }
        if (!empty($query_vars['attachment'])) {
            return (bool) get_page_by_path($query_vars['attachment'], OBJECT, 'attachment');
        }
        foreach ($query_vars as $key => $value) {
            if (in_array($key, array('page', 'paged', 'tkd_page'), true)) {
                continue;
            }
            if ('' !== $value && null !== $value) {
                return true; // any other WordPress var (taxonomy, feed, post type…)
            }
        }
        return false;
    }

    /**
     * First path segments owned by WordPress or other plugins.
     *
     * @param string $slug Sanitized first segment.
     * @return bool
     */
    private static function is_reserved_slug($slug) {
        global $wp_rewrite;

        $reserved = array('wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'comments', 'embed', 'page', 'search', 'author', 'customer-portal');
        $reserved[] = rest_get_url_prefix();
        $reserved[] = get_option('category_base') ? trim(get_option('category_base'), '/') : 'category';
        $reserved[] = get_option('tag_base') ? trim(get_option('tag_base'), '/') : 'tag';
        if ($wp_rewrite instanceof WP_Rewrite) {
            $reserved[] = $wp_rewrite->author_base;
            $reserved[] = $wp_rewrite->search_base;
            $reserved[] = $wp_rewrite->pagination_base;
            $reserved[] = $wp_rewrite->comments_base;
            $reserved[] = $wp_rewrite->feed_base;
        }
        foreach (get_post_types(array('public' => true), 'objects') as $post_type) {
            if (!empty($post_type->rewrite['slug'])) {
                $reserved[] = strtok(trim($post_type->rewrite['slug'], '/'), '/');
            }
            if (is_string($post_type->has_archive) && '' !== $post_type->has_archive) {
                $reserved[] = strtok(trim($post_type->has_archive, '/'), '/');
            }
        }
        foreach (get_taxonomies(array('public' => true), 'objects') as $taxonomy) {
            if (!empty($taxonomy->rewrite['slug'])) {
                $reserved[] = strtok(trim($taxonomy->rewrite['slug'], '/'), '/');
            }
        }

        /**
         * Filter first URL segments the directory must never claim.
         *
         * @since 3.1.4
         * @param string[] $reserved Reserved first segments.
         */
        $reserved = (array) apply_filters('turnkeydir_reserved_slugs', $reserved);

        return in_array($slug, array_map('sanitize_title', array_filter($reserved)), true);
    }

    /**
     * Whether the parsed request targets the niche landing page.
     *
     * @param array  $query_vars Parsed query vars.
     * @param string $path       Request path.
     * @return bool
     */
    private static function is_niche_page_request($query_vars, $path) {
        $page_id = (int) get_option('turnkeydir_niche_page_id');
        if (!$page_id) {
            return false;
        }
        if (!empty($query_vars['page_id']) && (int) $query_vars['page_id'] === $page_id) {
            return true;
        }
        if ('' === $path) {
            if ('page' !== get_option('show_on_front') || (int) get_option('page_on_front') !== $page_id) {
                return false;
            }
            // With plain permalinks every request has an empty path, so "/"
            // is the front page only when nothing else is asked for (?p=,
            // ?page_id=, ?cat=, ?s= ...). Same test as WP_Query::parse_query(),
            // plus the directory's own tkd_page and search. Up to 3.1.7 a
            // post split with <!--nextpage--> could not reach ?page=2.
            $vars = $query_vars;
            if (isset($vars['pagename']) && '' === $vars['pagename']) {
                unset($vars['pagename']);
            }
            $front_vars = array('preview', 'page', 'paged', 'cpage', 'embed', 'tkd_page', 'search');
            return !array_diff(array_keys($vars), $front_vars);
        }
        if (!empty($query_vars['pagename'])) {
            $page = get_page_by_path($query_vars['pagename']);
            return $page && (int) $page->ID === $page_id;
        }
        return false;
    }

    /**
     * Add the current request's query arguments to a redirect URL.
     *
     * Each key and value is re-encoded, so "?search=Austin%2C+TX" still
     * reads "Austin, TX" after the redirect. Up to 3.1.7 the query string
     * went through sanitize_text_field(), which deletes percent-encoded
     * characters ("Austin TX").
     *
     * @param string $url URL.
     * @return string
     */
    private static function with_query_string($url) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- split by wp_parse_str() and every key and value rawurlencode()d below; only used as a redirect URL.
        $query = isset($_SERVER['QUERY_STRING']) ? (string) wp_unslash($_SERVER['QUERY_STRING']) : '';
        if ('' === $query) {
            return $url;
        }
        $args = array();
        wp_parse_str($query, $args);
        return $args ? add_query_arg(self::encode_query_args($args), $url) : $url;
    }

    /**
     * rawurlencode() every key and value (add_query_arg() expects encoded
     * values and adds them as they are).
     *
     * @param array $args Decoded query arguments (may be nested).
     * @return array
     */
    private static function encode_query_args($args) {
        $encoded = array();
        foreach ((array) $args as $key => $value) {
            $encoded[rawurlencode((string) $key)] = is_array($value) ? self::encode_query_args($value) : rawurlencode((string) $value);
        }
        return $encoded;
    }
}
