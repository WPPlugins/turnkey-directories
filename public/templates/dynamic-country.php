<?php
/**
 * Dynamic Country Template - National Directory Page
 * Shows businesses across entire country with professional design
 * 
 * Follows the exact design patterns of city and state templates
 * with country-specific functionality and layout sections
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_dynamic_country_template() {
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

// Stored values for this route (resolved by TURNKEYDIR_Router): used for
// the database queries below, so full-name countries ("United Kingdom")
// and codes ("US") both match.
$category_db = turnkeydir_route_value('niche');
$country_db  = turnkeydir_route_value('country');
$country_code = $country_db;

// Display names
$category_clean  = turnkeydir_route_label('niche');
$country_display = turnkeydir_route_label('country');
$country_clean   = $country_display;

// SEO-optimized page title and meta
/* translators: 1: business category, 2: country. */
$page_title = sprintf( __( 'Best %1$s in %2$s - National Directory', 'turnkey-directories' ), $category_clean, $country_clean );
/* translators: 1: business category (lower case), 2: country. */
$meta_description = sprintf( __( 'Find top-rated %1$s across %2$s. Browse businesses in all states and cities with customer reviews and ratings.', 'turnkey-directories' ), strtolower($category_clean), $country_clean );

// Pagination and filters
// SECURITY FIX: Enhanced input validation with length limits
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$page = isset($_GET['page']) ? max(1, min(1000, intval($_GET['page']))) : 1; // Max 1000 pages
$per_page = 15;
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

// SECURITY FIX: Validate state_filter with length limit
$state_filter = '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['state'])) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $state_raw = sanitize_text_field( wp_unslash( $_GET['state'] ) );
    $state_filter = mb_substr($state_raw, 0, 100); // Limit to 100 characters
}

// Country lookup fixed: URL 'us' → Database 'US' (simple uppercase conversion)
// Statistics now working correctly - debug code removed

// The country page lists states and cities, not listings: it doesn't run
// the listing queries (get_country_businesses()) whose results it never
// showed.

// Get top 6 states with highest business counts (matching cities layout)
$country_states = TURNKEYDIR_Dynamic_Routing::get_country_states($category, $country, 6);

// Get popular cities across the country (top 16 by business count)
global $wpdb;
$table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
// $category_db and $country_db already defined above

$popular_cities = turnkeydir_cached_db_results($wpdb->prepare(
    "SELECT 
        city, 
        state,
        COUNT(*) as count,
        AVG(rating) as avg_rating,
        SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
     FROM {$table_name} 
     WHERE business_niche = %s AND country = %s 
     AND city IS NOT NULL AND city != '' 
     AND state IS NOT NULL AND state != ''
     GROUP BY city, state
     ORDER BY count DESC, avg_rating DESC
     LIMIT 16",
    $category_db,
    $country_db
));

// Rated-only per-state aggregates for the Popular States grid. The shared
// get_country_states() aggregate averages rating across every row, so
// unrated (rating = 0) listings would drag the mean down; this restricts
// the average to rated rows and carries the rated-row count so the grid
// can skip the rating stat for states with no rated businesses yet.
$state_rating_rows = turnkeydir_cached_db_results($wpdb->prepare(
    "SELECT
        state,
        AVG(CASE WHEN rating > 0 THEN rating END) as rated_avg,
        COUNT(CASE WHEN rating > 0 THEN 1 END) as rated_count
     FROM {$table_name}
     WHERE business_niche = %s AND country = %s
     AND state IS NOT NULL AND state != ''
     GROUP BY state",
    $category_db,
    $country_db
));

$state_ratings = array();
foreach ($state_rating_rows as $state_rating_row) {
    $state_ratings[$state_rating_row->state] = $state_rating_row;
}

// Get country-wide statistics. The routing method upper-cases its country
// argument before querying, so it must receive the normalized ISO code —
// a full-name URL slug like 'united-states-of-america' would never match
// the two-letter country values stored in the table.
$country_stats = TURNKEYDIR_Dynamic_Routing::get_country_statistics($category, $country_code);

