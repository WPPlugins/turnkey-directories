<?php
/**
 * Dynamic City Template - Enhanced SEO Structure with Top Rated Section
 * Professional directory page with glass card design and enhanced UX
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_dynamic_city_template() {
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

// Clean up parameters for display
// Display names — the stored spellings ("St. Louis", "Coeur d'Alene") for
// the current route (resolved by TURNKEYDIR_Router) — and the stored
// values for this template's own queries.
$category_clean = turnkeydir_route_label('niche');
$state_clean    = turnkeydir_route_label('state');
$city_clean     = turnkeydir_route_label('city');
$category_db    = turnkeydir_route_value('niche');
$city_db        = turnkeydir_route_value('city');

// SEO-optimized page title
/* translators: 1: business category, 2: city name, 3: state name. */
$page_title = sprintf( __( 'Best %1$s in %2$s, %3$s - Local Directory', 'turnkey-directories' ), $category_clean, $city_clean, $state_clean );
$meta_description = "Find top-rated " . strtolower($category_clean) . " in " . $city_clean . ", " . $state_clean . ". Compare local businesses with reviews, ratings, and contact information.";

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

// Get businesses for main listing
$businesses = TURNKEYDIR_Dynamic_Routing::get_route_businesses($per_page, $offset, array(
    'rating_filter' => $rating_filter,
    'search_term' => $search_term,
    'sort_by' => $sort_by
));

// Get top rated businesses (separate query for showcase). 'top_rated' sorts
// by rating only: the box says it is based on customer ratings, so paid
// placement and images don't move listings in it (the main list keeps them).
$top_rated_businesses = TURNKEYDIR_Dynamic_Routing::get_route_businesses(5, 0, array(
    'sort_by' => 'top_rated',
    'rating_filter' => 4.0 // Only show 4+ star businesses in top rated
));

$total_count = TURNKEYDIR_Dynamic_Routing::get_route_count(array(
    'rating_filter' => $rating_filter,
    'search_term' => $search_term
));

$total_pages = ceil($total_count / $per_page);
$sponsored_count = count(array_filter($businesses, function($b) { return !empty($b->sponsored); }));

// Calculate average rating from actual data
$avg_rating = 0;
if (!empty($businesses)) {
    $ratings = array_map(function($b) { return floatval($b->rating ?? 0); }, $businesses);
    $avg_rating = round(array_sum($ratings) / count($ratings), 1);
}


// Get the dynamic colors for professional styling. get_option values are
// admin-supplied but land in style attributes, so constrain each to a valid
// hex color before use.
$main_background_color = sanitize_hex_color(get_option('turnkeydir_main_background_color', '#1a1a1a')) ?: '#1a1a1a';
$text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
$accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';

// Convert accent color to RGB for rgba() usage
$accent_hex = ltrim($accent_color, '#');
// SECURITY FIX: Validate RGB values to ensure they're 0-255
$accent_r = absint(hexdec(substr($accent_hex, 0, 2)));
$accent_g = absint(hexdec(substr($accent_hex, 2, 2)));
$accent_b = absint(hexdec(substr($accent_hex, 4, 2)));
// Ensure values are within valid range
$accent_r = min(255, max(0, $accent_r));
$accent_g = min(255, max(0, $accent_g));
$accent_b = min(255, max(0, $accent_b));

// Per-request dynamic :root variables, attached to a src-less registered
// handle via wp_add_inline_style (no raw style tags). Runs before
// turnkeydir_get_header(), so it prints in wp_head.
wp_register_style('turnkeydir-city-critical', false, array(), TURNKEYDIR_VERSION);
wp_enqueue_style('turnkeydir-city-critical');
wp_add_inline_style('turnkeydir-city-critical', sprintf(
    ':root{--tkd-primary:%1$s !important;--tkd-primary-dark:rgba(%2$d, %3$d, %4$d, 0.8) !important;'
    . '--tkd-text-dark:%5$s !important;--tkd-text-color:%5$s !important;'
    . '--tkd-text-color-secondary:rgba(%6$s, %7$s, %8$s, 0.8) !important;'
    . '--tkd-bg-white:%9$s !important;--tkd-bg-glass:rgba(%2$d, %3$d, %4$d, 0.1) !important;'
    . '--tkd-accent-color:%1$s !important;--tkd-accent-rgb:%2$d, %3$d, %4$d !important;'
    . "--tkd-font-family:'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;}",
    esc_attr($accent_color),
    (int) $accent_r,
    (int) $accent_g,
    (int) $accent_b,
    esc_attr($text_color),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 0)),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 1)),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 2)),
    esc_attr($main_background_color)
));

turnkeydir_get_header();
?>

<?php
// PR-20 (audit §6, OffloadedContent + NonEnqueuedStylesheet ERRORs):
// the Inter font + Font Awesome 6.5.1 are now bundled under
// public/vendor/. We enqueue them through wp_enqueue_style() so PCP
// sees them as proper enqueues (rather than raw <link> tags) and so
// the WP.org build never contacts an external CDN.
// (Inter and Font Awesome are enqueued once for every directory page by
// TURNKEYDIR_Performance_Optimizer / TURNKEYDIR_Public.)
// PR-22 (v2.14.16): Font Awesome is now enqueued globally in
// class-turnkeydir-public.php::enqueue_styles() with an inline @font-face
// override that uses absolute URLs (the vendor all.min.css's relative
// ../webfonts/ paths resolve incorrectly after the css/ subdirectory
// was flattened, causing icons to render as missing-glyph boxes).
// Per-template enqueue removed; the global hook fires during
// wp_enqueue_scripts which is the correct WP lifecycle position.
?>

<?php /* CRITICAL CSS OVERRIDES: Moved to turnkeydir-dynamic-city-inline.css (Phase 7) */ ?>
<?php /* Previous inline styles extracted to external CSS file for better performance and caching */ ?>

<?php
// Block 1 styles (tkd-city-critical-overrides) removed - now in turnkeydir-dynamic-city-inline.css
// This comment marks where ~700 lines of inline CSS used to be
?>

<?php /* Block 1 CSS (~700 lines) extracted to public/css/turnkeydir-dynamic-city-inline.css (Phase 7) */ ?>

<?php
// Block 1 inline CSS completely removed - extracted to turnkeydir-dynamic-city-inline.css
// Note: get_specific_business_type and get_category_price_range now provided by TURNKEYDIR_Utils

// All styles for this route (bundle, city pages, Font Awesome, city-mobile)
// are enqueued route-scoped by TURNKEYDIR_Public::enqueue_styles() — see
// PR-24 (v2.16.5, Phase 2) in dynamic-country.php for the rationale. The
// former 'turnkeydir-public' enqueue here referenced a handle that was never
// registered, and a theme-path critical.css enqueue 404'd on any theme that
// doesn't ship one; both were removed in 3.1.1.

// (Dynamic colors are computed before turnkeydir_get_header() above, where the
// :root CSS variables are attached via wp_add_inline_style.)

// Title, description, canonical and social tags: TURNKEYDIR_SEO.

?>

<?php /* ENHANCED: Comprehensive Schema Markup for Maximum SEO */ ?>
<?php
// Helper variables (previously computed inline within the JSON-LD block).
$has_about_audience = !empty($category_clean) && !empty($city_clean) && !empty($state_clean);
$has_primary_image  = file_exists(get_stylesheet_directory() . '/assets/images/city-directory-hero.jpg');

// --- CollectionPage node ---
$turnkeydir_collection_page = array(
    '@type'       => 'CollectionPage',
    '@id'         => turnkeydir_canonical_url() . '#collectionpage',
    'url'         => turnkeydir_canonical_url(),
    'name'        => $page_title,
    'description' => $meta_description,
    'inLanguage'  => 'en-US',
    'headline'    => $page_title,
    'isPartOf'    => array(
        '@type' => 'WebSite',
        '@id'   => home_url('/') . '#website',
    ),
    'breadcrumb'  => array(
        '@id' => turnkeydir_canonical_url() . '#breadcrumb',
    ),
);

if (!empty($businesses)) {
    $turnkeydir_collection_page['mainEntity'] = array(
        '@id' => turnkeydir_canonical_url() . '#businesslist',
    );
}

if ($has_about_audience) {
    $turnkeydir_collection_page['about'] = array(
        '@type'       => 'Thing',
        'name'        => $category_clean . ' Services',
        'description' => 'Local ' . strtolower($category_clean) . ' businesses in ' . $city_clean . ', ' . $state_clean,
    );
    $turnkeydir_collection_page['audience'] = array(
        '@type'          => 'Audience',
        'audienceType'   => 'Consumers seeking ' . strtolower($category_clean) . ' services',
        'geographicArea' => array(
            '@type'            => 'City',
            'name'             => $city_clean,
            'containedInPlace' => array(
                '@type' => 'State',
                'name'  => $state_clean,
            ),
        ),
    );
}

if ($has_primary_image) {
    $turnkeydir_collection_page['primaryImageOfPage'] = array(
        '@type'  => 'ImageObject',
        'url'    => get_stylesheet_directory_uri() . '/assets/images/city-directory-hero.jpg',
        'width'  => 1200,
        'height' => 630,
    );
}

/* datePublished/dateModified previously emitted gmdate('c') — i.e. "now"
   on every render — which is a meaningless freshness signal that misleads
   crawlers. Omitted; if a real updated-at timestamp is wired in later,
   re-introduce them then. */
$turnkeydir_collection_page['author'] = array(
    '@type' => 'Organization',
    '@id'   => home_url('/') . '#organization',
);
$turnkeydir_collection_page['publisher'] = array(
    '@type' => 'Organization',
    '@id'   => home_url('/') . '#organization',
);
$turnkeydir_collection_page['keywords'] = strtolower($category_clean) . ', ' . $city_clean . ', ' . $state_clean . ', local business directory, reviews, ratings';

// --- WebSite node ---
// PR-11d (audit §4 Medium): SearchAction previously pointed at WordPress
// core's ?s= search, which lands users on a generic posts list rather than
// the directory's search results. Use the directory's own search URL instead.
// The directory root is the fixed /directory/ route this plugin registers.
$turnkeydir_search_url_tmpl  = trailingslashit(home_url('/directory/')) . '?search={search_term_string}';

