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

// Clean up parameters for display
$category_clean = ucwords(str_replace('-', ' ', $category));
$state_clean = ucwords(str_replace('-', ' ', $state));
$country_clean = ucwords(str_replace('-', ' ', $country));

// SEO-optimized page title and meta
$page_title = "Best " . $category_clean . " in " . $state_clean . " - State Directory";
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

// Get top rated businesses across entire state (showcase section)
$top_rated_businesses = TURNKEYDIR_Dynamic_Routing::get_state_businesses($category, $state, 5, 0, array(
    'sort_by' => 'rating',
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
$claimed_count = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$turnkeydir_state_table}
     WHERE business_niche = %s AND state = %s AND claimed = 1",
    $category_clean,
    $state_clean
));
$claimed_percentage = $total_count > 0 ? round(($claimed_count / $total_count) * 100) : 0;

// Popular Cities grid: get_state_cities() averages rating across every row,
// including unrated (rating = 0) imports, which drags the figure below what
// customers actually rated. Recompute per city over rated rows only.
$city_avg_ratings = array();
$city_rating_rows = $wpdb->get_results($wpdb->prepare(
    "SELECT city, AVG(rating) as avg_rating
     FROM {$turnkeydir_state_table}
     WHERE business_niche = %s AND state = %s AND rating > 0
       AND city IS NOT NULL AND city != ''
     GROUP BY city",
    $category_clean,
    $state_clean
));
foreach ($city_rating_rows as $city_rating_row) {
    $city_avg_ratings[$city_rating_row->city] = floatval($city_rating_row->avg_rating);
}

/**
 * Helper Functions
 * Note: calculate_distance and is_mapillary_url now provided by TURNKEYDIR_Utils
 */

/**
 * Get city center coordinates from businesses array
 * Note: This is different from single-listing.php version which takes city_name
 */
function turnkeydir_get_city_center_coordinates($businesses) {
    $valid_coords = [];
    
    foreach ($businesses as $business) {
        $lat = floatval($business->latitude ?? 0);
        $lon = floatval($business->longitude ?? 0);
        
        if ($lat != 0 && $lon != 0) {
            $valid_coords[] = ['lat' => $lat, 'lon' => $lon];
        }
    }
    
    if (empty($valid_coords)) {
        return null;
    }
    
    // Calculate average (center) coordinates
    $total_lat = array_sum(array_column($valid_coords, 'lat'));
    $total_lon = array_sum(array_column($valid_coords, 'lon'));
    $count = count($valid_coords);
    
    return [
        'lat' => $total_lat / $count,
        'lon' => $total_lon / $count
    ];
}

/**
 * Get generic business specialties based on category
 */
function turnkeydir_get_business_specialties($category) {
    // Delegates to the single source of truth in includes/class-turnkeydir-utils.php
    // (alias-aware, longest-phrase matching + safe niche-aware fallback) so a
    // niche like "Roofing Contractor" no longer maps to generic contractor
    // services. (BUGFIX v2.16.31.)
    return turnkeydir_get_specialties_for_niche($category);
}

/**
 * Derive today's open/closed status and display line from a row's stored
 * working-hours value. Handles the JSON map format ({"Monday":"9AM-5PM"}),
 * the portal editor's structured format ({"open":"09:00","close":"17:00"}),
 * and plain multi-line text ("Monday: 8:00 AM - 6:00 PM"). Returns
 * 'is_open' => null when the stored value can't be interpreted so callers
 * can skip the status UI instead of guessing.
 */
