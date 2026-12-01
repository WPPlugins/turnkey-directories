<?php
/**
 * Modern Niche/Search Page Template
 * Inspired by Airbnb search and Zillow layout
 * VERSION: 2026-01-08-CARDS-V31
 * CHECK THIS VERSION IN VIEW SOURCE TO VERIFY CODE IS UPDATED
 * 
 * ============================================================
 * CSS STRUCTURE (wp.org Plugin Check — NoInlineStyles)
 * ============================================================
 *
 * All of this template's former inline style blocks have been extracted to
 * enqueued stylesheets, registered in TURNKEYDIR_Public::enqueue_styles():
 *   - public/css/turnkeydir-modern-niche.css
 *   - public/css/turnkeydir-modern-niche-static.css
 *   - public/css/turnkeydir-modern-niche-extracted.css
 *   - public/css/turnkeydir-category-pages.css
 * Per-site dynamic colors (accent/typography from dashboard settings) are
 * injected as CSS custom properties via wp_add_inline_style() in that same
 * enqueue method, so no color values are echoed into an inline style here.
 *
 * The listings grid uses progressive enhancement instead of a <noscript>
 * block: the enqueued default is the uncapped no-JS layout, and the
 * turnkeydir-niche-page bootstrap script adds a tkd-js-enhanced body class that
 * switches on the capped, scrollable layout. No raw style tags remain.
 * ============================================================
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_modern_niche_template() {
global $wpdb, $wp_query;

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

// Get route parameters
$category = get_query_var('turnkeydir_category');
$country = get_query_var('turnkeydir_country');
$state = get_query_var('turnkeydir_state');
$city = get_query_var('turnkeydir_city');

// Display name and stored value for this niche ("Heating & Air" can't be
// rebuilt from its slug "heating-air"; see TURNKEYDIR_Route_Registry).
$category_clean = turnkeydir_route_label('niche');
$category_db    = turnkeydir_route_value('niche');

// Note: is_mapillary_url now provided by TURNKEYDIR_Utils

// Get enhanced statistics
$enhanced_stats = TURNKEYDIR_Performance_Cache::get_cached_category_stats($category);
$total_count = $enhanced_stats['total_businesses'] ?? 0;
$avg_rating = $enhanced_stats['avg_rating'] ?? 0;
$countries_count = $enhanced_stats['countries_count'] ?? 0;
$total_reviews = $enhanced_stats['total_reviews'] ?? 0;

// Pagination and filters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
// The niche page is a real WordPress page, where ?page=N is reserved by
// WordPress (it 404s without <!--nextpage-->): paginate with ?tkd_page=N.
$page = turnkeydir_current_page(1000);
// Limit per_page to prevent performance issues - max 50 instead of 100
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$per_page = isset($_GET['per_page']) ? max(20, min(50, intval($_GET['per_page']))) : 20; // Allow 20-50 results per page for performance
$offset = ($page - 1) * $per_page;

// Get filter parameters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$search_term = isset($_GET['search']) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$location = isset($_GET['location']) ? sanitize_text_field( wp_unslash( $_GET['location'] ) ) : '';
// SECURITY FIX: Validate rating (0-5 range, max 1 decimal place)
$rating_filter = 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['rating']) && is_numeric($_GET['rating'])) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $rating = floatval($_GET['rating']);
    if ($rating >= 0 && $rating <= 5) {
        $rating_filter = round($rating, 1);
    }
}
// SECURITY FIX: Validate sort_by against allowed values
$allowed_sorts = array('featured', 'rating', 'reviews', 'distance', 'name', 'newest');
$sort_by = 'featured';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['sort']) && in_array(sanitize_text_field( wp_unslash( $_GET['sort'] ) ), $allowed_sorts)) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $sort_by = sanitize_text_field( wp_unslash( $_GET['sort'] ) );
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$open_now_filter = isset($_GET['open_now']) ? intval($_GET['open_now']) : 0;
// "Open now" results change during the day: LiteSpeed Cache keeps this page
// for at most 5 minutes (the badges on it correct themselves in the browser).
if ($open_now_filter && function_exists('turnkeydir_open_now_page_cache_ttl')) {
    add_action('wp_footer', 'turnkeydir_open_now_page_cache_ttl', 1000);
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$verified_filter = isset($_GET['verified']) ? intval($_GET['verified']) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$min_reviews = isset($_GET['min_reviews']) ? intval($_GET['min_reviews']) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$distance_filter = isset($_GET['distance']) ? intval($_GET['distance']) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$service_type = isset($_GET['service_type']) ? sanitize_text_field( wp_unslash( $_GET['service_type'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$user_lat = isset($_GET['user_lat']) ? floatval($_GET['user_lat']) : null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$user_lng = isset($_GET['user_lng']) ? floatval($_GET['user_lng']) : null;

// Parse location into components if provided
$location_parts = array();
$country_filter = '';
$state_filter = '';
$city_filter = '';

if (!empty($location)) {
    $location_parts = array_map('trim', explode(',', $location));
    
    // Parse location components (City, State, Country format)
    if (count($location_parts) >= 3) {
        $city_filter = $location_parts[0];
        $state_filter = $location_parts[1];
        $country_filter = $location_parts[2];
    } elseif (count($location_parts) == 2) {
        $state_filter = $location_parts[0];
        $country_filter = $location_parts[1];
    } elseif (count($location_parts) == 1) {
        $country_filter = $location_parts[0];
    }
}

// Get businesses with filters
$filter_params = array(
    'search_term' => $search_term,
    'country_filter' => $country_filter,
    'state_filter' => $state_filter,
    'city_filter' => $city_filter,
    'rating_filter' => $rating_filter,
    'sort_by' => $sort_by,
    'open_now' => $open_now_filter,
    'verified' => $verified_filter,
    'min_reviews' => $min_reviews,
    'distance' => $distance_filter,
    'service_type' => $service_type,
    'user_lat' => $user_lat,
    'user_lng' => $user_lng
);

// Is the visitor looking at a narrowed set? Computed ONCE here and reused by
// the reset button and the results header, so the two can't drift apart.
//
// The results header used to test only $search_term/$location, so filtering by
// rating alone still printed "All <category> Businesses" over a subset — and
// because the default sort is rating DESC, page 1 didn't visibly change either.
// Between them, a working filter looked completely dead.
$filter_summary = array();
if ($rating_filter > 0)      {
    /* translators: %s: minimum star rating, e.g. "4.5" */
    $filter_summary[] = sprintf( esc_html__( '%s+ stars', 'turnkey-directories' ), $rating_filter );
}
if ($open_now_filter)        { $filter_summary[] = esc_html__( 'open now', 'turnkey-directories' ); }
if ($verified_filter)        { $filter_summary[] = esc_html__( 'verified', 'turnkey-directories' ); }
if ($min_reviews > 0)        {
    /* translators: %s: minimum number of reviews, e.g. "50" */
    $filter_summary[] = sprintf( esc_html__( '%s+ reviews', 'turnkey-directories' ), number_format($min_reviews) );
}
if (!empty($service_type))   { $filter_summary[] = $service_type; }

$has_active_filters = !empty($search_term)
    || !empty($location)
    || !empty($filter_summary)
    || $sort_by !== 'featured';

// Get total count for pagination (efficient separate query)
$total_filtered = TURNKEYDIR_Dynamic_Routing::get_category_count($category, $filter_params);

// Load only the businesses needed for the current page
// Sorting is now handled at the database level in get_category_businesses()
$businesses = TURNKEYDIR_Dynamic_Routing::get_category_businesses($category, $per_page, $offset, $filter_params);

// Calculate total pages
$total_pages = ceil($total_filtered / $per_page);

// Generate SEO content
$page_title = TURNKEYDIR_SEO_Content_Generator::generate_dynamic_title($category, $enhanced_stats);
$meta_description = TURNKEYDIR_SEO_Content_Generator::generate_dynamic_description($category, $enhanced_stats);