$turnkeydir_website = array(
    '@type'           => 'WebSite',
    '@id'             => home_url('/') . '#website',
    'url'             => home_url('/'),
    'name'            => get_bloginfo('name'),
    'description'     => 'Find local businesses and services in your area with customer reviews and ratings',
    'inLanguage'      => 'en-US',
    'publisher'       => array(
        '@type' => 'Organization',
        '@id'   => home_url('/') . '#organization',
    ),
    'potentialAction' => array(
        array(
            '@type'       => 'SearchAction',
            'target'      => array(
                '@type'       => 'EntryPoint',
                'urlTemplate' => $turnkeydir_search_url_tmpl,
            ),
            'query-input' => 'required name=search_term_string',
        ),
    ),
);

// --- Organization node ---
/* Org name/description/foundingDate previously hardcoded to "TurnKey
   Directories" / canned marketing copy / 2020-01-01. That misrepresents
   the actual owner of the directory. Use the WordPress site identity —
   the admin already configured it. foundingDate is dropped because we
   don't know it. */
$has_logo         = file_exists(get_stylesheet_directory() . '/assets/images/logo.png');
$turnkeydir_site_tagline = get_bloginfo('description');

$turnkeydir_organization = array(
    '@type' => 'Organization',
    '@id'   => home_url('/') . '#organization',
    'name'  => get_bloginfo('name'),
    'url'   => home_url('/'),
);

if (!empty($turnkeydir_site_tagline)) {
    $turnkeydir_organization['description'] = $turnkeydir_site_tagline;
}

/* `serviceType` previously emitted here was a validator warning — it's a
   property of `Service`, not `Organization`. Removed; the Organization's
   role is conveyed by `areaServed` + the fact that it publishes the
   directory's other schemas. */
$turnkeydir_organization['areaServed'] = array(
    '@type' => 'Country',
    'name'  => turnkeydir_get_country_name($country),
);

if ($has_logo) {
    $turnkeydir_organization['logo'] = array(
        '@type'  => 'ImageObject',
        'url'    => get_stylesheet_directory_uri() . '/assets/images/logo.png',
        'width'  => 300,
        'height' => 100,
    );
}

// --- BreadcrumbList node ---
$turnkeydir_breadcrumb = array(
    '@type'           => 'BreadcrumbList',
    '@id'             => turnkeydir_canonical_url() . '#breadcrumb',
    'itemListElement' => array(
        array(
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => __( 'Home', 'turnkey-directories' ),
            'item'     => home_url('/'),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 2,
            'name'     => $category_clean,
            'item'     => home_url('/' . $category),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 3,
            'name'     => turnkeydir_get_country_name($country),
            'item'     => home_url('/' . $category . '/' . $country),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 4,
            'name'     => $state_clean,
            'item'     => home_url('/' . $category . '/' . $country . '/' . $state),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 5,
            'name'     => $city_clean,
            'item'     => turnkeydir_canonical_url(),
        ),
    ),
);

// --- Assemble @graph ---
$turnkeydir_graph = array(
    $turnkeydir_collection_page,
    $turnkeydir_website,
    $turnkeydir_organization,
    $turnkeydir_breadcrumb,
);

// --- ItemList node (only when there are businesses) ---
if (!empty($businesses)) {
    $turnkeydir_item_list = array(
        '@type'           => 'ItemList',
        '@id'             => turnkeydir_canonical_url() . '#businesslist',
        'name'            => $category_clean . ' in ' . $city_clean . ', ' . $state_clean,
        'description'     => 'Complete directory of ' . strtolower($category_clean) . ' businesses serving ' . $city_clean . ' area',
        'numberOfItems'   => (int) $total_count,
        'itemListElement' => array(),
    );

    foreach ($businesses as $index => $business) {
        // Enhanced data validation and processing
        $business_name = trim($business->business_name ?? '');
        if (empty($business_name)) continue;

        $phone = trim($business->phone ?? '');
        $website = trim($business->site ?? '');
        $address = trim($business->address ?? '');
        $city_name = trim($business->city ?? '');
        $state_name = trim($business->state ?? '');
        $rating = !empty($business->rating) ? floatval($business->rating) : null;
        $reviews_count = intval($business->reviews ?? 0);
        $latitude = !empty($business->latitude) ? floatval($business->latitude) : null;
        $longitude = !empty($business->longitude) ? floatval($business->longitude) : null;
        $is_sponsored = !empty($business->sponsored);
        $is_claimed = !empty($business->claimed);
        $booking_link = trim($business->booking_appointment_link ?? '');

        // Determine most specific business type
        $business_type = turnkeydir_get_specific_business_type($category_clean);

        // Build structured address - only include if we have address data
        $address_parts = array_filter([$address, $city_name, $state_name]);
        $full_address = implode(', ', $address_parts);

        // schema.org openingHours ("Mo 08:00-17:00", one entry per range)
        // from the listing's stored working hours, in any stored format.
        // Up to 3.1.8 this read a business_hours field that listing rows
        // don't have, so no business here ever got openingHours.
        $opening_hours = [];
        if (class_exists('TURNKEYDIR_Hours') && method_exists('TURNKEYDIR_Hours', 'schema_opening_hours')) {
            $opening_hours = TURNKEYDIR_Hours::schema_opening_hours((string) ($business->working_hours ?? ''));
        }

        // Determine price range based on category
        $price_range = turnkeydir_get_category_price_range($category_clean);

        $turnkeydir_business = array(
            '@type' => $business_type,
            '@id'   => turnkeydir_canonical_url() . '#business-' . absint( $index + 1 ),
            /* `position` previously emitted directly on the business was a
               validator warning — that property belongs on `ListItem`
               wrappers, not on the entity itself. Removed; Google infers
               order from the array index in `itemListElement` either way. */
            'name'  => $business_name,
        );

        /* Description previously fell back to "Professional X services in Y, Z"
           when the scraper had no real description. That string is fabricated
           filler — emit only when we have a real one. */
        // The listing's description lives in the `about` column.
        $business_description = !empty($business->about) ? wp_trim_words(wp_strip_all_tags((string) $business->about), 50, '…') : '';
        if (!empty($business_description)) {
            $turnkeydir_business['description'] = $business_description;
        }

        if (!empty($full_address)) {
            $turnkeydir_address = array(
                '@type' => 'PostalAddress',
            );
            if (!empty($address)) {
                $turnkeydir_address['streetAddress'] = $address;
            }
            if (!empty($city_name)) {
                $turnkeydir_address['addressLocality'] = $city_name;
            }
            if (!empty($state_name)) {
                $turnkeydir_address['addressRegion'] = $state_name;
            }
            $turnkeydir_address['addressCountry'] = turnkeydir_get_country_iso($country);
            $turnkeydir_business['address'] = $turnkeydir_address;
        }

        if ($latitude && $longitude) {
            $turnkeydir_business['geo'] = array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => $latitude,
                'longitude' => $longitude,
            );
        }

        if (!empty($city_name)) {
            $turnkeydir_area_served = array(
                '@type' => 'City',
                'name'  => $city_name,
            );
            if (!empty($state_name)) {
                $turnkeydir_area_served['containedInPlace'] = array(
                    '@type' => 'State',
                    'name'  => $state_name,
                );
            }
            $turnkeydir_business['areaServed'] = $turnkeydir_area_served;
        }

        if (!empty($phone)) {
            $turnkeydir_business['telephone'] = $phone;
        }

        if (!empty($website)) {
            $turnkeydir_business['url'] = $website;
        }

        if ($rating && $rating > 0 && $reviews_count > 0 && TURNKEYDIR_SEO::include_imported_rating($business)) {
            $turnkeydir_business['aggregateRating'] = array(
                '@type'       => 'AggregateRating',
                'ratingValue' => $rating,
                'bestRating'  => 5,
                'worstRating' => 1,
                'reviewCount' => $reviews_count,
            );
        }

        if (!empty($opening_hours)) {
            $turnkeydir_business['openingHours'] = array_values($opening_hours);
        }

        /* `serviceType` previously emitted here was a validator warning —
           it's a property of `Service`, not of LocalBusiness subtypes like
           `GeneralContractor` / `RoofingContractor`. The `@type` already
           conveys what the business does; removing the redundant property.

           priceRange previously emitted a category-based default
           (get_category_price_range, e.g. "$$" for plumber). That
           fabricates a claim about the individual business — a 5-star
           plumber isn't necessarily "moderate priced" any more than
           a 5-star roofer is. Omit unless real listing data ever
           carries a per-business price range.

           PR-11e (audit §4 Medium): the previous schema emitted
           `hasCredential: EducationalOccupationalCredential` with a
           "Featured Listing" category for SPONSORED placements. That is a
           misuse of the credential vocabulary (it's for real qualifications)
           AND packaging a paid placement as a credential to search engines
           violates Google's structured-data policy.

           Honest mapping:
             - Claimed (verified business owner): emit a real `hasCredential`
               of type "Business Verification" — this is accurate.
             - Sponsored only: emit `disambiguatingDescription` so the
               placement context is visible to consumers without lying about
               credentials. */
        if ($is_claimed) {
            $turnkeydir_business['hasCredential'] = array(
                '@type'              => 'EducationalOccupationalCredential',
                'credentialCategory' => 'Business Verification',
                'recognizedBy'       => array(
                    '@type' => 'Organization',
                    'name'  => get_bloginfo('name'),
                ),
            );
        }
        if ($is_sponsored && !$is_claimed) {
            $turnkeydir_business['disambiguatingDescription'] = 'Sponsored placement on ' . get_bloginfo('name');
        }

        /* paymentAccepted and currenciesAccepted previously emitted
           ["Cash","Credit Card","Check"] + "USD" hardcoded per business.
           The scraper schema has no payment-methods column and the
           currency assumption is US-only; both are the same fabricated-
           data problem we removed from the single-listing schema. Omit
           until real data is wired in. */

        if (!empty($booking_link)) {
            $turnkeydir_business['hasOfferCatalog'] = array(
                '@type'           => 'OfferCatalog',
                'name'            => $category_clean . ' Services',
                'itemListElement' => array(
                    array(
                        '@type'       => 'Offer',
                        'itemOffered' => array(
                            '@type' => 'Service',
                            'name'  => 'Appointment Booking',
                            'url'   => $booking_link,
                        ),
                    ),
                ),
            );
        }

        $turnkeydir_item_list['itemListElement'][] = $turnkeydir_business;
    }

    $turnkeydir_graph[] = $turnkeydir_item_list;
}

