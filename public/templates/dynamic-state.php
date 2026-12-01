<?php
/**
 * Dynamic State Template - Exact Copy of City Design with State Functionality
 * Shows businesses across entire state with exact same design as city pages
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_dynamic_state_template() {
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

// Display names (stored spellings, e.g. "St. Louis") and the stored values
// used in this template's own queries (resolved by TURNKEYDIR_Router).
$category_clean = turnkeydir_route_label('niche');
$state_clean    = turnkeydir_route_label('state');
$country_clean  = turnkeydir_route_label('country');
$category_db    = turnkeydir_route_value('niche');
$state_db       = turnkeydir_route_value('state');

// SEO-optimized page title and meta
/* translators: 1: category name, 2: state name. */
$page_title = sprintf( __( 'Best %1$s in %2$s - State Directory', 'turnkey-directories' ), $category_clean, $state_clean );
$meta_description = "Find top-rated " . strtolower($category_clean) . " across " . $state_clean . ". Browse businesses in major cities with customer reviews and ratings.";

// Pagination and filters
// SECURITY FIX: Enhanced input validation with length limits
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$page = isset($_GET['page']) ? max(1, min(1000, intval($_GET['page']))) : 1; // Max 1000 pages
$per_page = 10;
$offset = ($page - 1) * $per_page;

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

// SECURITY FIX: Validate search term with length limit (max 200 chars to prevent DoS)
$search_term = '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['search'])) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $search_raw = sanitize_text_field( wp_unslash( $_GET['search'] ) );
    $search_term = mb_substr($search_raw, 0, 200); // Limit to 200 characters
}

// SECURITY FIX: Validate sort_by against allowed values
$allowed_sorts = array('sponsored', 'rating', 'reviews', 'name', 'newest', 'distance');
$sort_by = 'sponsored';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['sort']) && in_array(sanitize_text_field( wp_unslash( $_GET['sort'] ) ), $allowed_sorts)) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $sort_by = sanitize_text_field( wp_unslash( $_GET['sort'] ) );
}

// Get state-wide business data
$businesses = TURNKEYDIR_Dynamic_Routing::get_state_businesses($category, $state, $per_page, $offset, array(
    'rating_filter' => $rating_filter,
    'search_term' => $search_term,
    'sort_by' => $sort_by
));

// Get top rated businesses across entire state (showcase section). Rating
// only ('top_rated'): the box says it is based on customer ratings.
$top_rated_businesses = TURNKEYDIR_Dynamic_Routing::get_state_businesses($category, $state, 5, 0, array(
    'sort_by' => 'top_rated',
    'rating_filter' => 4.0 // Only show 4+ star businesses in top rated
));

// Get major cities with business counts
$major_cities = TURNKEYDIR_Dynamic_Routing::get_state_cities($category, $state, 16);

// Get state-wide statistics
$state_stats = TURNKEYDIR_Dynamic_Routing::get_state_statistics($category, $state);

$total_count = $state_stats['total_businesses'] ?? 0;
$total_pages = ceil($total_count / $per_page);
$avg_rating = $state_stats['avg_rating'] ?? 0;
$cities_count = $state_stats['cities_count'] ?? 0;
$sponsored_count = $state_stats['sponsored_count'] ?? 0;
$total_reviews = intval($state_stats['total_reviews'] ?? 0);

// Aggregates the routing helpers don't provide, fetched once per render.
global $wpdb;
$turnkeydir_state_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

// Claimed stat: get_state_statistics() doesn't aggregate `claimed`, and
// $businesses only holds the current page of results, so a percentage
// derived from it would misstate the state-wide figure.
$claimed_count = (int) turnkeydir_cached_db_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$turnkeydir_state_table}
     WHERE business_niche = %s AND state = %s AND claimed = 1",
    $category_db,
    $state_db
));
$claimed_percentage = $total_count > 0 ? round(($claimed_count / $total_count) * 100) : 0;

// Popular Cities grid: get_state_cities() averages rating across every row,
// including unrated (rating = 0) imports, which drags the figure below what
// customers actually rated. Recompute per city over rated rows only.
$city_avg_ratings = array();
$city_rating_rows = turnkeydir_cached_db_results($wpdb->prepare(
    "SELECT city, AVG(rating) as avg_rating
     FROM {$turnkeydir_state_table}
     WHERE business_niche = %s AND state = %s AND rating > 0
       AND city IS NOT NULL AND city != ''
     GROUP BY city",
    $category_db,
    $state_db
));
foreach ($city_rating_rows as $city_rating_row) {
    $city_avg_ratings[$city_rating_row->city] = floatval($city_rating_row->avg_rating);
}

/**
 * Helper Functions
 * Note: calculate_distance and is_mapillary_url now provided by TURNKEYDIR_Utils
 */

// Enqueue styles and scripts. (The former 'turnkeydir-public' enqueue here
// referenced a handle that is never registered — removed in 3.1.1.)
// PR-20 (audit §6, OffloadedContent ERROR): Font Awesome 6.5.1 is
// now bundled under public/vendor/fontawesome/ so the WP.org build
// never contacts any external host.
// (Font Awesome is enqueued for every directory page by TURNKEYDIR_Public.)

// PR-24 (v2.16.5, Phase 2): removed redundant template-level wp_enqueue_style
// calls for tkd-city-pages and turnkeydir-state-mobile — see dynamic-country.php
// for the full rationale. TURNKEYDIR_Public::enqueue_styles() handles both now,
// route-scoped and with media="(max-width: 768px)" for state-mobile.

// Get the dynamic colors for professional styling - EXACT COPY FROM CITY TEMPLATE
// sanitize_hex_color() guards the stored values at read time because they
// flow into CSS custom properties and meta tags below; anything that is not
// a #rrggbb value falls back to the shipped default.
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

// Title, description, canonical and social tags: TURNKEYDIR_SEO.

