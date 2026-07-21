<?php
/**
 * Dynamic Category Template - Global Business Directory Page
 * Shows all businesses in a specific category across all locations worldwide
 * 
 * Exactly matches the design and functionality of the country template
 * with category-specific adaptations
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_dynamic_category_template() {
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

// Clean up parameters for display and database queries
$category_clean = ucwords(str_replace('-', ' ', $category));
$category_db = str_replace('-', ' ', $category); // Database format

// Use cached statistics for better performance
$enhanced_stats = TURNKEYDIR_Performance_Cache::get_cached_category_stats($category);

// Extract individual stats for backward compatibility
$total_count = $enhanced_stats['total_businesses'] ?? 0;
$avg_rating = $enhanced_stats['avg_rating'] ?? 0;
$countries_count = $enhanced_stats['countries_count'] ?? 0;
$states_count = $enhanced_stats['states_count'] ?? 0;
$cities_count = $enhanced_stats['cities_count'] ?? 0;
$total_reviews = $enhanced_stats['total_reviews'] ?? 0;
$sponsored_count = $enhanced_stats['sponsored_count'] ?? 0;

// Generate dynamic SEO content using the new content generator
$page_title = TURNKEYDIR_SEO_Content_Generator::generate_dynamic_title($category, $enhanced_stats);
$meta_description = TURNKEYDIR_SEO_Content_Generator::generate_dynamic_description($category, $enhanced_stats);

// Pagination for main businesses - matching country page
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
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
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$search_term = isset($_GET['search']) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
// SECURITY FIX: Validate sort_by against allowed values
$allowed_sorts = array('sponsored', 'rating', 'reviews', 'name', 'newest', 'distance');
$sort_by = 'sponsored';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
if (isset($_GET['sort']) && in_array(sanitize_text_field( wp_unslash( $_GET['sort'] ) ), $allowed_sorts)) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
    $sort_by = sanitize_text_field( wp_unslash( $_GET['sort'] ) );
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$country_filter = isset($_GET['country']) ? sanitize_text_field( wp_unslash( $_GET['country'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$state_filter = isset($_GET['state']) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$city_filter = isset($_GET['city']) ? sanitize_text_field( wp_unslash( $_GET['city'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$user_lat = isset($_GET['user_lat']) ? floatval($_GET['user_lat']) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$user_lng = isset($_GET['user_lng']) ? floatval($_GET['user_lng']) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$open_now_filter = isset($_GET['open_now']) ? intval($_GET['open_now']) : 0; // PHASE 1: Open Now filter

// Get category-wide business data using cached method
$filter_params = array(
    'rating_filter' => $rating_filter,
    'search_term' => $search_term,
    'sort_by' => $sort_by,
    'country_filter' => $country_filter,
    'state_filter' => $state_filter,
    'city_filter' => $city_filter,
    'user_lat' => $user_lat,
    'user_lng' => $user_lng
);

$businesses = TURNKEYDIR_Performance_Cache::get_cached_category_businesses($category, $per_page, $offset, $filter_params);

// Get top rated businesses across entire category (showcase section)
$top_rated_businesses = TURNKEYDIR_Dynamic_Routing::get_category_businesses($category, 6, 0, array(
    'sort_by' => 'rating',
    'rating_filter' => 4.0 // Show 4.0+ star businesses in top rated showcase
));

// Get top 6 countries with highest business counts (matching states layout)
$category_countries = TURNKEYDIR_Dynamic_Routing::get_category_countries($category, 6);

// Get popular countries using cached method for better performance
$popular_countries = TURNKEYDIR_Performance_Cache::get_cached_popular_countries($category, 16);

// Reuse the already-cached stats from line 18 instead of redundant queries
$category_stats = $enhanced_stats;

// Use cached count for better performance
$total_count = TURNKEYDIR_Performance_Cache::get_cached_category_count($category, $filter_params);
$total_pages = ceil($total_count / $per_page);
$avg_rating = $category_stats['avg_rating'] ?? 0;
$countries_count = $category_stats['countries_count'] ?? 0;
$states_count = $category_stats['states_count'] ?? 0;
$cities_count = $category_stats['cities_count'] ?? 0;
$total_reviews = $category_stats['total_reviews'] ?? 0;
$sponsored_count = $category_stats['sponsored_count'] ?? 0;

// Format average rating
$avg_rating_formatted = $avg_rating ? number_format($avg_rating, 1) : '0.0';

// Dynamic accent colors based on category (matching country page)
$color_map = array(
    'plumber' => array(65, 105, 225),    // Royal blue
    'electrician' => array(255, 193, 7), // Amber
    'contractor' => array(76, 175, 80),  // Green
    'restaurant' => array(244, 67, 54),  // Red
    'dentist' => array(156, 39, 176),    // Purple
    'lawyer' => array(96, 125, 139),     // Blue grey
    'doctor' => array(0, 150, 136),      // Teal
    'mechanic' => array(255, 152, 0),    // Orange
);

$category_key = strtolower(str_replace(' ', '', $category));
$accent_color = isset($color_map[$category_key]) ? $color_map[$category_key] : array(63, 81, 181); // Default indigo
list($accent_r, $accent_g, $accent_b) = $accent_color;

// Generate title for display
$display_title = "Best " . $category_clean . " Worldwide";

// Set text color for theme compatibility
$text_color = '#2c3e50';

// Core rendering functions (same as country page)
/**
 * Highlight search terms in text
 */
function turnkeydir_highlight_search_terms($text, $search_term) {
    if (empty($search_term) || empty($text)) {
        return esc_html($text);
    }
    
    // Escape the text first
    $escaped_text = esc_html($text);
    
    // Split search term into words for better matching
    $search_words = preg_split('/\s+/', trim($search_term));
    $highlighted_text = $escaped_text;
    
    foreach ($search_words as $word) {
        if (strlen($word) < 2) continue; // Skip very short words
        
        // Create regex pattern (case insensitive, word boundaries)
        $pattern = '/\b(' . preg_quote($word, '/') . ')\b/i';
        
        // Replace matches with highlighted version
        $highlighted_text = preg_replace(
            $pattern,
            '<mark class="tkd-search-highlight">$1</mark>',
            $highlighted_text
        );
    }
    
    return $highlighted_text;
}