// The shared statistics method still reports verified_count as 0 (it
// predates the verified column), so count verified listings here directly.
$verified_count = (int) turnkeydir_cached_db_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$table_name}
     WHERE business_niche = %s AND country = %s AND verified = 1",
    $category_db,
    $country_db
));

$total_count = $country_stats['total_businesses'] ?? 0;
$total_pages = ceil($total_count / $per_page);
$avg_rating = $country_stats['avg_rating'] ?? 0;
$states_count = $country_stats['states_count'] ?? 0;
$cities_count = $country_stats['cities_count'] ?? 0;
$total_reviews = $country_stats['total_reviews'] ?? 0;
$sponsored_count = $country_stats['sponsored_count'] ?? 0;

// Format average rating; 0 means no rated listings, and the rating UI is
// skipped below rather than showing an invented number.
$avg_rating = round(floatval($avg_rating), 1);

// Verified share of all listings; the stat tile renders only when non-zero.
$verified_percentage = $total_count > 0 ? round(($verified_count / $total_count) * 100) : 0;

// Title, description, canonical and social tags: TURNKEYDIR_SEO.

// Enqueue styles like state template for consistency. (The former
// 'turnkeydir-public' enqueue here referenced a handle that is never
// registered — removed in 3.1.1.)
// PR-20 (audit §6, OffloadedContent ERROR): bundled under public/vendor/.
// (Font Awesome is enqueued for every directory page by TURNKEYDIR_Public.)