// Critical above-the-fold CSS + the per-request dynamic :root variables,
// attached to a src-less registered handle via wp_add_inline_style (no raw
// style tags). Runs before turnkeydir_get_header(), so it prints in wp_head.
wp_register_style('turnkeydir-state-critical', false, array(), TURNKEYDIR_VERSION);
wp_enqueue_style('turnkeydir-state-critical');
wp_add_inline_style('turnkeydir-state-critical', sprintf(
    'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;margin:0}'
    . '.tkd-state-page{min-height:100vh}'
    . '.tkd-breadcrumb{background:rgba(255,255,255,0.05);border-radius:12px;padding:1rem 1.5rem;margin-bottom:2rem}'
    . '.tkd-hero-header h1{font-size:2.5rem;font-weight:700;margin:0 0 1rem 0;text-align:center}'
    . ':root{--tkd-primary:%1$s !important;--tkd-primary-dark:rgba(%2$d, %3$d, %4$d, 0.8) !important;'
    . '--tkd-text-dark:%5$s !important;--tkd-text-color:%5$s !important;--tkd-bg-white:%6$s !important;'
    . '--tkd-bg-glass:rgba(%2$d, %3$d, %4$d, 0.1) !important;'
    . "--tkd-font-family:'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;}",
    esc_attr($accent_color),
    (int) $accent_r,
    (int) $accent_g,
    (int) $accent_b,
    esc_attr($text_color),
    esc_attr($main_background_color)
));

turnkeydir_get_header(); ?>

<?php
// Note: get_specific_business_type and get_category_price_range now provided by TURNKEYDIR_Utils
?>

<?php /* ENHANCED: Comprehensive State-Level Schema Markup for Maximum SEO */ ?>
<?php
$home_url_root      = home_url('/');
$current_url        = turnkeydir_canonical_url();
$has_about_audience = !empty($category_clean) && !empty($state_clean);

$collection_page = array(
    "@type"       => "CollectionPage",
    "@id"         => $current_url . "#collectionpage",
    "url"         => $current_url,
    "name"        => $page_title,
    "description" => $meta_description,
    "inLanguage"  => "en-US",
    "headline"    => $page_title,
    "isPartOf"    => array(
        "@type" => "WebSite",
        "@id"   => $home_url_root . "#website",
    ),
    "breadcrumb"  => array(
        "@id" => $current_url . "#breadcrumb",
    ),
);

if (!empty($cities)) {
    $collection_page["mainEntity"] = array(
        "@id" => $current_url . "#citylist",
    );
}

if ($has_about_audience) {
    $collection_page["about"] = array(
        "@type"       => "Thing",
        "name"        => $category_clean . " Services",
        "description" => "Professional " . strtolower($category_clean) . " businesses throughout " . $state_clean,
    );
    $collection_page["audience"] = array(
        "@type"         => "Audience",
        "audienceType"  => "Consumers seeking " . strtolower($category_clean) . " services",
        "geographicArea" => array(
            "@type"            => "State",
            "name"             => $state_clean,
            "containedInPlace" => array(
                "@type" => "Country",
                "name"  => turnkeydir_get_country_name($country),
            ),
        ),
    );
}

if (file_exists(get_stylesheet_directory() . '/assets/images/state-directory-hero.jpg')) {
    $collection_page["primaryImageOfPage"] = array(
        "@type"  => "ImageObject",
        "url"    => get_stylesheet_directory_uri() . '/assets/images/state-directory-hero.jpg',
        "width"  => 1200,
        "height" => 630,
    );
}

/* datePublished/dateModified previously emitted gmdate('c'), i.e. "now"
       on every render. That's a meaningless freshness signal — Google
       reads it as "this page was just updated", which trains the crawler
       to expect changes that aren't happening. Omitting the fields is
       the honest default for an aggregate page; if a real updated-at
       timestamp ever becomes available, re-introduce them then. */
$collection_page["author"] = array(
    "@type" => "Organization",
    "@id"   => $home_url_root . "#organization",
);
$collection_page["publisher"] = array(
    "@type" => "Organization",
    "@id"   => $home_url_root . "#organization",
);
$collection_page["keywords"] = strtolower($category_clean) . ', ' . $state_clean . ', local business directory, reviews, ratings, service providers';

// PR-11d (audit §4 Medium): point SearchAction
// at the directory's own search URL instead of
// WP core's ?s= site search. Same fix applied
// in dynamic-city.php.
$turnkeydir_directory_slug = (string) get_option('turnkeydir_directory_slug', 'directory');
$search_url_template = trailingslashit(home_url('/' . $turnkeydir_directory_slug . '/')) . '?search={search_term_string}';

$website = array(
    "@type"       => "WebSite",
    "@id"         => $home_url_root . "#website",
    "url"         => $home_url_root,
    "name"        => get_bloginfo('name'),
    "description" => "Find local businesses and services in your area with customer reviews and ratings",
    "inLanguage"  => "en-US",
    "publisher"   => array(
        "@type" => "Organization",
        "@id"   => $home_url_root . "#organization",
    ),
    "potentialAction" => array(
        array(
            "@type"  => "SearchAction",
            "target" => array(
                "@type"       => "EntryPoint",
                "urlTemplate" => $search_url_template,
            ),
            "query-input" => "required name=search_term_string",
        ),
    ),
);

/* Name + description previously hardcoded to "TurnKey Directories"
     and a generic marketing line. That misrepresents every customer
     who buys this plugin to run their own branded directory. Use the
     WordPress site identity instead — it's the source of truth that
     the admin already configured. foundingDate is dropped because we
     don't actually know it. */
$organization = array(
    "@type" => "Organization",
    "@id"   => $home_url_root . "#organization",
    "name"  => get_bloginfo('name'),
    "url"   => $home_url_root,
);

$turnkeydir_site_tagline = get_bloginfo('description');
if (!empty($turnkeydir_site_tagline)) {
    $organization["description"] = $turnkeydir_site_tagline;
}

$organization["areaServed"] = array(
    "@type" => "Country",
    "name"  => turnkeydir_get_country_name($country),
);

/* `serviceType` previously emitted here was a validator warning —
     it's a property of `Service`, not `Organization`. Removed; the
     Organization's role is conveyed by `areaServed` + the fact that
     it publishes the directory's other schemas. */
if (file_exists(get_stylesheet_directory() . '/assets/images/logo.png')) {
    $organization["logo"] = array(
        "@type"  => "ImageObject",
        "url"    => get_stylesheet_directory_uri() . '/assets/images/logo.png',
        "width"  => 300,
        "height" => 100,
    );
}