function turnkeydir_render_star_rating($rating, $show_number = true) {
    if ($rating <= 0) return '';
    
    $full_stars = floor($rating);
    $half_star = ($rating - $full_stars) >= 0.5;
    $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
    
    $output = '<div class="tkd-rating-display">';
    if ($show_number) {
        $output .= '<span class="tkd-rating-number">' . number_format($rating, 1) . '</span>';
    }
    $output .= '<div class="tkd-stars">';
    
    for ($i = 0; $i < $full_stars; $i++) {
        $output .= '<span class="tkd-star tkd-star-full">★</span>';
    }
    
    if ($half_star) {
        $output .= '<span class="tkd-star tkd-star-half">☆</span>';
    }
    
    for ($i = 0; $i < $empty_stars; $i++) {
        $output .= '<span class="tkd-star tkd-star-empty">☆</span>';
    }
    
    $output .= '</div></div>';
    return $output;
}

// PHASE 1: Business Hours Parser - Check if business is currently open
function turnkeydir_parse_business_hours_status($business_hours_string) {
    if (empty($business_hours_string)) {
        return array('is_open' => null, 'closes_at' => '', 'opens_at' => '');
    }
    
    // Get current day and time
    $current_day = gmdate('l'); // Monday, Tuesday, etc.
    $current_time = strtotime(gmdate('H:i')); // Current time in seconds
    
    // Parse hours - format: "Mon-Fri: 8:00 AM - 6:00 PM\nSat: 9:00 AM - 3:00 PM"
    $hours_lines = explode("\n", $business_hours_string);
    
    foreach ($hours_lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;
        
        // Check if line contains day range or specific day
        if (stripos($line, 'closed') !== false || stripos($line, 'emergency') !== false) {
            continue; // Skip closed days
        }
        
        // Try to match "Mon-Fri:" or "Monday-Friday:" or "Mon:" patterns
        if (preg_match('/^([A-Za-z]{3}(?:-[A-Za-z]{3})?):?\s*(.+)$/i', $line, $matches)) {
            $day_part = $matches[1];
            $time_part = $matches[2];
            
            // Check if current day matches
            $day_matches = false;
            
            // Handle day ranges (Mon-Fri)
            if (strpos($day_part, '-') !== false) {
                list($start_day, $end_day) = explode('-', $day_part);
                $days_of_week = array('Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6, 'Sun' => 7);
                $current_day_num = gmdate('N'); // 1 (Monday) through 7 (Sunday)
                
                $start_abbr = ucfirst(strtolower(substr($start_day, 0, 3)));
                $end_abbr = ucfirst(strtolower(substr($end_day, 0, 3)));
                
                if (isset($days_of_week[$start_abbr]) && isset($days_of_week[$end_abbr])) {
                    if ($current_day_num >= $days_of_week[$start_abbr] && $current_day_num <= $days_of_week[$end_abbr]) {
                        $day_matches = true;
                    }
                }
            } else {
                // Single day
                $current_day_abbr = substr($current_day, 0, 3);
                if (stripos($day_part, $current_day_abbr) !== false) {
                    $day_matches = true;
                }
            }
            
            if ($day_matches) {
                // Parse time range: "8:00 AM - 6:00 PM"
                if (preg_match('/(\d{1,2}:\d{2}\s*(?:AM|PM|am|pm)?)\s*-\s*(\d{1,2}:\d{2}\s*(?:AM|PM|am|pm)?)/i', $time_part, $time_matches)) {
                    $open_time = strtotime($time_matches[1]);
                    $close_time = strtotime($time_matches[2]);
                    
                    $is_open = ($current_time >= $open_time && $current_time < $close_time);
                    
                    return array(
                        'is_open' => $is_open,
                        'closes_at' => gmdate('g:i A', $close_time),
                        'opens_at' => gmdate('g:i A', $open_time)
                    );
                }
            }
        }
    }
    
    // Default: unknown status
    return array('is_open' => null, 'closes_at' => '', 'opens_at' => '');
}

// Page stylesheet + the per-request dynamic CSS (accent variables + base
// theme-compatibility rules), attached via wp_add_inline_style so nothing
// is echoed as a raw style tag. Runs before turnkeydir_get_header(), so both print
// in wp_head.
wp_enqueue_style('turnkeydir-category-page', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-category-page.css', array(), TURNKEYDIR_VERSION);
$turnkeydir_cat_dynamic_css = sprintf(
    'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;margin:0}' . "\n"
    . '.tkd-category-page{min-height:100vh}' . "\n"
    . '.tkd-breadcrumb{background:rgba(255,255,255,0.05);border-radius:12px;padding:1rem 1.5rem;margin-bottom:2rem}' . "\n"
    . '.tkd-hero-header h1{font-size:2.5rem;font-weight:700;margin:0 0 1rem 0;text-align:center}' . "\n"
    . ':root{--accent-color:rgb(%1$d, %2$d, %3$d);--accent-light:rgba(%1$d, %2$d, %3$d, 0.1);--accent-medium:rgba(%1$d, %2$d, %3$d, 0.2);'
    . '--glass-bg:rgba(255, 255, 255, 0.1);--glass-border:rgba(255, 255, 255, 0.2);--text-primary:#2c3e50;--text-secondary:#5a6c7d;'
    . '--shadow-light:rgba(0, 0, 0, 0.1);--shadow-medium:rgba(0, 0, 0, 0.15);--shadow-heavy:rgba(0, 0, 0, 0.25);'
    . '--tkd-cat-accent-r:%1$d;--tkd-cat-accent-g:%2$d;--tkd-cat-accent-b:%3$d;'
    . '--tkd-cat-text-color:%4$s;--tkd-cat-text-r:%5$s;--tkd-cat-text-g:%6$s;--tkd-cat-text-b:%7$s;}',
    (int) $accent_r,
    (int) $accent_g,
    (int) $accent_b,
    esc_attr($text_color),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 0)),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 1)),
    esc_attr(turnkeydir_esc_hex_rgb_component($text_color, 2))
);
wp_add_inline_style('turnkeydir-category-page', $turnkeydir_cat_dynamic_css);