// wp.org review: this page's JavaScript is enqueued (not inlined). It carries
// no per-page PHP data, so no wp_localize_script is needed.
wp_enqueue_script( 'turnkeydir-dynamic-country', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-dynamic-country.js', array(), TURNKEYDIR_VERSION, true );

// PR-24 (v2.16.5, Phase 2): removed redundant template-level wp_enqueue_style
// calls for tkd-city-pages and turnkeydir-country-mobile. Both are now handled by
// TURNKEYDIR_Public::enqueue_styles() — city-pages content lives inside the bundle,
// and country-mobile is route-scoped there with media="(max-width: 768px)" so
// desktop browsers can deprioritise the download. Re-enqueueing here without
// the media argument was registering the style first with media='all', which
// shadowed the conditional enqueue's media value via WordPress's "first
// registration wins" rule.

// Get dynamic colors for professional styling - matching state template.
// sanitize_hex_color() guards the stored values at read time because they
// are interpolated into inline style attributes and generated CSS below.
$glass_background_color = sanitize_hex_color(get_option('turnkeydir_glass_background_color', '#1a1a1a')) ?: '#1a1a1a';
$main_background_color = sanitize_hex_color(get_option('turnkeydir_main_background_color', '#1a1a1a')) ?: '#1a1a1a';
$text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
$accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';

// Convert accent color to RGB for rgba() usage
$accent_hex = ltrim($accent_color, '#');
if (strlen($accent_hex) == 6) {
    // SECURITY FIX: Validate RGB values to ensure they're 0-255
    $accent_r = absint(hexdec(substr($accent_hex, 0, 2)));
    $accent_g = absint(hexdec(substr($accent_hex, 2, 2)));
    $accent_b = absint(hexdec(substr($accent_hex, 4, 2)));
    // Ensure values are within valid range
    $accent_r = min(255, max(0, $accent_r));
    $accent_g = min(255, max(0, $accent_g));
    $accent_b = min(255, max(0, $accent_b));
} else {
    $accent_r = 255; $accent_g = 149; $accent_b = 0; // Fallback
}

turnkeydir_get_header();
?>

<?php /* Dynamic CSS Variables from Dashboard Settings */ ?>
<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-country-template-1.css — see bin/extract-template-css.py. Enqueued globally. ?>

<?php /* Generic Directory Schema for All Business Types */ ?>
<?php
// SEO-critical JSON-LD schema built as a PHP array and emitted via wp_json_encode()
// so all escaping is handled correctly (no esc_js/esc_html entity pollution inside
// JSON, and </script> breakouts are neutralised by JSON_HEX_TAG).
$current_url = turnkeydir_canonical_url();
$home_url    = home_url( '/' );
$site_name   = get_bloginfo( 'name' );

$collection_page = array(
    '@type'      => 'CollectionPage',
    '@id'        => $current_url . '#webpage',
    'url'        => $current_url,
    'name'       => $page_title,
);
// Only emit description when we have copy; empty strings are noise.
if ( ! empty( $meta_description ) ) {
    $collection_page['description'] = $meta_description;
}
$collection_page['inLanguage'] = 'en-US';
$collection_page['isPartOf']   = array(
    '@type'     => 'WebSite',
    '@id'       => $home_url . '#website',
    'url'       => $home_url,
    'name'      => $site_name,
    'publisher' => array(
        '@type' => 'Organization',
        '@id'   => $home_url . '#organization',
        'name'  => $site_name,
        'url'   => $home_url,
    ),
);
$collection_page['breadcrumb'] = array(
    '@id' => $current_url . '#breadcrumb',
);

$breadcrumb_list = array(
    '@type'           => 'BreadcrumbList',
    '@id'             => $current_url . '#breadcrumb',
    'itemListElement' => array(
        array(
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => __( 'Home', 'turnkey-directories' ),
            'item'     => $home_url,
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 2,
            'name'     => $category_clean,
            'item'     => home_url( '/' . $category ),
        ),
        array(
            '@type'    => 'ListItem',
            'position' => 3,
            'name'     => $country_display,
            'item'     => $current_url,
        ),
    ),
);

$schema_array = array(
    '@context' => 'https://schema.org',
    '@graph'   => array(
        $collection_page,
        $breadcrumb_list,
    ),
);

echo '<script type="application/ld+json">' . wp_json_encode( $schema_array, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
?>

<?php /* Enhanced Main Content */ ?>
<main class="tkd-city-page" role="main">
    <?php /* Isolated Plugin Container - Country page layout (no sidebars, centered main card) */ ?>
    <div class="glass-business-container" style="display: flex !important; justify-content: center !important; width: 100% !important; max-width: 1905px !important; margin: 0 auto !important; padding: 30px 20px 40px 20px !important; box-sizing: border-box !important;">
    
        <div class="glass-main-card" style="width: 100% !important; max-width: 1200px !important; margin: 0 auto !important; position: relative !important; z-index: 1 !important;">
        
        <?php /* Enhanced Breadcrumb Navigation */ ?>
        <?php // v2.14.26: inline styles win over Kadence's theme <a> !important rule, so the brand-accent breadcrumb color survives the cascade — same pattern as dynamic-city.php / dynamic-state.php. ?>
        <nav class="tkd-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'turnkey-directories' ); ?>" style="display: flex; justify-content: center; text-align: center;">
            <ol style="display: flex; align-items: center; gap: 0.5rem; list-style: none; margin: 0; padding: 0; flex-wrap: wrap; justify-content: center;">
                <li><a href="<?php echo esc_url( home_url('/') ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php esc_html_e( 'Home', 'turnkey-directories' ); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><a href="<?php echo esc_url( home_url('/' . $category) ); ?>" style="color: var(--tkd-primary) !important; text-decoration: none; font-weight: 500;"><?php echo esc_html($category_clean); ?></a></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.6;">›</span></li>
                <li><span style="color: var(--tkd-text-color); opacity: 0.7; font-weight: 500;"><?php echo esc_html($country_display); ?></span></li>
            </ol>
        </nav>
        
        <?php /* Enhanced Hero Header Section */ ?>
        <header class="tkd-hero-header">
            <h1><?php
                /* translators: 1: business category, 2: country. */
                echo esc_html( sprintf( __( 'Best %1$s in %2$s', 'turnkey-directories' ), $category_clean, $country_display ) );
            ?></h1>
        
            <p class="tkd-hero-subtitle">
            <?php
            /* translators: First line of the hero subtitle. 1: number of businesses, 2: business category (lower case). */
            echo esc_html( sprintf( __( 'Discover %1$s top-rated %2$s businesses', 'turnkey-directories' ), number_format($total_count), strtolower($category_clean) ) );
            ?>

            <?php
            if ($avg_rating > 0):
                /* translators: Second line of the hero subtitle. 1: number of states, 2: average star rating. */
                echo esc_html( sprintf( __( 'across %1$s states with an average rating of %2$s stars.', 'turnkey-directories' ), number_format($states_count), $avg_rating ) );
            else:
                /* translators: Second line of the hero subtitle. %s: number of states. */
                echo esc_html( sprintf( __( 'across %s states.', 'turnkey-directories' ), number_format($states_count) ) );
            endif;
            ?>

        </p>
        
            <?php /* Country-wide Statistics Cards with Icons - NO data-value to prevent flickering */ ?>
            <div class="tkd-hero-stats">
                <div class="tkd-stat-item">
                    <i class="fas fa-building tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_count) ); ?></span>
                        <?php esc_html_e( 'Total Businesses', 'turnkey-directories' ); ?>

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
                
                <div class="tkd-stat-item">
                    <i class="fas fa-comments tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_reviews) ); ?></span>
                        <?php esc_html_e( 'Total Reviews', 'turnkey-directories' ); ?>

                    </span>
                </div>
                
                <div class="tkd-stat-item">
                    <i class="fas fa-map tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($states_count) ); ?></span>
                        <?php esc_html_e( 'Regions', 'turnkey-directories' ); ?>

                    </span>
                </div>
                
                <?php if ($verified_count > 0): ?>
                <div class="tkd-stat-item">
                    <i class="fas fa-check-circle tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $verified_percentage ); ?>%</span>
                        <?php esc_html_e( 'Verified', 'turnkey-directories' ); ?>

                    </span>
                </div>
                <?php endif; ?>
            </div>
        </header>
        
        <?php /* Popular States Section - Main Focus for Country Pages */ ?>
        <?php if (!empty($country_states)): ?>
        <section class="tkd-cities-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-map-marked-alt" style="color: rgba(255, 215, 0, 0.9); margin-right: 0.5rem;"></i>
                    <?php esc_html_e( 'Popular States', 'turnkey-directories' ); ?>

                </h2>
                <p class="tkd-section-subtitle">
                    <?php
                    /* translators: 1: business category (lower case), 2: country. */
                    echo esc_html( sprintf( __( 'Explore %1$s services in major states across %2$s', 'turnkey-directories' ), strtolower($category_clean), $country_display ) ); ?>
                </p>
            </div>
            
            <div class="tkd-cities-grid">
                <?php foreach ($country_states as $state_data):
                    $state_name = $state_data->state;
                    $business_count = intval($state_data->count);
                    $state_url = home_url('/' . $category . '/' . $country . '/' . sanitize_title(strtolower($state_name)) . '/');

                    // Rated-only average for this state; the stat is skipped
                    // entirely when no listing has a rating yet.
                    $state_rating_data = isset($state_ratings[$state_name]) ? $state_ratings[$state_name] : null;
                    $state_rated_count = $state_rating_data ? intval($state_rating_data->rated_count) : 0;
                    $state_avg_rating = $state_rated_count > 0 ? number_format(floatval($state_rating_data->rated_avg), 1) : '';
                    $state_featured_count = intval($state_data->sponsored_count);
                ?>
                <div class="tkd-city-card">
                    <h3 class="tkd-city-name"><?php echo esc_html($state_name); ?></h3>

                    <div class="tkd-city-stats">
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($business_count) ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'businesses', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php if ($state_rated_count > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( $state_avg_rating ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'avg rating', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($state_featured_count > 0): ?>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($state_featured_count) ); ?></span>
                            <span class="tkd-city-stat-label"><?php esc_html_e( 'featured', 'turnkey-directories' ); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="tkd-city-actions">
                        <a href="<?php echo esc_url($state_url); ?>" target="_blank" rel="noopener noreferrer" class="tkd-city-explore-btn">
                            <i class="fas fa-arrow-right"></i>
                            <span><?php
                                /* translators: %s: business category. */
                                echo esc_html( sprintf( __( 'Explore %s', 'turnkey-directories' ), $category_clean ) );
                            ?></span>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <?php /* ENHANCED: Country Business Insights Section */ ?>
        <?php 
        // Get real insights data from database for country level
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Top states by average rating
        $top_rated_states = turnkeydir_cached_db_results($wpdb->prepare(
            "SELECT state, AVG(rating) as avg_rating, COUNT(*) as business_count
             FROM {$table_name} 
             WHERE business_niche = %s AND country = %s AND rating > 0
             GROUP BY state 
             HAVING business_count >= 3
             ORDER BY avg_rating DESC, business_count DESC 
             LIMIT 3",
            $category_db, $country_db
        ));
        
        // States with most reviews
        $most_reviewed_states = turnkeydir_cached_db_results($wpdb->prepare(
            "SELECT state, SUM(reviews) as total_reviews, COUNT(*) as business_count
             FROM {$table_name} 
             WHERE business_niche = %s AND country = %s AND reviews > 0
             GROUP BY state 
             HAVING business_count >= 3
             ORDER BY total_reviews DESC 
             LIMIT 3",
            $category_db, $country_db
        ));
        
        // Busiest states (most businesses)
        $busiest_states = turnkeydir_cached_db_results($wpdb->prepare(
            "SELECT state, COUNT(*) as business_count, AVG(rating) as avg_rating
             FROM {$table_name} 
             WHERE business_niche = %s AND country = %s
             GROUP BY state 
             ORDER BY business_count DESC 
             LIMIT 3",
            $category_db, $country_db
        ));
        
        if (!empty($top_rated_states) || !empty($most_reviewed_states) || !empty($busiest_states)):
        ?>
        <section class="tkd-insights-section">
            <div class="tkd-insights-container">
                <div class="tkd-section-header">
                    <h2 class="tkd-section-title">
                        <i class="fas fa-chart-line"></i>
                        <?php
                        /* translators: %s: country. */
                        echo esc_html( sprintf( __( '%s Business Insights', 'turnkey-directories' ), $country_display ) ); ?>

                    </h2>
                    <p class="tkd-section-subtitle">
                        <?php
                        /* translators: 1: business category (lower case), 2: country. */
                        echo esc_html( sprintf( __( 'Discover trends and patterns in %1$s businesses across %2$s', 'turnkey-directories' ), strtolower($category_clean), $country_display ) ); ?>
                    </p>
                </div>
                
                <div class="tkd-insights-grid">
                    <?php /* Top Rated States */ ?>
                    <?php if (!empty($top_rated_states)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-star tkd-insight-icon top-rated"></i>
                            <h3 class="tkd-insight-title"><?php esc_html_e( 'Highest Rated States', 'turnkey-directories' ); ?></h3>
                            <p class="tkd-insight-subtitle"><?php esc_html_e( 'States with the best average ratings', 'turnkey-directories' ); ?></p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($top_rated_states as $index => $state): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($state->state); ?></span>
                                    <span class="tkd-insight-value"><?php
                                        /* translators: %s: average star rating of the state. */
                                        echo esc_html( sprintf( __( '%s ★ avg', 'turnkey-directories' ), number_format($state->avg_rating, 1) ) );
                                    ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php /* Most Reviewed States */ ?>
                    <?php if (!empty($most_reviewed_states)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-comments tkd-insight-icon most-reviewed"></i>
                            <h3 class="tkd-insight-title"><?php esc_html_e( 'Most Customer Feedback', 'turnkey-directories' ); ?></h3>
                            <p class="tkd-insight-subtitle"><?php esc_html_e( 'States with highest review activity', 'turnkey-directories' ); ?></p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($most_reviewed_states as $index => $state): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($state->state); ?></span>
                                    <span class="tkd-insight-value"><?php
                                        /* translators: %s: total number of reviews in the state. */
                                        echo esc_html( sprintf( __( '%s reviews', 'turnkey-directories' ), number_format($state->total_reviews) ) );
                                    ?></span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php /* Business Density */ ?>
                    <?php if (!empty($busiest_states)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-building tkd-insight-icon business-density"></i>
                            <h3 class="tkd-insight-title"><?php esc_html_e( 'Business Hubs', 'turnkey-directories' ); ?></h3>
                            <p class="tkd-insight-subtitle"><?php
                                /* translators: %s: business category (lower case). */
                                echo esc_html( sprintf( __( 'States with most %s options', 'turnkey-directories' ), strtolower($category_clean) ) );
                            ?></p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($busiest_states as $index => $state): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($state->state); ?></span>
                                    <span class="tkd-insight-value"><?php
                                        /* translators: %s: number of businesses in the state. */
                                        echo esc_html( sprintf( __( '%s businesses', 'turnkey-directories' ), number_format($state->business_count) ) );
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
    
</main> <?php /* .tkd-city-page */ ?>

<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-country-template-2.css — see bin/extract-template-css.py. Enqueued globally. ?>
<?php // wp.org review: the page scripts (animateStatNumbers/animatePercentage/
      // copyPageUrl) were moved to the enqueued public/js/turnkeydir-dynamic-country.js. ?>

<?php
// Footer-navigation CSS with per-request accent interpolations. Captured
// via output buffering and attached to a src-less registered handle with
// wp_add_inline_style (no raw style tags); WordPress prints it via the
// late-styles queue in the footer, alongside the section it styles.
ob_start();
?>
/* Modern View All States & Social Sharing Section Styles */
.tkd-state-navigation-footer {
    text-align: center;
    margin: 2.5rem auto 2rem auto;
    max-width: 600px;
    padding-top: 2rem;
    border-top: 1px solid rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.1);
}

.tkd-view-all-states-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem 2rem;
    background: linear-gradient(135deg, 
        rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.08) 0%, 
        rgba(255, 255, 255, 0.95) 100%);
    color: var(--tkd-text-color) !important;
    text-decoration: none !important;
    border-radius: 12px;
    font-weight: 600;
    font-size: 0.95rem;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
    border: 1px solid rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.2);
}

.tkd-view-all-states-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.15);
    border-color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.35);
    background: linear-gradient(135deg, 
        rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.12) 0%, 
        rgba(255, 255, 255, 0.98) 100%);
}