$site_facebook = get_option('turnkeydir_facebook_url', '');
$site_twitter = get_option('turnkeydir_twitter_url', '');
$site_linkedin = get_option('turnkeydir_linkedin_url', '');
$site_instagram = get_option('turnkeydir_instagram_url', '');
$site_phone = get_option('turnkeydir_contact_phone', '');

$social_links = array_filter([$site_facebook, $site_twitter, $site_linkedin, $site_instagram]);

if (!empty($social_links)) {
    $organization["sameAs"] = array_values($social_links);
}

if (!empty($site_phone)) {
    $organization["contactPoint"] = array(
        "@type"            => "ContactPoint",
        "telephone"        => $site_phone,
        "contactType"      => "customer support",
        "areaServed"       => turnkeydir_get_country_iso($country),
        "availableLanguage" => "English",
    );
}

$breadcrumb = array(
    "@type" => "BreadcrumbList",
    "@id"   => $current_url . "#breadcrumb",
    "itemListElement" => array(
        array(
            "@type"    => "ListItem",
            "position" => 1,
            "name"     => __( 'Home', 'turnkey-directories' ),
            "item"     => $home_url_root,
        ),
        array(
            "@type"    => "ListItem",
            "position" => 2,
            "name"     => $category_clean,
            "item"     => home_url('/' . $category),
        ),
        array(
            "@type"    => "ListItem",
            "position" => 3,
            "name"     => turnkeydir_get_country_name($country),
            "item"     => home_url('/' . $category . '/' . $country),
        ),
        array(
            "@type"    => "ListItem",
            "position" => 4,
            "name"     => $state_clean,
            "item"     => $current_url,
        ),
    ),
);

$graph = array($collection_page, $website, $organization, $breadcrumb);

if (!empty($cities)) {
    $city_list_items = array();
    foreach ($cities as $index => $city) {
        $city_name = trim($city->city ?? '');
        if (empty($city_name)) continue;

        $business_count = intval($city->business_count ?? 0);
        $avg_rating = !empty($city->avg_rating) ? floatval($city->avg_rating) : null;
        $city_url = home_url('/' . $category . '/' . $country . '/' . $state . '/' . sanitize_title($city_name));

        $city_item = array(
            "@type"       => "Place",
            "@id"         => $current_url . "#city-" . ($index + 1),
            "position"    => $index + 1,
            "name"        => $city_name,
            "description" => $category_clean . ' services in ' . $city_name . ', ' . $state_clean,
            "url"         => $city_url,
            "address"     => array(
                "@type"          => "PostalAddress",
                "addressLocality" => $city_name,
                "addressRegion"  => $state_clean,
                "addressCountry" => turnkeydir_get_country_iso($country),
            ),
            "containedInPlace" => array(
                "@type" => "State",
                "name"  => $state_clean,
            ),
        );

        if ($business_count > 0) {
            /* aggregateRating removed from this catalog: it filled ratingCount
               with the per-city BUSINESS count because no real rating count is
               aggregated — structured data must not substitute proxies. */
            $city_item["hasOfferCatalog"] = array(
                "@type"         => "OfferCatalog",
                "name"          => $category_clean . " Services",
                "numberOfItems" => $business_count,
            );
        }

        $city_list_items[] = $city_item;
    }

    $item_list = array(
        "@type"         => "ItemList",
        "@id"           => $current_url . "#citylist",
        "name"          => $category_clean . " Cities in " . $state_clean,
        "description"   => "Complete directory of cities with " . strtolower($category_clean) . " services in " . $state_clean,
        "numberOfItems" => count($cities),
        "itemListElement" => $city_list_items,
    );

    $graph[] = $item_list;
}

$state_schema = array(
    "@context" => "https://schema.org",
    "@graph"   => $graph,
);

echo '<script type="application/ld+json">' . wp_json_encode( $state_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
?>

<?php /* Enhanced FAQ Schema for State-Level Rich Snippets */ ?>
<?php if (!empty($state_stats) && !empty($state_clean) && !empty($category_clean)): ?>
<?php
$faq_category_lower = strtolower($category_clean);
$faq_cities_count   = count($cities ?? []);
$faq_has_avg_rating = isset($state_stats['avg_rating']) && $state_stats['avg_rating'] > 0;

$faq_main_entity = array();

$faq_main_entity[] = array(
    "@type" => "Question",
    /* translators: 1: category name (lowercase), 2: state name. */
    "name"  => sprintf( __( 'How many %1$s are in %2$s?', 'turnkey-directories' ), $faq_category_lower, $state_clean ),
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => $faq_has_avg_rating
            ? sprintf(
                /* translators: 1: number of businesses, 2: category name (lowercase), 3: number of cities, 4: state name, 5: average star rating, e.g. "4.5". */
                __( 'We have %1$d %2$s businesses listed across %3$d cities in %4$s with an average rating of %5$s stars.', 'turnkey-directories' ),
                intval($state_stats['total_businesses'] ?? 0),
                $faq_category_lower,
                $faq_cities_count,
                $state_clean,
                number_format($state_stats['avg_rating'], 1)
            )
            : sprintf(
                /* translators: 1: number of businesses, 2: category name (lowercase), 3: number of cities, 4: state name. */
                __( 'We have %1$d %2$s businesses listed across %3$d cities in %4$s.', 'turnkey-directories' ),
                intval($state_stats['total_businesses'] ?? 0),
                $faq_category_lower,
                $faq_cities_count,
                $state_clean
            ),
    ),
);

if ($faq_has_avg_rating) {
    $faq_main_entity[] = array(
        "@type" => "Question",
        /* translators: 1: category name (lowercase), 2: state name. */
        "name"  => sprintf( __( 'What is the average rating for %1$s in %2$s?', 'turnkey-directories' ), $faq_category_lower, $state_clean ),
        "acceptedAnswer" => array(
            "@type" => "Answer",
            "text"  => sprintf(
                /* translators: 1: category name (lowercase), 2: state name, 3: average star rating, e.g. "4.5". */
                __( 'The average rating for %1$s in %2$s is %3$s out of 5 stars based on customer reviews across the state.', 'turnkey-directories' ),
                $faq_category_lower,
                $state_clean,
                number_format($state_stats['avg_rating'], 1)
            ),
        ),
    );
}