$turnkeydir_schema = array(
    '@context' => 'https://schema.org',
    '@graph'   => $turnkeydir_graph,
);
echo '<script type="application/ld+json">' . wp_json_encode( $turnkeydir_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
?>

<?php /* Enhanced FAQ Schema for Better Rich Snippets */ ?>
<?php if ($total_count > 0 && !empty($city_clean) && !empty($state_clean) && !empty($category_clean)): ?>
<?php
$turnkeydir_category_lower = strtolower($category_clean);

$turnkeydir_faq_first_answer = (isset($avg_rating) && $avg_rating > 0)
    /* translators: 1: number of listings, 2: business category (lowercase), 3: city name, 4: state name, 5: average star rating, e.g. "4.5". */
    ? sprintf( __( 'We list %1$d %2$s in %3$s, %4$s with an average rating of %5$s stars.', 'turnkey-directories' ), (int) $total_count, $turnkeydir_category_lower, $city_clean, $state_clean, number_format($avg_rating, 1) )
    /* translators: 1: number of listings, 2: business category (lowercase), 3: city name, 4: state name. */
    : sprintf( __( 'We list %1$d %2$s in %3$s, %4$s.', 'turnkey-directories' ), (int) $total_count, $turnkeydir_category_lower, $city_clean, $state_clean );

$turnkeydir_faq_main_entity = array(
    array(
        '@type'          => 'Question',
        /* translators: 1: business category (lowercase), 2: city name, 3: state name. */
        'name'           => sprintf( __( 'How many %1$s are in %2$s, %3$s?', 'turnkey-directories' ), $turnkeydir_category_lower, $city_clean, $state_clean ),
        'acceptedAnswer' => array(
            '@type' => 'Answer',
            'text'  => $turnkeydir_faq_first_answer,
        ),
    ),
);

if (isset($avg_rating) && $avg_rating > 0) {
    $turnkeydir_faq_main_entity[] = array(
        '@type'          => 'Question',
        /* translators: 1: business category (lowercase), 2: city name. */
        'name'           => sprintf( __( 'What is the average rating for %1$s in %2$s?', 'turnkey-directories' ), $turnkeydir_category_lower, $city_clean ),
        'acceptedAnswer' => array(
            '@type' => 'Answer',
            /* translators: 1: business category (lowercase), 2: city name, 3: state name, 4: average star rating, e.g. "4.5". */
            'text'  => sprintf( __( 'The average rating for %1$s in %2$s, %3$s is %4$s out of 5 stars across the listings shown.', 'turnkey-directories' ), $turnkeydir_category_lower, $city_clean, $state_clean, number_format($avg_rating, 1) ),
        ),
    );
}

$turnkeydir_faq_main_entity[] = array(
    '@type'          => 'Question',
    /* translators: 1: business category (lowercase), 2: city name. */
    'name'           => sprintf( __( 'How do I find the best %1$s in %2$s?', 'turnkey-directories' ), $turnkeydir_category_lower, $city_clean ),
    'acceptedAnswer' => array(
        '@type' => 'Answer',
        /* translators: %s: business category (lowercase). */
        'text'  => sprintf( __( 'Use our directory to compare %s by ratings, reviews, services offered, and location. Look for businesses that have been claimed by their owners with high ratings and recent positive reviews.', 'turnkey-directories' ), $turnkeydir_category_lower ),
    ),
);

$turnkeydir_faq_main_entity[] = array(
    '@type'          => 'Question',
    'name'           => __( 'Are the listings on this page verified?', 'turnkey-directories' ),
    'acceptedAnswer' => array(
        '@type' => 'Answer',
        'text'  => __( 'Listings that have been claimed by their business owners show a Claimed badge on their listing page, and businesses verified as legitimate show a Verified badge; other listings are imported from public sources and carry no badge yet.', 'turnkey-directories' ),
    ),
);

$turnkeydir_faq_schema = array(
    '@context'   => 'https://schema.org',
    '@type'      => 'FAQPage',
    'mainEntity' => $turnkeydir_faq_main_entity,
);
echo '<script type="application/ld+json">' . wp_json_encode( $turnkeydir_faq_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
?>
<?php endif; ?>

<?php /* Place Schema for Geographic Information */ ?>
<?php if (!empty($city_clean) && !empty($state_clean)): ?>
<?php
$turnkeydir_place_schema = array(
    '@context'         => 'https://schema.org',
    '@type'            => 'Place',
    '@id'              => turnkeydir_canonical_url() . '#place',
    'name'             => $city_clean . ', ' . $state_clean,
    'description'      => 'City of ' . $city_clean . ' in ' . $state_clean,
    'address'          => array(
        '@type'          => 'PostalAddress',
        'addressLocality' => $city_clean,
        'addressRegion'  => $state_clean,
        'addressCountry' => turnkeydir_get_country_iso($country),
    ),
    'containedInPlace' => array(
        '@type' => 'State',
        'name'  => $state_clean,
    ),
);
echo '<script type="application/ld+json">' . wp_json_encode( $turnkeydir_place_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
?>
<?php endif; ?>

<?php /* Enhanced Professional Styling */ ?>
<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-city-template.css — see bin/extract-template-css.py. Enqueued globally. ?>

<?php /* Enhanced Main Content */ ?>
<main class="tkd-city-page" role="main">
    <?php // Dynamic :root CSS variables print in wp_head (turnkeydir-city-critical handle above). ?>

    <?php /* Isolated Plugin Container - City page layout (no sidebars, centered main card) */ ?>
    <div class="glass-business-container" style="display: flex !important; justify-content: center !important; width: 100% !important; max-width: 1905px !important; margin: 0 auto !important; padding: 30px 20px 40px 20px !important; box-sizing: border-box !important;">
    
        <div class="glass-main-card" style="width: 100% !important; max-width: 1200px !important; margin: 0 auto !important; position: relative !important; z-index: 1 !important;">
        
        <?php /* Enhanced Breadcrumb Navigation */ ?>
        <nav class="tkd-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'turnkey-directories' ); ?>" style="display: flex; justify-content: center; text-align: center;">
            <ol style="display: flex; align-items: center; gap: 0.5rem; list-style: none; margin: 0; padding: 0; flex-wrap: wrap; justify-content: center;">
                <li><a href="<?php echo esc_url( home_url('/') ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php esc_html_e( 'Home', 'turnkey-directories' ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category) ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html($category_clean); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category . '/' . $country) ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html( turnkeydir_get_country_name($country) ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category . '/' . $country . '/' . $state) ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html($state_clean); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.7; font-weight: 500;"><?php echo esc_html($city_clean); ?></span></li>
            </ol>
        </nav>
        
        <?php /* Enhanced Hero Header Section */ ?>
        <header class="tkd-hero-header">
            <h1><?php
                /* translators: 1: business category, 2: city name, 3: state name. */
                echo esc_html( sprintf( __( '%1$s in %2$s, %3$s', 'turnkey-directories' ), $category_clean, $city_clean, $state_clean ) );
            ?></h1>
            
            <p class="tkd-hero-subtitle">
                <?php
                /* translators: 1: business category (lowercase), 2: city name. */
                echo esc_html( sprintf( __( 'Find the best %1$s in %2$s.', 'turnkey-directories' ), strtolower($category_clean), $city_clean ) );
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
                        /* translators: %s: city name. */
                        echo esc_html( sprintf( __( 'Local Businesses in %s', 'turnkey-directories' ), $city_clean ) );
                        ?>
                    </span>
                </div>
                
                <?php if ($avg_rating > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-star tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $avg_rating ); ?></span>
                        <?php esc_html_e( 'Average Rating', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>
                
                <?php
                // Total reviews across the listings on this page — a lower
                // bound for the location, hence the trailing "+".
                $total_reviews = 0;
                foreach ($businesses as $biz) {
                    $total_reviews += intval($biz->reviews ?? 0);
                }
                ?>
                <?php if ($total_reviews > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-comments tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_reviews) ); ?>+</span>
                        <?php esc_html_e( 'Customer Reviews', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>

                <?php
                // Share of the listings shown that were claimed by their
                // owners (the `claimed` column); omitted when none are.
                $claimed_count = count(array_filter($businesses, function($b) { return !empty($b->claimed); }));
                $claimed_percentage = !empty($businesses) ? round(($claimed_count / count($businesses)) * 100) : 0;
                ?>
                <?php if ($claimed_percentage > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-circle-check tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $claimed_percentage ); ?>%</span>
                        <?php esc_html_e( 'Claimed', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>
            </div>
                 </header>
        

    
        <?php /* ENHANCED: Search and Filter Section */ ?>
        <section class="tkd-search-section" style="position: relative;">
            <?php /* Decorative pseudo-element overrides moved to turnkeydir-dynamic-city-inline.css (Phase 7) */ ?>
            <div class="tkd-search-card" style="position: relative;">
                <div class="tkd-section-header" style="text-align: center !important; display: block !important; width: 100% !important;">
                    <h2 class="tkd-section-title" style="display: flex !important; align-items: center !important; justify-content: center !important; gap: 0.5rem !important; margin-bottom: 0.5rem; color: var(--tkd-text-color) !important; text-align: center !important;">
                        <i class="fas fa-search" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.8);"></i>
                        <?php
                        /* translators: %s: an ampersand ("&"), passed separately so the heading markup stays unchanged. */
                        printf( esc_html__( 'Search %s Filter Options', 'turnkey-directories' ), '&' );
                        ?>

                    </h2>
                    <p class="tkd-section-subtitle" style="text-align: center !important; color: var(--tkd-text-color) !important; opacity: 0.8; max-width: 600px; margin: 0 auto;">
                        <?php echo wp_kses_post( __( 'Find exactly what you\'re looking for with our search and filtering options', 'turnkey-directories' ) ); ?>

                    </p>
                </div>
                
                <?php /* Quick Filter Tags */ ?>
                <div class="tkd-quick-filters">
                    <div class="tkd-quick-filters-label">
                        <i class="fas fa-tags"></i>
                        <?php esc_html_e( 'Quick Filters', 'turnkey-directories' ); ?>

                    </div>
                    <?php /* Mobile Dropdown Toggle (Hidden on Desktop) */ ?>
                    <button type="button" class="tkd-quick-filters-mobile-toggle" aria-label="<?php esc_attr_e( 'Toggle Quick Filters', 'turnkey-directories' ); ?>">
                        <i class="fas fa-chevron-down"></i>
                        <span><?php esc_html_e( 'Select Quick Filters', 'turnkey-directories' ); ?></span>
                    </button>
                    <?php /* Quick Filter Tags (Desktop) / Dropdown Menu (Mobile).
                         Only filters the listing query actually consumes
                         (rating) are offered here. */ ?>
                    <div class="tkd-quick-filter-tags">
                        <div class="tkd-quick-filter-tag <?php echo esc_attr( ($rating_filter >= 4.5) ? 'active' : '' ); ?>" data-filter="rating" data-value="4.5">
                            <i class="fas fa-star"></i>
                            <?php esc_html_e( 'Top Rated (4.5+)', 'turnkey-directories' ); ?>

                        </div>
                    </div>
                </div>
                
                <?php /* Active Filters Display */ ?>
                <div class="tkd-active-filters <?php echo esc_attr( ($search_term || $rating_filter) ? 'has-filters' : '' ); ?>">
                    <div class="tkd-active-filters-label">
                        <i class="fas fa-filter"></i>
                        <?php esc_html_e( 'Active Filters', 'turnkey-directories' ); ?>

                    </div>
                    <div class="tkd-active-filter-chips">
                        <?php if ($search_term): ?>
                        <div class="tkd-filter-chip">
                            <span><?php
                            /* translators: %s: the search term entered by the visitor. */
                            echo wp_kses_post( sprintf( __( 'Search: "%s"', 'turnkey-directories' ), esc_html($search_term) ) );
                            ?></span>
                            <i class="fas fa-times remove-filter" data-filter="search"></i>
                        </div>
                        <?php endif; ?>

                        <?php if ($rating_filter > 0): ?>
                        <div class="tkd-filter-chip">
                            <span><?php
                            /* translators: %s: minimum star rating, e.g. "4.5". */
                            echo esc_html( sprintf( __( 'Rating: %s+ Stars', 'turnkey-directories' ), $rating_filter ) );
                            ?></span>
                            <i class="fas fa-times remove-filter" data-filter="rating"></i>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <form method="GET" action="" role="search" id="tkd-search-form">
                    <div class="tkd-form-grid">
                        
                        <?php /* Enhanced Search Input with Autocomplete */ ?>
                        <div class="tkd-form-group">
                            <label for="search-input">
                                <i class="fas fa-search"></i>
                                <?php esc_html_e( 'Search Businesses', 'turnkey-directories' ); ?>

                            </label>
                            <div class="tkd-search-input-wrapper">
                                <input type="search"
                                       id="search-input"
                                       name="search"
                                       placeholder="<?php esc_attr_e( 'Search by name, service, or specialty', 'turnkey-directories' ); ?>"
                                       value="<?php echo esc_attr($search_term); ?>"
                                       autocomplete="off">
                                <div class="tkd-autocomplete-dropdown" id="autocomplete-dropdown"></div>
                            </div>
                        </div>
                        
                        <?php /* Enhanced Rating Filter */ ?>
                        <div class="tkd-form-group">
                            <label for="rating-filter">
                                <i class="fas fa-star"></i>
                                <?php esc_html_e( 'Minimum Rating', 'turnkey-directories' ); ?>

                            </label>
                            <select id="rating-filter" name="rating">
                                <option value="0" <?php selected($rating_filter, 0); ?>><?php esc_html_e( 'Any Rating', 'turnkey-directories' ); ?></option>
                                <option value="3" <?php selected($rating_filter, 3); ?>><?php esc_html_e( '3+ Stars', 'turnkey-directories' ); ?></option>
                                <option value="4" <?php selected($rating_filter, 4); ?>><?php esc_html_e( '4+ Stars', 'turnkey-directories' ); ?></option>
                                <option value="4.5" <?php selected($rating_filter, 4.5); ?>><?php esc_html_e( '4.5+ Stars', 'turnkey-directories' ); ?></option>
                                <option value="5" <?php selected($rating_filter, 5); ?>><?php esc_html_e( '5 Stars Only', 'turnkey-directories' ); ?></option>
                            </select>
                        </div>
                        
                        <?php /* Enhanced Sort Options */ ?>
                        <div class="tkd-form-group">
                            <label for="sort-options">
                                <i class="fas fa-sort"></i>
                                <?php esc_html_e( 'Sort Results By', 'turnkey-directories' ); ?>

                            </label>
                            <select id="sort-options" name="sort">
                                <option value="sponsored" <?php selected($sort_by, 'sponsored'); ?>><?php esc_html_e( 'Sponsored First', 'turnkey-directories' ); ?></option>
                                <option value="rating" <?php selected($sort_by, 'rating'); ?>><?php esc_html_e( 'Highest Rated', 'turnkey-directories' ); ?></option>
                                <option value="reviews" <?php selected($sort_by, 'reviews'); ?>><?php esc_html_e( 'Most Reviewed', 'turnkey-directories' ); ?></option>
                                <option value="name" <?php selected($sort_by, 'name'); ?>><?php esc_html_e( 'Alphabetical', 'turnkey-directories' ); ?></option>
                                <option value="distance" <?php selected($sort_by, 'distance'); ?>><?php esc_html_e( 'Nearest First', 'turnkey-directories' ); ?></option>
                            </select>
                        </div>
                        
                    </div>
                    
                    <?php /* Search Actions */ ?>
                    <div class="tkd-search-actions">
                        <div style="display: flex; gap: 1rem; align-items: center;">
                            <?php if ($search_term || $rating_filter): ?>
                            <a href="<?php echo esc_url(strtok(turnkeydir_request_uri(), '?')); ?>"
                               class="tkd-clear-filters-btn">
                                <i class="fas fa-times-circle"></i>
                                <span><?php esc_html_e( 'Clear Filters', 'turnkey-directories' ); ?></span>
                            </a>
                            <?php endif; ?>

                            <button type="submit" class="tkd-search-btn" id="search-btn">
                                <i class="fas fa-search"></i>
                                <span><?php esc_html_e( 'Search', 'turnkey-directories' ); ?></span>
                            </button>
                        </div>
                    </div>
                    
                </form>
                
            </div>
        </section>

    <?php if ($total_count > 0): ?>
        
        <?php /* ENHANCED: Top Rated Businesses Section */ ?>
        <?php if (!empty($top_rated_businesses) && count($top_rated_businesses) >= 3): ?>
        <section class="tkd-top-rated-section" style="position: relative;">
            <?php /* Decorative pseudo-element overrides moved to turnkeydir-dynamic-city-inline.css (Phase 7) */ ?>
            <div class="tkd-section-header" style="text-align: center !important; display: block !important; width: 100% !important;">
                <h2 class="tkd-section-title" style="display: flex !important; align-items: center !important; justify-content: center !important; gap: 0.5rem !important; text-align: center !important; color: var(--tkd-text-color) !important;">
                    <i class="fas fa-trophy" style="color: rgba(255, 215, 0, 0.9);"></i>
                    <?php
                    /* translators: 1: business category, 2: city name. */
                    echo esc_html( sprintf( __( 'Top Rated %1$s in %2$s', 'turnkey-directories' ), $category_clean, $city_clean ) );
                    ?>
                </h2>
                <p class="tkd-section-subtitle" style="text-align: center !important; color: var(--tkd-text-color) !important; opacity: 0.8; max-width: 600px; margin: 0.5rem auto 0 auto;">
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
                    
                    // Calculate real distance to city center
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
                            /* translators: %s: distance in miles, e.g. "2.4". */
                            $real_distance = sprintf( __( '%s mi', 'turnkey-directories' ), number_format($distance_miles, 1) );
                            /* translators: %s: distance in kilometers, e.g. "3.9". */
                            $distance_km = sprintf( __( '%s km', 'turnkey-directories' ), number_format($distance_miles * 1.609344, 1) );
                        }
                    }
                    
                    // Open/closed status comes from the listing's stored hours
                    // (the row carries business_hours / working_hours /
                    // store_hours), read in the business's own time zone.
                    // Cards without readable hours render no status card;
                    // when only today's hours are unknown the card is printed
                    // hidden, and turnkeydir-live-hours.js shows it once the
                    // business's day has hours.
                    $hours_raw = trim((string) ($business->business_hours ?? ''));
                    if ($hours_raw === '' || $hours_raw === '0') {
                        $hours_raw = trim((string) ($business->working_hours ?? ''));
                    }
                    if ($hours_raw === '' || $hours_raw === '0') {
                        $hours_raw = trim((string) ($business->store_hours ?? ''));
                    }
                    $h = turnkeydir_listing_hours_state($business, $hours_raw);
                    $hours_open = true === $h['status']['is_open'];
                    $hours_unknown = null === $h['status']['is_open'];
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
                            <span class="tkd-review-count"><?php
                            /* translators: %s: number of reviews. */
                            echo esc_html( sprintf( __( '(%s reviews)', 'turnkey-directories' ), number_format($reviews_count) ) );
                            ?></span>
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
                        
                        <?php /* Status Grid: each card only renders when its data exists.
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
                                    <span class="tkd-status-label" data-tkd-label><?php echo $hours_open ? esc_html__( 'OPEN', 'turnkey-directories' ) : esc_html__( 'CLOSED', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-status-details" data-tkd-today="<?php
                                        /* translators: %s: today's opening hours, e.g. "9:00 AM - 5:00 PM". */
                                        echo esc_attr__( 'Today: %s', 'turnkey-directories' );
                                    ?>"><?php
                                        /* translators: %s: today's opening hours, e.g. "9:00 AM - 5:00 PM". */
                                        echo esc_html( sprintf( __( 'Today: %s', 'turnkey-directories' ), $h['status']['today'] ) );
                                    ?></span>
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
                                
                    <?php
                    // PR-17 (audit §11 Medium): same fake-link →
                    // disabled-button conversion as the first cluster
                    // above. Kept identical class names / structure so
                    // existing CSS selectors continue to apply.
                    ?>
                    <?php /* Action Buttons */ ?>
                    <div class="tkd-actions-section">
                        <?php /* Call Button - Wide at Top */ ?>
                        <div class="tkd-primary-action">
                            <?php if (!empty($phone)): ?>
                                <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"
                                   class="tkd-action-button primary-wide call-btn">
                                    <i class="fas fa-phone" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Call Now', 'turnkey-directories'); ?></span>
                                </a>
                            <?php else: ?>
                                <button type="button" disabled
                                        class="tkd-action-button primary-wide call-btn disabled"
                                        aria-label="<?php esc_attr_e('Phone number not available for this listing', 'turnkey-directories'); ?>">
                                    <i class="fas fa-phone" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Call Now', 'turnkey-directories'); ?></span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <?php /* Other 3 Buttons - Row Below */ ?>
                        <div class="tkd-secondary-actions">
                            <?php /* Website Button - Always Show */ ?>
                            <?php if (!empty($website)): ?>
                                <a href="<?php echo esc_url($website); ?>"
                                   class="tkd-action-button secondary website-btn"
                                   target="_blank" rel="noopener">
                                    <i class="fas fa-globe" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Website', 'turnkey-directories'); ?></span>
                                </a>
                            <?php else: ?>
                                <button type="button" disabled
                                        class="tkd-action-button secondary website-btn disabled"
                                        aria-label="<?php esc_attr_e('Website not available for this listing', 'turnkey-directories'); ?>">
                                    <i class="fas fa-globe" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Website', 'turnkey-directories'); ?></span>
                                </button>
                            <?php endif; ?>

                            <?php /* Directions Button - Always Show */ ?>
                            <?php if (!empty($full_address)): ?>
                                <a href="<?php echo esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($full_address) ); ?>"
                                   class="tkd-action-button secondary directions-btn"
                                   target="_blank" rel="noopener">
                                    <i class="fas fa-directions" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Directions', 'turnkey-directories'); ?></span>
                                </a>
                            <?php else: ?>
                                <button type="button" disabled
                                        class="tkd-action-button secondary directions-btn disabled"
                                        aria-label="<?php esc_attr_e('Address not available for directions', 'turnkey-directories'); ?>">
                                    <i class="fas fa-directions" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Directions', 'turnkey-directories'); ?></span>
                                </button>
                            <?php endif; ?>

                            <?php /* Book Button - Always Show */ ?>
                            <?php if (!empty($booking_link)): ?>
                                <a href="<?php echo esc_url($booking_link); ?>"
                                   class="tkd-action-button secondary book-btn"
                                   target="_blank" rel="noopener">
                                    <i class="fas fa-calendar-check" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Book Service', 'turnkey-directories'); ?></span>
                                </a>
                            <?php else: ?>
                                <button type="button" disabled
                                        class="tkd-action-button secondary book-btn disabled"
                                        aria-label="<?php esc_attr_e('Online booking not available for this listing', 'turnkey-directories'); ?>">
                                    <i class="fas fa-calendar-check" aria-hidden="true"></i>
                                    <span><?php esc_html_e('Book Service', 'turnkey-directories'); ?></span>
                                </button>
                            <?php endif; ?>
                                    </div>
                                </div>
                </article>
                
                <?php endforeach; ?>
                            </div>
        </section>
        <?php endif; ?>
        
        <?php /* ENHANCED: Results Summary with Advanced Sorting & Grouping */ ?>



        
        <?php /* Business Listings (Legacy support) */ ?>
        <?php foreach ($businesses as $index => $business): 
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
            // v2.14.30: lat/lng for the per-business Leaflet map (the left half of the
            // split view). Mapillary's own split view (style=split) is broken upstream —
            // confirmed by opening embed.mapillary.com/embed?image_key=...&style=split
            // directly, the map half never renders. So we draw our own map using OSM tiles.
            $business_lat = !empty($business->latitude) ? floatval($business->latitude) : null;
            $business_lng = !empty($business->longitude) ? floatval($business->longitude) : null;

            // Open/closed badge is driven by the listing's stored hours, read
            // in the business's own time zone; rows without readable hours
            // show no badge. When only today's hours are unknown the badge is
            // printed hidden and turnkeydir-live-hours.js shows it later.
            $hours_raw = trim((string) ($business->business_hours ?? ''));
            if ($hours_raw === '' || $hours_raw === '0') {
                $hours_raw = trim((string) ($business->working_hours ?? ''));
            }
            if ($hours_raw === '' || $hours_raw === '0') {
                $hours_raw = trim((string) ($business->store_hours ?? ''));
            }
            $h = turnkeydir_listing_hours_state($business, $hours_raw);
            $hours_open = true === $h['status']['is_open'];
            $hours_unknown = null === $h['status']['is_open'];

            // Skip if no business name
            if (empty($business_name)) continue;
            
            // Card image: the same choice as every page and feed (owner
            // image, street view, imported photo, none; see
            // TURNKEYDIR_Listing_Image). A street view whose image ID is
            // known shows our map next to the Mapillary viewer; one known
            // only as a photo link (no ID yet) shows the photo with the
            // "Street View" badge. Expired photo links and markers are never
            // printed.
            $city_image     = turnkeydir_listing_image($business, 'city');
            $is_mapillary   = 'mapillary' === $city_image['source'];
            $featured_image = $city_image['url'];
            $mapillary_type = 'none';
            if ($is_mapillary) {
                if ('' !== $city_image['embed_url']) {
                    $mapillary_type = 'embed';
                    $featured_image = $city_image['embed_url'];
                } else {
                    $mapillary_type = 'thumbnail';
                }
            }
            
            // Build full address
            $address_parts = array_filter([$address, $city_name, $state_name]);
            $full_address = implode(', ', $address_parts);
        ?>
        
        <?php /* Individual Business Listing */ ?>
        <article class="glass-card-wrapper position-center">
            <div class="glass-card-top">
                <div class="glass-border-overlay-1"></div>
                <div class="glass-border-overlay-2"></div>
                <div class="glass-card-content">
                    
                    <?php /* Business Header with Professional Styling (Compact) */ ?>
                    <header class="glass-business-header">
                        <h3 class="glass-business-name" style="margin-bottom: 0.35rem;">
                            <?php echo esc_html($business_name); ?>
                        </h3>
                        
                        <p class="glass-business-subtitle" style="margin-bottom: 0.75rem;">
                            <?php
                            /* translators: 1: business category, 2: city name, 3: state name. */
                            echo esc_html( sprintf( __( '%1$s in %2$s, %3$s', 'turnkey-directories' ), $category_clean, $city_name, $state_name ) );
                            ?>
                        </p>
                    </header>
                    
                    <?php /* Enhanced Rating and Reviews Section (Compact) */ ?>
                    <?php if ($rating > 0): ?>
                    <div class="glass-rating-section" style="margin-bottom: 0.75rem; padding: 0.6rem 0.85rem; border-radius: 8px;">
                        <div style="display: flex; align-items: center; gap: 0.6rem;">
                            <div class="glass-stars">
                                <?php 
                                $full_stars = floor($rating);
                                $half_star = ($rating - $full_stars) >= 0.5;
                                $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
                                
                                for ($i = 0; $i < $full_stars; $i++) {
                                    echo '<span class="glass-star filled" style="font-size: 1rem; color: #ffd700; filter: drop-shadow(0 1px 2px rgba(255, 215, 0, 0.4));">★</span>';
                                }
                                if ($half_star) {
                                    echo '<span class="glass-star half" style="font-size: 1rem; color: #ffd700; opacity: 0.7;">★</span>';
                                }
                                for ($i = 0; $i < $empty_stars; $i++) {
                                    echo '<span class="glass-star empty" style="font-size: 1rem; color: rgba(255, 255, 255, 0.25);">☆</span>';
                                }
                                ?>
                        </div>
                            <span class="glass-rating-number" style="font-size: 0.95rem; font-weight: 600; color: var(--tkd-text-color);"><?php echo esc_html( number_format($rating, 1) ); ?></span>
                            <?php if ($reviews_count > 0): ?>
                            <span class="glass-review-wrapper" style="font-size: 0.8rem; color: rgba(<?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 0) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 1) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 2) ); ?>, 0.75);">
                                (<?php
                                /* translators: %s: number of reviews. */
                                echo esc_html( sprintf( _n( '%s review', '%s reviews', $reviews_count, 'turnkey-directories' ), number_format( $reviews_count ) ) );
                                ?>)
                            </span>
                            <?php endif; ?>
                    </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php /* Enhanced Status Badges (Compact) */ ?>
                    <div class="glass-status-badges" style="margin-bottom: 0.75rem; display: flex; flex-wrap: wrap; gap: 0.4rem;">
                        <?php if ($is_sponsored): ?>
                            <span class="glass-status-badge status-sponsored" style="display: inline-flex; align-items: center; gap: 0.25rem; font-size: 0.75rem; font-weight: 600; padding: 0.25rem 0.75rem; border-radius: 20px; text-transform: uppercase; letter-spacing: 0.025em;">
                                <i class="fas fa-dollar-sign" style="font-size: 0.7rem;"></i> <?php esc_html_e( 'Sponsored', 'turnkey-directories' ); ?>

                            </span>
                        <?php endif; ?>
                        
                        <?php if ($is_claimed): ?>
                            <span class="glass-status-badge status-claimed" style="display: inline-flex; align-items: center; gap: 0.25rem; font-size: 0.75rem; font-weight: 600; padding: 0.25rem 0.75rem; border-radius: 20px; text-transform: uppercase; letter-spacing: 0.025em;">
                                <i class="fas fa-shield-alt" style="font-size: 0.7rem;"></i> <?php esc_html_e( 'Claimed', 'turnkey-directories' ); ?>

                            </span>
                        <?php endif; ?>
                        
                        <?php if ($h['has']): /* The label span inherits the badge's text colour (white): .tkd-city-page span and .glass-business-container span (!important) would otherwise give it the page text colour. */ ?>
                            <span class="glass-status-badge <?php echo esc_attr( $hours_open ? 'status-open' : 'status-closed' ); ?>"<?php
                                turnkeydir_live_hours_attrs($h['live'], array(
                                    'classes' => array('status-open', 'status-closed'),
                                    'labels'  => array(__('Open', 'turnkey-directories'), __('Closed', 'turnkey-directories')),
                                    'bg'      => array('rgba(34, 197, 94, 0.9)', 'rgba(239, 68, 68, 0.9)'),
                                    'display' => $hours_unknown ? 'inline-flex' : null,
                                ));
                            ?> style="<?php echo esc_attr( $hours_unknown ? 'display: none !important;' : 'display: inline-flex;' ); ?> align-items: center; gap: 0.25rem; font-size: 0.75rem; font-weight: 600; padding: 0.25rem 0.75rem; border-radius: 20px; background: <?php echo esc_attr( $hours_open ? 'rgba(34, 197, 94, 0.9)' : 'rgba(239, 68, 68, 0.9)' ); ?>; color: var(--tkd-text-color); text-transform: uppercase; letter-spacing: 0.025em;">
                                <i class="fas fa-clock" style="font-size: 0.7rem;"></i> <span data-tkd-label style="color: inherit !important;"><?php echo $hours_open ? esc_html__( 'Open', 'turnkey-directories' ) : esc_html__( 'Closed', 'turnkey-directories' ); ?></span>
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <?php /* v2.14.22: Featured image section only renders when there's an
                         actual Mapillary view or photo. Previously a 280px box
                         was always reserved, leaving an empty placeholder for
                         businesses with no image (huge white gap). Also dropped
                         the height from 280px -> 220px for a tighter card. */ ?>
                    <?php if (!empty($featured_image)): ?>
                    <div class="glass-featured-image-container" style="margin: 1rem 0; position: relative;">
                        <div class="glass-featured-image" style="height: 220px; border-radius: 12px; overflow: hidden; position: relative;">
                            <?php if (!empty($featured_image)): ?>
                                <?php if ($is_mapillary): ?>
                                <?php if ($mapillary_type === 'thumbnail'): ?>
                                    <?php /* Mapillary Thumbnail Image */ ?>
                                    <img src="<?php echo esc_url($featured_image); ?>" 
                                         alt="<?php
                                         /* translators: %s: business name. */
                                         echo esc_attr( sprintf( __( 'Street View of %s', 'turnkey-directories' ), $business_name ) );
                                         ?>"
                                         style="width: 100%; height: 100%; object-fit: cover; border-radius: 12px; transition: transform 0.3s ease;"
                                         class="mapillary-thumbnail"
                                         loading="lazy"
                                         width="400"
                                         height="280">
                                    <?php /* Mapillary Overlay Badge */ ?>
                                    <div style="position: absolute; top: 12px; left: 12px; background: rgba(0, 0, 0, 0.7); padding: 0.5rem 0.75rem; border-radius: 20px; color: var(--tkd-text-color); font-size: 0.75rem; font-weight: 600; display: flex; align-items: center; gap: 0.25rem;">
                                        <i class="fas fa-street-view" style="color: #4ade80;"></i>
                                        <span><?php esc_html_e( 'Street View', 'turnkey-directories' ); ?></span>
                                    </div>
                                    <?php /* Fallback message if thumbnail fails */ ?>
                                    <div class="mapillary-fallback" style="display: none; padding: 2rem; text-align: center; background: rgba(255,255,255,0.1); border-radius: 12px; color: rgba(255,255,255,0.7); height: 280px; display: flex; flex-direction: column; justify-content: center; align-items: center;">
                                        <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem; color: #1A5BFA;"></i>
                                        <p style="margin: 0 0 0.5rem 0;"><?php esc_html_e( 'Street view image temporarily unavailable', 'turnkey-directories' ); ?></p>
                                        <small style="opacity: 0.7;"><?php esc_html_e( 'Image failed to load', 'turnkey-directories' ); ?></small>
                                    </div>
                                <?php elseif ($mapillary_type === 'embed'):
                                    // v2.14.30: Mapillary's `style=split` embed is broken upstream — the
                                    // map half never renders even when opening the embed URL directly in
                                    // a top-level tab. Replaced with our own split: Leaflet map on the
                                    // left (data attrs picked up by turnkeydirInitCityCardMaps() below) +
                                    // Mapillary photo-only iframe on the right.
                                    $mapillary_photo_url = str_replace('style=split', 'style=photo', $featured_image);
                                    $has_coords = ($business_lat !== null && $business_lng !== null && $business_lat != 0 && $business_lng != 0);
                                ?>
                                    <?php /* v2.14.30: split layout — left half Leaflet OSM map, right half Mapillary photo-only iframe */ ?>
                                    <div class="tkd-city-card-split" style="display: flex; width: 100%; height: 100%; gap: 0; border-radius: 12px; overflow: hidden;">
                                        <?php if ($has_coords): ?>
                                        <div class="tkd-city-card-map"
                                             data-lat="<?php echo esc_attr($business_lat); ?>"
                                             data-lng="<?php echo esc_attr($business_lng); ?>"
                                             data-title="<?php echo esc_attr($business_name); ?>"
                                             style="flex: 1 1 50%; height: 100%; background: rgba(0,0,0,0.04); position: relative;">
                                            <div class="tkd-city-card-map-loading" style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: rgba(0,0,0,0.4); font-size: 0.85rem;"><?php esc_html_e( 'Loading map…', 'turnkey-directories' ); ?></div>
                                        </div>
                                        <?php endif; ?>
                                        <iframe src="<?php echo esc_url($mapillary_photo_url); ?>"
                                                allowfullscreen
                                                title="<?php
                                                /* translators: %s: business name. */
                                                echo esc_attr( sprintf( __( 'Street View of %s', 'turnkey-directories' ), $business_name ) );
                                                ?>"
                                                allow="accelerometer; gyroscope; magnetometer; fullscreen"
                                                style="border: 0; flex: 1 1 50%; height: 100%; display: block;"
                                                loading="lazy"
                                                frameborder="0"
                                                sandbox="allow-scripts allow-same-origin allow-popups allow-forms">
                                        </iframe>
                                    </div>
                                    <?php /* Mapillary Split View Badge — v2.15.6: gave it a class
                                         so CSS can hide it. The badge is a TurnkeyDir overlay on top of
                                         the Mapillary iframe and obscures the actual street view
                                         (per user feedback). */ ?>
                                    <div class="tkd-mapillary-split-badge" style="position: absolute; top: 12px; left: 12px; background: rgba(0, 0, 0, 0.7); padding: 0.5rem 0.75rem; border-radius: 20px; color: var(--tkd-text-color); font-size: 0.75rem; font-weight: 600; display: flex; align-items: center; gap: 0.25rem; z-index: 5;">
                                        <i class="fas fa-street-view" style="color: #4ade80;"></i>
                                        <span><?php
                                        /* translators: %s: an ampersand ("&"), passed separately so the badge markup stays unchanged. */
                                        printf( esc_html__( 'Street View %s Map', 'turnkey-directories' ), '&' );
                                        ?></span>
                                    </div>
                                    <?php /* Fallback message if iframe fails */ ?>
                                    <div class="mapillary-fallback" style="display: none; padding: 2rem; text-align: center; background: rgba(255,255,255,0.1); border-radius: 12px; color: rgba(255,255,255,0.7); height: 280px; flex-direction: column; justify-content: center; align-items: center;">
                                        <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem; color: #1A5BFA;"></i>
                                        <p style="margin: 0 0 0.5rem 0;"><?php esc_html_e( 'Interactive street view temporarily unavailable', 'turnkey-directories' ); ?></p>
                                        <small style="opacity: 0.7;"><?php esc_html_e( 'Due to embedding restrictions', 'turnkey-directories' ); ?></small>
                                    </div>
                                <?php else: ?>
                                    <?php /* Generic Mapillary fallback */ ?>
                                    <div class="mapillary-fallback" style="padding: 2rem; text-align: center; background: rgba(255,255,255,0.1); border-radius: 12px; color: rgba(255,255,255,0.7); height: 280px; display: flex; flex-direction: column; justify-content: center; align-items: center;">
                                        <i class="fas fa-street-view" style="font-size: 2rem; margin-bottom: 1rem; color: #4ade80;"></i>
                                        <p style="margin: 0 0 0.5rem 0;"><?php esc_html_e( 'Street view available', 'turnkey-directories' ); ?></p>
                                        <small style="opacity: 0.7;"><?php esc_html_e( 'Loading...', 'turnkey-directories' ); ?></small>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <img data-src="<?php echo esc_url($featured_image); ?>" 
                                     alt="<?php
                                     /* translators: 1: business name, 2: business category, 3: city name, 4: state name. */
                                     echo esc_attr( sprintf( __( '%1$s - %2$s in %3$s, %4$s', 'turnkey-directories' ), $business_name, $category_clean, $city_clean, $state_clean ) );
                                     ?>"
                                     style="width: 100%; height: 100%; object-fit: cover; border-radius: 12px; transition: transform 0.3s ease;"
                                     class="tkd-loading"
                                     loading="lazy"
                                     width="400"
                                     height="280">
                                <?php /* Photo Overlay Badge */ ?>
                                <div style="position: absolute; top: 12px; left: 12px; background: rgba(0, 0, 0, 0.7); padding: 0.5rem 0.75rem; border-radius: 20px; color: var(--tkd-text-color); font-size: 0.75rem; font-weight: 600; display: flex; align-items: center; gap: 0.25rem;">
                                    <i class="fas fa-camera" style="color: #3b82f6;"></i>
                                    <span><?php esc_html_e( 'Photo', 'turnkey-directories' ); ?></span>
                                </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php /* Placeholder for businesses without images */ ?>
                                <div class="glass-image-placeholder" style="width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2rem; text-align: center;">
                                    <div style="width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.2), rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.1)); display: flex; align-items: center; justify-content: center; margin-bottom: 1rem; border: 2px solid rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.3);">
                                        <i class="fas fa-building" style="font-size: 2rem; color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.6);"></i>
                                    </div>
                                    <p style="margin: 0 0 0.5rem 0; color: var(--tkd-text-color); font-size: 0.9rem; font-weight: 600; opacity: 0.8;">
                                        <?php echo esc_html($business_name); ?>
                                    </p>
                                    <p style="margin: 0; color: var(--tkd-text-color); font-size: 0.75rem; opacity: 0.6;">
                                        <?php
                                        /* translators: 1: business category, 2: city name. */
                                        echo esc_html( sprintf( __( '%1$s in %2$s', 'turnkey-directories' ), $category_clean, $city_name ) );
                                        ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php /* Enhanced Image Controls - Only show if image exists */ ?>
                        <?php if (!empty($featured_image)): ?>
                        <div class="glass-image-controls" style="margin-top: 0.5rem; display: flex; align-items: center; justify-content: center;">
                            <div class="glass-image-info" style="display: flex; align-items: center; gap: 0.4rem; padding: 0.4rem 0.75rem; border-radius: 20px;">
                                <i class="fas fa-<?php echo esc_attr( $is_mapillary ? 'street-view' : 'camera' ); ?>" style="color: <?php echo esc_attr( $is_mapillary ? '#4ade80' : '#3b82f6' ); ?>; font-size: 0.8rem;"></i>
                                <span style="color: rgba(<?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 0) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 1) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 2) ); ?>, 0.9); font-size: 0.8rem; font-weight: 500;">
                                    <?php
                                    // The map only shows next to the viewer, not with a street-view photo.
                                    if ('embed' === $mapillary_type) {
                                        esc_html_e( 'Street View & Map', 'turnkey-directories' );
                                    } elseif ($is_mapillary) {
                                        esc_html_e( 'Street View', 'turnkey-directories' );
                                    } else {
                                        esc_html_e( 'Business Photo', 'turnkey-directories' );
                                    }
                                    ?>
                                </span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; // v2.14.22: end "only render image section when $featured_image exists" ?>

                    <?php /* Professional Contact Information (Compact) */ ?>
                    <?php if (!empty($full_address) || !empty($phone)): ?>
                    <div class="glass-contact-section" style="margin: 1rem 0; padding: 0.75rem; border-radius: 10px;">
                        <div class="glass-contact-grid" style="display: flex; flex-direction: column; gap: 0.5rem;">
                            <?php if (!empty($full_address)): ?>
                            <div class="glass-contact-item" style="display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.35rem 0;">
                                <i class="fas fa-map-marker-alt" style="color: #ef4444; font-size: 0.9rem; margin-top: 0.1rem; flex-shrink: 0;"></i>
                                <span style="color: rgba(<?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 0) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 1) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 2) ); ?>, 0.9); font-size: 0.85rem; line-height: 1.3;">
                                    <?php echo esc_html($full_address); ?>
                                </span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($phone)): ?>
                            <div class="glass-contact-item" style="display: flex; align-items: center; gap: 0.6rem; padding: 0.35rem 0;">
                                <i class="fas fa-phone" style="color: #10b981; font-size: 0.9rem; flex-shrink: 0;"></i>
                                <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"
                                   style="color: rgba(<?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 0) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 1) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 2) ); ?>, 0.9); text-decoration: none; font-size: 0.85rem; font-weight: 500; transition: color 0.2s ease;">
                                    <?php echo esc_html($phone); ?>
                                </a>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php /* Professional Action Buttons (Compact) */ ?>
                    <div class="glass-action-section" style="margin-top: 1rem;">
                        <div class="glass-section-header" style="margin-bottom: 0.75rem;">
                            <h4 class="glass-section-header-h4" style="display: flex; align-items: center; gap: 0.5rem; color: var(--tkd-text-color); margin: 0;">
                                <i class="fas fa-bolt" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.8); font-size: 0.875rem;"></i>
                                <?php esc_html_e( 'Quick Actions', 'turnkey-directories' ); ?>

                            </h4>
                        </div>
                        
                        <div class="glass-action-grid" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.5rem;">
                            <?php if (!empty($booking_link)): ?>
                                <a href="<?php echo esc_url($booking_link); ?>" 
                                   class="glass-action-btn book-btn active" 
                                   target="_blank" 
                                   rel="noopener"
                                   style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; text-decoration: none; border-radius: 10px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); text-align: center;">
                                    <i class="fas fa-calendar-check" style="font-size: 1.1rem; color: #8b5cf6;"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600;"><?php esc_html_e( 'Book', 'turnkey-directories' ); ?></span>
                                </a>
                            <?php else: ?>
                                <div class="glass-action-btn book-btn disabled" 
                                     style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; border-radius: 10px; opacity: 0.5; cursor: not-allowed; text-align: center;">
                                    <i class="fas fa-calendar-check" style="font-size: 1.1rem; color: rgba(255, 255, 255, 0.5);"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600; color: rgba(255, 255, 255, 0.5);"><?php esc_html_e( 'Book', 'turnkey-directories' ); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($website)): ?>
                                <a href="<?php echo esc_url($website); ?>" 
                                   class="glass-action-btn website-btn active" 
                                   target="_blank" 
                                   rel="noopener"
                                   style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; text-decoration: none; border-radius: 10px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); text-align: center;">
                                    <i class="fas fa-globe" style="font-size: 1.1rem; color: #3b82f6;"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600;"><?php esc_html_e( 'Website', 'turnkey-directories' ); ?></span>
                                </a>
                            <?php else: ?>
                                <div class="glass-action-btn website-btn disabled" 
                                     style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; border-radius: 10px; opacity: 0.5; cursor: not-allowed; text-align: center;">
                                    <i class="fas fa-globe" style="font-size: 1.1rem; color: rgba(255, 255, 255, 0.5);"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600; color: rgba(255, 255, 255, 0.5);"><?php esc_html_e( 'Website', 'turnkey-directories' ); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($full_address)): ?>
                                <a href="<?php echo esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($full_address) ); ?>" 
                                   class="glass-action-btn directions-btn active" 
                                   target="_blank" 
                                   rel="noopener"
                                   style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; text-decoration: none; border-radius: 10px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); text-align: center;">
                                    <i class="fas fa-directions" style="font-size: 1.1rem; color: #10b981;"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600;"><?php esc_html_e( 'Directions', 'turnkey-directories' ); ?></span>
                                </a>
                            <?php else: ?>
                                <div class="glass-action-btn directions-btn disabled" 
                                     style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; border-radius: 10px; opacity: 0.5; cursor: not-allowed; text-align: center;">
                                    <i class="fas fa-directions" style="font-size: 1.1rem; color: rgba(255, 255, 255, 0.5);"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600; color: rgba(255, 255, 255, 0.5);"><?php esc_html_e( 'Directions', 'turnkey-directories' ); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($phone)): ?>
                                <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"
                                   class="glass-action-btn call-btn active"
                                   style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; text-decoration: none; border-radius: 10px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); text-align: center;">
                                    <i class="fas fa-phone" style="font-size: 1.1rem; color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9);"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600;"><?php esc_html_e( 'Call', 'turnkey-directories' ); ?></span>
                                </a>
                            <?php else: ?>
                                <div class="glass-action-btn call-btn disabled" 
                                     style="display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 0.75rem 0.4rem; border-radius: 10px; opacity: 0.5; cursor: not-allowed; text-align: center;">
                                    <i class="fas fa-phone" style="font-size: 1.1rem; color: rgba(255, 255, 255, 0.5);"></i>
                                    <span style="font-size: 0.75rem; font-weight: 600; color: rgba(255, 255, 255, 0.5);"><?php esc_html_e( 'Call', 'turnkey-directories' ); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                </div>
            </div>
        </article>
        
        <?php endforeach; ?>

        <?php /* Pagination */ ?>
        <?php if ($total_pages > 1): ?>
        <nav class="glass-card-wrapper compact-card position-center" aria-label="<?php esc_attr_e( 'Pagination Navigation', 'turnkey-directories' ); ?>">
            <div class="glass-card-top">
                <div class="glass-border-overlay-1"></div>
                <div class="glass-border-overlay-2"></div>
                <div class="glass-card-content">
                    
                    <div style="display: flex; justify-content: center; align-items: center; gap: 0.5rem; flex-wrap;">
                        
                        <?php if ($page > 1): ?>
                            <a href="<?php echo esc_url(add_query_arg('page', $page - 1)); ?>" 
                               class="glass-action-btn directions-btn active"
                               aria-label="<?php esc_attr_e( 'Previous page', 'turnkey-directories' ); ?>">
                                <i class="fas fa-chevron-left"></i>
                                <span><?php esc_html_e( 'Previous', 'turnkey-directories' ); ?></span>
                            </a>
                        <?php endif; ?>
                        
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        for ($i = $start_page; $i <= $end_page; $i++): 
                        ?>
                            <?php if ($i == $page): ?>
                                <span style="padding: 0.75rem 1rem; background: rgba(<?php echo esc_attr( turnkeydir_esc_css_rgb_triple($accent_r, $accent_g, $accent_b) ); ?>, 0.9); color: var(--tkd-text-color); border-radius: 8px; font-weight: 600; min-width: 40px; text-align: center;" 
                                      aria-current="page">
                                    <?php echo esc_html( $i ); ?>
                                </span>
                            <?php else: ?>
                                <a href="<?php echo esc_url(add_query_arg('page', $i)); ?>" 
                                   style="padding: 0.75rem 1rem; color: rgba(255, 255, 255, 0.8); text-decoration: none; border: 1px solid rgba(255, 255, 255, 0.3); border-radius: 8px; transition: all 0.2s; min-width: 40px; text-align: center; display: block;"
                                   aria-label="<?php
                                   /* translators: %d: page number. */
                                   echo esc_attr( sprintf( __( 'Go to page %d', 'turnkey-directories' ), $i ) );
                                   ?>">
                                    <?php echo esc_html( $i ); ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo esc_url(add_query_arg('page', $page + 1)); ?>" 
                               class="glass-action-btn directions-btn active"
                               aria-label="<?php esc_attr_e( 'Next page', 'turnkey-directories' ); ?>">
                                <i class="fas fa-chevron-right"></i>
                                <span><?php esc_html_e( 'Next', 'turnkey-directories' ); ?></span>
                            </a>
                        <?php endif; ?>
                        
                    </div>
                    
                </div>
            </div>
        </nav>
        <?php endif; ?>

    <?php else: ?>
        
        <?php /* No Results Found */ ?>
        <section class="glass-card-wrapper position-center">
            <div class="glass-card-top">
                <div class="glass-border-overlay-1"></div>
                <div class="glass-border-overlay-2"></div>
                <div class="glass-card-content" style="text-align: center; padding: 3rem;">
                    
                    <div style="margin-bottom: 2rem;">
                        <i class="fas fa-search" style="font-size: 4rem; color: rgba(255, 255, 255, 0.4); margin-bottom: 1rem;"></i>
                        <h2 class="glass-fallback-title" style="margin-bottom: 1rem;">
                            <?php
                            /* translators: %s: business category. */
                            echo esc_html( sprintf( __( 'No %s Found', 'turnkey-directories' ), $category_clean ) );
                            ?>

                        </h2>
                        <p class="glass-fallback-subtitle" style="color: rgba(255, 255, 255, 0.8); margin-bottom: 2rem;">
                            <?php if ($search_term): ?>
                                <?php
                                /* translators: 1: city name, 2: state name. */
                                echo esc_html( sprintf( __( 'No businesses match your search criteria in %1$s, %2$s.', 'turnkey-directories' ), $city_clean, $state_clean ) );
                                ?>

                            <?php else: ?>
                                <?php
                                /* translators: 1: business category (lowercase), 2: city name, 3: state name. */
                                echo wp_kses_post( sprintf( __( 'We couldn\'t find any %1$s businesses in %2$s, %3$s.', 'turnkey-directories' ), esc_html(strtolower($category_clean)), esc_html($city_clean), esc_html($state_clean) ) );
                                ?>

                            <?php endif; ?>
                        </p>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
                        <?php if ($search_term || $rating_filter): ?>
                            <a href="<?php echo esc_url(strtok(turnkeydir_request_uri(), '?')); ?>" 
                               class="glass-action-btn website-btn active">
                                <i class="fas fa-refresh"></i>
                                <span><?php esc_html_e( 'Clear Filters', 'turnkey-directories' ); ?></span>
                            </a>
                        <?php endif; ?>
                        
                        <a href="<?php echo esc_url( home_url('/directory') ); ?>"
                           class="glass-action-btn directions-btn active">
                            <i class="fas fa-home"></i>
                            <span><?php esc_html_e( 'Browse All Categories', 'turnkey-directories' ); ?></span>
                        </a>
                    </div>
                    
                </div>
            </div>
        </section>

        <?php endif; ?>
    
    <?php /* ENHANCED: Related Cities Section */ ?>
    <section class="tkd-related-cities-section">
        <div class="tkd-related-cities-container">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-map-marked-alt"></i>
                    <?php
                    /* translators: %s: business category. */
                    echo esc_html( sprintf( __( 'Explore %s in Nearby Cities', 'turnkey-directories' ), $category_clean ) );
                    ?>

                </h2>
                <p class="tkd-section-subtitle">
                    <?php
                    /* translators: 1: business category (lowercase), 2: state name. */
                    echo esc_html( sprintf( __( 'Find quality %1$s services in other cities across %2$s', 'turnkey-directories' ), strtolower($category_clean), $state_clean ) );
                    ?>
                </p>
            </div>
            
            <div class="tkd-related-cities-grid">
                <?php 
                // Get real nearby cities from database with actual business counts
                $nearby_cities = TURNKEYDIR_Dynamic_Routing::get_state_cities($category, $state, 12);
                
                // Filter out current city and get only cities with businesses
                $display_cities = array_filter($nearby_cities, function($city_data) use ($city_clean) {
                    return strtolower($city_data->city) !== strtolower($city_clean) && intval($city_data->count) > 0;
                });
                
                // If we have fewer than 6 cities, try to get additional cities from nearby states or coordinates
                if (count($display_cities) < 6) {
                    // Get current city coordinates for geolocation-based nearby cities
                    $city_center = turnkeydir_get_city_center_coordinates($businesses);
                    
                    if ($city_center) {
                        // Get additional cities from database with coordinates near current city
                        global $wpdb;
                        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
                        
                        $additional_cities = turnkeydir_cached_db_results($wpdb->prepare(
                            "SELECT city, state, COUNT(*) as count, AVG(rating) as avg_rating,
                                    SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count,
                                    AVG(latitude) as lat, AVG(longitude) as lon,
                                    (3959 * acos(cos(radians(%f)) * cos(radians(AVG(latitude))) * cos(radians(AVG(longitude)) - radians(%f)) + sin(radians(%f)) * sin(radians(AVG(latitude))))) AS distance
                             FROM {$table_name} 
                             WHERE business_niche = %s 
                             AND city != %s 
                             AND latitude IS NOT NULL 
                             AND longitude IS NOT NULL
                             AND city IS NOT NULL AND city != ''
                             GROUP BY city, state
                             HAVING distance <= 50 AND count > 0
                             ORDER BY distance ASC, count DESC 
                             LIMIT %d",
                            // Rounded (~1 km) so the cached result is shared
                            // across pages, sorts and searches of this city.
                            round($city_center['lat'], 2), round($city_center['lon'], 2), round($city_center['lat'], 2),
                            $category_db, $city_db, 8 - count($display_cities)
                        ));
                
                        // Merge with existing results
                        $display_cities = array_merge(array_values($display_cities), $additional_cities);
                    }
                }
                
                // Limit to 8 cities total
                $display_cities = array_slice($display_cities, 0, 8);
                
                foreach ($display_cities as $city_data): 
                    $related_city = $city_data->city;
                    $related_city_slug = strtolower(str_replace(' ', '-', $related_city));
                    $city_state = isset($city_data->state) ? $city_data->state : $state_clean;
                    $city_state_slug = strtolower(str_replace(' ', '-', $city_state));
                    $related_url = home_url('/' . $category . '/' . $country . '/' . $city_state_slug . '/' . $related_city_slug);
                    
                    // Use real data from database
                    $city_business_count = intval($city_data->count);
                    $city_avg_rating = number_format(floatval($city_data->avg_rating ?? 0), 1);
                    $city_featured_count = intval($city_data->sponsored_count ?? 0);
                    
                    // Skip if no businesses
                    if ($city_business_count === 0) continue;
                ?>
                
                <div class="tkd-related-city-card">
                    <div class="tkd-city-card-header">
                        <h3 class="tkd-city-name">
                            <i class="fas fa-map-pin"></i>
                            <?php echo esc_html($related_city); ?>
                        </h3>
                        <div class="tkd-city-state"><?php echo esc_html($state_clean); ?></div>
                    </div>
                    
                    <div class="tkd-city-stats">
                        <div class="tkd-city-stat">
                            <i class="fas fa-building"></i>
                            <span><?php
                            /* translators: %s: number of businesses in the city. */
                            echo esc_html( sprintf( __( '%s businesses', 'turnkey-directories' ), number_format($city_business_count) ) );
                            ?></span>
                        </div>
                        <div class="tkd-city-stat">
                            <i class="fas fa-star"></i>
                            <span><?php
                            /* translators: %s: average star rating, e.g. "4.5". */
                            echo esc_html( sprintf( __( '%s avg rating', 'turnkey-directories' ), $city_avg_rating ) );
                            ?></span>
                        </div>
                        <div class="tkd-city-stat">
                            <i class="fas fa-crown"></i>
                            <span><?php
                            /* translators: %d: number of featured (sponsored) businesses in the city. */
                            echo esc_html( sprintf( __( '%d featured', 'turnkey-directories' ), $city_featured_count ) );
                            ?></span>
                        </div>
                    </div>
                    
                    <div class="tkd-city-actions">
                        <a href="<?php echo esc_url($related_url); ?>" target="_blank" rel="noopener noreferrer" class="tkd-city-explore-btn">
                            <i class="fas fa-arrow-right"></i>
                            <span><?php
                            /* translators: %s: business category. */
                            echo esc_html( sprintf( __( 'Explore %s', 'turnkey-directories' ), $category_clean ) );
                            ?></span>
                        </a>
                    </div>
                    
                    <div class="tkd-city-card-bg"></div>
                </div>
                
                <?php endforeach; ?>
            </div>
            
            <?php // v2.14.28: View All States & Cities button moved OUT of
                  //  .tkd-related-cities-footer (which lives inside the related-cities
                  //  section) and relocated OUTSIDE .glass-main-card below — matches
                  //  dynamic-country.php / dynamic-state.php footer ordering. ?>
        </div>
    </section>

        </div> <?php /* .glass-main-card */ ?>
    </div> <?php /* .glass-business-container */ ?>