function turnkeydir_state_business_hours_today($working_hours_raw) {
    $unknown = array('is_open' => null, 'label' => '');

    if (empty($working_hours_raw) || $working_hours_raw === '0') {
        return $unknown;
    }

    $now = current_time('timestamp');
    $current_day = gmdate('l', $now);
    $current_minutes = ((int) gmdate('G', $now)) * 60 + (int) gmdate('i', $now);

    // Resolve today's entry: JSON first (with a cleanup pass for imports
    // that arrive with escaped quotes), then multi-line text.
    $today_hours = null;
    $hours_data = json_decode($working_hours_raw, true);
    if (!is_array($hours_data)) {
        $cleaned = stripslashes(str_replace(['\\"', '\"', '\\'], ['"', '"', ''], $working_hours_raw));
        $hours_data = json_decode($cleaned, true);
    }

    if (is_array($hours_data)) {
        foreach ($hours_data as $day => $hours) {
            if (stripos($day, $current_day) !== false) {
                $today_hours = $hours;
                break;
            }
        }
        // Structured format from portal editor: {"open":"09:00","close":"17:00"}
        if (is_array($today_hours)) {
            if (isset($today_hours['open'], $today_hours['close']) && $today_hours['open'] !== '' && $today_hours['close'] !== '') {
                $today_hours = $today_hours['open'] . ' - ' . $today_hours['close'];
            } else {
                $today_hours = 'Closed';
            }
        }
    } else {
        foreach (explode("\n", (string) $working_hours_raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // Match the full day name or its 3-letter abbreviation.
            if (stripos($line, $current_day) !== false || stripos($line, substr($current_day, 0, 3)) !== false) {
                $today_hours = $line;
                break;
            }
        }
    }

    if (!is_string($today_hours) || trim($today_hours) === '') {
        return $unknown;
    }

    $today_compact = strtolower(str_replace(' ', '', $today_hours));
    if (strpos($today_compact, '24hour') !== false || strpos($today_compact, 'open24') !== false
        || strpos($today_compact, '24/7') !== false || $today_compact === '24') {
        return array('is_open' => true, 'label' => __('Open 24 hours', 'turnkey-directories'));
    }

    if (stripos($today_hours, 'closed') !== false) {
        return array('is_open' => false, 'label' => __('Closed today', 'turnkey-directories'));
    }

    // Time range, e.g. "9AM-5PM" or "9:00 AM - 5:00 PM".
    if (preg_match('/(\d{1,2}):?(\d{2})?\s*(AM|PM)?\s*[\-\x{2013}]\s*(\d{1,2}):?(\d{2})?\s*(AM|PM)?/iu', $today_hours, $matches)) {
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

        if ($open_hour > 23 || $close_hour > 23) {
            return $unknown;
        }

        $open_minutes = $open_hour * 60 + $open_minute;
        $close_minutes = $close_hour * 60 + $close_minute;

        return array(
            'is_open' => ($current_minutes >= $open_minutes && $current_minutes < $close_minutes),
            'label'   => gmdate('g:i A', $open_minutes * 60) . ' - ' . gmdate('g:i A', $close_minutes * 60),
        );
    }

    return $unknown;
}

// Enqueue styles and scripts. (The former 'turnkeydir-public' enqueue here
// referenced a handle that is never registered — removed in 3.1.1.)
// PR-20 (audit §6, OffloadedContent ERROR): Font Awesome 6.5.1 is
// now bundled under public/vendor/fontawesome/ so the WP.org build
// never contacts any external host.
wp_enqueue_style( 'turnkeydir-font-awesome', TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/all.min.css', array(), '6.7.2' );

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

// Dynamic title and meta tags
add_filter('wp_title', function() use ($page_title) { return $page_title; });
add_filter('document_title_parts', function($title) use ($page_title) { 
    $title['title'] = $page_title; 
    return $title; 
});

// Set page title for WordPress
add_filter('pre_get_document_title', function() use ($page_title) {
    return $page_title;
}, 10);

// ENHANCED: Comprehensive SEO Meta Tags and Performance Optimization
// $accent_color is in the `use` list because the theme-color / TileColor tags
// below read it; without it the closure emitted an "Undefined variable" warning
// on every state page and printed empty color meta tags.
add_action('wp_head', function() use ($meta_description, $page_title, $category_clean, $state_clean, $total_count, $avg_rating, $accent_color) {
    // Mobile viewport meta
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">' . "\n";
    
    // Canonical URL
    echo '<link rel="canonical" href="' . esc_url(home_url(turnkeydir_request_uri())) . '">' . "\n";
    
    // Enhanced Meta Description
    echo '<meta name="description" content="' . esc_attr($meta_description) . '">' . "\n";
    echo '<meta name="keywords" content="' . esc_attr(strtolower($category_clean) . ', ' . $state_clean . ', local business directory, reviews, ratings, contact information') . '">' . "\n";
    
    // Robots Meta
    echo '<meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1">' . "\n";
    
    // Open Graph Meta Tags
    echo '<meta property="og:title" content="' . esc_attr($page_title) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($meta_description) . '">' . "\n";
    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:url" content="' . esc_url(home_url(turnkeydir_request_uri())) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr(get_bloginfo('name')) . '">' . "\n";
    echo '<meta property="og:locale" content="en_US">' . "\n";
    
    // Twitter Card Meta Tags
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($page_title) . '">' . "\n";
    echo '<meta name="twitter:description" content="' . esc_attr($meta_description) . '">' . "\n";
    
    // Additional Performance Meta Tags
    echo '<meta name="theme-color" content="' . esc_attr($accent_color) . '">' . "\n";
    echo '<meta name="msapplication-TileColor" content="' . esc_attr($accent_color) . '">' . "\n";
    
    // Favicons/manifest are the site's own concern (Settings → General →
    // Site Icon); the hardcoded theme-path <link> tags that used to print
    // here 404'd on any theme without those files — removed in 3.1.1.

});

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

<!-- Enhanced SEO Meta Tags -->
<meta name="description" content="<?php echo esc_attr($meta_description); ?>">
<meta property="og:title" content="<?php echo esc_attr($page_title); ?>">
<meta property="og:description" content="<?php echo esc_attr($meta_description); ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?php echo esc_url(home_url(turnkeydir_request_uri())); ?>">
<meta name="robots" content="index, follow">

<?php
// Note: get_specific_business_type and get_category_price_range now provided by TURNKEYDIR_Utils
?>

<!-- ENHANCED: Comprehensive State-Level Schema Markup for Maximum SEO -->
<?php
$home_url_root      = home_url('/');
$current_url        = home_url(turnkeydir_request_uri());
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
            "name"     => "Home",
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

<!-- Enhanced FAQ Schema for State-Level Rich Snippets -->
<?php if (!empty($state_stats) && !empty($state_clean) && !empty($category_clean)): ?>
<?php
$faq_category_lower = strtolower($category_clean);
$faq_cities_count   = count($cities ?? []);
$faq_avg_suffix     = (isset($state_stats['avg_rating']) && $state_stats['avg_rating'] > 0) ? ' with an average rating of ' . number_format($state_stats['avg_rating'], 1) . ' stars' : '';

$faq_main_entity = array();

$faq_main_entity[] = array(
    "@type" => "Question",
    "name"  => "How many " . $faq_category_lower . " are in " . $state_clean . "?",
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => "We have " . intval($state_stats['total_businesses'] ?? 0) . " " . $faq_category_lower . " businesses listed across " . $faq_cities_count . " cities in " . $state_clean . $faq_avg_suffix . ".",
    ),
);

if (isset($state_stats['avg_rating']) && $state_stats['avg_rating'] > 0) {
    $faq_main_entity[] = array(
        "@type" => "Question",
        "name"  => "What is the average rating for " . $faq_category_lower . " in " . $state_clean . "?",
        "acceptedAnswer" => array(
            "@type" => "Answer",
            "text"  => "The average rating for " . $faq_category_lower . " in " . $state_clean . " is " . number_format($state_stats['avg_rating'], 1) . " out of 5 stars based on customer reviews across the state.",
        ),
    );
}

$faq_main_entity[] = array(
    "@type" => "Question",
    "name"  => "Which cities in " . $state_clean . " have " . $faq_category_lower . " services?",
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => "We have " . $faq_category_lower . " services available in " . $faq_cities_count . " cities across " . $state_clean . ". Use our directory to find professionals in your specific city.",
    ),
);