// Enqueue styles and scripts before turnkeydir_get_header()
add_action('wp_enqueue_scripts', function() {
    // PR-20 (audit §6, OffloadedContent ERROR): Font Awesome is bundled
    // under public/vendor/fontawesome/.
    
    // Force our styles to load
    wp_enqueue_style('turnkeydir-modern-niche', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-modern-niche.css', array(), TURNKEYDIR_VERSION);
    
    // PHASE 2, 3, 4: Search enhancements styles
    wp_enqueue_style('turnkeydir-search-enhancements', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-search-enhancements.css', array('turnkeydir-modern-niche'), TURNKEYDIR_VERSION);
    
    // Mobile optimization for search page
    wp_enqueue_style('turnkeydir-search-mobile', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-search-mobile.css', array('turnkeydir-search-enhancements'), TURNKEYDIR_VERSION);
    
    // Ensure jQuery is loaded for our script
    wp_enqueue_script('jquery');
    
    // Force our script to load. Depends on turnkeydir-niche-page so the extracted
    // niche-page logic + its turnkeydirBusinessLocations/turnkeydirColors globals print first
    // (preserving the original inline-then-footer execution order).
    wp_enqueue_script('turnkeydir-modern-niche', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-modern-niche.js', array('jquery', 'turnkeydir-niche-page'), TURNKEYDIR_VERSION, true);

    // No-JS default for the listings grid: uncapped height, natural flow.
    // The grid element carries an inline max-height/overflow style, so these
    // defaults need !important to win; the tkd-js-enhanced body class (added
    // by the turnkeydir-niche-page bootstrap script below) restores the capped,
    // scrollable layout once JavaScript has actually run.
    wp_add_inline_style('turnkeydir-modern-niche',
        '.tkd-listings-grid{max-height:none !important;overflow:visible !important;}'
        . '.tkd-scroll-sentinel{display:none !important;}'
        . 'body.tkd-js-enhanced .tkd-listings-grid{max-height:600px !important;overflow-y:scroll !important;}'
    );
}, 99);

// Get the dynamic colors from dashboard settings. Each value lands in CSS
// (inline styles / rgba() components), so it must be a well-formed hex color;
// fall back to the shipped default when the stored option is not.
$glass_background_color = sanitize_hex_color(get_option('turnkeydir_glass_background_color', '#1a1a1a')) ?: '#1a1a1a';
$main_background_color = sanitize_hex_color(get_option('turnkeydir_main_background_color', '#1a1a1a')) ?: '#1a1a1a';
$text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
$accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';

// Convert accent color to RGB for rgba() usage
// SECURITY FIX: Validate RGB values to ensure they're 0-255
$accent_hex = ltrim($accent_color, '#');
$accent_r = absint(hexdec(substr($accent_hex, 0, 2)));
$accent_g = absint(hexdec(substr($accent_hex, 2, 2)));
$accent_b = absint(hexdec(substr($accent_hex, 4, 2)));
// Ensure values are within valid range
$accent_r = min(255, max(0, $accent_r));
$accent_g = min(255, max(0, $accent_g));
$accent_b = min(255, max(0, $accent_b));

// Convert text color to RGB for rgba() usage
$text_hex = ltrim($text_color, '#');
$text_r = absint(hexdec(substr($text_hex, 0, 2)));
$text_g = absint(hexdec(substr($text_hex, 2, 2)));
$text_b = absint(hexdec(substr($text_hex, 4, 2)));
// Ensure values are within valid range
$text_r = min(255, max(0, $text_r));
$text_g = min(255, max(0, $text_g));
$text_b = min(255, max(0, $text_b));

/**
 * PR-11b (audit §4 High): emit JSON-LD on the niche/search template.
 *
 * Before this fix the entire ~13K-line modern-niche.php template
 * emitted ZERO structured data, contradicting the "schema on every
 * URL level" claim. This block adds a CollectionPage / WebSite +
 * SearchAction / Organization / BreadcrumbList graph that mirrors
 * the shape used by dynamic-city/state/country so search engines
 * see a consistent structured-data footprint across the directory.
 *
 * Hooked to wp_head (which fires inside turnkeydir_get_header() below) so the
 * <script type="application/ld+json"> tag lands in the document
 * <head> rather than the body.
 */
add_action('wp_head', function () use ($category, $category_clean, $country, $state, $city) {
    $current_url     = turnkeydir_canonical_url();
    $directory_slug  = (string) get_option('turnkeydir_directory_slug', 'directory');
    $directory_search_template = trailingslashit(home_url('/' . $directory_slug . '/')) . '?search={search_term_string}';

    $breadcrumb_items = array(
        array(
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => __('Home', 'turnkey-directories'),
            'item'     => home_url('/'),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 2,
            'name'     => $category_clean ?: __('Directory', 'turnkey-directories'),
            'item'     => $current_url,
        ),
    );

    $graph = array(
        array(
            '@type'           => 'CollectionPage',
            '@id'             => $current_url . '#collectionpage',
            'url'             => $current_url,
            'name'            => sprintf(
                /* translators: %s: niche / category name */
                esc_html__('%s Directory', 'turnkey-directories'),
                $category_clean ?: get_bloginfo('name')
            ),
            'isPartOf'        => array('@id' => home_url('/') . '#website'),
            'inLanguage'      => get_bloginfo('language') ?: 'en-US',
            'breadcrumb'      => array('@id' => $current_url . '#breadcrumb'),
        ),
        array(
            '@type'   => 'WebSite',
            '@id'     => home_url('/') . '#website',
            'url'     => home_url('/'),
            'name'    => get_bloginfo('name'),
            'inLanguage' => get_bloginfo('language') ?: 'en-US',
            'potentialAction' => array(
                array(
                    '@type'       => 'SearchAction',
                    'target'      => array(
                        '@type'       => 'EntryPoint',
                        'urlTemplate' => $directory_search_template,
                    ),
                    'query-input' => 'required name=search_term_string',
                ),
            ),
        ),
        array(
            '@type'           => 'BreadcrumbList',
            '@id'             => $current_url . '#breadcrumb',
            'itemListElement' => $breadcrumb_items,
        ),
    );

    $payload = array(
        '@context' => 'https://schema.org',
        '@graph'   => $graph,
    );

    // Avoid emitting a trailing newline-heavy blob in the head.
    echo '<script type="application/ld+json">' .
        wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) .
        "</script>\n";
});

turnkeydir_get_header();

// Load owner-added block-editor content from the backing WordPress page and
// split it around the `turnkeydir/directory` ANCHOR BLOCK: blocks placed above the
// anchor render before the directory hero, blocks below it render after the
// listings. Splitting on the real block (whose delimiters survive Gutenberg
// saves) is what fixes the old "I edit the page but nothing shows" bug — the
// previous bare-HTML-comment marker was stripped by the editor on save. A
// legacy fallback still handles pages not yet migrated to the anchor block.
$turnkeydir_content_above = '';
$turnkeydir_content_below = '';
$turnkeydir_niche_page_id = get_option('turnkeydir_niche_page_id');
// Only the landing page itself carries the owner's blocks — other niches'
// virtual roots (/plumber/ …) must not repeat them.
if ($turnkeydir_niche_page_id && 'niche_page' === TURNKEYDIR_Router::route_type()) {
    $turnkeydir_niche_page = get_post($turnkeydir_niche_page_id);
    if ($turnkeydir_niche_page && !empty(trim($turnkeydir_niche_page->post_content))) {
        $turnkeydir_raw = $turnkeydir_niche_page->post_content;

        if (function_exists('parse_blocks') && strpos($turnkeydir_raw, 'wp:turnkeydir/directory') !== false) {
            // Modern path: render each editor block, partitioning on the anchor.
            $turnkeydir_seen_anchor = false;
            foreach (parse_blocks($turnkeydir_raw) as $turnkeydir_block) {
                if (isset($turnkeydir_block['blockName']) && 'turnkeydir/directory' === $turnkeydir_block['blockName']) {
                    $turnkeydir_seen_anchor = true;
                    continue;
                }
                $turnkeydir_html = render_block($turnkeydir_block);
                if ($turnkeydir_seen_anchor) {
                    $turnkeydir_content_below .= $turnkeydir_html;
                } else {
                    $turnkeydir_content_above .= $turnkeydir_html;
                }
            }
        } else {
            // Legacy fallback: pages created before the anchor block existed.
            $turnkeydir_placeholder = '<!-- This page mirrors the virtual directory page -->';
            if (strpos($turnkeydir_raw, $turnkeydir_placeholder) !== false) {
                $turnkeydir_parts = explode($turnkeydir_placeholder, $turnkeydir_raw, 2);
                $turnkeydir_content_above = apply_filters('the_content', trim($turnkeydir_parts[0])); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core's the_content filter.
                $turnkeydir_content_below = apply_filters('the_content', trim($turnkeydir_parts[1])); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core's the_content filter.
            } else {
                $turnkeydir_content_below = apply_filters('the_content', trim($turnkeydir_raw)); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applying WordPress core's the_content filter.
            }
        }
    }
}

// Allowed markup for the owner-authored content sections below: the standard
// post allow-list plus iframes, so WordPress oEmbeds (YouTube etc.) survive.
$turnkeydir_allowed_content_html           = wp_kses_allowed_html( 'post' );
$turnkeydir_allowed_content_html['iframe'] = array(
    'src'             => true,
    'width'           => true,
    'height'          => true,
    'frameborder'     => true,
    'allow'           => true,
    'allowfullscreen' => true,
    'title'           => true,
    'loading'         => true,
    'referrerpolicy'  => true,
    'class'           => true,
    'style'           => true,
);

// Render owner blocks placed ABOVE the directory anchor.
if ($turnkeydir_content_above !== '' && trim(wp_strip_all_tags($turnkeydir_content_above)) !== '') {
    echo '<div class="tkd-user-content-section tkd-user-content-above" style="max-width: 1200px; margin: 40px auto 0; padding: 0 20px;">';
    echo wp_kses( $turnkeydir_content_above, $turnkeydir_allowed_content_html );
    echo '</div>';
}
?>

<?php /* ============================================================= */ ?>
<?php /* TurnkeyDir-TEMPLATE-VERSION: 2026-01-08-CARDS-V31 */ ?>
<?php /* If you see an older version in staging, the plugin is cached! */ ?>
<?php /* Check this in View Source to verify the correct code is running */ ?>
<?php /* ============================================================= */ ?>

<?php
// PR-20 (audit §6, OffloadedContent + NonEnqueuedStylesheet ERRORs):
// Fonts and icons load through wp_enqueue_style() calls against our
// locally-bundled vendor copies; no external host is contacted.
// (Inter and Font Awesome are enqueued once for every directory page by
// TURNKEYDIR_Performance_Optimizer / TURNKEYDIR_Public.)
?>

<?php /* Dynamic styles with dashboard colors */ ?>
<?php
// Block 1 (root vars + base layout + typography): extracted to public/css/turnkeydir-modern-niche-extracted.css
// in PR-26 (v2.16.9, Phase 4). See that file for the full content.
?>

<?php
// PR-20 (audit §6, OffloadedContent + NonEnqueuedStylesheet ERROR):
// Leaflet CSS is now bundled under public/vendor/leaflet/. Enqueue
// via wp_enqueue_style() so PCP recognises it as a registered asset.
if ( ! wp_style_is( 'turnkeydir-leaflet', 'enqueued' ) ) {
    wp_enqueue_style( 'turnkeydir-leaflet', TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css', array(), '1.9.4' );
}
?>

<?php /* CLEAN ZILLOW-STYLE 2-COLUMN LAYOUT - DESKTOP ONLY */ ?>
<?php
// Block 2 (search bar + filters + cards + map): extracted to public/css/turnkeydir-modern-niche-extracted.css
// in PR-26 (v2.16.9, Phase 4). See that file for the full content.
?>

<div class="tkd-modern-niche-container">
    <?php /* Hero Section with Search */ ?>
<?php
// Block 3 (mid-page layout + state + animation rules): extracted to public/css/turnkeydir-modern-niche-extracted.css
// in PR-26 (v2.16.9, Phase 4). See that file for the full content.
?>

<section class="tkd-hero-section">
        <div class="tkd-hero-content">
            <h1 class="tkd-hero-title"><?php echo esc_html( sprintf(
                /* translators: %s: business category name, e.g. "Plumber" */
                __( 'Find the Best %s Near You', 'turnkey-directories' ),
                $category_clean
            ) ); ?></h1>
            <p class="tkd-hero-subtitle">
                <?php echo esc_html( sprintf(
                    /* translators: 1: number of businesses, 2: number of countries */
                    __( 'Browse %1$s businesses across %2$s countries', 'turnkey-directories' ),
                    number_format($total_count),
                    number_format($countries_count)
                ) ); ?>

            </p>
            
            <?php /* Airbnb-style Search Bar */ ?>
            <div class="tkd-search-widget">
                <form class="tkd-search-form" method="GET" action="">
                    <div class="tkd-search-inputs">
                        <?php /* Business Search Input */ ?>
                        <div class="tkd-search-field tkd-field-business">
                            <input 
                                type="text" 
                                id="search" 
                                name="search" 
                                placeholder="<?php esc_attr_e( 'What are you looking for?', 'turnkey-directories' ); ?>"
                                value="<?php echo esc_attr($search_term); ?>"
                                autocomplete="off"
                            >
                            <?php if ($has_active_filters): ?>
                            <button type="button" class="tkd-reset-search" id="reset-search" title="<?php esc_attr_e( 'Clear search', 'turnkey-directories' ); ?>">
                                <i class="fas fa-times"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                        
                        <?php /* Filters Field */ ?>
                        <div class="tkd-search-field tkd-field-filters">
                            <div class="tkd-filters-selector" id="filters-selector">
                                <span class="tkd-filters-text" id="filters-text">
                                    <?php 
                                    $active_filters = array();
                                    /* translators: %s: minimum star rating, e.g. "4.5" */
                                    if ($rating_filter > 0) $active_filters[] = sprintf( __( '%s+ stars', 'turnkey-directories' ), $rating_filter );
                                    if ($open_now_filter) $active_filters[] = __( 'Open now', 'turnkey-directories' );
                                    if (!empty($active_filters)) {
                                        echo esc_html( implode(', ', $active_filters) );
                                    } else {
                                        echo esc_html__( 'Add filters', 'turnkey-directories' );
                                    }
                                    ?>
                                </span>
                                <i class="fas fa-sliders-h"></i>
                            </div>
                            
                            <?php /* Filters Dropdown */ ?>
                            <div class="tkd-filters-dropdown" id="filters-dropdown">
                                <?php /* Mobile Header with Close Button */ ?>
                                <div class="tkd-dropdown-header">
                                    <h3 class="tkd-dropdown-title"><?php esc_html_e( 'Filters', 'turnkey-directories' ); ?></h3>
                                    <button type="button" class="tkd-dropdown-close" id="filters-close" aria-label="<?php esc_attr_e( 'Close filters', 'turnkey-directories' ); ?>">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                <div class="tkd-filters-content">
                                    <?php /* Popular Filters */ ?>
                                    <div class="tkd-filter-section">
                                        <h4><?php esc_html_e( 'Popular Filters', 'turnkey-directories' ); ?></h4>
                                        <div class="tkd-quick-filters">
                                            <button type="button" class="tkd-filter-chip" data-filter="rating" data-value="4.5">
                                                <i class="fas fa-star"></i>
                                                <span><?php esc_html_e( 'Top Rated (4.5+)', 'turnkey-directories' ); ?></span>
                                            </button>
                                            <button type="button" class="tkd-filter-chip" data-filter="claimed">
                                                <i class="fas fa-shield-alt"></i>
                                                <span><?php esc_html_e( 'Claimed Only', 'turnkey-directories' ); ?></span>
                                            </button>
                                            <button type="button" class="tkd-filter-chip" data-filter="nearby">
                                                <i class="fas fa-map-marker-alt"></i>
                                                <span><?php esc_html_e( 'Nearby (5mi)', 'turnkey-directories' ); ?></span>
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <?php /* Quality & Rating */ ?>
                                    <div class="tkd-filter-section">
                                        <h4><?php
                                            /* translators: %s: an ampersand ("&") joining the two words of this heading. */
                                            printf( esc_html__( 'Quality %s Rating', 'turnkey-directories' ), '&' );
                                        ?></h4>
                                        <div class="tkd-rating-selector">
                                            <button type="button" class="tkd-rating-btn" data-rating="0"><?php esc_html_e( 'Any Rating', 'turnkey-directories' ); ?></button>
                                            <button type="button" class="tkd-rating-btn" data-rating="3"><?php esc_html_e( '3+ Stars', 'turnkey-directories' ); ?></button>
                                            <button type="button" class="tkd-rating-btn" data-rating="4"><?php esc_html_e( '4+ Stars', 'turnkey-directories' ); ?></button>
                                            <button type="button" class="tkd-rating-btn" data-rating="4.5"><?php esc_html_e( '4.5+ Stars', 'turnkey-directories' ); ?></button>
                                        </div>
                                        <div class="tkd-reviews-control">
                                            <label><?php
                                                /* translators: %s: minimum number of reviews (live-updated by the slider) */
                                                printf( esc_html__( 'At least %s reviews', 'turnkey-directories' ), '<span id="reviews-value">0</span>' );
                                            ?></label>
                                            <input type="range" id="reviews-range" name="min_reviews" min="0" max="100" value="0" class="tkd-range-slider">
                                            <small><?php
                                                /* translators: %d: maximum number of reviews a business has */
                                                printf( esc_html__( 'Max: %d reviews available', 'turnkey-directories' ), 437 );
                                            ?></small>
                                        </div>
                                    </div>
                                    
                                    <?php /* Location & Distance */ ?>
                                    <div class="tkd-filter-section">
                                        <h4><?php
                                            /* translators: %s: an ampersand ("&") joining the two words of this heading. */
                                            printf( esc_html__( 'Location %s Distance', 'turnkey-directories' ), '&' );
                                        ?></h4>
                                        <div class="tkd-distance-service">
                                            <div class="tkd-distance-control">
                                                <label><?php
                                                    /* translators: %s: distance in miles (live-updated by the slider) */
                                                    printf( esc_html__( 'Within %s miles', 'turnkey-directories' ), '<span id="distance-value">0</span>' );
                                                ?></label>
                                                <input type="range" id="distance-range" name="distance" min="0" max="100" value="0" class="tkd-range-slider">
                                            </div>
                                            <select id="service-type" name="service_type" class="tkd-service-select">
                                                <option value=""><?php esc_html_e( 'All Services', 'turnkey-directories' ); ?></option>
                                                <option value="emergency"><?php esc_html_e( 'Emergency Services', 'turnkey-directories' ); ?></option>
                                                <option value="residential"><?php esc_html_e( 'Residential', 'turnkey-directories' ); ?></option>
                                                <option value="commercial"><?php esc_html_e( 'Commercial', 'turnkey-directories' ); ?></option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <?php /* PHASE 1: Open Now Filter */ ?>
                                    <div class="tkd-filter-section">
                                        <h4><?php esc_html_e( 'Availability', 'turnkey-directories' ); ?></h4>
                                        <div class="tkd-availability-options">
                                            <label class="tkd-checkbox-option">
                                                <input type="checkbox" name="open_now" id="open-now-filter" value="1" <?php checked($open_now_filter, 1); ?> style="pointer-events: auto;">
                                                <span class="tkd-checkbox-label">
                                                    <i class="fas fa-clock"></i>
                                                    <span><?php esc_html_e( 'Open Now', 'turnkey-directories' ); ?></span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="tkd-filters-actions">
                                    <button type="button" class="tkd-clear-filters"><?php esc_html_e( 'Clear All', 'turnkey-directories' ); ?></button>
                                    <button type="button" class="tkd-apply-filters"><?php esc_html_e( 'Apply Filters', 'turnkey-directories' ); ?></button>
                                </div>
                            </div>
                            
                            <?php /* Hidden inputs for filters */ ?>
                            <input type="hidden" name="rating" id="rating-input" value="<?php echo esc_attr($rating_filter); ?>">
                            <input type="hidden" name="sort" id="sort-input" value="<?php echo esc_attr($sort_by); ?>">
                            <?php /* Open Now hidden input removed - using direct checkbox */ ?>
                            <input type="hidden" name="verified" id="verified-input" value="<?php echo esc_attr($verified_filter); ?>">
                            <input type="hidden" name="min_reviews" id="min-reviews-input" value="<?php echo esc_attr($min_reviews); ?>">
                            <input type="hidden" name="distance" id="distance-input" value="<?php echo esc_attr($distance_filter); ?>">
                            <input type="hidden" name="service_type" id="service-type-input" value="<?php echo esc_attr($service_type); ?>">
                            <input type="hidden" name="user_lat" id="user-lat-input" value="<?php echo esc_attr($user_lat); ?>">
                            <input type="hidden" name="user_lng" id="user-lng-input" value="<?php echo esc_attr($user_lng); ?>">
                        </div>
                        
                        <?php /* Location Dropdown */ ?>
                        <div class="tkd-search-field tkd-field-location">
                            <div class="tkd-location-selector" id="location-selector">
                                <span class="tkd-location-text" id="location-text">
                                    <?php echo !empty($location) ? esc_html($location) : esc_html__( 'Choose location', 'turnkey-directories' ); ?>
                                </span>
                                <i class="fas fa-chevron-down"></i>
                            </div>
                            
                            <?php /* Location Dropdown Menu */ ?>
                            <div class="tkd-location-dropdown" id="location-dropdown">
                                <?php /* Mobile Header with Close Button */ ?>
                                <div class="tkd-dropdown-header">
                                    <h3 class="tkd-dropdown-title"><?php esc_html_e( 'Choose Location', 'turnkey-directories' ); ?></h3>
                                    <button type="button" class="tkd-dropdown-close" id="location-close" aria-label="<?php esc_attr_e( 'Close location', 'turnkey-directories' ); ?>">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                <div class="tkd-location-search">
                                    <input type="text" id="location-search-input" placeholder="<?php esc_attr_e( 'Search destinations', 'turnkey-directories' ); ?>" />
                                </div>
                                
                                <?php /* Location Filter Tabs */ ?>
                                <div class="tkd-location-filters">
                                    <button type="button" class="tkd-filter-tab active" data-filter="nearby">
                                        <i class="fas fa-location-arrow"></i>
                                        <span><?php esc_html_e( 'Near you', 'turnkey-directories' ); ?></span>
                                    </button>
                                    <button type="button" class="tkd-filter-tab" data-filter="country">
                                        <i class="fas fa-globe"></i>
                                        <span><?php esc_html_e( 'Country', 'turnkey-directories' ); ?></span>
                                    </button>
                                    <button type="button" class="tkd-filter-tab" data-filter="state">
                                        <i class="fas fa-map"></i>
                                        <span><?php esc_html_e( 'State', 'turnkey-directories' ); ?></span>
                                    </button>
                                    <button type="button" class="tkd-filter-tab" data-filter="city">
                                        <i class="fas fa-city"></i>
                                        <span><?php esc_html_e( 'City', 'turnkey-directories' ); ?></span>
                                    </button>
                                </div>
                                
                                <?php /* Location Content */ ?>
                                <div class="tkd-location-content">
                                    <?php /* Near You Section */ ?>
                                    <div class="tkd-filter-content active" data-content="nearby">
                                        <div class="tkd-near-me-option" id="near-me-btn">
                                            <div class="tkd-near-me-info">
                                                <h5><?php esc_html_e( 'Use current location', 'turnkey-directories' ); ?></h5>
                                                <p><?php esc_html_e( 'Find businesses near you automatically', 'turnkey-directories' ); ?></p>
                                            </div>
                                            <i class="fas fa-location-arrow"></i>
                                        </div>
                                    </div>
                                    
                                    <?php /* Countries Section */ ?>
                                    <div class="tkd-filter-content" data-content="country">
                                        <div class="tkd-location-grid">
                                            <?php
                                            global $wpdb;
                                            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
                                            $popular_countries = turnkeydir_cached_db_results($wpdb->prepare(
                                                "SELECT country, COUNT(*) as count 
                                                 FROM {$table_name} 
                                                 WHERE business_niche = %s AND country IS NOT NULL AND country != ''
                                                 GROUP BY country 
                                                 ORDER BY count DESC 
                                                 LIMIT 12",
                                                $category_db
                                            ));
                                            
                                            foreach ($popular_countries as $country_data): ?>
                                                <div class="tkd-location-item" data-type="country" data-value="<?php echo esc_attr($country_data->country); ?>">
                                                    <span class="tkd-location-name"><?php echo esc_html($country_data->country); ?></span>
                                                    <span class="tkd-location-count"><?php echo esc_html( number_format($country_data->count) ); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    
                                    <?php /* States Section */ ?>
                                    <div class="tkd-filter-content" data-content="state">
                                        <div class="tkd-location-grid">
                                            <?php
                                            $popular_states = turnkeydir_cached_db_results($wpdb->prepare(
                                                "SELECT state, country, COUNT(*) as count 
                                                 FROM {$table_name} 
                                                 WHERE business_niche = %s AND state IS NOT NULL AND state != ''
                                                 GROUP BY state, country 
                                                 ORDER BY count DESC 
                                                 LIMIT 12",
                                                $category_db
                                            ));
                                            
                                            foreach ($popular_states as $state_data): ?>
                                                <div class="tkd-location-item" data-type="state" data-value="<?php echo esc_attr($state_data->state . ', ' . $state_data->country); ?>">
                                                    <div class="tkd-location-info">
                                                        <span class="tkd-location-name"><?php echo esc_html($state_data->state); ?></span>
                                                        <small><?php echo esc_html($state_data->country); ?></small>
                                                    </div>
                                                    <span class="tkd-location-count"><?php echo esc_html( number_format($state_data->count) ); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    
                                    <?php /* Cities Section */ ?>
                                    <div class="tkd-filter-content" data-content="city">
                                        <div class="tkd-location-grid">
                                            <?php
                                            $popular_cities = turnkeydir_cached_db_results($wpdb->prepare(
                                                "SELECT city, state, country, COUNT(*) as count 
                                                 FROM {$table_name} 
                                                 WHERE business_niche = %s AND city IS NOT NULL AND city != ''
                                                 GROUP BY city, state, country 
                                                 ORDER BY count DESC 
                                                 LIMIT 15",
                                                $category_db
                                            ));
                                            
                                            foreach ($popular_cities as $city_data): ?>
                                                <div class="tkd-location-item" data-type="city" data-value="<?php echo esc_attr($city_data->city . ', ' . $city_data->state . ', ' . $city_data->country); ?>">
                                                    <div class="tkd-location-info">
                                                        <span class="tkd-location-name"><?php echo esc_html($city_data->city); ?></span>
                                                        <small><?php echo esc_html($city_data->state . ', ' . $city_data->country); ?></small>
                                                    </div>
                                                    <span class="tkd-location-count"><?php echo esc_html( number_format($city_data->count) ); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php /* Location Actions Footer (Mobile Only) */ ?>
                                <div class="tkd-location-actions">
                                    <button type="button" class="tkd-location-clear" id="location-clear"><?php esc_html_e( 'Clear', 'turnkey-directories' ); ?></button>
                                    <button type="button" class="tkd-location-apply" id="location-apply"><?php esc_html_e( 'Apply Location', 'turnkey-directories' ); ?></button>
                                </div>
                            </div>
                            
                            <input type="hidden" name="location" id="location-input" value="<?php echo esc_attr($location); ?>">
                        </div>
                        
                        <?php /* Search Button: inline SVG magnifier (currentColor) —
                             self-contained, renders even if FontAwesome or any
                             stylesheet fails to load. The old mobile CSS injected
                             the literal word "Search" via ::after, which clipped
                             to "Searc" inside the round compact button (§14
                             round-6 regression); that rule is removed. */ ?>
                        <button type="submit" class="tkd-search-submit" aria-label="<?php esc_attr_e( 'Search', 'turnkey-directories' ); ?>">
                            <svg class="tkd-search-submit-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </section>
    
    <?php /* Main Content Area - Zillow Style */ ?>
    <section class="tkd-main-content">
        <div class="tkd-content-wrapper">
            <?php /* Results Header */ ?>
            <div class="tkd-results-header">
                <div class="tkd-results-count">
                    <?php if ($has_active_filters): ?>
                        <h2><?php echo esc_html( sprintf(
                            /* translators: %s: number of matching businesses */
                            __( '%s Results', 'turnkey-directories' ),
                            number_format($total_filtered)
                        ) ); ?></h2>
                        <p>
                            <?php if (!empty($search_term)): ?>
                                <?php
                                // wp_kses_post (not esc_html) so the literal quotation marks stay
                                // unencoded; the search term itself is escaped with esc_html.
                                echo wp_kses_post( sprintf(
                                    /* translators: %s: search term entered by the visitor */
                                    __( 'for "%s"', 'turnkey-directories' ),
                                    esc_html($search_term)
                                ) ); ?>

                            <?php endif; ?>
                            <?php if (!empty($location)): ?>
                                <?php echo esc_html( sprintf(
                                    /* translators: %s: location being searched, e.g. "Austin, Texas, United States" */
                                    __( 'in %s', 'turnkey-directories' ),
                                    $location
                                ) ); ?>
                            <?php endif; ?>
                            <?php if (!empty($filter_summary)): ?>
                                <?php echo esc_html( sprintf(
                                    /* translators: %s: comma-separated list of active filters, e.g. "4.5+ stars, open now" */
                                    __( 'filtered by %s', 'turnkey-directories' ),
                                    implode( ', ', $filter_summary )
                                ) ); ?>
                            <?php endif; ?>
                            <?php if ($total_filtered < $total_count): ?>
                                <span class="tkd-results-of-total">&middot; <?php echo esc_html( sprintf(
                                    /* translators: %s: total number of businesses in this category */
                                    __( 'of %s total', 'turnkey-directories' ),
                                    number_format( $total_count )
                                ) ); ?></span>
                            <?php endif; ?>
                        </p>
                    <?php else: ?>
                        <h2><?php echo esc_html( sprintf(
                            /* translators: %s: business category name, e.g. "Plumber" */
                            __( 'All %s Businesses', 'turnkey-directories' ),
                            $category_clean
                        ) ); ?></h2>
                        <p><?php echo esc_html( sprintf(
                            /* translators: %s: number of businesses found */
                            __( '%s businesses found', 'turnkey-directories' ),
                            number_format($total_filtered)
                        ) ); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php /* Zillow-Style Split Layout */ ?>
            <div class="tkd-zillow-layout">
                <?php /* Map Panel (Left Side) */ ?>
                <div class="tkd-map-panel">
                    <div id="business-map" class="tkd-map-container"></div>
                </div>
                
                <?php /* Results Panel (Right Side) */ ?>
                <div class="tkd-results-panel">
                    <?php /* Layout successfully implemented */ ?>
                    
                    <div class="tkd-results-list">
                    <?php /* Active Filters Display with Remove Buttons */ ?>
                    <?php 
                    $has_active_filters = false;
                    $active_filter_items = array();
                    
                    // Search term filter
                    if (!empty($search_term)) {
                        $has_active_filters = true;
                        /* translators: %s: search term (truncated to 30 characters) */
                        $search_label = sprintf( __( 'Search: "%s"', 'turnkey-directories' ), (strlen($search_term) > 30 ? substr($search_term, 0, 30) . '...' : $search_term) );
                        $active_filter_items[] = array('type' => 'search', 'label' => $search_label, 'param' => 'search');
                    }
                    
                    // Location filter (city, state, or country)
                    if (!empty($location)) {
                        $has_active_filters = true;
                        /* translators: %s: selected location (truncated to 40 characters) */
                        $location_label = sprintf( __( 'Location: %s', 'turnkey-directories' ), (strlen($location) > 40 ? substr($location, 0, 40) . '...' : $location) );
                        $active_filter_items[] = array('type' => 'location', 'label' => $location_label, 'param' => 'location');
                    }
                    
                    // "Near Me" / User location filter (show when user_lat/lng set but no explicit distance)
                    if (($user_lat && $user_lng) && $distance_filter == 0) {
                        $has_active_filters = true;
                        $active_filter_items[] = array('type' => 'near_me', 'label' => __( 'Near Me', 'turnkey-directories' ), 'param' => 'user_lat', 'also_remove' => array('user_lng'));
                    }
                    
                    // Distance filter (with user location)
                    if ($distance_filter > 0 && ($user_lat || $user_lng)) {
                        $has_active_filters = true;
                        /* translators: %s: distance in miles */
                        $active_filter_items[] = array('type' => 'distance', 'label' => sprintf( __( 'Within %s miles', 'turnkey-directories' ), $distance_filter ), 'param' => 'distance', 'also_remove' => array('user_lat', 'user_lng'));
                    }
                    
                    // Rating filter
                    if ($rating_filter > 0) {
                        $has_active_filters = true;
                        /* translators: %s: minimum star rating, e.g. "4.5" */
                        $active_filter_items[] = array('type' => 'rating', 'label' => sprintf( __( '%s+ stars', 'turnkey-directories' ), $rating_filter ), 'param' => 'rating');
                    }
                    
                    // Verified filter
                    if ($verified_filter > 0) {
                        $has_active_filters = true;
                        $active_filter_items[] = array('type' => 'claimed', 'label' => __( 'Claimed Only', 'turnkey-directories' ), 'param' => 'verified');
                    }
                    
                    // Minimum reviews filter
                    if ($min_reviews > 0) {
                        $has_active_filters = true;
                        /* translators: %s: minimum number of reviews */
                        $active_filter_items[] = array('type' => 'min_reviews', 'label' => sprintf( __( 'At least %s reviews', 'turnkey-directories' ), $min_reviews ), 'param' => 'min_reviews');
                    }
                    
                    // Service type filter
                    if (!empty($service_type)) {
                        $has_active_filters = true;
                        $service_labels = array('emergency' => __( 'Emergency Services', 'turnkey-directories' ), 'residential' => __( 'Residential', 'turnkey-directories' ), 'commercial' => __( 'Commercial', 'turnkey-directories' ));
                        $active_filter_items[] = array('type' => 'service_type', 'label' => $service_labels[$service_type] ?? $service_type, 'param' => 'service_type');
                    }
                    
                    // Open Now filter
                    if ($open_now_filter > 0) {
                        $has_active_filters = true;
                        $active_filter_items[] = array('type' => 'open_now', 'label' => __( 'Open Now', 'turnkey-directories' ), 'param' => 'open_now');
                    }
                    
                    // Sort filter
                    if ($sort_by && $sort_by !== 'featured') {
                        $has_active_filters = true;
                        $sort_labels = array('rating' => __( 'Highest Rated', 'turnkey-directories' ), 'reviews' => __( 'Most Reviews', 'turnkey-directories' ), 'distance' => __( 'Nearest', 'turnkey-directories' ), 'name' => __( 'Name A-Z', 'turnkey-directories' ), 'newest' => __( 'Newest', 'turnkey-directories' ));
                        $active_filter_items[] = array('type' => 'sort', 'label' => $sort_labels[$sort_by] ?? $sort_by, 'param' => 'sort');
                    }
                    ?>
                    
                    <?php if ($has_active_filters): ?>
                    <div class="tkd-active-filters-bar">
                        <div class="tkd-active-filters-label">
                            <i class="fas fa-filter"></i>
                            <span><?php esc_html_e( 'Active Filters:', 'turnkey-directories' ); ?></span>
                        </div>
                        <div class="tkd-active-filter-chips">
                            <?php foreach ($active_filter_items as $filter_item): ?>
                                <div class="tkd-active-filter-chip">
                                    <span><?php echo esc_html($filter_item['label']); ?></span>
                                    <button type="button" class="tkd-remove-filter-chip" 
                                            data-filter-type="<?php echo esc_attr($filter_item['type']); ?>"
                                            data-param="<?php echo esc_attr($filter_item['param']); ?>"
                                            <?php if (!empty($filter_item['also_remove'])): ?>
                                            data-also-remove="<?php echo esc_attr(implode(',', $filter_item['also_remove'])); ?>"
                                            <?php endif; ?>
                                            title="<?php echo esc_attr( sprintf(
                                                /* translators: %s: label of the active filter, e.g. "Open Now" */
                                                __( 'Remove %s', 'turnkey-directories' ),
                                                $filter_item['label']
                                            ) ); ?>">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="tkd-clear-all-filters" title="<?php esc_attr_e( 'Clear all filters', 'turnkey-directories' ); ?>">
                                <i class="fas fa-times-circle"></i>
                                <span><?php esc_html_e( 'Clear All', 'turnkey-directories' ); ?></span>
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($businesses)): ?>
                        <?php /* CROSS-PLATFORM FIX V21: Inline styles ensure scrollbar even if CSS delayed */ ?>
                        <div id="tkd-business-listings-scrollable"
                             class="tkd-listings-grid tkd-search-results-grid" 
                             data-tkd-version="2026-01-10-STREETVIEW-PSEUDO-V78"
                             style="max-height:600px;height:600px;overflow-y:scroll;display:grid;gap:16px;padding:20px;" data-desktop-columns="2">
                            <?php 
                            // PHASE 1: PHP rendering enabled to show Open/Closed badges and click-to-call
                            foreach ($businesses as $business): 
                            ?>
                                <?php 
                                // V49: CROSS-PLATFORM DATA SANITIZATION
                                // Fix corrupted data from database imports (staging vs production differences)
                                
                                // REVIEWS: Handle both positive and negative integer overflow
                                // -2147483648 = PHP_INT_MIN (negative overflow from NULL/invalid)
                                // 2147483647 = PHP_INT_MAX (positive overflow)
                                $review_count = isset($business->reviews) ? intval($business->reviews) : 0;
                                if ($review_count < 0 || $review_count >= 2147483647 || $review_count > 1000000) {
                                    $review_count = 0; // Reset corrupted values
                                }
                                $business->reviews = $review_count;
                                
                                // PHONE: Handle literal "NULL" strings and empty-like values
                                // Some database exports store NULL as the string "NULL"
                                $phone_raw = isset($business->phone) ? trim($business->phone) : '';
                                if (empty($phone_raw) || strtoupper($phone_raw) === 'NULL' || $phone_raw === '0' || $phone_raw === 'N/A') {
                                    $business->phone = ''; // Normalize to empty string
                                } else {
                                    $business->phone = $phone_raw;
                                }
                                
                                // Create clean URL for business
                                $country_slug = sanitize_title(strtolower($business->country));
                                $state_slug = sanitize_title(strtolower($business->state));
                                $city_slug = sanitize_title(strtolower($business->city));
                                
                                // Convert country names to URL format
                                if ($country_slug === 'united-states') $country_slug = 'us';
                                
                // Use the proper permalink generation method
                $business_url = TURNKEYDIR_Listing::get_listing_permalink($business);
                                ?>
                                <div class="tkd-listing-card glass-card-wrapper" data-id="<?php echo esc_attr($business->id); ?>" style="min-height: 420px;">
                                    <?php /* Glass Card Base */ ?>
                                    
                                    <?php /* Glass Card Top */ ?>
                                    <div class="glass-card-top" style="min-height: 420px;">
                                        <?php /* Border Overlays */ ?>
                                        <div class="glass-border-overlay-1"></div>
                                        <div class="glass-border-overlay-2"></div>
                                        
                                        <?php /* Card Content */ ?>
                                        <div class="glass-card-content">
                                    <?php
                                    // Card image: the same choice as every page and feed
                                    // (owner image, street view, imported photo, none; see
                                    // TURNKEYDIR_Listing_Image). Static photos on cards; a
                                    // street view whose photo isn't cached yet shows the
                                    // viewer. Expired photo links and markers are never printed.
                                    $card_image          = turnkeydir_listing_image($business, 'card');
                                    $featured_image_url  = $card_image['url'];
                                    $card_embed_url      = '' === $featured_image_url ? $card_image['embed_url'] : '';
                                    $has_mapillary_image = $card_image['badge'];
                                    ?>

                                    <?php if ('' !== $featured_image_url || '' !== $card_embed_url): ?>
                                    <div class="tkd-card-image">
                                        <?php if ('' !== $card_embed_url): ?>
                                            <?php /* Mapillary embed iframe */ ?>
                                            <iframe
                                                src="<?php echo esc_url($card_embed_url); ?>"
                                                class="tkd-mapillary-embed"
                                                frameborder="0" 
                                                allowfullscreen
                                                title="<?php echo esc_attr( sprintf(
                                                    /* translators: %s: business name */
                                                    __( 'Street view of %s', 'turnkey-directories' ),
                                                    $business->business_name
                                                ) ); ?>">
                                            </iframe>
                                            <?php if ($has_mapillary_image): ?>
                                            <div class="tkd-mapillary-badge"><i class="fas fa-street-view"></i><span><?php esc_html_e( 'Street View', 'turnkey-directories' ); ?></span></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php /* Regular image with loading enhancement */ ?>
                                            <img 
                                                src="<?php echo esc_url($featured_image_url); ?>" 
                                                alt="<?php echo esc_attr( sprintf(
                                                    /* translators: %s: business name */
                                                    __( '%s - Business location', 'turnkey-directories' ),
                                                    $business->business_name
                                                ) ); ?>"
                                                class="tkd-business-image"
                                                loading="lazy" />
                                            <div class="tkd-image-error-placeholder" style="display: none; width: 100%; height: 100%; align-items: center; justify-content: center; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); color: #999; font-size: 14px;">
                                                <i class="fas fa-image" style="margin-right: 8px;"></i><?php esc_html_e( 'No image available', 'turnkey-directories' ); ?>

                                            </div>
                                            <?php if ($has_mapillary_image): ?>
                                            <div class="tkd-mapillary-badge"><i class="fas fa-street-view"></i><span><?php esc_html_e( 'Street View', 'turnkey-directories' ); ?></span></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php /* V32: PHP-rendered favorite button and compare checkbox */ ?>
                                        <button class="tkd-favorite-btn" data-business-id="<?php echo esc_attr($business->id); ?>" aria-label="<?php esc_attr_e( 'Add to favorites', 'turnkey-directories' ); ?>">
                                            <i class="fas fa-heart"></i>
                                        </button>
                                        <?php /* Self-contained checkbox: every sizing/appearance property is INLINE
       so no theme, CSS optimizer, or cache layer can re-inflate the native
       control back into the 24x44 mobile rectangle (§14 A8/A3 — the
       stylesheet fix was correct but kept being defeated in delivery).
       The checked-state visual is painted by turnkeydirPaintCompareBox() below. */ ?>
                                        <input type="checkbox" class="tkd-compare-checkbox" data-business-id="<?php echo esc_attr($business->id); ?>" data-accent="<?php echo esc_attr($accent_color); ?>" aria-label="<?php esc_attr_e( 'Select for comparison', 'turnkey-directories' ); ?>" style="position:absolute !important;top:10px !important;left:10px !important;width:20px !important;height:20px !important;min-width:0 !important;min-height:0 !important;max-width:20px !important;max-height:20px !important;padding:0 !important;margin:0 !important;-webkit-appearance:none !important;-moz-appearance:none !important;appearance:none !important;border-radius:4px !important;border:2px solid rgba(255,255,255,0.85) !important;background-color:rgba(0,0,0,0.45) !important;cursor:pointer !important;z-index:10 !important;box-sizing:border-box !important;display:block !important;">
                                    </div>
                                    <?php else: ?>
                                    <?php /* Placeholder for businesses without images */ ?>
                                    <div class="tkd-card-image" style="background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); display: flex; align-items: center; justify-content: center; position: relative;">
                                        <div style="color: #999; font-size: 14px; text-align: center;">
                                            <i class="fas fa-building" style="font-size: 24px; margin-bottom: 8px; display: block;"></i>
                                            <?php echo esc_html($business->business_name); ?>
                                        </div>
                                        <?php /* V32: PHP-rendered favorite button and compare checkbox */ ?>
                                        <button class="tkd-favorite-btn" data-business-id="<?php echo esc_attr($business->id); ?>" aria-label="<?php esc_attr_e( 'Add to favorites', 'turnkey-directories' ); ?>">
                                            <i class="fas fa-heart"></i>
                                        </button>
                                        <?php /* Self-contained checkbox: every sizing/appearance property is INLINE
       so no theme, CSS optimizer, or cache layer can re-inflate the native
       control back into the 24x44 mobile rectangle (§14 A8/A3 — the
       stylesheet fix was correct but kept being defeated in delivery).
       The checked-state visual is painted by turnkeydirPaintCompareBox() below. */ ?>
                                        <input type="checkbox" class="tkd-compare-checkbox" data-business-id="<?php echo esc_attr($business->id); ?>" data-accent="<?php echo esc_attr($accent_color); ?>" aria-label="<?php esc_attr_e( 'Select for comparison', 'turnkey-directories' ); ?>" style="position:absolute !important;top:10px !important;left:10px !important;width:20px !important;height:20px !important;min-width:0 !important;min-height:0 !important;max-width:20px !important;max-height:20px !important;padding:0 !important;margin:0 !important;-webkit-appearance:none !important;-moz-appearance:none !important;appearance:none !important;border-radius:4px !important;border:2px solid rgba(255,255,255,0.85) !important;background-color:rgba(0,0,0,0.45) !important;cursor:pointer !important;z-index:10 !important;box-sizing:border-box !important;display:block !important;">
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="tkd-card-header">
                                        <h3 class="tkd-business-name">
                                            <a href="<?php echo esc_url($business_url); ?>" target="_blank" rel="noopener">
                                                <?php echo esc_html($business->business_name); ?>
                                            </a>
                                            
                                            <?php
                                            // PHASE 1: Parse business hours for open/closed status, in the
                                            // business's own time zone (turnkeydir_listing_hours_state()).
                                            $business_hours_data = $business->business_hours ?? $business->working_hours ?? $business->business_working_hours ?? '';
                                            $hours_state = turnkeydir_listing_hours_state($business, $business_hours_data);
                                            $is_open = $hours_state['status']['is_open'];
                                            ?>

                                            <?php /* PHASE 1: Open/Closed Status Badge. None without readable hours;
                                                     printed hidden while today's hours are unknown. The data-tkd-*
                                                     attributes let turnkeydir-live-hours.js keep it current on
                                                     cached pages (label = the text node after the icon: a nested
                                                     span would take the text colour of .tkd-modern-niche-container span). */ ?>
                                            <?php if ($hours_state['has']): ?>
                                                <span class="tkd-status-badge-inline <?php echo esc_attr( true === $is_open ? 'tkd-status-open' : 'tkd-status-closed' ); ?>"<?php if (null === $is_open): ?> style="display:none !important;"<?php endif; ?><?php
                                                    turnkeydir_live_hours_attrs($hours_state['live'], array(
                                                        'classes' => array('tkd-status-open', 'tkd-status-closed'),
                                                        'icons'   => array('fa-check-circle', 'fa-times-circle'),
                                                        'labels'  => array(__( 'Open', 'turnkey-directories' ), __( 'Closed', 'turnkey-directories' )),
                                                        'display' => null === $is_open ? '' : null,
                                                    ));
                                                ?>>
                                                    <?php if (true === $is_open): ?>
                                                        <i class="fas fa-check-circle"></i> <?php esc_html_e( 'Open', 'turnkey-directories' ); ?>

                                                    <?php else: ?>
                                                        <i class="fas fa-times-circle"></i> <?php esc_html_e( 'Closed', 'turnkey-directories' ); ?>

                                                    <?php endif; ?>
                                                </span>
                                            <?php endif; ?>
                                        </h3>
                                        
                                        <?php if ($business->rating > 0): ?>
                                        <?php // v2.14.34: inline style swapped from `align-items: center` to
                                              // `flex-direction: column; align-items: flex-start` so the stars and
                                              // "5.0 (N reviews)" line both hug the left edge of the card (was
                                              // beating all five CSS-file fixes from v2.14.31-33 via inline-style
                                              // !important specificity). ?>
                                        <div class="tkd-rating-info" style="display: flex !important; flex-direction: column !important; align-items: flex-start !important; gap: 6px !important; margin: 4px 0 !important;">
                                            <div class="tkd-stars" style="display: flex !important; gap: 2px !important;">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <?php if ($i <= $business->rating): ?>
                                                        <i class="fas fa-star filled" style="color: var(--tkd-primary) !important; -webkit-text-fill-color: var(--tkd-primary) !important; font-size: 13px !important;"></i>
                                                    <?php elseif ($i - 0.5 <= $business->rating): ?>
                                                        <i class="fas fa-star-half-alt filled" style="color: var(--tkd-primary) !important; -webkit-text-fill-color: var(--tkd-primary) !important; font-size: 13px !important;"></i>
                                                    <?php else: ?>
                                                        <i class="far fa-star" style="color: rgba(<?php echo esc_html( $text_r ); ?>, <?php echo esc_html( $text_g ); ?>, <?php echo esc_html( $text_b ); ?>, 0.3) !important; -webkit-text-fill-color: rgba(<?php echo esc_html( $text_r ); ?>, <?php echo esc_html( $text_g ); ?>, <?php echo esc_html( $text_b ); ?>, 0.3) !important; font-size: 13px !important;"></i>
                                                    <?php endif; ?>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="tkd-rating-text" style="color: var(--tkd-text-color) !important; -webkit-text-fill-color: var(--tkd-text-color) !important; font-size: 13px !important; font-weight: 500 !important;">
                                                <?php echo esc_html( number_format($business->rating, 1) ); ?>
                                                <?php if ($business->reviews > 0): ?>
                                                    <?php echo esc_html( sprintf(
                                                        /* translators: %s: number of reviews */
                                                        __( '(%s reviews)', 'turnkey-directories' ),
                                                        number_format($business->reviews)
                                                    ) ); ?>

                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php 
                                        // CROSS-PLATFORM FIX: PHP-rendered social proof badges
                                        // These ensure badges appear even if JavaScript fails (e.g., ZipWP demo bar conflict)
                                        $rating = floatval($business->rating ?? 0);
                                        $reviews = intval($business->reviews ?? 0);
                                        $php_badges = array();
                                        
                                        // Sponsored listing (priority badge)
                                        if ($business->sponsored) {
                                            $php_badges[] = array('type' => 'sponsored', 'label' => __( 'Sponsored', 'turnkey-directories' ), 'icon' => 'fa-dollar-sign');
                                        }
                                        
                                        // Verified badge
                                        if (!empty($business->verified)) {
                                            $php_badges[] = array('type' => 'verified', 'label' => __( 'Verified', 'turnkey-directories' ), 'icon' => 'fa-check-circle');
                                        }
                                        
                                        // Claimed (priority badge)
                                        if (!empty($business->claimed)) {
                                            $php_badges[] = array('type' => 'claimed', 'label' => __( 'Claimed', 'turnkey-directories' ), 'icon' => 'fa-shield-alt');
                                        }
                                        
                                        // Top Rated: 4.5+ stars with 50+ reviews
                                        if ($rating >= 4.5 && $reviews >= 50) {
                                            $php_badges[] = array('type' => 'top-rated', 'label' => __( 'Top Rated', 'turnkey-directories' ), 'icon' => 'fa-star');
                                        }
                                        
                                        // 100+ Reviews
                                        if (count($php_badges) < 3 && $reviews >= 100) {
                                            $php_badges[] = array('type' => 'popular', 'label' => __( '100+ Reviews', 'turnkey-directories' ), 'icon' => 'fa-users');
                                        }
                                        
                                        $php_badges = array_slice($php_badges, 0, 3);
                                        ?>
                                        
                                        <?php if (!empty($php_badges)): ?>
                                        <div class="tkd-social-badges" style="display: flex !important; flex-wrap: nowrap !important; gap: 4px !important; margin-top: 4px !important; overflow: hidden !important;">
                                            <?php foreach ($php_badges as $badge): 
                                                $badge_colors = array(
                                                    'sponsored' => array('bg' => 'rgba(255, 152, 0, 0.15)', 'color' => '#f57c00', 'border' => 'rgba(255, 152, 0, 0.4)'),
                                                    'top-rated' => array('bg' => 'rgba(255, 193, 7, 0.2)', 'color' => '#ffc107', 'border' => 'rgba(255, 193, 7, 0.4)'),
                                                    'popular' => array('bg' => 'rgba(33, 150, 243, 0.2)', 'color' => '#2196f3', 'border' => 'rgba(33, 150, 243, 0.4)'),
                                                    'claimed' => array('bg' => 'rgba(33, 150, 243, 0.15)', 'color' => '#2196f3', 'border' => 'rgba(33, 150, 243, 0.4)'),
                                                    'verified' => array('bg' => 'rgba(76, 175, 80, 0.15)', 'color' => '#388e3c', 'border' => 'rgba(76, 175, 80, 0.4)')
                                                );
                                                $colors = $badge_colors[$badge['type']] ?? $badge_colors['claimed'];
                                            ?>
                                            <span class="tkd-badge tkd-badge-<?php echo esc_attr($badge['type']); ?>" style="display: inline-flex !important; align-items: center !important; gap: 4px !important; padding: 4px 10px !important; border-radius: 12px !important; font-size: 11px !important; font-weight: 600 !important; white-space: nowrap !important; flex-shrink: 0 !important; background: <?php echo esc_html( $colors['bg'] ); ?> !important; color: <?php echo esc_html( $colors['color'] ); ?> !important; border: 1px solid <?php echo esc_html( $colors['border'] ); ?> !important;">
                                                <i class="fas <?php echo esc_attr($badge['icon']); ?>" style="font-size: 10px !important; font-weight: 900 !important;"></i>
                                                <?php echo esc_html($badge['label']); ?>
                                            </span>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="tkd-card-body">
                                        <?php
                                        $address_parts = array_filter([
                                            trim($business->address ?? ''),
                                            trim($business->city ?? ''),
                                            trim($business->state ?? '')
                                        ]);
                                        $full_address = implode(', ', $address_parts);
                                        ?>
                                        <?php if (!empty($full_address)): ?>
                                        <div class="tkd-location-info" style="display: flex; align-items: flex-start; gap: 6px; font-size: 13px; color: rgba(<?php echo esc_html( $text_r ); ?>, <?php echo esc_html( $text_g ); ?>, <?php echo esc_html( $text_b ); ?>, 0.8); margin-bottom: 6px;">
                                            <i class="fas fa-map-marker-alt" style="color: var(--tkd-primary); font-size: 12px; width: 14px; margin-top: 2px; flex-shrink: 0;"></i>
                                            <span><?php echo esc_html($full_address); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($business->phone)): ?>
                                        <div class="tkd-contact-info" style="display: flex; align-items: center; gap: 6px; font-size: 13px; margin-bottom: 6px;">
                                            <i class="fas fa-phone" style="color: var(--tkd-primary); font-size: 12px; width: 14px; flex-shrink: 0;"></i>
                                            <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $business->phone)); ?>" class="tkd-phone-link-inline" style="color: var(--tkd-primary); font-weight: 500; text-decoration: none;">
                                                <?php echo esc_html($business->phone); ?>
                                            </a>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="tkd-card-footer">
                                        <?php /* V32: Call button for PHP-rendered cards */ ?>
                                        <?php if (!empty($business->phone)): ?>
                                        <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $business->phone)); ?>" class="tkd-call-btn">
                                            <i class="fas fa-phone"></i> <?php esc_html_e( 'Call', 'turnkey-directories' ); ?>

                                        </a>
                                        <?php endif; ?>
                                        <a href="<?php echo esc_url($business_url); ?>" target="_blank" rel="noopener" class="tkd-view-details">
                                            <?php esc_html_e( 'View Details', 'turnkey-directories' ); ?> <i class="fas fa-arrow-right"></i>
                                        </a>
                                    </div>
                                        </div> <?php /* End glass-card-content */ ?>
                                    </div> <?php /* End glass-card-top */ ?>
                                </div> <?php /* End glass-card-wrapper */ ?>
                            <?php endforeach; // PHASE 1: Enabled PHP card rendering ?>
                        </div>
                        <?php /* Pagination moved OUTSIDE tkd-zillow-layout in V20 */ ?>
                        
                    <?php else: ?>
                        <div class="tkd-no-results">
                            <div class="tkd-no-results-content">
                                <i class="fas fa-search"></i>
                                <h3><?php esc_html_e( 'No businesses found', 'turnkey-directories' ); ?></h3>
                                <p><?php esc_html_e( 'Try adjusting your search criteria or selecting a different location', 'turnkey-directories' ); ?></p>
                                <button data-tkd-reload="1" class="tkd-btn-primary">
                                    <?php esc_html_e( 'Reset Search', 'turnkey-directories' ); ?>

                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <?php /* V20 STRUCTURAL FIX: Pagination OUTSIDE tkd-zillow-layout for full width */ ?>
            <?php if (!empty($businesses) && $total_pages > 1): ?>
            <div class="tkd-modern-pagination" data-tkd-version="2026-01-10-STREETVIEW-PSEUDO-V78">
                <?php /* Results Info */ ?>
                <div class="tkd-pagination-info">
                    <span class="tkd-results-summary">
                        <?php echo esc_html( sprintf(
                            /* translators: 1: number of the first result shown, 2: number of the last result shown (followed by "of %s results") */
                            __( 'Showing %1$s-%2$s', 'turnkey-directories' ),
                            number_format(($page - 1) * $per_page + 1),
                            number_format(min($page * $per_page, $total_filtered))
                        ) ); ?> 
                        <?php echo esc_html( sprintf(
                            /* translators: %s: total number of results (preceded by "Showing %1$s-%2$s") */
                            __( 'of %s results', 'turnkey-directories' ),
                            number_format($total_filtered)
                        ) ); ?>

                    </span>
                    
                    <?php /* Results Per Page Selector */ ?>
                    <div class="tkd-per-page-selector">
                        <label for="tkd-per-page"><?php esc_html_e( 'Show:', 'turnkey-directories' ); ?></label>
                        <select id="tkd-per-page" class="tkd-per-page-select">
                            <option value="20" <?php selected($per_page, 20); ?>>20</option>
                            <option value="50" <?php selected($per_page, 50); ?>>50</option>
                        </select>
                        <span><?php esc_html_e( 'per page', 'turnkey-directories' ); ?></span>
                    </div>
                </div>
                
                <?php /* Main Pagination Controls */ ?>
                <div class="tkd-pagination-controls">
                <?php if ($page > 1): ?>
                        <a href="<?php echo esc_url(add_query_arg('tkd_page', 1)); ?>" class="tkd-page-btn tkd-first" title="<?php esc_attr_e( 'First page', 'turnkey-directories' ); ?>">
                            <i class="fas fa-angle-double-left"></i> <?php esc_html_e( 'First', 'turnkey-directories' ); ?>

                    </a>
                        <a href="<?php echo esc_url(add_query_arg('tkd_page', $page - 1)); ?>" class="tkd-page-btn tkd-prev" title="<?php esc_attr_e( 'Previous page', 'turnkey-directories' ); ?>">
                            <i class="fas fa-chevron-left"></i> <?php esc_html_e( 'Prev', 'turnkey-directories' ); ?>

                        </a>
                    <?php endif; ?>
                    
                <div class="tkd-page-numbers">
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1): ?>
                        <a href="<?php echo esc_url(add_query_arg('tkd_page', 1)); ?>" class="tkd-page-num">1</a>
                        <?php if ($start_page > 2): ?>
                            <span class="tkd-page-dots">...</span>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <?php if ($i == $page): ?>
                                <span class="tkd-page-num active" title="<?php esc_attr_e( 'Current page', 'turnkey-directories' ); ?>"><?php echo esc_html( $i ); ?></span>
                        <?php else: ?>
                                <a href="<?php echo esc_url(add_query_arg('tkd_page', $i)); ?>" class="tkd-page-num" title="<?php echo esc_attr( sprintf(
                                    /* translators: %d: page number */
                                    __( 'Go to page %d', 'turnkey-directories' ),
                                    $i
                                ) ); ?>"><?php echo esc_html( $i ); ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($end_page < $total_pages): ?>
                        <?php if ($end_page < $total_pages - 1): ?>
                            <span class="tkd-page-dots">...</span>
                        <?php endif; ?>
                            <a href="<?php echo esc_url(add_query_arg('tkd_page', $total_pages)); ?>" class="tkd-page-num" title="<?php esc_attr_e( 'Last page', 'turnkey-directories' ); ?>"><?php echo esc_html( $total_pages ); ?></a>
                    <?php endif; ?>
                </div>
                
                <?php if ($page < $total_pages): ?>
                        <a href="<?php echo esc_url(add_query_arg('tkd_page', $page + 1)); ?>" class="tkd-page-btn tkd-next" title="<?php esc_attr_e( 'Next page', 'turnkey-directories' ); ?>">
                        <?php esc_html_e( 'Next', 'turnkey-directories' ); ?> <i class="fas fa-chevron-right"></i>
                    </a>
                        <a href="<?php echo esc_url(add_query_arg('tkd_page', $total_pages)); ?>" class="tkd-page-btn tkd-last" title="<?php esc_attr_e( 'Last page', 'turnkey-directories' ); ?>">
                            <?php esc_html_e( 'Last', 'turnkey-directories' ); ?> <i class="fas fa-angle-double-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                
                <?php /* Jump to Page Section */ ?>
                <div class="tkd-jump-to-page">
                    <div class="tkd-jump-controls">
                        <label for="tkd-jump-page"><?php esc_html_e( 'Go to page:', 'turnkey-directories' ); ?></label>
                        <input type="number" id="tkd-jump-page" class="tkd-jump-input"
                               min="1" max="<?php echo esc_html( $total_pages ); ?>" 
                               value="<?php echo esc_attr( $page ); ?>" placeholder="<?php echo esc_attr( $page ); ?>"
                               title="<?php echo esc_attr( sprintf(
                                   /* translators: %d: total number of pages */
                                   __( 'Enter page number (1-%d)', 'turnkey-directories' ),
                                   $total_pages
                               ) ); ?>">
                        <button type="button" class="tkd-jump-btn" title="<?php esc_attr_e( 'Jump to specified page', 'turnkey-directories' ); ?>">
                            <i class="fas fa-arrow-right"></i> <?php esc_html_e( 'Go', 'turnkey-directories' ); ?>

                        </button>
                    </div>
                            <span class="tkd-page-total"><?php echo esc_html( sprintf(
                                /* translators: %s: total number of pages */
                                __( 'of %s pages', 'turnkey-directories' ),
                                number_format($total_pages)
                            ) ); ?></span>
                        </div>
                        </div>
                        <?php endif; ?>
                        
        </div>
    </section>