.tkd-view-all-states-btn i {
    font-size: 1.1rem;
    color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.85);
}

.tkd-view-all-states-btn small {
    display: none;
}

.tkd-social-sharing-section {
    margin: 2rem auto 3rem auto;
    padding: 2rem 1.5rem;
    background: linear-gradient(135deg, 
        rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.06) 0%, 
        rgba(255, 255, 255, 0.95) 100%);
    backdrop-filter: none;
    border: 1px solid rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.15);
    border-radius: 16px;
    max-width: 900px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
}

.tkd-social-sharing-container {
    max-width: 100%;
    text-align: center;
}

.tkd-social-header {
    margin-bottom: 1.5rem;
}

.tkd-social-title {
    color: var(--tkd-text-color) !important;
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0 0 0.5rem 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
}

.tkd-social-title i {
    color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.85);
    font-size: 1.1rem;
}

.tkd-social-subtitle {
    color: rgba(<?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 0) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 1) ); ?>, <?php echo esc_attr( turnkeydir_esc_hex_rgb_component($text_color, 2) ); ?>, 0.7);
    font-size: 0.875rem;
    margin: 0;
    font-weight: 500;
}

.tkd-social-buttons {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-top: 1.5rem;
}

.tkd-social-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1.25rem;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.875rem;
    text-decoration: none !important;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    border: none;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
}