</main> <?php /* v2.14.29: closed .tkd-city-page <main> here so the View All button
        and the share-this-directory card live OUTSIDE .tkd-city-page, matching
        dynamic-country.php. Without this, turnkeydir-dynamic-city-inline.css's
        `.tkd-city-page a:not(...)` rule (specificity .031 !important) was
        overriding the share buttons' white text and turning labels black.
        Also fixes the View All button's wrapper having no styling on city. */ ?>

    <?php /* View All States & Cities Button Section */ ?>
    <div class="tkd-state-navigation-footer">
        <a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-view-all-states-btn">
            <i class="fas fa-globe-americas"></i>
            <span><?php
            /* translators: %s: an ampersand ("&"), passed separately so the button markup stays unchanged. */
            printf( esc_html__( 'View All States %s Cities', 'turnkey-directories' ), '&' );
            ?></span>
        </a>
    </div>

    <?php // v2.14.27: share section relocated OUTSIDE .glass-main-card so it
          // renders as a standalone accent-tinted card on the page background,
          // matching dynamic-country.php's placement and the user's preferred
          // visual. ?>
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
                    /* translators: 1: business category (lowercase), 2: city name. */
                    echo esc_html( sprintf( __( 'Help others find quality %1$s in %2$s', 'turnkey-directories' ), strtolower($category_clean), $city_clean ) );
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

                <a href="<?php
                   /* translators: 1: business category (lowercase), 2: city name, 3: state name. */
                   $turnkeydir_tweet_text = sprintf( __( 'Found great %1$s in %2$s, %3$s! Check out this directory:', 'turnkey-directories' ), strtolower($category_clean), $city_clean, $state_clean );
                   echo esc_url( 'https://twitter.com/intent/tweet?text=' . urlencode($turnkeydir_tweet_text) . '&url=' . urlencode(turnkeydir_canonical_url()) ); ?>"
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

                <a href="<?php
                   /* translators: 1: business category, 2: city name, 3: state name. */
                   $turnkeydir_email_subject = sprintf( __( 'Great %1$s Directory for %2$s, %3$s', 'turnkey-directories' ), $category_clean, $city_clean, $state_clean );
                   /* translators: 1: business category (lowercase), 2: city name, 3: state name, 4: page URL. */
                   $turnkeydir_email_body = sprintf( __( 'I found this helpful directory of %1$s in %2$s, %3$s. Check it out: %4$s', 'turnkey-directories' ), strtolower($category_clean), $city_clean, $state_clean, turnkeydir_canonical_url() );
                   echo esc_url( 'mailto:?subject=' . rawurlencode($turnkeydir_email_subject) . '&body=' . rawurlencode($turnkeydir_email_body) ); ?>"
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