$faq_main_entity[] = array(
    "@type" => "Question",
    /* translators: 1: state name, 2: category name (lowercase). */
    "name"  => sprintf( __( 'Which cities in %1$s have %2$s services?', 'turnkey-directories' ), $state_clean, $faq_category_lower ),
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => sprintf(
            /* translators: 1: category name (lowercase), 2: number of cities, 3: state name. */
            __( 'We have %1$s services available in %2$d cities across %3$s. Use our directory to find professionals in your specific city.', 'turnkey-directories' ),
            $faq_category_lower,
            $faq_cities_count,
            $state_clean
        ),
    ),
);

$faq_main_entity[] = array(
    "@type" => "Question",
    /* translators: 1: category name (lowercase), 2: state name. */
    "name"  => sprintf( __( 'How do I find the best %1$s in %2$s?', 'turnkey-directories' ), $faq_category_lower, $state_clean ),
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => sprintf(
            /* translators: %s: category name (lowercase). */
            __( 'Browse our state directory to compare %s by city, ratings, reviews, and services offered. Look for verified businesses with high ratings and recent positive reviews in your area.', 'turnkey-directories' ),
            $faq_category_lower
        ),
    ),
);

$faq_main_entity[] = array(
    "@type" => "Question",
    /* translators: 1: category name (lowercase), 2: state name. */
    "name"  => sprintf( __( 'Are %1$s businesses in %2$s verified?', 'turnkey-directories' ), $faq_category_lower, $state_clean ),
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => __( 'Some listings have been claimed by their business owners and are marked as verified; others are imported from public sources and have not yet been verified. Look for the verified badge on individual listing pages to see which is which.', 'turnkey-directories' ),
    ),
);

$faq_schema = array(
    "@context"   => "https://schema.org",
    "@type"      => "FAQPage",
    "mainEntity" => $faq_main_entity,
);