turnkeydir_get_header(); ?>

<!-- Enhanced Structured Data for Category Page -->
<?php
// Generate the FAQ entries first — the schema block below embeds them, and
// the visible FAQ section further down reuses the same array. (Previously the
// variable was only assigned at the FAQ section, so the FAQPage schema never
// rendered and PHP warned about an undefined variable on every page view.)
$category_faqs = TURNKEYDIR_SEO_Content_Generator::generate_faq_section($category, $enhanced_stats);

// Generate comprehensive schema markup using the SEO content generator
$comprehensive_schemas = TURNKEYDIR_SEO_Content_Generator::generate_comprehensive_schema($category, $enhanced_stats, $category_faqs);

// Output each schema type
foreach ($comprehensive_schemas as $schema_type => $schema_data):
?>
<script type="application/ld+json">
<?php echo wp_json_encode($schema_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
</script>
<?php endforeach; ?>

<!-- Enhanced SEO Meta Tags -->
<title><?php echo esc_html($page_title); ?></title>
<meta name="description" content="<?php echo esc_attr($meta_description); ?>">
<meta property="og:title" content="<?php echo esc_attr($page_title); ?>">
<meta property="og:description" content="<?php echo esc_attr($meta_description); ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?php echo esc_url(home_url(turnkeydir_request_uri())); ?>">

<body <?php body_class('tkd-category-page'); ?>>

    <div class="tkd-container">
        
        <!-- Enhanced Breadcrumb Navigation -->
        <nav class="tkd-breadcrumb" aria-label="Breadcrumb">
            <ol>
                <li><a href="<?php echo esc_url( home_url('/') ); ?>">Home</a></li>
                <li><span>›</span></li>
                <li><span><?php echo esc_html($category_clean); ?></span></li>
            </ol>
        </nav>
        
        <!-- Enhanced Hero Header Section -->
        <header class="tkd-hero-header">
            <h1><?php echo esc_html($display_title); ?></h1>
        
            <p class="tkd-hero-subtitle">
            Discover <?php echo esc_html( number_format($total_count) ); ?> top-rated <?php echo esc_html( strtolower($category_clean) ); ?> businesses 
            across <?php echo esc_html( number_format($countries_count) ); ?> countries with an average rating of <?php echo esc_html( $avg_rating_formatted ); ?> stars.
        </p>
        
            <!-- Category-wide Statistics Cards with Icons -->
            <div class="tkd-hero-stats">
            <div class="tkd-stat-item">
                    <i class="fas fa-building tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                <span class="tkd-stat-number"><?php echo esc_html( number_format($total_count) ); ?></span>
                        Total Businesses
                    </span>
        </div>
        
                <div class="tkd-stat-item">
                    <i class="fas fa-star tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( $avg_rating_formatted ); ?></span>
                        Average Rating
                    </span>
    </div>
    
                <div class="tkd-stat-item">
                    <i class="fas fa-comments tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($total_reviews) ); ?></span>
                        Total Reviews
                    </span>
                </div>
                
                <div class="tkd-stat-item">
                    <i class="fas fa-globe tkd-stat-icon"></i>
                    <span class="tkd-stat-text">
                        <span class="tkd-stat-number"><?php echo esc_html( number_format($countries_count) ); ?></span>
                        Countries
                    </span>
                </div>
            </div>
        </header>
        
        <!-- Enhanced Search and Filter Section -->
        <section class="tkd-search-section">
            <div class="tkd-search-container">
                <div class="tkd-section-header">
                    <h2 class="tkd-section-title">
                        <i class="fas fa-search" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9); margin-right: 0.5rem;"></i>
                        Find <?php echo esc_html($category_clean); ?> Services
                    </h2>
                    <p class="tkd-section-subtitle">
                        Search and filter through <?php echo esc_html( number_format($total_count) ); ?> <?php echo esc_html(strtolower($category_clean)); ?> businesses worldwide
                    </p>
                </div>
                
                <div class="tkd-search-form-container">
                    <form class="tkd-search-form" id="tkd-search-form" method="GET" role="search" aria-label="Search <?php echo esc_attr($category_clean); ?> businesses">
                        <div class="tkd-search-row-primary">
                            <!-- Main Search Input -->
                            <div class="tkd-search-input-group">
                                <label for="tkd-search-input" class="tkd-sr-only">Search <?php echo esc_attr($category_clean); ?> businesses</label>
                                <i class="fas fa-search tkd-search-icon" aria-hidden="true"></i>
                                <input type="text" 
                                       name="search" 
                                       id="tkd-search-input"
                                       placeholder="Search business names, descriptions, services..." 
                                       value="<?php echo esc_attr($search_term); ?>"
                                       class="tkd-search-input" 
                                       autocomplete="off"
                                       aria-label="Search input"
                                       aria-describedby="tkd-search-description"
                                       inputmode="search"
                                       enterkeyhint="search">
                                <span id="tkd-search-description" class="tkd-sr-only">Search suggestions will appear as you type. Use arrow keys to navigate and Enter to select.</span>
                                <div id="tkd-search-suggestions" class="tkd-search-suggestions" style="display: none;" role="listbox" aria-label="Search suggestions"></div>
                            </div>
                            
                            <!-- Near Me Button -->
                            <button type="button" id="tkd-near-me-btn" class="tkd-near-me-btn" 
                                    title="Find businesses near me"
                                    aria-label="Find businesses near your current location">
                                <i class="fas fa-location-arrow" aria-hidden="true"></i>
                                <span>Near Me</span>
                            </button>
                        </div>
                        
                        <div class="tkd-search-row-secondary">
                            <!-- Location Filters -->
                            <div class="tkd-filter-group">
                                <label for="tkd-country-filter" class="tkd-filter-label">
                                    <i class="fas fa-globe"></i> Country
                                </label>
                                <select name="country" id="tkd-country-filter" class="tkd-filter-select">
                                    <option value="">All Countries</option>
                                    <?php 
                                    $available_countries = TURNKEYDIR_Dynamic_Routing::get_available_countries();
                                    foreach ($available_countries as $country): 
                                        $selected = ($country_filter === $country) ? 'selected' : '';
                                    ?>
                                        <option value="<?php echo esc_attr($country); ?>" <?php echo esc_html( $selected ); ?>>
                                            <?php echo esc_html($country); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="tkd-filter-group">
                                <label for="tkd-state-filter" class="tkd-filter-label">
                                    <i class="fas fa-map"></i> State/Region
                                </label>
                                <select name="state" id="tkd-state-filter" class="tkd-filter-select"
                                        <?php if (empty($country_filter)): ?>disabled aria-disabled="true"<?php endif; ?>
                                        aria-describedby="<?php echo esc_attr( empty($country_filter) ? 'tkd-state-help' : '' ); ?>">
                                    <?php if (empty($country_filter)): ?>
                                        <option value="">Select Country First</option>
                                    <?php else: ?>
                                        <option value="">All States/Regions</option>
                                        <?php if (!empty($state_filter)): ?>
                                            <option value="<?php echo esc_attr($state_filter); ?>" selected><?php echo esc_html($state_filter); ?></option>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </select>
                                <?php if (empty($country_filter)): ?>
                                    <span id="tkd-state-help" class="tkd-sr-only">Please select a country first to enable state selection</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="tkd-filter-group">
                                <label for="tkd-city-filter" class="tkd-filter-label">
                                    <i class="fas fa-city"></i> City
                                </label>
                                <select name="city" id="tkd-city-filter" class="tkd-filter-select"
                                        <?php if (empty($state_filter)): ?>disabled aria-disabled="true"<?php endif; ?>
                                        aria-describedby="<?php echo esc_attr( empty($state_filter) ? 'tkd-city-help' : '' ); ?>">
                                    <?php if (empty($state_filter)): ?>
                                        <option value="">Select State First</option>
                                    <?php else: ?>
                                        <option value="">All Cities</option>
                                        <?php if (!empty($city_filter)): ?>
                                            <option value="<?php echo esc_attr($city_filter); ?>" selected><?php echo esc_html($city_filter); ?></option>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </select>
                                <?php if (empty($state_filter)): ?>
                                    <span id="tkd-city-help" class="tkd-sr-only">Please select a state first to enable city selection</span>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Rating Filter -->
                            <div class="tkd-filter-group">
                                <label for="tkd-rating-filter" class="tkd-filter-label">
                                    <i class="fas fa-star"></i> Min Rating
                                </label>
                                <select name="rating" id="tkd-rating-filter" class="tkd-filter-select">
                                    <option value="">Any Rating</option>
                                    <option value="4.5" <?php echo esc_attr( ($rating_filter == 4.5) ? 'selected' : '' ); ?>>4.5+ Stars</option>
                                    <option value="4.0" <?php echo esc_attr( ($rating_filter == 4.0) ? 'selected' : '' ); ?>>4.0+ Stars</option>
                                    <option value="3.5" <?php echo esc_attr( ($rating_filter == 3.5) ? 'selected' : '' ); ?>>3.5+ Stars</option>
                                    <option value="3.0" <?php echo esc_attr( ($rating_filter == 3.0) ? 'selected' : '' ); ?>>3.0+ Stars</option>
                                </select>
                            </div>
                            
                            <!-- PHASE 1: Open Now Filter -->
                            <div class="tkd-filter-group">
                                <label for="tkd-open-now-filter" class="tkd-filter-label">
                                    <i class="fas fa-clock"></i> Availability
                                </label>
                                <select name="open_now" id="tkd-open-now-filter" class="tkd-filter-select">
                                    <option value="0" <?php echo esc_attr( ($open_now_filter == 0) ? 'selected' : '' ); ?>>Any Time</option>
                                    <option value="1" <?php echo esc_attr( ($open_now_filter == 1) ? 'selected' : '' ); ?>>Open Now</option>
                                </select>
                            </div>
                            
                            <!-- Sort Options -->
                            <div class="tkd-filter-group">
                                <label for="tkd-sort-filter" class="tkd-filter-label">
                                    <i class="fas fa-sort"></i> Sort By
                                </label>
                                <select name="sort" id="tkd-sort-filter" class="tkd-filter-select">
                                    <option value="sponsored" <?php echo esc_attr( ($sort_by === 'sponsored') ? 'selected' : '' ); ?>>Sponsored First</option>
                                    <option value="rating" <?php echo esc_attr( ($sort_by === 'rating') ? 'selected' : '' ); ?>>Highest Rated</option>
                                    <option value="reviews" <?php echo esc_attr( ($sort_by === 'reviews') ? 'selected' : '' ); ?>>Most Reviews</option>
                                    <option value="distance" <?php echo esc_attr( ($sort_by === 'distance') ? 'selected' : '' ); ?> style="display: none;" id="tkd-distance-sort">Nearest to Me</option>
                                    <option value="name" <?php echo esc_attr( ($sort_by === 'name') ? 'selected' : '' ); ?>>Name A-Z</option>
                                    <option value="newest" <?php echo esc_attr( ($sort_by === 'newest') ? 'selected' : '' ); ?>>Newest First</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="tkd-search-actions">
                            <button type="submit" class="tkd-search-btn" aria-label="Submit search">
                                <i class="fas fa-search" aria-hidden="true"></i>
                                Search <?php echo esc_html($category_clean); ?>
                            </button>
                            <button type="button" id="tkd-clear-filters" class="tkd-clear-btn" aria-label="Clear all search filters">
                                <i class="fas fa-times" aria-hidden="true"></i>
                                Clear Filters
                            </button>
                        </div>
                        
                        <!-- Active Filters Display -->
                        <?php if ($rating_filter > 0 || !empty($search_term) || !empty($country_filter) || !empty($state_filter) || !empty($city_filter) || ($user_lat && $user_lng) || $open_now_filter): ?>
                        <div class="tkd-active-filters">
                            <span class="tkd-active-filters-label">Active Filters:</span>
                            <?php if (!empty($search_term)): ?>
                                <span class="tkd-filter-tag">
                                    Search: "<?php echo esc_html($search_term); ?>"
                                    <a href="<?php echo esc_url(remove_query_arg('search')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($country_filter)): ?>
                                <span class="tkd-filter-tag">
                                    Country: <?php echo esc_html($country_filter); ?>
                                    <a href="<?php echo esc_url(remove_query_arg('country')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($state_filter)): ?>
                                <span class="tkd-filter-tag">
                                    State: <?php echo esc_html($state_filter); ?>
                                    <a href="<?php echo esc_url(remove_query_arg('state')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($city_filter)): ?>
                                <span class="tkd-filter-tag">
                                    City: <?php echo esc_html($city_filter); ?>
                                    <a href="<?php echo esc_url(remove_query_arg('city')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($user_lat && $user_lng): ?>
                                <span class="tkd-filter-tag">
                                    <i class="fas fa-location-arrow"></i> Near Me
                                    <a href="<?php echo esc_url(remove_query_arg(array('user_lat', 'user_lng', 'sort'))); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($rating_filter > 0): ?>
                                <span class="tkd-filter-tag">
                                    Rating: <?php echo esc_html($rating_filter); ?>+ Stars
                                    <a href="<?php echo esc_url(remove_query_arg('rating')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($open_now_filter): ?>
                                <span class="tkd-filter-tag">
                                    <i class="fas fa-clock"></i> Open Now
                                    <a href="<?php echo esc_url(remove_query_arg('open_now')); ?>" class="tkd-remove-filter">×</a>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </section>
        
        <!-- Search Results Section -->
        <?php if (!empty($search_term) || $rating_filter > 0 || !empty($country_filter) || !empty($state_filter) || !empty($city_filter) || ($user_lat && $user_lng)): ?>
        <section class="tkd-search-results-section" aria-label="Search results">
            <div class="tkd-search-results-header">
                <h3 class="tkd-search-results-title">
                    Search Results: <?php echo esc_html( number_format($total_count) ); ?> 
                    <?php echo esc_html(strtolower($category_clean)); ?> businesses found
                </h3>
                <div id="tkd-results-announcement" class="tkd-sr-only" role="status" aria-live="polite" aria-atomic="true">
                    <?php echo esc_html( number_format($total_count) ); ?> results found
                </div>
                <div class="tkd-results-summary">
                    <?php if (!empty($search_term)): ?>
                        <span>for "<strong><?php echo esc_html($search_term); ?></strong>"</span>
                    <?php endif; ?>
                    <?php if (!empty($city_filter)): ?>
                        <span>in <strong><?php echo esc_html($city_filter); ?><?php echo esc_html( !empty($state_filter) ? ', ' . $state_filter : '' ); ?></strong></span>
                    <?php elseif (!empty($state_filter)): ?>
                        <span>in <strong><?php echo esc_html($state_filter); ?></strong></span>
                    <?php elseif (!empty($country_filter)): ?>
                        <span>in <strong><?php echo esc_html($country_filter); ?></strong></span>
                    <?php endif; ?>
                    <?php if ($user_lat && $user_lng): ?>
                        <span><strong>near your location</strong></span>
                    <?php endif; ?>
                    <?php if ($rating_filter > 0): ?>
                        <span>with <strong><?php echo esc_html($rating_filter); ?>+ stars</strong></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Search Results Grid with Lazy Loading -->
            <div class="tkd-search-results-grid" id="tkd-search-results" role="list" aria-label="Business listings">
                <?php if (!empty($businesses)): ?>
                    <?php foreach ($businesses as $index => $business): ?>
                        <?php 
                        // Load first 6 cards immediately, lazy load the rest
                        $is_immediate = $index < 6;
                        ?>
                        <div class="tkd-business-card" 
                             data-lazy="<?php echo esc_attr( $is_immediate ? 'false' : 'true' ); ?>"
                             data-business-id="<?php echo esc_attr($business->id); ?>"
                             data-business-slug="<?php echo esc_attr($business->slug); ?>"
                             data-initial="true"
                             role="listitem"
                             aria-label="<?php echo esc_attr($business->business_name); ?>">
                            
                            <?php if ($is_immediate): ?>
                                <!-- Immediate load content -->
                                <?php 
                                // PHASE 1: Parse business hours for open/closed status
                                // Try multiple possible field names for business hours
                                $business_hours_data = $business->business_hours ?? $business->working_hours ?? $business->business_working_hours ?? '';
                                
                                $hours_status = turnkeydir_parse_business_hours_status($business_hours_data);
                                $is_open = $hours_status['is_open'];
                                $closes_at = $hours_status['closes_at'];
                                ?>
                                
                                <div class="tkd-business-card-header">
                                    <h4 class="tkd-business-name">
                                        <a href="<?php echo esc_url(TURNKEYDIR_Listing::get_listing_permalink($business)); ?>" 
                                           target="_blank" 
                                           rel="noopener">
                                            <?php
                                            // turnkeydir_highlight_search_terms() esc_html()s the text itself and only
                                            // adds <mark> wrappers, so allow exactly that tag through.
                                            echo wp_kses( turnkeydir_highlight_search_terms($business->business_name, $search_term), array( 'mark' => array( 'class' => array() ) ) );
                                            ?>
                                        </a>
                                        <?php if ($business->sponsored): ?>
                                            <span class="tkd-sponsored-badge">Sponsored</span>
                                        <?php endif; ?>
                                        <?php if (!empty($business->claimed)): ?>
                                            <span class="tkd-claimed-badge">Claimed</span>
                                        <?php endif; ?>
                                        
                                        <?php /* PHASE 1: Open/Closed Status Badge */ ?>
                                        <?php if ($is_open !== null): ?>
                                            <span class="tkd-status-badge <?php echo esc_attr( $is_open ? 'tkd-status-open' : 'tkd-status-closed' ); ?>">
                                                <?php if ($is_open): ?>
                                                    <i class="fas fa-check-circle"></i> Open
                                                <?php else: ?>
                                                    <i class="fas fa-times-circle"></i> Closed
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                    </h4>
                                    <?php if ($business->rating > 0): ?>
                                        <div class="tkd-business-rating">
                                            <?php
                                            // turnkeydir_render_star_rating() emits only class-carrying <div>/<span>
                                            // wrappers around text glyphs; allow exactly those tags.
                                            echo wp_kses( turnkeydir_render_star_rating($business->rating), array(
                                                'div'  => array( 'class' => array() ),
                                                'span' => array( 'class' => array() ),
                                            ) );
                                            ?>
                                            <?php if ($business->reviews > 0): ?>
                                                <span class="tkd-review-count">(<?php echo esc_html( number_format($business->reviews) ); ?> reviews)</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="tkd-business-location">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <span><?php echo esc_html($business->city . ', ' . $business->state . ', ' . $business->country); ?></span>
                                    
                                    <?php /* PHASE 1: Distance Display - Already exists, just enhanced */ ?>
                                    <?php if (isset($business->distance) && $business->distance > 0): ?>
                                        <span class="tkd-business-distance">
                                            <i class="fas fa-route"></i>
                                            <?php echo esc_html( round($business->distance, 1) ); ?> km away
                                        </span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php /* PHASE 1: Click-to-Call Phone */ ?>
                                <?php if (!empty($business->phone)): ?>
                                    <div class="tkd-business-phone">
                                        <i class="fas fa-phone"></i>
                                        <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $business->phone)); ?>" class="tkd-phone-link">
                                            <?php echo esc_html($business->phone); ?>
                                        </a>
                                    </div>
                                <?php endif; ?>
                                
                                <?php /* PHASE 1: Show closing time if open */ ?>
                                <?php if ($is_open && !empty($closes_at)): ?>
                                    <div class="tkd-business-hours-info">
                                        <i class="fas fa-clock"></i>
                                        <span>Closes at <?php echo esc_html($closes_at); ?></span>
                                    </div>
                                <?php endif; ?>
                                
                                <p class="tkd-business-description">
                                    <?php 
                                        $description = $business->about;
                                        if (empty($description)) {
                                            $description = "No description has been added for this business yet.";
                                        }
                                        $trimmed_description = wp_trim_words($description, 20);
                                        // The highlighter esc_html()s the description text; only its
                                        // <mark> wrappers are legitimate markup here.
                                        echo wp_kses( turnkeydir_highlight_search_terms($trimmed_description, $search_term), array( 'mark' => array( 'class' => array() ) ) );
                                    ?>
                                </p>
                                
                                <div class="tkd-business-actions">
                                    <a href="<?php echo esc_url(TURNKEYDIR_Listing::get_listing_permalink($business)); ?>" 
                                       target="_blank" 
                                       rel="noopener"
                                       class="tkd-view-business-btn">
                                        <i class="fas fa-eye"></i>
                                        View Details
                                    </a>
                                </div>
                            <?php else: ?>
                                <!-- Lazy load placeholder -->
                                <div class="tkd-skeleton-loader">
                                    <div class="tkd-skeleton-line tkd-skeleton-title"></div>
                                    <div class="tkd-skeleton-line tkd-skeleton-subtitle"></div>
                                    <div class="tkd-skeleton-line tkd-skeleton-text"></div>
                                    <div class="tkd-skeleton-line tkd-skeleton-text short"></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="tkd-no-results">
                        <i class="fas fa-search"></i>
                        <h3>No businesses found</h3>
                        <p>Try adjusting your search criteria or clearing some filters.</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Pagination for Search Results -->
            <?php if ($total_pages > 1): ?>
                <div class="tkd-pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo esc_url(add_query_arg('page', $page - 1)); ?>" class="tkd-pagination-btn tkd-pagination-prev">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    <?php endif; ?>
                    
                    <span class="tkd-pagination-info">
                        Page <?php echo esc_html( $page ); ?> of <?php echo esc_html( $total_pages ); ?>
                    </span>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo esc_url(add_query_arg('page', $page + 1)); ?>" class="tkd-pagination-btn tkd-pagination-next">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        
        <!-- Popular Countries Section - Main Focus for Category Pages -->
        <?php if (!empty($category_countries)): ?>
        <section class="tkd-cities-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-map-marked-alt" style="color: rgba(255, 215, 0, 0.9); margin-right: 0.5rem;"></i>
                    Popular Countries
                </h2>
                <p class="tkd-section-subtitle">
                    Explore <?php echo esc_html(strtolower($category_clean)); ?> services in major countries worldwide
                </p>
            </div>
            
            <div class="tkd-cities-grid">
                <?php foreach ($category_countries as $country_data): 
                    $country_name = $country_data->country;
                    $business_count = intval($country_data->count);
                    $country_url = home_url('/' . $category . '/' . sanitize_title(strtolower($country_name)) . '/');
                    
                    // Use actual average rating for country
                    $country_avg_rating = number_format($country_data->avg_rating, 1);
                    $featured_count = intval($country_data->sponsored_count);
                ?>
                <div class="tkd-city-card">
                    <h3 class="tkd-city-name"><?php echo esc_html($country_name); ?></h3>
                    
                    <div class="tkd-city-stats">
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( number_format($business_count) ); ?></span>
                            <span class="tkd-city-stat-label">businesses</span>
                        </div>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( $country_avg_rating ); ?></span>
                            <span class="tkd-city-stat-label">avg rating</span>
                        </div>
                        <div class="tkd-city-stat">
                            <span class="tkd-city-stat-number"><?php echo esc_html( $featured_count ); ?></span>
                            <span class="tkd-city-stat-label">featured</span>
                        </div>
                    </div>
                    
                    <div class="tkd-city-actions">
                        <a href="<?php echo esc_url($country_url); ?>" target="_blank" rel="noopener noreferrer" class="tkd-city-explore-btn">
                            <i class="fas fa-arrow-right"></i>
                            <span>Explore <?php echo esc_html($category_clean); ?></span>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <!-- ENHANCED: Global Business Insights Section -->
        <?php 
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $insights_cache_key = 'turnkeydir_insights_' . md5($category_db);
        $cached_insights = get_transient($insights_cache_key);
        
        if ($cached_insights !== false) {
            $top_rated_countries = $cached_insights['top_rated'];
            $most_reviewed_countries = $cached_insights['most_reviewed'];
            $busiest_countries = $cached_insights['busiest'];
        } else {
            $top_rated_countries = $wpdb->get_results($wpdb->prepare(
                "SELECT country, AVG(rating) as avg_rating, COUNT(*) as business_count
                 FROM {$table_name} 
                 WHERE business_niche = %s AND rating > 0
                 GROUP BY country 
                 HAVING business_count >= 3
                 ORDER BY avg_rating DESC, business_count DESC 
                 LIMIT 3",
                $category_db
            ));
            
            $most_reviewed_countries = $wpdb->get_results($wpdb->prepare(
                "SELECT country, SUM(reviews) as total_reviews, COUNT(*) as business_count
                 FROM {$table_name} 
                 WHERE business_niche = %s AND reviews > 0
                 GROUP BY country 
                 HAVING business_count >= 3
                 ORDER BY total_reviews DESC 
                 LIMIT 3",
                $category_db
            ));
            
            $busiest_countries = $wpdb->get_results($wpdb->prepare(
                "SELECT country, COUNT(*) as business_count, AVG(rating) as avg_rating
                 FROM {$table_name} 
                 WHERE business_niche = %s
                 GROUP BY country 
                 ORDER BY business_count DESC 
                 LIMIT 3",
                $category_db
            ));
            
            set_transient($insights_cache_key, array(
                'top_rated' => $top_rated_countries,
                'most_reviewed' => $most_reviewed_countries,
                'busiest' => $busiest_countries,
            ), 3600);
        }
        
        if (!empty($top_rated_countries) || !empty($most_reviewed_countries) || !empty($busiest_countries)):
        ?>
        <section class="tkd-insights-section">
            <div class="tkd-insights-container">
                <div class="tkd-section-header">
                    <h2 class="tkd-section-title">
                        <i class="fas fa-chart-line"></i>
                        Global Business Insights
                    </h2>
                    <p class="tkd-section-subtitle">
                        Discover trends and patterns in <?php echo esc_html(strtolower($category_clean)); ?> businesses worldwide
                    </p>
                </div>
                
                <div class="tkd-insights-grid">
                    <!-- Top Rated Countries -->
                    <?php if (!empty($top_rated_countries)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-star tkd-insight-icon top-rated"></i>
                            <h3 class="tkd-insight-title">Highest Rated Countries</h3>
                            <p class="tkd-insight-subtitle">Countries with the best average ratings</p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($top_rated_countries as $index => $country): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($country->country); ?></span>
                                    <span class="tkd-insight-value"><?php echo esc_html( number_format($country->avg_rating, 1) ); ?> ★ avg</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Most Reviewed Countries -->
                    <?php if (!empty($most_reviewed_countries)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-comments tkd-insight-icon most-reviewed"></i>
                            <h3 class="tkd-insight-title">Most Customer Feedback</h3>
                            <p class="tkd-insight-subtitle">Countries with highest review activity</p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($most_reviewed_countries as $index => $country): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($country->country); ?></span>
                                    <span class="tkd-insight-value"><?php echo esc_html( number_format($country->total_reviews) ); ?> reviews</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Business Hubs -->
                    <?php if (!empty($busiest_countries)): ?>
                    <div class="tkd-insight-card">
                        <div class="tkd-insight-header">
                            <i class="fas fa-building tkd-insight-icon business-hubs"></i>
                            <h3 class="tkd-insight-title">Business Hubs</h3>
                            <p class="tkd-insight-subtitle">Countries with most <?php echo esc_html(strtolower($category_clean)); ?> options</p>
                        </div>
                        <div class="tkd-insight-content">
                            <?php foreach ($busiest_countries as $index => $country): ?>
                            <div class="tkd-insight-item">
                                <span class="tkd-insight-rank"><?php echo esc_html( $index + 1 ); ?></span>
                                <div class="tkd-insight-details">
                                    <span class="tkd-insight-name"><?php echo esc_html($country->country); ?></span>
                                    <span class="tkd-insight-value"><?php echo esc_html( number_format($country->business_count) ); ?> businesses</span>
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
        
        <!-- Auto-Generated FAQ Section ($category_faqs is built before the schema block above) -->
        <?php if (!empty($category_faqs)): ?>
        <section class="tkd-faq-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-question-circle" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9); margin-right: 0.5rem;"></i>
                    Frequently Asked Questions
                </h2>
                <p class="tkd-section-subtitle">
                    Get answers to common questions about <?php echo esc_html(strtolower($category_clean)); ?> services
                </p>
            </div>
            
            <div class="tkd-faq-container">
                <?php foreach ($category_faqs as $index => $faq): ?>
                <div class="tkd-faq-item" data-faq="<?php echo esc_attr( $index ); ?>">
                    <div class="tkd-faq-question" role="button" tabindex="0">
                        <h3><?php echo esc_html($faq['question']); ?></h3>
                        <i class="fas fa-chevron-down tkd-faq-toggle"></i>
                    </div>
                    <div class="tkd-faq-answer">
                        <p><?php echo esc_html($faq['answer']); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <!-- Statistical Insights Section -->
        <?php 
        $statistical_insights = TURNKEYDIR_SEO_Content_Generator::generate_statistical_insights($category, $enhanced_stats);
        if (!empty($statistical_insights)): 
        ?>
        <section class="tkd-statistics-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-chart-bar" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9); margin-right: 0.5rem;"></i>
                    Directory Statistics
                </h2>
                <p class="tkd-section-subtitle">
                    A summary of the <?php echo esc_html(strtolower($category_clean)); ?> listings in this directory
                </p>
            </div>
            
            <div class="tkd-statistics-grid">
                <?php foreach ($statistical_insights as $insight): ?>
                <div class="tkd-statistic-card">
                    <h3 class="tkd-statistic-title"><?php echo esc_html($insight['title']); ?></h3>
                    <p class="tkd-statistic-content"><?php echo esc_html($insight['content']); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <!-- Popular Locations Section -->
        <?php 
        $popular_locations = TURNKEYDIR_SEO_Content_Generator::get_popular_locations($category, 8);
        if (!empty($popular_locations['countries']) || !empty($popular_locations['states']) || !empty($popular_locations['cities'])): 
        ?>
        <section class="tkd-locations-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-map-pin" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9); margin-right: 0.5rem;"></i>
                    Popular <?php echo esc_html($category_clean); ?> Locations
                </h2>
                <p class="tkd-section-subtitle">
                    Discover top destinations for <?php echo esc_html(strtolower($category_clean)); ?> services
                </p>
            </div>
            
            <div class="tkd-locations-container">
                <!-- Top Countries -->
                <?php if (!empty($popular_locations['countries'])): ?>
                <div class="tkd-location-group">
                    <h3 class="tkd-location-group-title">Top Countries</h3>
                    <div class="tkd-location-grid">
                        <?php foreach ($popular_locations['countries'] as $location): ?>
                        <div class="tkd-location-card">
                            <div class="tkd-location-name"><?php echo esc_html($location->country); ?></div>
                            <div class="tkd-location-stats">
                                <span class="tkd-location-count"><?php echo esc_html( number_format($location->business_count) ); ?> businesses</span>
                                <?php if ($location->avg_rating > 0): ?>
                                <span class="tkd-location-rating"><?php echo esc_html( number_format($location->avg_rating, 1) ); ?>★</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo esc_url( home_url('/' . $category . '/' . sanitize_title(strtolower($location->country)) . '/') ); ?>" 
                               class="tkd-location-link">Explore</a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Top States -->
                <?php if (!empty($popular_locations['states'])): ?>
                <div class="tkd-location-group">
                    <h3 class="tkd-location-group-title">Top States & Regions</h3>
                    <div class="tkd-location-grid">
                        <?php foreach ($popular_locations['states'] as $location): ?>
                        <div class="tkd-location-card">
                            <div class="tkd-location-name"><?php echo esc_html($location->location); ?></div>
                            <div class="tkd-location-stats">
                                <span class="tkd-location-count"><?php echo esc_html( number_format($location->business_count) ); ?> businesses</span>
                                <?php if ($location->avg_rating > 0): ?>
                                <span class="tkd-location-rating"><?php echo esc_html( number_format($location->avg_rating, 1) ); ?>★</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo esc_url( home_url('/' . $category . '/' . sanitize_title(strtolower($location->country)) . '/' . sanitize_title(strtolower($location->state)) . '/') ); ?>" 
                               class="tkd-location-link">Explore</a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Top Cities -->
                <?php if (!empty($popular_locations['cities'])): ?>
                <div class="tkd-location-group">
                    <h3 class="tkd-location-group-title">Top Cities</h3>
                    <div class="tkd-location-grid">
                        <?php foreach ($popular_locations['cities'] as $location): ?>
                        <div class="tkd-location-card">
                            <div class="tkd-location-name"><?php echo esc_html($location->location); ?></div>
                            <div class="tkd-location-stats">
                                <span class="tkd-location-count"><?php echo esc_html( number_format($location->business_count) ); ?> businesses</span>
                                <?php if ($location->avg_rating > 0): ?>
                                <span class="tkd-location-rating"><?php echo esc_html( number_format($location->avg_rating, 1) ); ?>★</span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo esc_url( home_url('/' . $category . '/' . sanitize_title(strtolower($location->country)) . '/' . sanitize_title(strtolower($location->state)) . '/' . sanitize_title(strtolower($location->city)) . '/') ); ?>" 
                               class="tkd-location-link">Explore</a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
        
        <!-- Related Services Section -->
        <?php 
        $related_services = TURNKEYDIR_SEO_Content_Generator::get_related_services($category);
        if (!empty($related_services)): 
        ?>
        <section class="tkd-related-services-section">
            <div class="tkd-section-header">
                <h2 class="tkd-section-title">
                    <i class="fas fa-link" style="color: rgba(<?php echo esc_html( $accent_r ); ?>, <?php echo esc_html( $accent_g ); ?>, <?php echo esc_html( $accent_b ); ?>, 0.9); margin-right: 0.5rem;"></i>
                    Related Services
                </h2>
                <p class="tkd-section-subtitle">
                    Explore other business categories that might interest you
                </p>
            </div>
            
            <div class="tkd-related-services-grid">
                <?php foreach ($related_services as $service): ?>
                <div class="tkd-related-service-card">
                    <h3 class="tkd-service-name"><?php echo esc_html(ucwords($service->business_niche)); ?></h3>
                    <div class="tkd-service-stats">
                        <span class="tkd-service-count"><?php echo esc_html( number_format($service->business_count) ); ?> businesses</span>
                        <?php if ($service->avg_rating > 0): ?>
                        <span class="tkd-service-rating"><?php echo esc_html( number_format($service->avg_rating, 1) ); ?>★ avg</span>
                        <?php endif; ?>
                    </div>
                    <a href="<?php echo esc_url( home_url('/' . sanitize_title(strtolower($service->business_niche)) . '/') ); ?>" 
                       class="tkd-service-explore-btn">
                        <i class="fas fa-arrow-right"></i>
                        Explore <?php echo esc_html(ucwords($service->business_niche)); ?>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        
    </div>

<?php
// (Accent-variable CSS + the page stylesheet are enqueued before
// turnkeydir_get_header() above — nothing is echoed inline here.)
// wp.org review: the FAQ accordion script was moved to the enqueued
// public/js/turnkeydir-dynamic-category.js (no per-page PHP data needed).
wp_enqueue_script( 'turnkeydir-dynamic-category', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-dynamic-category.js', array(), TURNKEYDIR_VERSION, true );
?>

<?php turnkeydir_get_footer(); ?>

<?php
}
turnkeydir_render_dynamic_category_template();