$faq_main_entity[] = array(
    "@type" => "Question",
    "name"  => "How do I find the best " . $faq_category_lower . " in " . $state_clean . "?",
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => "Browse our state directory to compare " . $faq_category_lower . " by city, ratings, reviews, and services offered. Look for verified businesses with high ratings and recent positive reviews in your area.",
    ),
);

$faq_main_entity[] = array(
    "@type" => "Question",
    "name"  => "Are " . $faq_category_lower . " businesses in " . $state_clean . " verified?",
    "acceptedAnswer" => array(
        "@type" => "Answer",
        "text"  => "Some listings have been claimed by their business owners and are marked as verified; others are imported from public sources and have not yet been verified. Look for the verified badge on individual listing pages to see which is which.",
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

<!-- Place Schema for State Geographic Information -->
<?php
$state_place = array(
    "@context"    => "https://schema.org",
    "@type"       => "State",
    "@id"         => home_url(turnkeydir_request_uri()) . "#place",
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

<!--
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
-->
<!-- Exact Copy of City Template Styles (with state-specific overrides) -->
<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-state-template.css — see bin/extract-template-css.py. Enqueued globally. ?>

<body class="tkd-state-template">
<main class="tkd-city-page" role="main">
    <!-- Isolated Plugin Container - State page layout (no sidebars, centered main card) -->
    <div class="glass-business-container" style="display: flex !important; justify-content: center !important; width: 100% !important; max-width: 1905px !important; margin: 0 auto !important; padding: 30px 20px 40px 20px !important; box-sizing: border-box !important;">
    
        <div class="glass-main-card" style="width: 100% !important; max-width: 1200px !important; margin: 0 auto !important; position: relative !important; z-index: 1 !important;">
        
        <!-- Enhanced Breadcrumb Navigation -->
        <?php // v2.14.24: inline styles win over Kadence's theme <a> !important rule, so the brand-accent breadcrumb color survives the cascade — same pattern as dynamic-city.php. ?>
        <nav class="tkd-breadcrumb" aria-label="Breadcrumb" style="display: flex; justify-content: center; text-align: center;">
            <ol style="display: flex; align-items: center; gap: 0.5rem; list-style: none; margin: 0; padding: 0; flex-wrap: wrap; justify-content: center;">
                <li><a href="<?php echo esc_url( home_url('/') ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;">Home</a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html($category_clean); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category . '/' . $country) ); ?>" target="_blank" rel="noopener noreferrer" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html( turnkeydir_get_country_name($country) ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.7; font-weight: 500;"><?php echo esc_html($state_clean); ?></span></li>
            </ol>
        </nav>
        
        <!-- Enhanced Hero Header Section -->
        <header class="tkd-hero-header">
            <h1><?php echo esc_html($category_clean); ?> in <?php echo esc_html($state_clean); ?></h1>
            
            <p class="tkd-hero-subtitle">
                Find the best <?php echo esc_html(strtolower($category_clean)); ?> in <?php echo esc_html($state_clean); ?>. 
                Compare local businesses by customer ratings and reviews.
            </p>
            
            <!-- RESTORED: Simple Quick Stats Matching Business Page Design -->
            <div class="tkd-hero-stats">
                <div class="tkd-stat-item">
                    <i class="fas fa-building tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_count) ); ?></span>
                        Local Businesses in <?php echo esc_html($state_clean); ?>
                    </span>
                </div>
                
                <?php if ($avg_rating > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-star tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format((float) $avg_rating, 1) ); ?></span>
                        Average Rating
                    </span>
                </div>
                <?php endif; ?>

                <?php if ($total_reviews > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-comments tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_reviews) ); ?></span>
                        Customer Reviews
                    </span>
                </div>
                <?php endif; ?>

                <?php if ($claimed_count > 0 && $claimed_percentage > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-shield-check tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $claimed_percentage ); ?>%</span>
                        Claimed
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </header>
        
        <!-- Popular Cities Section - Main Focus for State Pages -->
        <?php if (!empty($major_cities)): ?>
        <section class="tkd-cities-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <span style="font-size: 1.25rem; margin-right: 0.5rem;">🏆</span>
                    Popular Cities
                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    Explore <?php echo esc_html(strtolower($category_clean)); ?> services in major cities across <?php echo esc_html($state_clean); ?>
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
                            <span class="tkd-city-stat-label">businesses</span>
                        </div>
                        <?php if ($city_avg_rating > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($city_avg_rating, 1) ); ?></span>
                            <span class="tkd-city-stat-label">avg rating</span>
                        </div>
                        <?php endif; ?>
                        <?php if ($city_featured_count > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($city_featured_count) ); ?></span>
                            <span class="tkd-city-stat-label">featured</span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="tkd-city-actions">
                        <a href="<?php echo esc_url($city_url); ?>" target="_blank" rel="noopener noreferrer" class="tkd-city-explore-btn">
                            <span style="font-size: 1rem;">→</span>
                            <span>Explore <?php echo esc_html($category_clean); ?></span>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <!-- ENHANCED: Top Rated Businesses Section - EXACT COPY FROM CITY TEMPLATE -->
        <?php if (!empty($top_rated_businesses) && count($top_rated_businesses) >= 3): ?>
        <section class="tkd-top-rated-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <span style="font-size: 1.25rem; margin-right: 0.5rem;">🏆</span>
                    Top Rated <?php echo esc_html($category_clean); ?> in <?php echo esc_html($state_clean); ?>
                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    Discover the highest-rated local businesses based on customer ratings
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
                            $real_distance = number_format($distance_miles, 1) . ' mi';
                            $distance_km = number_format($distance_miles * 1.609344, 1) . ' km';
                        }
                    }
                    
                    // Without coordinates there is no distance to show — the
                    // card's distance block is skipped below.

                    // Open/closed status and today's hours come from the
                    // row's stored working hours; an unreadable value hides
                    // the status card instead of guessing.
                    $hours_raw = '';
                    foreach (array('working_hours', 'business_hours', 'store_hours') as $hours_field) {
                        if (!empty($business->{$hours_field})) {
                            $hours_raw = $business->{$hours_field};
                            break;
                        }
                    }
                    $hours_today = turnkeydir_state_business_hours_today($hours_raw);
                ?>
                
                <article class="tkd-top-rated-card">
                    <div class="tkd-top-rated-badge">
                        <i class="fas fa-trophy"></i>
                        Top Rated
                    </div>
                    
                    <h3><?php echo esc_html($business_name); ?></h3>
                    
                    <!-- Rating Display -->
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
                            <span class="tkd-review-count">(<?php echo esc_html( number_format($reviews_count) ); ?> reviews)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Business Information -->
                    <div class="tkd-business-info">
                        <!-- Location Information -->
                        <?php if (!empty($full_address)): ?>
                        <div class="tkd-location-info">
                            <div class="tkd-address-display">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?php echo esc_html($full_address); ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Common services for this niche (category-level, not per-business claims) -->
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
                        
                        <!-- Status Grid: only cards with real data render -->
                        <?php if ($hours_today['is_open'] !== null || $real_distance): ?>
                        <div class="tkd-status-grid">
                            <?php if ($hours_today['is_open'] !== null): ?>
                            <div class="tkd-status-card hours-status-card">
                                <div class="tkd-status-icon">
                                    <i class="fas fa-circle <?php echo esc_attr( $hours_today['is_open'] ? 'open' : 'closed' ); ?>"></i>
                                </div>
                                <div class="tkd-status-content">
                                    <span class="tkd-status-label"><?php echo $hours_today['is_open'] ? esc_html__('OPEN', 'turnkey-directories') : esc_html__('CLOSED', 'turnkey-directories'); ?></span>
                                    <?php if (!empty($hours_today['label'])): ?>
                                    <span class="tkd-status-details"><?php echo esc_html($hours_today['label']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($real_distance): ?>
                            <div class="tkd-status-card distance-status-card">
                                <div class="tkd-status-icon">
                                    <i class="fas fa-location-arrow"></i>
                                </div>
                                <div class="tkd-status-content">
                                    <span class="tkd-status-label">Distance</span>
                                    <span class="tkd-status-details"><?php echo esc_html($real_distance); ?> • <?php echo esc_html($distance_km); ?> from center</span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                                </div>
                                
                    <!-- Action Buttons - EXACT COPY FROM CITY TEMPLATE -->
                    <div class="tkd-actions-section">
                        <!-- Call Button - Wide at Top -->
                        <div class="tkd-primary-action">
                            <a href="<?php echo !empty($phone) ? esc_url( 'tel:' . $phone ) : '#'; ?>"
                               class="tkd-action-button primary-wide <?php echo esc_attr( !empty($phone) ? 'call-btn' : 'call-btn disabled' ); ?>"
                               <?php if (empty($phone)): ?>data-tkd-unavailable="phone"<?php endif; ?>>
                                <i class="fas fa-phone"></i>
                                <span>Call Now</span>
                            </a>
                        </div>

                        <!-- Other 3 Buttons - Row Below -->
                        <div class="tkd-secondary-actions">
                            <!-- Website Button - Always Show -->
                            <a href="<?php echo !empty($website) ? esc_url($website) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($website) ? 'website-btn' : 'website-btn disabled' ); ?>"
                               <?php if (!empty($website)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="website"<?php endif; ?>>
                                <i class="fas fa-globe"></i>
                                <span>Website</span>
                            </a>

                            <!-- Directions Button - Always Show -->
                            <a href="<?php echo !empty($full_address) ? esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($full_address) ) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($full_address) ? 'directions-btn' : 'directions-btn disabled' ); ?>"
                               <?php if (!empty($full_address)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="directions"<?php endif; ?>>
                                <i class="fas fa-directions"></i>
                                <span>Directions</span>
                            </a>

                            <!-- Book Button - Always Show -->
                            <a href="<?php echo !empty($booking_link) ? esc_url($booking_link) : '#'; ?>"
                               class="tkd-action-button secondary <?php echo esc_attr( !empty($booking_link) ? 'book-btn' : 'book-btn disabled' ); ?>"
                               <?php if (!empty($booking_link)): ?>target="_blank" rel="noopener"<?php else: ?>data-tkd-unavailable="booking"<?php endif; ?>>
                                <i class="fas fa-calendar-check"></i>
                                <span>Book Service</span>
                            </a>
                        </div>
                    </div>
                </article>
                
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    
    <!-- ENHANCED: State Business Insights Section -->
    <?php 
    // Get real insights data from database
    global $wpdb;
    $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
    
    // Top cities by average rating
    $top_rated_cities = $wpdb->get_results($wpdb->prepare(
        "SELECT city, AVG(rating) as avg_rating, COUNT(*) as business_count
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s AND rating > 0
         GROUP BY city 
         HAVING business_count >= 2
         ORDER BY avg_rating DESC, business_count DESC 
         LIMIT 3",
        $category_clean, $state_clean
    ));
    
    // Cities with most reviews
    $most_reviewed_cities = $wpdb->get_results($wpdb->prepare(
        "SELECT city, SUM(reviews) as total_reviews, COUNT(*) as business_count
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s AND reviews > 0
         GROUP BY city 
         HAVING business_count >= 2
         ORDER BY total_reviews DESC 
         LIMIT 3",
        $category_clean, $state_clean
    ));
    
    // Busiest vs quietest cities
    $busiest_cities = $wpdb->get_results($wpdb->prepare(
        "SELECT city, COUNT(*) as business_count, AVG(rating) as avg_rating
         FROM {$table_name} 
         WHERE business_niche = %s AND state = %s
         GROUP BY city 
         ORDER BY business_count DESC 
         LIMIT 3",
        $category_clean, $state_clean
    ));
    
    if (!empty($top_rated_cities) || !empty($most_reviewed_cities) || !empty($busiest_cities)):
    ?>
    <section class="tkd-insights-section">
        <div class="tkd-insights-container">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title" style="text-align: center !important; justify-content: center !important;">
                    <i class="fas fa-chart-line"></i>
                    <?php echo esc_html($state_clean); ?> Business Insights
                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; margin: 0 auto !important; max-width: 700px !important; display: block !important;">
                    Discover trends and patterns in <?php echo esc_html(strtolower($category_clean)); ?> businesses across <?php echo esc_html($state_clean); ?>
                </p>
            </div>
            
            <div class="tkd-insights-grid">
                <!-- Top Rated Cities -->
                <?php if (!empty($top_rated_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-star tkd-insight-icon top-rated"></i>
                        <h3 class="tkd-insight-title">Highest Rated Cities</h3>
                        <p class="tkd-insight-subtitle">Cities with the best average ratings</p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($top_rated_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php echo esc_html( number_format($city->avg_rating, 1) ); ?> ★ avg</span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Most Reviewed Cities -->
                <?php if (!empty($most_reviewed_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-comments tkd-insight-icon most-reviewed"></i>
                        <h3 class="tkd-insight-title">Most Customer Feedback</h3>
                        <p class="tkd-insight-subtitle">Cities with highest review activity</p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($most_reviewed_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php echo esc_html( number_format($city->total_reviews) ); ?> reviews</span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Business Density -->
                <?php if (!empty($busiest_cities)): ?>
                <div class="tkd-insight-card">
                    <div class="tkd-insight-header">
                        <i class="fas fa-building tkd-insight-icon business-density"></i>
                        <h3 class="tkd-insight-title">Business Hubs</h3>
                        <p class="tkd-insight-subtitle">Cities with most <?php echo esc_html(strtolower($category_clean)); ?> options</p>
                    </div>
                    <div class="tkd-insight-content">
                        <?php foreach ($busiest_cities as $index => $city): ?>
                        <div class="tkd-insight-item">
                            <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                            <div class="tkd-insight-details">
                                <span class="tkd-insight-name"><?php echo esc_html($city->city); ?></span>
                                <span class="tkd-insight-value"><?php echo esc_html( number_format($city->business_count) ); ?> businesses</span>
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
    
        </div> <!-- .glass-main-card -->
    </div> <!-- .glass-business-container -->

</main> <!-- v2.14.29: closed .tkd-city-page <main> here so the View All button
        and the share-this-directory card live OUTSIDE .tkd-city-page, matching
        dynamic-country.php. Without this, turnkeydir-dynamic-city-inline.css's
        `.tkd-city-page a:not(...)` rule (specificity .031 !important) was
        overriding the share buttons' white text and turning labels black. -->

    <?php // v2.14.28: View All States & Cities button moved OUTSIDE .glass-main-card
          // and the <small>Browse nationwide directory</small> line dropped — mirrors
          // dynamic-country.php line ~1033. Footer chrome (View All + Share) now lives
          // on the page background in identical order to country. ?>
    <!-- View All States & Cities Button Section -->
    <div class="tkd-state-navigation-footer">
        <a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-view-all-states-btn">
            <i class="fas fa-globe-americas"></i>
            <span>View All States & Cities</span>
        </a>
    </div>

    <?php // v2.14.27: share section relocated OUTSIDE .glass-main-card so it
          // renders as a standalone accent-tinted card on the page background,
          // matching dynamic-country.php's placement and the user's preferred
          // visual. Also dropped the inline force-visible style hack on the
          // Facebook button — no longer needed now that v2.14.24 fixed the
          // .fab brand-icon rendering in turnkeydir-state-template.css. ?>
    <!-- ENHANCED: Page Social Sharing Section -->
    <section class="tkd-social-sharing-section">
        <div class="tkd-social-sharing-container">
            <div class="tkd-social-header">
                <h3 class="tkd-social-title">
                    <i class="fas fa-share-alt"></i>
                    Share This Directory
                </h3>
                <p class="tkd-social-subtitle">
                    Help others find quality <?php echo esc_html(strtolower($category_clean)); ?> in <?php echo esc_html($state_clean); ?>
                </p>
            </div>

            <div class="tkd-social-buttons">
                <a href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode(home_url(turnkeydir_request_uri())) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn facebook"
                   data-tkd-share="facebook" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-facebook-f"></i>
                    <span>Facebook</span>
                </a>

                <a href="<?php echo esc_url( 'https://twitter.com/intent/tweet?text=' . urlencode('Found great ' . strtolower($category_clean) . ' in ' . $state_clean . '! Check out this directory:') . '&url=' . urlencode(home_url(turnkeydir_request_uri())) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn twitter"
                   data-tkd-share="twitter" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-twitter"></i>
                    <span>Twitter</span>
                </a>

                <a href="<?php echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode(home_url(turnkeydir_request_uri())) ); ?>"
                   target="_blank"
                   rel="noopener"
                   class="tkd-social-btn linkedin"
                   data-tkd-share="linkedin" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fab fa-linkedin-in"></i>
                    <span>LinkedIn</span>
                </a>

                <a href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode('Great ' . $category_clean . ' Directory for ' . $state_clean) . '&body=' . rawurlencode('I found this helpful directory of ' . strtolower($category_clean) . ' in ' . $state_clean . '. Check it out: ' . home_url(turnkeydir_request_uri())) ); ?>"
                   class="tkd-social-btn email"
                   data-tkd-share="email" data-tkd-share-title="<?php echo esc_attr($page_title); ?>">
                    <i class="fas fa-envelope"></i>
                    <span>Email</span>
                </a>

                <button class="tkd-social-btn copy"
                        data-tkd-copy-url="<?php echo esc_url(home_url(turnkeydir_request_uri())); ?>">
                    <i class="fas fa-copy"></i>
                    <span>Copy Link</span>
                </button>

                <?php // v2.14.28: switched the trailing native-share button to country's
                      // hidden-stub form (class "share" instead of "share-native", no onclick)
                      // so the JS that previously revealed it on navigator.share-capable
                      // browsers no longer fires — visible row matches country's 5 buttons. ?>
                <button class="tkd-social-btn share"
                        style="display: none;">
                    <i class="fas fa-share-alt"></i>
                    <span>Share</span>
                </button>
            </div>
        </div>
    </section>

<!--
    Phase 2-7 Note: JavaScript Extraction Deferred
    ==========================================
    This script block contains embedded PHP variables for analytics tracking:
    - setupStatePageAnalytics() uses: $category, $state, $total_count, $cities_count
    
    Full extraction deferred. The functions animateStatNumbers, copyPageUrl, 
    showNotification are consolidation candidates for Phase 2-9.
-->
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
?>

<?php turnkeydir_get_footer(); ?> 
<?php
}
turnkeydir_render_dynamic_state_template();