echo '<script type="application/ld+json">' . wp_json_encode( $faq_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
?>
<?php endif; ?>

<?php /* Place Schema for State Geographic Information */ ?>
<?php
$state_place = array(
    "@context"    => "https://schema.org",
    "@type"       => "State",
    "@id"         => turnkeydir_canonical_url() . "#place",
    "name"        => $state_clean,
    "description" => "State of " . $state_clean . " business directory for " . strtolower($category_clean) . " services",
    "address"     => array(
        "@type"          => "PostalAddress",
        "addressRegion"  => $state_clean,
        "addressCountry" => turnkeydir_get_country_iso($country),
    ),
    "containedInPlace" => array(
        "@type" => "Country",
        "name"  => turnkeydir_get_country_name($country),
    ),
);

if (!empty($cities)) {
    $contains_place = array();
    foreach ($cities as $index => $city) {
        $city_name = trim($city->city ?? '');
        if (empty($city_name)) continue;

        $contains_place[] = array(
            "@type" => "City",
            "name"  => $city_name,
            "containedInPlace" => array(
                "@type" => "State",
                "name"  => $state_clean,
            ),
        );
    }
    $state_place["containsPlace"] = $contains_place;
}

/* `hasOfferCatalog` was previously attached to this State Place schema. Two
         validator warnings flagged the structure:
           1. `Place` (which State extends) doesn't have `hasOfferCatalog` — that
              property is for `Organization`/`Service`.
           2. The nested `aggregateRating` on `OfferCatalog` is also invalid; ratings
              belong on actual businesses or services.
         The same aggregate stats (business count + average rating) are already
         conveyed in natural language by the FAQ schema on this page, so removing
         this block loses no SEO value. */
echo '<script type="application/ld+json">' . wp_json_encode( $state_place, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
?>

<?php /*
    CSS status (wp.org Plugin Check — NoInlineStyles)
    ==========================================
    The large inline style block that used to sit here has been extracted to
    enqueued stylesheets: public/css/turnkeydir-state-template.css and the shared
    public/css/turnkeydir-dynamic-city-inline.css (which includes state selectors,
    body.tkd-state-template, so city and state pages share common rules).
    Per-site dynamic colours are provided as CSS custom properties rather than
    echoed into an inline style. The only inline blocks that remain on this
    page are the above-the-fold critical-CSS block and the small per-site
    accent :root override (both recognized critical-render exceptions).
*/ ?>
<?php /* Exact Copy of City Template Styles (with state-specific overrides) */ ?>
<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-state-template.css — see bin/extract-template-css.py. Enqueued globally. ?>

<body class="tkd-state-template">
<main class="tkd-city-page" role="main">
    <?php /* Isolated Plugin Container - State page layout (no sidebars, centered main card) */ ?>
    <div class="glass-business-container" style="display: flex !important; justify-content: center !important; width: 100% !important; max-width: 1905px !important; margin: 0 auto !important; padding: 30px 20px 40px 20px !important; box-sizing: border-box !important;">
    
        <div class="glass-main-card" style="width: 100% !important; max-width: 1200px !important; margin: 0 auto !important; position: relative !important; z-index: 1 !important;">
        
        <?php /* Enhanced Breadcrumb Navigation */ ?>
        <?php // v2.14.24: inline styles win over Kadence's theme <a> !important rule, so the brand-accent breadcrumb color survives the cascade — same pattern as dynamic-city.php. ?>
        <nav class="tkd-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'turnkey-directories' ); ?>" style="display: flex; justify-content: center; text-align: center;">
            <ol style="display: flex; align-items: center; gap: 0.5rem; list-style: none; margin: 0; padding: 0; flex-wrap: wrap; justify-content: center;">
                <li><a href="<?php echo esc_url( home_url('/') ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php esc_html_e( 'Home', 'turnkey-directories' ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html($category_clean); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category . '/' . $country) ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html( turnkeydir_get_country_name($country) ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.7; font-weight: 500;"><?php echo esc_html($state_clean); ?></span></li>
            </ol>
        </nav>
        
        <?php /* Enhanced Hero Header Section */ ?>
        <header class="tkd-hero-header">
            <h1><?php
                /* translators: 1: category name, 2: state name. */
                echo esc_html( sprintf( __( '%1$s in %2$s', 'turnkey-directories' ), $category_clean, $state_clean ) );
            ?></h1>
            
            <p class="tkd-hero-subtitle">
                <?php
                /* translators: 1: category name (lowercase), 2: state name. */
                echo esc_html( sprintf( __( 'Find the best %1$s in %2$s.', 'turnkey-directories' ), strtolower($category_clean), $state_clean ) );
                ?> 
                <?php esc_html_e( 'Compare local businesses by customer ratings and reviews.', 'turnkey-directories' ); ?>

            </p>
            
            <?php /* RESTORED: Simple Quick Stats Matching Business Page Design */ ?>
            <div class="tkd-hero-stats">
                <div class="tkd-stat-item">
                    <i class="fas fa-building tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_count) ); ?></span>
                        <?php
                        /* translators: %s: state name. */
                        echo esc_html( sprintf( __( 'Local Businesses in %s', 'turnkey-directories' ), $state_clean ) );
                        ?>
                    </span>
                </div>
                
                <?php if ($avg_rating > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-star tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format((float) $avg_rating, 1) ); ?></span>
                        <?php esc_html_e( 'Average Rating', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>

                <?php if ($total_reviews > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-comments tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_reviews) ); ?></span>
                        <?php esc_html_e( 'Customer Reviews', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>

                <?php if ($claimed_count > 0 && $claimed_percentage > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-shield-check tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $claimed_percentage ); ?>%</span>
                        <?php esc_html_e( 'Claimed', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>
            </div>
        </header>
        
        <?php /* Popular Cities Section - Main Focus for State Pages */ ?>
        <?php if (!empty($major_cities)): ?>
        <section class="tkd-cities-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <span style="font-size: 1.25rem; margin-right: 0.5rem;">🏆</span>
                    <?php esc_html_e( 'Popular Cities', 'turnkey-directories' ); ?>

                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    <?php
                    /* translators: 1: category name (lowercase), 2: state name. */
                    echo esc_html( sprintf( __( 'Explore %1$s services in major cities across %2$s', 'turnkey-directories' ), strtolower($category_clean), $state_clean ) );
                    ?>
                </p>
            </div>
            
            <div class="tkd-cities-grid">
                <?php foreach ($major_cities as $city_data):
                    $city_name = $city_data->city;
                    $business_count = intval($city_data->count);
                    $city_url = home_url('/' . $category . '/' . $country . '/' . $state . '/' . sanitize_title($city_name) . '/');

                    // Real per-city aggregates: rated-only average computed
                    // above, featured count from get_state_cities()'s
                    // SUM(sponsored). Stats without data are skipped below.
                    $city_avg_rating = isset($city_avg_ratings[$city_name]) ? $city_avg_ratings[$city_name] : 0;
                    $city_featured_count = intval($city_data->sponsored_count ?? 0);
                ?>
                <div class="tkd-city-card">
                    <h3 class="tkd-city-name"><?php echo esc_html($city_name); ?></h3>

                    <div class="tkd-city-stats">
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($business_count) ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'businesses', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php if ($city_avg_rating > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($city_avg_rating, 1) ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'avg rating', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($city_featured_count > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($city_featured_count) ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'featured', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="tkd-city-actions">
                        <a href="<?php echo esc_url($city_url); ?>" target="_blank" rel="noopener noreferrer" class="tkd-city-explore-btn">
                            <span style="font-size: 1rem;">→</span>
                            <span><?php
                                /* translators: %s: category name. */
                                echo esc_html( sprintf( __( 'Explore %s', 'turnkey-directories' ), $category_clean ) );
                            ?></span>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <?php /* ENHANCED: Top Rated Businesses Section - EXACT COPY FROM CITY TEMPLATE */ ?>
        <?php if (!empty($top_rated_businesses) && count($top_rated_businesses) >= 3): ?>
        <section class="tkd-top-rated-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <span style="font-size: 1.25rem; margin-right: 0.5rem;">🏆</span>
                    <?php
                    /* translators: 1: category name, 2: state name. */
                    echo esc_html( sprintf( __( 'Top Rated %1$s in %2$s', 'turnkey-directories' ), $category_clean, $state_clean ) );
                    ?>
                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    <?php esc_html_e( 'Discover the highest-rated local businesses based on customer ratings', 'turnkey-directories' ); ?>

                </p>
            </div>
            
            <div class="tkd-top-rated-grid">
                <?php 
                $top_three = array_slice($top_rated_businesses, 0, 3);
                foreach ($top_three as $index => $business): 
                    // Extract and clean business data
                    $business_name = trim($business->business_name ?? '');
                    $rating = !empty($business->rating) ? floatval($business->rating) : 0;
                    $reviews_count = intval($business->reviews ?? 0);
                    $phone = trim($business->phone ?? '');
                    $website = trim($business->site ?? '');
                    $address = trim($business->address ?? '');
                    $city_name = trim($business->city ?? '');
                    $state_name = trim($business->state ?? '');
                    $is_sponsored = !empty($business->sponsored);
                    $is_claimed = !empty($business->claimed);
                    $booking_link = trim($business->booking_appointment_link ?? '');
                    
                    // Skip if no business name
                    if (empty($business_name)) continue;
                    
                    // Build full address
                    $address_parts = array_filter([$address, $city_name, $state_name]);
                    $full_address = implode(', ', $address_parts);
                    
                    // Category-level service labels — the same honest list for every
                    // card; these describe the niche, not this specific business.
                    $business_specialties = turnkeydir_get_business_specialties($category_clean);
                    
                    // Calculate real distance to city center - CITY TEMPLATE LOGIC
                    $city_center = turnkeydir_get_city_center_coordinates($top_rated_businesses);
                    $business_lat = floatval($business->latitude ?? 0);
                    $business_lon = floatval($business->longitude ?? 0);
                    
                    $real_distance = null;
                    $distance_km = null;
                    if ($city_center && $business_lat != 0 && $business_lon != 0) {
                        $distance_miles = turnkeydir_calculate_distance(
                            $city_center['lat'], 
                            $city_center['lon'], 
                            $business_lat, 
                            $business_lon
                        );
                        if ($distance_miles !== null) {
                            /* translators: %s: distance in miles, e.g. "3.2". */
                            $real_distance = sprintf( __( '%s mi', 'turnkey-directories' ), number_format($distance_miles, 1) );
                            /* translators: %s: distance in kilometers, e.g. "5.1". */
                            $distance_km = sprintf( __( '%s km', 'turnkey-directories' ), number_format($distance_miles * 1.609344, 1) );
                        }
                    }
                    
                    // Without coordinates there is no distance to show — the
                    // card's distance block is skipped below.

                    // Open/closed status and today's hours come from the
                    // row's stored working hours, read in the business's own
                    // time zone; an unreadable value hides the status card
                    // instead of guessing. When only today's hours are unknown
                    // the card is printed hidden and turnkeydir-live-hours.js
                    // shows it once the business's day has hours.
                    $hours_raw = '';
                    foreach (array('working_hours', 'business_hours', 'store_hours') as $hours_field) {
                        if (!empty($business->{$hours_field})) {
                            $hours_raw = $business->{$hours_field};
                            break;
                        }
                    }
                    $h = turnkeydir_listing_hours_state($business, $hours_raw);
                    $hours_open = true === $h['status']['is_open'];
                    $hours_unknown = null === $h['status']['is_open'];
                    // Today's label, worded as turnkeydir_state_business_hours_today()
                    // does: the hours, or "Open 24 hours" / "Closed today".
                    $hours_label = '';
                    if (!$hours_unknown) {
                        $hours_label = (string) $h['status']['today'];
                        if ('' === $h['status']['opens_at']) {
                            $hours_label = $hours_open ? __('Open 24 hours', 'turnkey-directories') : __('Closed today', 'turnkey-directories');
                        }
                    }
                ?>
                
                <article class="tkd-top-rated-card">
                    <div class="tkd-top-rated-badge">
                        <i class="fas fa-trophy"></i>
                        <?php esc_html_e( 'Top Rated', 'turnkey-directories' ); ?>

                    </div>
                    
                    <h3><?php echo esc_html($business_name); ?></h3>
                    
                    <?php /* Rating Display */ ?>
                    <?php if ($rating > 0): ?>
                    <div class="tkd-rating-display">
                        <div class="tkd-stars-row">
                            <?php 
                            $full_stars = floor($rating);
                            $half_star = ($rating - $full_stars) >= 0.5;
                            $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
                            
                            for ($i = 0; $i < $full_stars; $i++) {
                                echo '<i class="fas fa-star tkd-star filled"></i>';
                            }
                            if ($half_star) {
                                echo '<i class="fas fa-star-half-alt tkd-star half"></i>';
                            }
                            for ($i = 0; $i < $empty_stars; $i++) {
                                echo '<i class="far fa-star tkd-star empty"></i>';
                            }
                            ?>
                        </div>
                        <div class="tkd-rating-info">
                            <span class="tkd-rating-number"><?php echo esc_html( number_format($rating, 1) ); ?></span>
                            <?php if ($reviews_count > 0): ?>
                            <span class="tkd-review-count">(<?php
                                /* translators: %s: number of reviews. */
                                echo esc_html( sprintf( __( '%s reviews', 'turnkey-directories' ), number_format($reviews_count) ) );
                            ?>)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php /* Business Information */ ?>
                    <div class="tkd-business-info">
                        <?php /* Location Information */ ?>
                        <?php if (!empty($full_address)): ?>
                        <div class="tkd-location-info">
                            <div class="tkd-address-display">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?php echo esc_html($full_address); ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php /* Common services for this niche (category-level, not per-business claims) */ ?>
                        <div class="tkd-specialties-section">
                            <h4 class="tkd-section-label">
                                <i class="fas fa-tools"></i>
                                <?php esc_html_e('Common Services', 'turnkey-directories'); ?>
                            </h4>
                            <div class="tkd-specialty-tags">
                                <?php foreach (array_slice($business_specialties, 0, 3) as $specialty): ?>
                                <span class="tkd-specialty-tag"><?php echo esc_html($specialty); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <?php /* Status Grid: only cards with real data render.
                           While today's hours are unknown the hours card is hidden; with no
                           distance card next to it the whole grid is hidden instead, so no
                           empty box shows. The live-hours script shows them again. */ ?>
                        <?php if ($h['has'] || $real_distance): ?>
                        <div class="tkd-status-grid"<?php if ($hours_unknown && $h['has'] && !$real_distance): ?> style="display: none !important;" data-tkd-display=""<?php endif; ?>>
                            <?php if ($h['has']): ?>
                            <div class="tkd-status-card hours-status-card"<?php
                                turnkeydir_live_hours_attrs($h['live'], array(
                                    'icons'   => array('open', 'closed'),
                                    'labels'  => array(__('OPEN', 'turnkey-directories'), __('CLOSED', 'turnkey-directories')),
                                    'display' => ($hours_unknown && $real_distance) ? '' : null,
                                    'hide'    => $real_distance ? null : '.tkd-status-grid',
                                ));
                            ?><?php if ($hours_unknown && $real_distance): ?> style="display: none !important;"<?php endif; ?>>
                                <div class="tkd-status-icon">
                                    <i class="fas fa-circle <?php echo esc_attr( $hours_open ? 'open' : 'closed' ); ?>"></i>
                                </div>
                                <div class="tkd-status-content">
                                    <span class="tkd-status-label" data-tkd-label><?php echo $hours_open ? esc_html__('OPEN', 'turnkey-directories') : esc_html__('CLOSED', 'turnkey-directories'); ?></span>
                                    <span class="tkd-status-details" data-tkd-today="%s" data-tkd-today-alt="<?php echo esc_attr( wp_json_encode( array( __('Open 24 hours', 'turnkey-directories'), __('Closed today', 'turnkey-directories') ) ) ); ?>"><?php echo esc_html($hours_label); ?></span>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($real_distance): ?>
                            <div class="tkd-status-card distance-status-card">
                                <div class="tkd-status-icon">
                                    <i class="fas fa-location-arrow"></i>
                                </div>
                                <div class="tkd-status-content">
                                    <span class="tkd-status-label"><?php esc_html_e( 'Distance', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-status-details"><?php
                                        /* translators: 1: distance in miles, 2: distance in kilometers. */
                                        echo esc_html( sprintf( __( '%1$s • %2$s from center', 'turnkey-directories' ), $real_distance, $distance_km ) );
                                    ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                                </div>
                                
                    <?php /* Action Buttons - EXACT COPY FROM CITY TEMPLATE */ ?>
                    <div class="tkd-actions-section">
                        <?php /* Call Button - Wide at Top */ ?>
                        <div class="tkd-primary-action">
                            <a href="<?php echo !empty($phone) ? esc_url( 'tel:' . $phone ) : '#'; ?>"
                               class="tkd-action-button primary-wide <?php echo esc_attr( !empty($phone) ? 'call-btn' : 'call-btn disabled' ); ?>"
                               <?php if (empty($phone)): ?>data-tkd-unavailable="phone"<?php endif; ?>>
                                <i class="fas fa-phone"></i>
                                <span><?php esc_html_e( 'Call Now', 'turnkey-directories' ); ?></span>
                            </a>
                        </div>

                        <?php /* Other 3 Buttons - Row Below */ ?>
                        <div class="tkd-secondary-actions">
                            <?php /* Website Button - Always Show */ ?>
                            <a href="<?php echo !empty($website) ? esc_url($website) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($website) ? 'website-btn' : 'website-btn disabled' ); ?>"
                               <?php if (!empty($website)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="website"<?php endif; ?>>
                                <i class="fas fa-globe"></i>
                                <span><?php esc_html_e( 'Website', 'turnkey-directories' ); ?></span>
                            </a>

                            <?php /* Directions Button - Always Show */ ?>
                            <a href="<?php echo !empty($full_address) ? esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($full_address) ) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($full_address) ? 'directions-btn' : 'directions-btn disabled' ); ?>"
                               <?php if (!empty($full_address)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="directions"<?php endif; ?>>
                                <i class="fas fa-directions"></i>
                                <span><?php esc_html_e( 'Directions', 'turnkey-directories' ); ?></span>
                            </a>

                            <?php /* Book Button - Always Show */ ?>
                            <a href="<?php echo !empty($booking_link) ? esc_url($booking_link) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($booking_link) ? 'book-btn' : 'book-btn disabled' ); ?>"
                               <?php if (!empty($booking_link)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="booking"<?php endif; ?>>
                                <i class="fas fa-calendar-check"></i>
                                <span><?php esc_html_e( 'Book Service', 'turnkey-directories' ); ?></span>
                            </a>
                        </div>
                    </div>
                </article>
                
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    
    <?php /* ENHANCED: State Business Insights Section */ ?>
    <?php 
    // Get real insights data from database
    global $wpdb;
    $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
    
    // Top cities by average rating
    $top_rated_cities = turnkeydir_cached_db_results($wpdb->prepare(
        "SELECT city, AVG(rating) as avg_rating, COUNT(*) as business_count
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s AND rating > 0
         GROUP BY city 
         HAVING business_count >= 2
         ORDER BY avg_rating DESC, business_count DESC 
         LIMIT 3",
        $category_db, $state_db
    ));
    
    // Cities with most reviews
    $most_reviewed_cities = turnkeydir_cached_db_results($wpdb->prepare(
        "SELECT city, SUM(reviews) as total_reviews, COUNT(*) as business_count
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s AND reviews > 0
         GROUP BY city 
         HAVING business_count >= 2
         ORDER BY total_reviews DESC 
         LIMIT 3",
        $category_db, $state_db
    ));
    
    // Busiest vs quietest cities
    $busiest_cities = turnkeydir_cached_db_results($wpdb->prepare(
        "SELECT city, COUNT(*) as business_count, AVG(rating) as avg_rating
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s
         GROUP BY city 
         ORDER BY business_count DESC 
         LIMIT 3",
        $category_db, $state_db
    ));
    
    if (!empty($top_rated_cities) || !empty($most_reviewed_cities) || !empty($busiest_cities)):
    ?>
    <section class="tkd-insights-section">
        <div class="tkd-insights-container">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <i class="fas fa-chart-line"></i>
                    <?php
                    /* translators: %s: state name. */
                    echo esc_html( sprintf( __( '%s Business Insights', 'turnkey-directories' ), $state_clean ) );
                    ?>

                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    <?php
                    /* translators: 1: category name (lowercase), 2: state name. */
                    echo esc_html( sprintf( __( 'Discover trends and patterns in %1$s businesses across %2$s', 'turnkey-directories' ), strtolower($category_clean), $state_clean ) );
                    ?>
                </p>
            </div>
            
            <div class="tkd-insights-grid">
                <?php /* Top Rated Cities */ ?>
                <?php if (!empty($top_rated_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-star tkd-insight-icon top-rated"></i>
                        <h3 class="tkd-insight-title"><?php esc_html_e( 'Highest Rated Cities', 'turnkey-directories' ); ?></h3>
                        <p class="tkd-insight-subtitle"><?php esc_html_e( 'Cities with the best average ratings', 'turnkey-directories' ); ?></p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($top_rated_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php
                                    /* translators: %s: average star rating, e.g. "4.5". */
                                    echo esc_html( sprintf( __( '%s ★ avg', 'turnkey-directories' ), number_format($city->avg_rating, 1) ) );
                                ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php /* Most Reviewed Cities */ ?>
                <?php if (!empty($most_reviewed_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-comments tkd-insight-icon most-reviewed"></i>
                        <h3 class="tkd-insight-title"><?php esc_html_e( 'Most Customer Feedback', 'turnkey-directories' ); ?></h3>
                        <p class="tkd-insight-subtitle"><?php esc_html_e( 'Cities with highest review activity', 'turnkey-directories' ); ?></p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($most_reviewed_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php
                                    /* translators: %s: number of reviews. */
                                    echo esc_html( sprintf( __( '%s reviews', 'turnkey-directories' ), number_format($city->total_reviews) ) );
                                ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php /* Business Density */ ?>
                <?php if (!empty($busiest_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-building tkd-insight-icon business-density"></i>
                        <h3 class="tkd-insight-title"><?php esc_html_e( 'Business Hubs', 'turnkey-directories' ); ?></h3>
                        <p class="tkd-insight-subtitle"><?php
                            /* translators: %s: category name (lowercase). */
                            echo esc_html( sprintf( __( 'Cities with most %s options', 'turnkey-directories' ), strtolower($category_clean) ) );
                        ?></p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($busiest_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php
                                    /* translators: %s: number of businesses. */
                                    echo esc_html( sprintf( __( '%s businesses', 'turnkey-directories' ), number_format($city->business_count) ) );
                                ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            

        </div>
    </section>
    <?php endif; ?>
    
        </div> <?php /* .glass-main-card */ ?>
    </div> <?php /* .glass-business-container */ ?>

</main> <?php /* v2.14.29: closed .tkd-city-page <main> here so the View All button
        and the share-this-directory card live OUTSIDE .tkd-city-page, matching
        dynamic-country.php. Without this, turnkeydir-dynamic-city-inline.css's
        `.tkd-city-page a:not(...)` rule (specificity .031 !important) was
        overriding the share buttons' white text and turning labels black. */ ?>

    <?php // v2.14.28: View All States & Cities button moved OUTSIDE .glass-main-card
          // and the <small>Browse nationwide directory</small> line dropped — mirrors
          // dynamic-country.php line ~1033. Footer chrome (View All + Share) now lives
          // on the page background in identical order to country. ?>
    <?php /* View All States & Cities Button Section */ ?>
    <div class="tkd-state-navigation-footer">
        <a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-view-all-states-btn">
            <i class="fas fa-globe-americas"></i>
            <span><?php
                /* translators: %s: an ampersand ("&") joining "States" and "Cities"; may be replaced by a word such as "and". */
                printf( esc_html__( 'View All States %s Cities', 'turnkey-directories' ), '&' );
            ?></span>
        </a>
    </div>

    <?php // v2.14.27: share section relocated OUTSIDE .glass-main-card so it
          // renders as a standalone accent-tinted card on the page background,
          // matching dynamic-country.php's placement and the user's preferred
          // visual. Also dropped the inline force-visible style hack on the
          // Facebook button — no longer needed now that v2.14.24 fixed the
          // .fab brand-icon rendering in turnkeydir-state-template.css. ?>
    <?php /* ENHANCED: Page Social Sharing Section */ ?>
    <section class="tkd-social-sharing-section">
        <div class="tkd-social-sharing-container">
            <div class="tkd-social-header">
                <h3 class="tkd-social-title">
                    <i class="fas fa-share-alt"></i>
                    <?php esc_html_e( 'Share This Directory', 'turnkey-directories' ); ?>

                </h3>
                <p class="tkd-social-subtitle">
                    <?php
                    /* translators: 1: category name (lowercase), 2: state name. */
                    echo esc_html( sprintf( __( 'Help others find quality %1$s in %2$s', 'turnkey-directories' ), strtolower($category_clean), $state_clean ) );
                    ?>
                </p>
            </div>

            <div class="tkd-social-buttons">
                <a href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode(turnkeydir_canonical_url()) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn facebook"
                   data-tkd-share="facebook" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-facebook-f"></i>
                    <span>Facebook</span>
                </a>

                <a href="<?php echo esc_url( 'https://twitter.com/intent/tweet?text=' . urlencode(
                    /* translators: 1: category name (lowercase), 2: state name. */
                    sprintf( __( 'Found great %1$s in %2$s! Check out this directory:', 'turnkey-directories' ), strtolower($category_clean), $state_clean )
                ) . '&url=' . urlencode(turnkeydir_canonical_url()) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn twitter"
                   data-tkd-share="twitter" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-twitter"></i>
                    <span>Twitter</span>
                </a>

                <a href="<?php echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode(turnkeydir_canonical_url()) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn linkedin"
                   data-tkd-share="linkedin" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-linkedin-in"></i>
                    <span>LinkedIn</span>
                </a>

                <a href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode(
                    /* translators: 1: category name, 2: state name. */
                    sprintf( __( 'Great %1$s Directory for %2$s', 'turnkey-directories' ), $category_clean, $state_clean )
                ) . '&body=' . rawurlencode(
                    /* translators: 1: category name (lowercase), 2: state name, 3: page URL. */
                    sprintf( __( 'I found this helpful directory of %1$s in %2$s. Check it out: %3$s', 'turnkey-directories' ), strtolower($category_clean), $state_clean, turnkeydir_canonical_url() )
                ) ); ?>"
                   class="tkd-social-btn email"
                   data-tkd-share="email" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fas fa-envelope"></i>
                    <span><?php esc_html_e( 'Email', 'turnkey-directories' ); ?></span>
                </a>

                <button class="tkd-social-btn copy"
                        data-tkd-copy-url="<?php echo esc_url(turnkeydir_canonical_url()); ?>">
                    <i class="fas fa-copy"></i>
                    <span><?php esc_html_e( 'Copy Link', 'turnkey-directories' ); ?></span>
                </button>

                <?php // v2.14.28: switched the trailing native-share button to country's
                      // hidden-stub form (class "share" instead of "share-native", no onclick)
                      // so the JS that previously revealed it on navigator.share-capable
                      // browsers no longer fires — visible row matches country's 5 buttons. ?>
                <button class="tkd-social-btn share"
                        style="display: none;">
                    <i class="fas fa-share-alt"></i>
                    <span><?php esc_html_e( 'Share', 'turnkey-directories' ); ?></span>
                </button>
            </div>
        </div>
    </section>

<?php /*
    Phase 2-7 Note: JavaScript Extraction Deferred
    ==========================================
    This script block contains embedded PHP variables for analytics tracking:
    - setupStatePageAnalytics() uses: $category, $state, $total_count, $cities_count
    
    Full extraction deferred. The functions animateStatNumbers, copyPageUrl, 
    showNotification are consolidation candidates for Phase 2-9.
*/ ?>
<?php
// wp.org review: the state-page analytics/tracking script moved to the
// enqueued public/js/turnkeydir-dynamic-state.js; its per-page data (TURNKEYDIR_StatePage) is
// attached with wp_add_inline_script + wp_json_encode (NOT wp_localize_script,
// which casts every scalar to a string) so numeric counts stay numbers.
// Enqueued here so $category / $state / $total_count / $cities_count are in scope.
wp_enqueue_script( 'turnkeydir-dynamic-state', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-dynamic-state.js', array(), TURNKEYDIR_VERSION, true );
wp_add_inline_script( 'turnkeydir-dynamic-state', 'var TURNKEYDIR_StatePage = ' . wp_json_encode( array(
    'category'      => $category,
    'state'         => $state,
    'businessCount' => intval( $total_count ),
    'citiesCount'   => intval( $cities_count ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
// 3.1.9: keeps the cards' Open/Closed status right on cached pages
// (TURNKEYDIR_Public enqueues it too; a second call changes nothing).
if ( function_exists( 'turnkeydir_enqueue_live_hours' ) ) {
    turnkeydir_enqueue_live_hours();
}
?>

<?php turnkeydir_get_footer(); ?> 
<?php
}
turnkeydir_render_dynamic_state_template();