<?php /* Phase 8: JavaScript extracted to public/js/turnkeydir-dynamic-city-inline.js */ ?>
<?php
// wp.org review: the per-render page data (totalCount/avgRating/etc.) that was
// inlined here is now merged onto the already-localized turnkeydirCityData object via
// wp_add_inline_script ('before' = after the wp_localize_script data, before the
// .js executes). Object.assign + wp_json_encode preserves numeric types (unlike
// wp_localize_script, which stringifies scalars).
if ( wp_script_is( 'turnkeydir-dynamic-city-inline', 'enqueued' ) ) {
    wp_add_inline_script(
        'turnkeydir-dynamic-city-inline',
        'window.turnkeydirCityData = Object.assign(window.turnkeydirCityData || {}, ' . wp_json_encode( array(
            'totalCount'     => intval( $total_count ),
            'avgRating'      => floatval( $avg_rating ),
            'sponsoredCount' => intval( $sponsored_count ),
            'pageTitle'      => $page_title,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');',
        'before'
    );
}
?>

<?php // v2.14.30: replace the broken Mapillary `style=split` with a real map.
      // Each business card with coordinates carries a .tkd-city-card-map div on
      // the left half of the split view; this script lazy-loads the locally
      // bundled Leaflet (public/vendor/leaflet/) and initializes one OSM map per
      // card when it scrolls into view. Same Leaflet + OSM stack the
      // single-listing page already uses. ?>
<?php
// wp.org review: the per-card Leaflet/OSM map script moved to the enqueued
// public/js/turnkeydir-dynamic-city-maps.js. Leaflet is bundled locally; its URLs are
// passed via wp_add_inline_script (window.turnkeydirCityMapAssets).
wp_enqueue_script( 'turnkeydir-dynamic-city-maps', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-dynamic-city-maps.js', array(), TURNKEYDIR_VERSION, true );
wp_add_inline_script( 'turnkeydir-dynamic-city-maps', 'window.turnkeydirCityMapAssets = ' . wp_json_encode( array(
    'leafletCss' => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css',
    'leafletJs'  => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js',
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
turnkeydir_render_dynamic_city_template();
