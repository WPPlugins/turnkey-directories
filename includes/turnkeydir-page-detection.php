<?php
/**
 * Page-detection helpers.
 *
 * Single source of truth for "is the current frontend request a TurnkeyDir-owned
 * page that needs the plugin's CSS / JS?". Every page check in the plugin
 * — frontend enqueues, body_class filter, wp_head inline-CSS blocks — calls
 * turnkeydir_is_plugin_page() to make that decision.
 *
 * Why this exists: prior to v2.16 the plugin enqueued ~15 stylesheets and
 * several scripts on every WordPress page on the host site, plus injected
 * the body class `tkd-active` and a `:root { --tkd-* }` inline style
 * block via wp_head. That broke theme typography on non-plugin pages
 * (marketing homepages, blog posts, About pages) and cost ~40 mobile
 * PageSpeed points on those pages. See TurnkeyDir-PLUGIN-CSS-INTERFERENCE-REPORT.md
 * at the repo root for the full bug write-up.
 *
 * @package TurnKey Directories
 * @since   2.16.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * True if the current frontend request is a TurnkeyDir-owned route (niche /
 * country / state / city / single listing). Cheap query-var check shared
 * by several callers that don't need the full turnkeydir_is_plugin_page() set.
 *
 * Used to replace four duplicate private is_directory_page() methods in:
 *   - TURNKEYDIR_Customer_Portal
 *   - TURNKEYDIR_Link_Network_Footer
 *   - TURNKEYDIR_Ajax_Handlers
 *   - TURNKEYDIR_Performance_Optimizer (old name: is_plugin_page())
 *
 * Mirrors the conditional template enqueue logic in class-turnkeydir-public.php.
 *
 * @since 2.16.0
 * @return bool
 */
function turnkeydir_is_directory_route() {
    return (bool) (
        get_query_var('turnkeydir_category') ||
        get_query_var('turnkeydir_country') ||
        get_query_var('turnkeydir_state') ||
        get_query_var('turnkeydir_city') ||
        get_query_var('turnkeydir_business_name') ||
        get_query_var('turnkeydir_business') ||
        get_query_var('turnkeydir_business_niche') ||
        get_query_var('turnkeydir_directory')
    );
}

/**
 * True if the current request URL is /customer-portal or /customer-portal/login.
 * Checks both the query var (set by the rewrite rule) and a literal URI
 * prefix, because some hosts strip query vars on canonical redirects
 * before WP populates them.
 *
 * @since 2.16.0
 * @return bool
 */
function turnkeydir_is_customer_portal_route() {
    if (get_query_var('turnkeydir_customer_portal')) {
        return true;
    }

    if ('' !== turnkeydir_request_uri()) {
        $uri = wp_parse_url(turnkeydir_request_uri(), PHP_URL_PATH);
        if (is_string($uri) && (strpos($uri, '/customer-portal/') === 0 || $uri === '/customer-portal')) {
            return true;
        }
    }

    return false;
}

/**
 * True if the current frontend request renders TurnkeyDir plugin UI and therefore
 * needs the plugin's CSS / JS / body classes / wp_head inline styles.
 *
 * Returns false for:
 *   - admin requests, AJAX, REST, cron (those have no frontend chrome)
 *   - WordPress pages that aren't TurnkeyDir-owned (homepage, blog posts, etc.)
 *   - any page that doesn't match one of the cases below
 *
 * Returns true for:
 *   - any TurnkeyDir route (listing / niche / country / state / city / directory)
 *     — covered by turnkeydir_is_directory_route()
 *   - the customer portal (/customer-portal/, /customer-portal/login/)
 *   - the HTML sitemap (/sitemap.html — XML variant skipped, no CSS needed)
 *   - the configured "niche homepage" WP page (settings: turnkeydir_niche_page_id /
 *     turnkeydir_niche_page_slug)
 *   - any WP page or post whose content contains one of the plugin's
 *     shortcodes: [turnkeydir_dynamic_directory] or [turnkeydir_city_directory]
 *
 * The niche widget (TURNKEYDIR_Niche_Widget) is intentionally NOT covered here.
 * Its dedicated stylesheet is tiny (~5KB) and is scoped separately by
 * is_active_widget() inside TURNKEYDIR_Niche_Page_Manager::enqueue_widget_styles().
 * Loading the full bundle based on widget presence would over-enqueue on
 * every page that displays the widget's sidebar.
 *
 * Result is cached per-request because some callers (e.g. the bundle
 * enqueue, the body_class filter, the wp_head inline-style action) all
 * fire within the same request. The cache key is a single bool — no
 * arguments — so a static var is enough.
 *
 * Filterable via `turnkeydir_is_plugin_page` so site owners can force-enable
 * the plugin's CSS on a custom landing page without touching core code.
 *
 * @since 2.16.0
 * @return bool
 */