.tkd-social-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.tkd-social-btn i {
    font-size: 1rem;
}

.tkd-social-btn.facebook {
    background: #1877f2;
    color: white !important;
}

.tkd-social-btn.twitter {
    background: #1da1f2;
    color: white !important;
}

.tkd-social-btn.linkedin {
    background: #0077b5;
    color: white !important;
}

.tkd-social-btn.email {
    background: #6b7280;
    color: white !important;
}

.tkd-social-btn.copy,
.tkd-social-btn.share {
    background: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9);
    color: white !important;
}
<?php
$turnkeydir_country_footer_css = ob_get_clean();
wp_register_style('turnkeydir-country-footer-nav', false, array(), TURNKEYDIR_VERSION);
wp_enqueue_style('turnkeydir-country-footer-nav');
wp_add_inline_style('turnkeydir-country-footer-nav', $turnkeydir_country_footer_css);
?>

<?php /* View All States & Cities Button Section */ ?>
<div class="tkd-state-navigation-footer">
    <a href="<?php echo esc_url( home_url('/' . $category) ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-view-all-states-btn">
        <i class="fas fa-globe-americas"></i>
        <span><?php echo wp_strip_all_tags( __( 'View All States & Cities', 'turnkey-directories' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is stripped; esc_html() would change the literal "&" to "&amp;". ?></span>
    </a>
</div>

<?php /* Page Social Sharing Section */ ?>
<section class="tkd-social-sharing-section">
    <div class="tkd-social-sharing-container">
        <div class="tkd-social-header">
            <h3 class="tkd-social-title">
                <i class="fas fa-share-alt"></i>
                <?php esc_html_e( 'Share This Directory', 'turnkey-directories' ); ?>

            </h3>
            <p class="tkd-social-subtitle">
                <?php
                /* translators: 1: business category (lower case), 2: country. */
                echo esc_html( sprintf( __( 'Help others find quality %1$s in %2$s', 'turnkey-directories' ), strtolower($category_clean), $country_display ) ); ?>
            </p>
        </div>
        
        <div class="tkd-social-buttons">
            <a href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . urlencode(turnkeydir_canonical_url()) ); ?>" 
               target="_blank" 
               rel="noopener" 
               class="tkd-social-btn facebook">
                <i class="fab fa-facebook-f"></i>
                <span>Facebook</span>
            </a>
            
            <a href="<?php
                /* translators: Pre-filled tweet text. 1: business category (lower case), 2: country. */
                echo esc_url( 'https://twitter.com/intent/tweet?text=' . urlencode( sprintf( __( 'Found great %1$s in %2$s! Check out this directory:', 'turnkey-directories' ), strtolower($category_clean), $country_display ) ) . '&url=' . urlencode(turnkeydir_canonical_url()) ); ?>" 
               target="_blank" 
               rel="noopener" 
               class="tkd-social-btn twitter">
                <i class="fab fa-twitter"></i>
                <span>Twitter</span>
            </a>
            
            <a href="<?php echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . urlencode(turnkeydir_canonical_url()) ); ?>" 
               target="_blank" 
               rel="noopener" 
               class="tkd-social-btn linkedin">
                <i class="fab fa-linkedin-in"></i>
                <span>LinkedIn</span>
            </a>
            
            <a href="<?php
                echo esc_url( 'mailto:?subject=' . rawurlencode(
                    /* translators: Pre-filled email subject. 1: business category, 2: country. */
                    sprintf( __( 'Great %1$s Directory for %2$s', 'turnkey-directories' ), $category_clean, $country_display )
                ) . '&body=' . rawurlencode(
                    /* translators: Pre-filled email body. 1: business category (lower case), 2: country, 3: page URL. */
                    sprintf( __( 'I found this helpful directory of %1$s in %2$s. Check it out: %3$s', 'turnkey-directories' ), strtolower($category_clean), $country_display, turnkeydir_canonical_url() )
                ) ); ?>" 
               class="tkd-social-btn email">
                <i class="fas fa-envelope"></i>
                <span><?php esc_html_e( 'Email', 'turnkey-directories' ); ?></span>
            </a>
            
            <button class="tkd-social-btn copy"
                    data-tkd-copy-url="<?php echo esc_url(turnkeydir_canonical_url()); ?>">
                <i class="fas fa-copy"></i>
                <span><?php esc_html_e( 'Copy Link', 'turnkey-directories' ); ?></span>
            </button>
            
            <button class="tkd-social-btn share" 
                    style="display: none;">
                <i class="fas fa-share-alt"></i>
                <span><?php esc_html_e( 'Share', 'turnkey-directories' ); ?></span>
            </button>
        </div>
    </div>
</section>



<?php turnkeydir_get_footer(); ?>


<?php
}
turnkeydir_render_dynamic_country_template();