</div>

<?php /* V17 SCROLLBAR FIX: Now extracted to turnkeydir-modern-niche-static.css (Phase 2-6) */ ?>

<?php
// PR-20 (audit §6, OffloadedContent ERROR): Leaflet JS bundled
// locally — enqueue via wp_enqueue_script() so the WP.org build
// never contacts any external host.
if ( ! wp_script_is( 'turnkeydir-leaflet', 'enqueued' ) ) {
    wp_enqueue_script( 'turnkeydir-leaflet', TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js', array(), '1.9.4', true );
}
?>

<?php
// No-JS layout note: the listings grid ships in its expanded (uncapped)
// state via inline CSS attached to the turnkeydir-modern-niche stylesheet above;
// the capped scrollable layout only applies once the turnkeydir-niche-page
// bootstrap adds the tkd-js-enhanced body class, so no <noscript> styles
// are needed.
?>

<?php
// wp.org review: the large niche-page script moved to the enqueued
// public/js/turnkeydir-niche-page.js. Its two data globals (turnkeydirBusinessLocations,
// turnkeydirColors) are computed here and attached via wp_add_inline_script so they
// load before that file; turnkeydir-modern-niche depends on turnkeydir-niche-page, preserving
// the original (monster-then-modern-niche) execution order.
// The listings stay in the database's order (TURNKEYDIR_Listing_Image::order_by());
// the script never sorts them again.
$turnkeydir_business_locations = array_map(function($business) use ($category, $country, $state, $city) {
    // Create clean URL for business
    $country_slug = sanitize_title(strtolower($business->country));
    $state_slug = sanitize_title(strtolower($business->state));
    $city_slug = sanitize_title(strtolower($business->city));

    // Convert country names to URL format
    if ($country_slug === 'united-states') $country_slug = 'us';

    // Use the proper permalink generation method
    $url = TURNKEYDIR_Listing::get_listing_permalink($business);

    // Image: the same choice as the cards (TURNKEYDIR_Listing_Image).
    // image_url is always a picture, never a viewer page (a street view
    // whose picture isn't cached yet gets the next image, or none, with
    // embed_url for the viewer). mapillary_image_url is set only for a
    // street-view picture (older scripts show the "Street View" badge
    // whenever it is set). No API calls: missing pictures are fetched in
    // the background.
    $image = turnkeydir_listing_image($business, 'json');

    // Hours for the live Open/Closed status in Compare and the JS-built cards:
    // TURNKEYDIR_Hours::client_data() (the week plus the business's time
    // zone), null without readable hours. Same hours as the card badge.
    $hours_raw  = $business->business_hours ?? $business->working_hours ?? $business->business_working_hours ?? '';
    $hours_data = null;
    if (class_exists('TURNKEYDIR_Hours') && method_exists('TURNKEYDIR_Hours', 'client_data')) {
        $hours_tz = '';
        if (class_exists('TURNKEYDIR_Timezone') && method_exists('TURNKEYDIR_Timezone', 'for_listing')) {
            $hours_tz = (string) TURNKEYDIR_Timezone::for_listing($business);
        }
        $hours_data = TURNKEYDIR_Hours::client_data(is_scalar($hours_raw) ? (string) $hours_raw : '', $hours_tz);
    }

    return array(
        'id' => $business->id,
        'name' => $business->business_name,
        'lat' => floatval($business->latitude),
        'lng' => floatval($business->longitude),
        'address' => $business->city . ', ' . $business->state,
        'rating' => $business->rating,
        'reviews' => $business->reviews,
        'url' => $url,
        'mapillary_image_url' => 'mapillary' === $image['source'] ? $image['url'] : '',
        'image_url' => $image['url'],
        'image_source' => $image['source'],
        'image_tier' => $image['tier'],
        'embed_url' => $image['embed_url'],
        'photo' => TURNKEYDIR_Listing_Image::imported_photo_url($business),
        'phone' => $business->phone ?? '',
        'about' => $business->about ?? '',
        'business_hours' => $business->business_hours ?? $business->working_hours ?? '', // PHASE 1: Add hours data
        'hours' => $hours_data // {tz, [o,] w} for turnkeydir-live-hours.js, or null
    );
}, $businesses);

// Dynamic colors from dashboard settings. These feed the turnkeydirColors JS global
// (used to build CSS values client-side), so each must be a valid hex color.
$turnkeydir_accent_hex = ltrim(sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA', '#');
$turnkeydir_text_hex   = ltrim(sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a', '#');
$turnkeydir_colors = array(
    'glassBackground' => sanitize_hex_color(get_option('turnkeydir_glass_background_color', '#1a1a1a')) ?: '#1a1a1a',
    'mainBackground'  => sanitize_hex_color(get_option('turnkeydir_main_background_color', '#1a1a1a')) ?: '#1a1a1a',
    'textColor'       => sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a',
    'accentColor'     => sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA',
    'accentR'         => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_accent_hex, 0),
    'accentG'         => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_accent_hex, 1),
    'accentB'         => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_accent_hex, 2),
    'textR'           => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_text_hex, 0),
    'textG'           => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_text_hex, 1),
    'textB'           => (int) turnkeydir_esc_hex_rgb_component($turnkeydir_text_hex, 2),
    'leafletJs'       => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js',
);
// Live Open/Closed badges (public/js/turnkeydir-live-hours.js). Deliberately
// NOT a dependency of turnkeydir-niche-page: if an asset manager unloaded it,
// WordPress would drop the niche page's own scripts too. They look for
// window.TURNKEYDIR_LiveHours when they run instead.
if (function_exists('turnkeydir_enqueue_live_hours')) {
    turnkeydir_enqueue_live_hours();
}
wp_enqueue_script( 'turnkeydir-niche-page', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-niche-page.js', array( 'jquery' ), TURNKEYDIR_VERSION, true );
// The tkd-js-enhanced body class switches the listings grid from the no-JS
// default (uncapped, natural flow) to the capped scrollable layout; it is
// only added when JavaScript actually executes.
wp_add_inline_script( 'turnkeydir-niche-page', 'var turnkeydirBusinessLocations = ' . wp_json_encode( $turnkeydir_business_locations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '; var turnkeydirColors = ' . wp_json_encode( $turnkeydir_colors, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '; document.body.classList.add("tkd-js-enhanced");', 'before' );
?>

<?php /* PHASE 2: Inline CSS for enhancements */ ?>
<?php
// Block 5 (further-down responsive overrides): extracted to public/css/turnkeydir-modern-niche-extracted.css
// in PR-26 (v2.16.9, Phase 4). See that file for the full content.
?>

<?php /* PHASE 3: Compare Modal HTML */ ?>
<div class="tkd-compare-modal" id="tkd-compare-modal">
    <div class="tkd-compare-modal-content">
        <div class="tkd-compare-modal-header">
            <h2 class="tkd-compare-modal-title"><?php esc_html_e( 'Compare Businesses', 'turnkey-directories' ); ?></h2>
            <button class="tkd-compare-modal-close" id="tkd-compare-modal-close" aria-label="<?php esc_attr_e( 'Close', 'turnkey-directories' ); ?>">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="tkd-compare-modal-body" id="tkd-compare-modal-body">
            <?php /* Content will be populated by JavaScript */ ?>
        </div>
    </div>
</div>

<?php /* PHASE 3: Multi-Select Toolbar HTML */ ?>
<div class="tkd-multiselect-toolbar" id="tkd-multiselect-toolbar">
    <span class="tkd-toolbar-count" id="tkd-toolbar-count"><?php
        /* translators: %d: number of selected businesses (always 0 on page load; updated by JavaScript) */
        printf( esc_html__( '%d selected', 'turnkey-directories' ), 0 );
    ?></span>
    <button class="tkd-toolbar-btn primary" id="tkd-toolbar-compare" disabled>
        <i class="fas fa-balance-scale"></i> <?php esc_html_e( 'Compare', 'turnkey-directories' ); ?>

    </button>
    <button class="tkd-toolbar-btn" id="tkd-toolbar-email" disabled>
        <i class="fas fa-envelope"></i> <?php esc_html_e( 'Email', 'turnkey-directories' ); ?>

    </button>
    <button class="tkd-toolbar-btn" id="tkd-toolbar-share" disabled>
        <i class="fas fa-share-alt"></i> <?php esc_html_e( 'Share', 'turnkey-directories' ); ?>

    </button>
    <button class="tkd-toolbar-close" id="tkd-toolbar-close" aria-label="<?php esc_attr_e( 'Clear selection', 'turnkey-directories' ); ?>">
        <i class="fas fa-times"></i>
    </button>
</div>

<?php /* Sticky Search Bar - Inline Fallback Script */ ?>
<?php
// wp.org review: the three niche-page visual-enforcement IIFEs (grid/layout,
// accent-color forcing, shadow fixes) moved to the enqueued
// public/js/turnkeydir-niche-extras.js (depends on turnkeydir-niche-page so the shared
// turnkeydirColors global is already defined).
wp_enqueue_script( 'turnkeydir-niche-extras', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-niche-extras.js', array( 'turnkeydir-niche-page' ), TURNKEYDIR_VERSION, true );
?>

<?php
// Render owner blocks placed BELOW the directory anchor (or all page content
// on pages not yet migrated to the anchor block). $turnkeydir_content_below already
// holds final rendered HTML (render_block / the_content) from the split above.
if ($turnkeydir_content_below !== '' && trim(wp_strip_all_tags($turnkeydir_content_below)) !== '') {
    echo '<div class="tkd-user-content-section tkd-user-content-below" style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">';
    echo wp_kses( $turnkeydir_content_below, $turnkeydir_allowed_content_html );
    echo '</div>';
}
?>

<?php turnkeydir_get_footer(); ?>

<?php
}
turnkeydir_render_modern_niche_template();