function turnkeydir_is_plugin_page() {
    static $cached = null;
    if (null !== $cached) {
        return (bool) apply_filters('turnkeydir_is_plugin_page', $cached);
    }

    $result = turnkeydir_detect_plugin_page();

    // Remember the answer only once the main query is known: a call made
    // earlier (before 'wp') would otherwise fix "false" for the request.
    if (did_action('wp') || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        $cached = $result;
    }
    return (bool) apply_filters('turnkeydir_is_plugin_page', $result);
}

/**
 * Uncached detection behind turnkeydir_is_plugin_page().
 *
 * @return bool
 */
function turnkeydir_detect_plugin_page() {

    // Background / non-frontend contexts never need frontend CSS.
    // is_admin() is true for /wp-admin/* requests including admin-ajax.php,
    // but admin-ajax can also serve frontend AJAX — so we still check
    // wp_doing_ajax() explicitly.
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }

    // A "not found" reply is the theme's 404 page, even when the URL looked
    // like a directory route (a deleted listing, an unknown city) or a
    // customer-portal path: it gets no directory CSS and no credit.
    if (did_action('wp') && is_404()) {
        return false;
    }

    // Standard TurnkeyDir routes — query-var based, populated by rewrite rules.
    if (turnkeydir_is_directory_route()) {
        return true;
    }

    // Customer portal (/customer-portal, /customer-portal/login).
    if (turnkeydir_is_customer_portal_route()) {
        return true;
    }


    // HTML sitemap. XML sitemap doesn't need CSS, so skip that case.
    if (get_query_var('turnkeydir_sitemap') === 'html') {
        return true;
    }

    // Configured niche homepage. Site owners set this in the admin during
    // installation; either an explicit page ID or a slug. Both options are
    // checked because the install wizard has historically populated only
    // one or the other depending on plugin version.
    if (function_exists('is_page')) {
        $niche_page_id = (int) get_option('turnkeydir_niche_page_id', 0);
        if ($niche_page_id > 0 && is_page($niche_page_id)) {
            return true;
        }

        $niche_page_slug = get_option('turnkeydir_niche_page_slug', '');
        if (!empty($niche_page_slug) && is_page($niche_page_slug)) {
            return true;
        }
    }

    // Shortcode in current post / page content. Two shortcodes can render
    // the full plugin UI on an arbitrary WP page:
    //   [turnkeydir_dynamic_directory]  (the active one, used by routing)
    //   [turnkeydir_city_directory]     (legacy backward-compat)
    // has_shortcode() needs the post content; it's safe to call once $post
    // is set up, which is true by the time wp_enqueue_scripts fires.
    if (function_exists('has_shortcode')) {
        $post = get_post();
        if ($post && is_string($post->post_content) && $post->post_content !== '') {
            if (has_shortcode($post->post_content, 'turnkeydir_dynamic_directory') ||
                has_shortcode($post->post_content, 'turnkeydir_city_directory')) {
                return true;
            }
        }
    }

    return false;
}
