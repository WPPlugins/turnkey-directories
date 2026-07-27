<?php
/**
 * Template Name: Single Business Listing - Glass Card Design
 * Description: Beautiful glass card design for business listings
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_single_listing_template() {
global $wpdb, $wp_query;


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

// Get listing data for the current listing
$business = TURNKEYDIR_Listing::get_listing_data();

// Exit if no business data is found.
if (!$business || !is_object($business)) {
    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
    include(get_query_template('404'));
    exit;
}

// Allow plugins to filter listing data before display
$business = apply_filters('turnkeydir_listing_data', $business, $business->id);

$listing_id = $business->id;

// Helper function to safely get data from the business object
function turnkeydir_get_field($data, $key, $default = '') {
    if ($data instanceof stdClass) {
        return isset($data->$key) && $data->$key !== '' && $data->$key !== null ? $data->$key : $default;
    }
    if (is_array($data)) {
        return isset($data[$key]) && $data[$key] !== '' && $data[$key] !== null ? $data[$key] : $default;
    }
    return $default;
}

/**
 * Convert a 24h time string (e.g. "14:00") to AM/PM format.
 * $compact = true  => "2PM"  (no minutes when :00, no space)
 * $compact = false => "2:00PM"
 */
function turnkeydir_format_time_ampm($time_str, $compact = false) {
    // Null-safe (PHP 8.1+): a missing day/time value may arrive as null.
    $time_str = trim((string) $time_str);
    if (empty($time_str)) return '';

    $ts = strtotime($time_str);
    if ($ts === false) return $time_str;

    if ($compact) {
        $min = (int) gmdate('i', $ts);
        return ($min === 0) ? gmdate('gA', $ts) : gmdate('g:iA', $ts);
    }
    return gmdate('g:iA', $ts);
}

/**
 * Format a normalized hours string ("14:00 - 21:00") into AM/PM.
 * Returns e.g. "2:00PM - 9:00PM" or compact "2PM - 9PM".
 */
function turnkeydir_format_hours_ampm($hours_str, $compact = false) {
    // Null-safe (PHP 8.1+): callers pass a per-day value that can be null for
    // listings with no working hours. Casting here guarantees this formatter
    // never returns null into a downstream esc_html() (htmlspecialchars(null)
    // is deprecated) and never calls trim()/strtolower() on null.
    $hours_str = (string) $hours_str;
    if (in_array(strtolower(trim($hours_str)), ['closed', '24/7', ''], true)) {
        return $hours_str;
    }
    if (preg_match('/(.+)\s*-\s*(.+)/', $hours_str, $m)) {
        $open  = turnkeydir_format_time_ampm($m[1], $compact);
        $close = turnkeydir_format_time_ampm($m[2], $compact);
        if ($open && $close) {
            return $open . ' - ' . $close;
        }
    }
    $single = turnkeydir_format_time_ampm($hours_str, $compact);
    return $single ?: $hours_str;
}

// Note: is_mapillary_url and calculate_distance now provided by TURNKEYDIR_Utils

// Get city center coordinates by averaging all businesses in the city.
// Scoped by city + state + country: a city name is NOT unique across the US
// (e.g. Sheridan WY vs Sheridan AR vs Sheridan OR), so averaging by city name
// alone pulled in every same-named city nationwide and pushed the "center"
// hundreds of miles away from the actual business. (BUGFIX v2.16.31.)
function turnkeydir_get_city_center_coordinates($city_name = null, $state = null, $country = null) {
    if (empty($city_name)) {
        return null;
    }

    // Cache key includes state + country so distinct same-named cities don't collide.
    $cache_key = 'turnkeydir_city_center_' . md5($city_name . '|' . (string) $state . '|' . (string) $country);
    $cached_coords = get_transient($cache_key);

    if ($cached_coords !== false) {
        return $cached_coords;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

    // Get all businesses in this city (scoped to state/country when available)
    // with valid coordinates. Each branch keeps the %s placeholders LITERAL in
    // the prepare() call (not interpolated via a $where var) so Plugin Check can
    // see them — interpolating placeholders into the query string trips
    // WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare. The static
    // coordinate filter carries no user data.
    $valid = "latitude IS NOT NULL AND longitude IS NOT NULL AND latitude != 0 AND longitude != 0 AND latitude != '' AND longitude != ''";
    if (!empty($state) && !empty($country)) {
        $query = $wpdb->prepare("SELECT latitude, longitude FROM {$table_name} WHERE city = %s AND state = %s AND country = %s AND {$valid}", $city_name, $state, $country);
    } elseif (!empty($state)) {
        $query = $wpdb->prepare("SELECT latitude, longitude FROM {$table_name} WHERE city = %s AND state = %s AND {$valid}", $city_name, $state);
    } else {
        $query = $wpdb->prepare("SELECT latitude, longitude FROM {$table_name} WHERE city = %s AND {$valid}", $city_name);
    }

    $results = $wpdb->get_results($query);
    
    if (empty($results)) {
        return null;
    }
    
    $valid_coords = [];
    foreach ($results as $business) {
        $lat = floatval($business->latitude);
        $lon = floatval($business->longitude);
        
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
    
    $coords = [
        'lat' => $total_lat / $count,
        'lon' => $total_lon / $count
    ];
    
    // Cache for 24 hours (city centers don't change often)
    set_transient($cache_key, $coords, DAY_IN_SECONDS);
    
    return $coords;
}

// Get business specialties based on category
function turnkeydir_get_business_specialties($category) {
    // Delegates to the single source of truth in includes/class-turnkeydir-utils.php
    // (alias-aware, longest-phrase matching + safe niche-aware fallback) so a
    // niche like "Roofing Contractor" no longer maps to generic contractor
    // services. (BUGFIX v2.16.31.)
    return turnkeydir_get_specialties_for_niche($category);
}

// Extract business data - Comprehensive with fallbacks
$business_name = turnkeydir_get_field($business, 'business_name');
$category = turnkeydir_get_field($business, 'business_niche');
$phone = turnkeydir_get_field($business, 'phone');
$email = turnkeydir_get_field($business, 'email_1');
$website = turnkeydir_get_field($business, 'site');

// Images - Complete image priority system
// Priority: 1) Manual uploads, 2) CSV/scraper images, 3) Mapillary API images
$mapillary_url = turnkeydir_get_field($business, 'mapillary_image_url');
$photo_url = turnkeydir_get_field($business, 'photo');
$street_view_url = turnkeydir_get_field($business, 'street_view');

// Helper function to check if URL is from manual upload (stored in wp-content/uploads/turnkeydir-listings)
function turnkeydir_is_manual_upload($url) {
    return !empty($url) && strpos($url, '/wp-content/uploads/turnkeydir-listings/') !== false;
}

// Helper function to check if URL is from CSV/scraper data (not Mapillary, not manual upload)
function turnkeydir_is_scraper_image($url) {
    return !empty($url) && 
           !turnkeydir_is_mapillary_url($url) && 
           !turnkeydir_is_manual_upload($url) && 
           !turnkeydir_is_google_image_url($url) &&
           !turnkeydir_is_facebook_image($url);
}

// Helper function to check if URL is from Facebook
function turnkeydir_is_facebook_image($url) {
    return !empty($url) && (
        strpos($url, 'fbcdn.net') !== false || 
        strpos($url, 'facebook.com') !== false ||
        strpos($url, 'scontent') !== false
    );
}

// Handle case where mapillary_image_url may contain a blocked-host URL in
// older installations (see turnkeydir_blocked_image_hosts in class-turnkeydir-utils.php:
// the plugin refuses to hot-link listing images from those hosts).
function turnkeydir_is_google_image_url($url) {
    return !empty($url) && function_exists('turnkeydir_is_blocked_image_host') && turnkeydir_is_blocked_image_host($url);
}

// Fix Facebook URLs in wrong field - move them to photo_url
// DISABLED: Mapillary thumbnails are hosted on Facebook CDN, so don't move those
// if (turnkeydir_is_facebook_image($mapillary_url) && empty($photo_url)) {
//     $photo_url = $mapillary_url;
//     $mapillary_url = '';
// }

// Force check for any Mapillary URL in database and ensure it's used
// Accept both embed URLs (mapillary.com) and thumbnail URLs (fbcdn.net/scontent)
$db_mapillary = turnkeydir_get_field($business, 'mapillary_image_url');
if (!empty($db_mapillary) && 
    (strpos($db_mapillary, 'mapillary.com') !== false || 
     strpos($db_mapillary, 'fbcdn.net') !== false || 
     strpos($db_mapillary, 'scontent') !== false)) {
    // We have a Mapillary URL! Apply current view mode setting if it's an embed URL
    // Single listing pages use dashboard settings
    if (class_exists('TURNKEYDIR_Mapillary_API')) {
        $mapillary_url = TURNKEYDIR_Mapillary_API::get_mapillary_url_with_view_mode($db_mapillary, 'single-listing', $business);
    } else {
        $mapillary_url = $db_mapillary;
    }
}

// Image priority system
$featured_image = '';
$is_mapillary = false;
$mapillary_type = 'none';
$image_source = 'none'; // 'custom', 'manual', 'scraper', 'mapillary', 'facebook', 'photo', 'none'

// Progressive loading: store both thumbnail and embed URLs for faster initial load
$mapillary_thumbnail_url = '';
$mapillary_embed_url = '';
$mapillary_image_key = '';

// Priority 0: Custom featured image uploaded by business owner via portal
$custom_featured = turnkeydir_get_field($business, 'custom_featured_image');
if (!empty($custom_featured)) {
    $featured_image = $custom_featured;
    $image_source = 'custom';
}

// Priorities 1-5 only apply when no custom image was set
if ($image_source === 'none') {
    // Priority 1: Mapillary API images (highest priority for street view)
    if (turnkeydir_is_mapillary_url($mapillary_url) || 
        strpos($mapillary_url, 'fbcdn.net') !== false || 
        strpos($mapillary_url, 'scontent') !== false) {
        $featured_image = $mapillary_url;
        $is_mapillary = true;
        $image_source = 'mapillary';
        
        if (strpos($mapillary_url, 'fbcdn.net') !== false || strpos($mapillary_url, 'scontent') !== false) {
            $mapillary_type = 'thumbnail';
            $mapillary_thumbnail_url = $mapillary_url;
        } else {
            $mapillary_type = 'embed';
            $mapillary_embed_url = $mapillary_url;
            
            if (preg_match('/[?&]image_key=([^&]+)/', $mapillary_url, $matches)) {
                $mapillary_image_key = $matches[1];
            } elseif (preg_match('/[?&]image_id=([^&]+)/', $mapillary_url, $matches)) {
                $mapillary_image_key = $matches[1];
            } elseif (preg_match('/\/embed\/([a-zA-Z0-9]+)/', $mapillary_url, $matches)) {
                $mapillary_image_key = $matches[1];
            }
            
            if (!empty($mapillary_image_key) && class_exists('TURNKEYDIR_Mapillary_API')) {
                $mapillary_thumbnail_url = TURNKEYDIR_Mapillary_API::get_image_thumbnail_url($mapillary_image_key, 1024);
            }
        }
    }
    // Priority 2: Manual uploads
    elseif (turnkeydir_is_manual_upload($mapillary_url)) {
        $featured_image = $mapillary_url;
        $image_source = 'manual';
    }
    // Priority 3: Images from CSV/scraper data
    elseif (turnkeydir_is_scraper_image($mapillary_url)) {
        $featured_image = $mapillary_url;
        $image_source = 'scraper';
    }
    elseif (!empty($photo_url) && turnkeydir_is_scraper_image($photo_url)) {
        $featured_image = $photo_url;
        $image_source = 'scraper';
    }
    // Priority 4: Facebook images (from CSV data)
    elseif (turnkeydir_is_facebook_image($photo_url)) {
        $featured_image = $photo_url;
        $image_source = 'facebook';
    }
    // Priority 5: Other photo sources
    elseif (!empty($photo_url)) {
        $featured_image = $photo_url;
        $image_source = 'photo';
    }
    elseif (!empty($street_view_url)) {
        $featured_image = $street_view_url;
        $image_source = 'photo';
    }

    // Clean up Google URLs if they ended up in the wrong place
    if (turnkeydir_is_google_image_url($featured_image)) {
        $featured_image = '';
        $image_source = 'none';
    }
}


// Address components
$street = turnkeydir_get_field($business, 'address', turnkeydir_get_field($business, 'street', ''));
$city = turnkeydir_get_field($business, 'city');
$state = turnkeydir_get_field($business, 'state');
$postal_code = turnkeydir_get_field($business, 'postal_code', turnkeydir_get_field($business, 'zipcode', ''));
$country = turnkeydir_get_field($business, 'country');

// Full address for displays
$address_parts = array_filter([$street, $city, $state, $postal_code, $country]);
$address_display = implode(', ', $address_parts);

// Location coordinates
$latitude = turnkeydir_get_field($business, 'latitude');
$longitude = turnkeydir_get_field($business, 'longitude');
$has_map = !empty($latitude) && !empty($longitude);

// Reviews - FIXED to include reviews_link
$rating = turnkeydir_get_field($business, 'rating');
$reviews_count = turnkeydir_get_field($business, 'reviews', turnkeydir_get_field($business, 'reviews_count', ''));
$reviews_link = turnkeydir_get_field($business, 'reviews_url', turnkeydir_get_field($business, 'reviews_link', ''));

// Status and verification - FIXED to include sponsored
$is_claimed = turnkeydir_get_field($business, 'claimed');
$is_sponsored = turnkeydir_get_field($business, 'sponsored');

// Descriptions
$about = turnkeydir_get_field($business, 'about');
$description = turnkeydir_get_field($business, 'description');
$content = !empty($about) ? $about : $description;

// Business hours - check working_hours first (matches DB column and editor override field name)
$working_hours_raw = turnkeydir_get_field($business, 'working_hours');
if (empty($working_hours_raw)) {
    $working_hours_raw = turnkeydir_get_field($business, 'business_working_hours');
}

// Initialize hours array
$hours_array = [];

// Parse working hours - simplified robust approach
if (!empty($working_hours_raw)) {
    // Try direct JSON decode first
    $hours_array = json_decode($working_hours_raw, true);
    
    if (!is_array($hours_array)) {
        // Clean up the string and try again
        $cleaned = $working_hours_raw;
        $cleaned = str_replace(['\\"', '\"', '\\'], ['"', '"', ''], $cleaned);
        $cleaned = stripslashes($cleaned);
        
        $hours_array = json_decode($cleaned, true);
        
        if (!is_array($hours_array)) {
            // Last resort: regex parsing
            $hours_array = [];
            if (preg_match_all('/"?(\w+)"?\s*:\s*"?([^",}]+)"?/i', $working_hours_raw, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $hours_array[$match[1]] = trim($match[2], '"\'');
                }
            }
        }
    }
}

// Create standardized hours array (all lowercase keys, no 'day' suffix)
$normalized_hours = [];

if (!empty($hours_array)) {
    // Robust day name cleaning for corrupted data
    foreach ($hours_array as $corrupted_day => $hours) {
        $clean_day = '';
        
        if (preg_match('/^(mon|tues|wednes|thurs|fri|satur|sun)/i', $corrupted_day, $matches)) {
            $day_start = strtolower($matches[1]);
            
            $day_mapping = [
                'mon' => 'monday',
                'tues' => 'tuesday',
                'wednes' => 'wednesday', 
                'thurs' => 'thursday',
                'fri' => 'friday',
                'satur' => 'saturday',
                'sun' => 'sunday'
            ];
            
            if (isset($day_mapping[$day_start])) {
                $clean_day = $day_mapping[$day_start];
                
                // Handle structured format from portal editor: {"open":"09:00","close":"17:00"}
                if (is_array($hours)) {
                    if (isset($hours['open']) && isset($hours['close']) && $hours['open'] !== '' && $hours['close'] !== '') {
                        $normalized_hours[$clean_day] = turnkeydir_format_time_ampm($hours['open']) . ' - ' . turnkeydir_format_time_ampm($hours['close']);
                    } else {
                        $normalized_hours[$clean_day] = 'Closed';
                    }
                } elseif ($hours === 'closed' || $hours === 'Closed') {
                    $normalized_hours[$clean_day] = 'Closed';
                } else {
                    $formatted_hours = (string) $hours;
                    
                    if (preg_match('/open\s*24\s*hours?/i', $formatted_hours)) {
                        $formatted_hours = '24/7';
                    } elseif (preg_match('/^\s*24\s*hours?\s*$/i', $formatted_hours)) {
                        $formatted_hours = '24/7';
                    } elseif (preg_match('/open\s*24/i', $formatted_hours)) {
                        $formatted_hours = '24/7';
                    }
                    
                    $normalized_hours[$clean_day] = $formatted_hours;
                }
            }
        }
    }
}

// Ensure we have a complete week of hours
if (count($normalized_hours) < 7) {
    $all_days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    foreach ($all_days as $day) {
        if (!isset($normalized_hours[$day])) {
            $normalized_hours[$day] = 'Closed';
        }
    }
}

// Images (already processed above with enhanced Mapillary handling)

// Social media
$facebook = turnkeydir_get_field($business, 'facebook');
$instagram = turnkeydir_get_field($business, 'instagram');
$twitter = turnkeydir_get_field($business, 'twitter');
$linkedin = turnkeydir_get_field($business, 'linkedin');
$youtube = turnkeydir_get_field($business, 'youtube');
$whatsapp = turnkeydir_get_field($business, 'whatsapp');

// Location data
$latitude = turnkeydir_get_field($business, 'latitude');
$longitude = turnkeydir_get_field($business, 'longitude');
$has_map = !empty($latitude) && !empty($longitude);

// Check if business is open based on hours - Handle 24/7 and time ranges
$is_open = false;
$today = strtolower(gmdate('l'));
$today_key = $today; // Use standardized key format (monday, tuesday, etc.)
$current_hour = (int)gmdate('G'); // 24-hour format, 0-23
$current_minute = (int)gmdate('i');
$current_time_minutes = $current_hour * 60 + $current_minute;

// Process hours if available
if (!empty($normalized_hours) && isset($normalized_hours[$today_key])) {
    $hours_text = $normalized_hours[$today_key];
    
    // Handle 24/7 variations
    if (stripos($hours_text, '24') !== false || stripos($hours_text, 'open 24') !== false) {
        $is_open = true;
    }
    // Handle regular hours if not closed
    elseif ($hours_text !== 'Closed' && strpos($hours_text, '-') !== false) {
        $hours_parts = explode('-', $hours_text);
        if (count($hours_parts) == 2) {
            $opening_time = trim($hours_parts[0]);
            $closing_time = trim($hours_parts[1]);
            
            // Convert opening time to minutes
            $opening_hour = 0;
            $opening_minute = 0;
            if (preg_match('/(\d+)(?::(\d+))?\s*(AM|PM)?/i', $opening_time, $matches)) {
                $opening_hour = intval($matches[1]);
                $opening_minute = isset($matches[2]) ? intval($matches[2]) : 0;
                $am_pm = isset($matches[3]) ? strtoupper($matches[3]) : 'AM'; // Default to AM if not specified
                
                // Convert to 24-hour format
                if ($am_pm == 'PM' && $opening_hour < 12) {
                    $opening_hour += 12;
                } elseif ($am_pm == 'AM' && $opening_hour == 12) {
                    $opening_hour = 0;
                }
            }
            
            // Convert closing time to minutes
            $closing_hour = 0;
            $closing_minute = 0;
            if (preg_match('/(\d+)(?::(\d+))?\s*(AM|PM)?/i', $closing_time, $matches)) {
                $closing_hour = intval($matches[1]);
                $closing_minute = isset($matches[2]) ? intval($matches[2]) : 0;
                $am_pm = isset($matches[3]) ? strtoupper($matches[3]) : 'PM'; // Default to PM if not specified
                
                // Convert to 24-hour format
                if ($am_pm == 'PM' && $closing_hour < 12) {
                    $closing_hour += 12;
                } elseif ($am_pm == 'AM' && $closing_hour == 12) {
                    $closing_hour = 0;
                }
            }
            
            // Calculate minutes since midnight
            $opening_time_minutes = $opening_hour * 60 + $opening_minute;
            $closing_time_minutes = $closing_hour * 60 + $closing_minute;
            
            // Handle overnight hours (if closing time is earlier than opening time)
            if ($closing_time_minutes < $opening_time_minutes) {
                $is_open = ($current_time_minutes >= $opening_time_minutes || $current_time_minutes <= $closing_time_minutes);
            } else {
                $is_open = ($current_time_minutes >= $opening_time_minutes && $current_time_minutes <= $closing_time_minutes);
            }
        }
    }
}

// Social media
$facebook = turnkeydir_get_field($business, 'facebook');
$instagram = turnkeydir_get_field($business, 'instagram');
$twitter = turnkeydir_get_field($business, 'twitter');
$linkedin = turnkeydir_get_field($business, 'linkedin');
$youtube = turnkeydir_get_field($business, 'youtube');
$whatsapp = turnkeydir_get_field($business, 'whatsapp');

// Actions
$booking_link = turnkeydir_get_field($business, 'booking_appointment_link', turnkeydir_get_field($business, 'booking_url', ''));

// Additional business details
$price_range = turnkeydir_get_field($business, 'price_range');
$delivery_available = turnkeydir_get_field($business, 'delivery_available');
$takeout_available = turnkeydir_get_field($business, 'takeout_available');
$reservation_required = turnkeydir_get_field($business, 'reservation_required');
$reservation_url = turnkeydir_get_field($business, 'reservation_url');
$menu_url = turnkeydir_get_field($business, 'menu_url');
$neighborhood = turnkeydir_get_field($business, 'neighborhood');

// Additional contact info
$email_2 = turnkeydir_get_field($business, 'email_2');
$email_3 = turnkeydir_get_field($business, 'email_3');

// Calculate distance from city center (scoped to this business's state/country
// so same-named cities in other states don't skew the average).
$city_center = turnkeydir_get_city_center_coordinates($city, $state, $country);
$real_distance = null;
$distance_km = null;

if ($city_center && !empty($latitude) && !empty($longitude)) {
    $distance_miles = turnkeydir_calculate_distance(
        $city_center['lat'], 
        $city_center['lon'], 
        floatval($latitude), 
        floatval($longitude)
    );
    
    if ($distance_miles !== null) {
        $real_distance = number_format($distance_miles, 1) . ' mi';
        $distance_km = number_format($distance_miles * 1.609344, 1) . ' km';
    }
}

// When coordinates are missing or the calculation fails, $real_distance stays
// null and the distance row in partials/contact-info.php is not rendered.

// Category-level service labels — the "Common services" card below shows the
// same honest list for every listing in this niche (no per-business claims).
$business_specialties = array_slice(turnkeydir_get_business_specialties($category), 0, 6);

// Get the current listing ID for reviews
$current_listing_id = turnkeydir_get_field($business, 'id');
$reviews_display = turnkeydir_get_field($business, 'reviews_display', 'all');
$review_stats = null;
$customer_reviews = array();
$review_count = 0;
$avg_rating = 0;

// On-site reviews are a Pro feature; the Pro add-on supplies data through
// these filters. Free ships no on-site review source, so both keep their
// defaults and the rating math below uses the imported values unchanged.
// Skipped entirely when the owner chose imported-only display.
if ($reviews_display !== 'imported' && !empty($current_listing_id)) {
    $customer_reviews = apply_filters('turnkeydir_listing_customer_reviews', array(), $current_listing_id);
    $review_stats = apply_filters('turnkeydir_listing_review_stats', null, $current_listing_id);
    if (is_array($review_stats)) {
        $review_count = intval($review_stats['total_reviews'] ?? 0);
        $avg_rating = floatval($review_stats['average_rating'] ?? 0);
    }
}

// Build combined rating/count based on owner's display preference
$combined_rating = floatval($rating);
$combined_reviews = intval($reviews_count);

if ($reviews_display === 'onsite') {
    $combined_rating = floatval($avg_rating);
    $combined_reviews = $review_count;
} elseif ($reviews_display === 'imported') {
    // Keep imported values only; on-site data was not loaded
} else {
    // 'all' — merge imported + on-site
    if ($review_count > 0) {
        if ($combined_rating > 0 && $combined_reviews > 0) {
            $total = $combined_reviews + $review_count;
            $combined_rating = (($combined_rating * $combined_reviews) + ($avg_rating * $review_count)) / $total;
            $combined_reviews = $total;
        } else {
            $combined_rating = floatval($avg_rating);
            $combined_reviews = $review_count;
        }
    }
}

// Related businesses query - Fetch 2 real businesses from same city for SEO interlinking
// Use caching to improve performance
$related_businesses = [];
// Cache key (v2) includes state/country so old city-only-scoped results are
// not reused after the scoping bugfix below.
$cache_key = 'turnkeydir_related_v2_' . $listing_id . '_' . md5($city . '|' . $state . '|' . $country . '|' . $category);
$cached_related = get_transient($cache_key);

if ($cached_related !== false) {
    $related_results = $cached_related;
} else {
    global $wpdb;
    $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

    // Find similar businesses in the SAME city + state + country. A city name is
    // not unique across the US (e.g. Elkhorn WI vs Elkhorn NE), so scoping by
    // city alone surfaced businesses from a different state whose links pointed
    // outside this page's location context. Also require a non-empty slug so we
    // never link to an unroutable row. (BUGFIX v2.16.31.) Fetch a few extra
    // candidates; the loop below keeps the first 2 that are publicly visible.
    $query = $wpdb->prepare("
        SELECT
            id, business_name, business_niche, country, city, state, address, postal_code,
            rating, reviews, claimed, sponsored, working_hours,
            latitude, longitude, phone, site, slug
        FROM {$table_name}
        WHERE city = %s
        AND state = %s
        AND country = %s
        AND id != %d
        AND business_name IS NOT NULL
        AND business_name != ''
        AND slug IS NOT NULL
        AND slug != ''
        ORDER BY
            CASE WHEN business_niche = %s THEN 0 ELSE 1 END,
            CASE WHEN claimed = 1 THEN 0 ELSE 1 END,
            CASE WHEN sponsored = 1 THEN 0 ELSE 1 END,
            rating DESC,
            reviews DESC
        LIMIT 8
    ", $city, $state, $country, $listing_id, $category);

    $related_results = $wpdb->get_results($query, ARRAY_A);

    // Cache results for 6 hours
    if (!empty($related_results)) {
        set_transient($cache_key, $related_results, 6 * HOUR_IN_SECONDS);
    }
}

// Process each related business. Keep at most 2.
foreach ($related_results as $related_row) {
    if (count($related_businesses) >= 2) {
        break;
    }
    // Format address
    $related_address_parts = array_filter([
        $related_row['address'],
        $related_row['city'],
        $related_row['state'],
        $related_row['postal_code']
    ]);
    $related_address = implode(', ', $related_address_parts);
    
    // Calculate open/closed status for related business
    $related_is_open = false;
    $related_hours_text = $related_row['working_hours'];
    
    if (!empty($related_hours_text)) {
        // Parse hours similar to main business logic
        $related_normalized_hours = [];
        $hours_lines = preg_split('/[\r\n]+/', $related_hours_text);
        
        foreach ($hours_lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Handle formats like "Monday: 9:00 AM - 5:00 PM"
            if (preg_match('/^([a-zA-Z]+)\s*[:\-]\s*(.+)$/', $line, $matches)) {
                $day = strtolower(trim($matches[1]));
                $hours = trim($matches[2]);
                $related_normalized_hours[$day] = $hours;
            }
        }
        
        // Check if open today
        if (!empty($related_normalized_hours) && isset($related_normalized_hours[$today_key])) {
            $related_hours_today = $related_normalized_hours[$today_key];
            
            if (stripos($related_hours_today, '24') !== false || stripos($related_hours_today, 'open 24') !== false) {
                $related_is_open = true;
            } elseif ($related_hours_today !== 'Closed' && strpos($related_hours_today, '-') !== false) {
                $hours_parts = explode('-', $related_hours_today);
                if (count($hours_parts) == 2) {
                    $opening_time = trim($hours_parts[0]);
                    $closing_time = trim($hours_parts[1]);
                    
                    // Simple time parsing for related businesses
                    if (preg_match('/(\d+)(?::(\d+))?\s*(AM|PM)?/i', $opening_time, $matches)) {
                        $opening_hour = intval($matches[1]);
                        $opening_minute = isset($matches[2]) ? intval($matches[2]) : 0;
                        $am_pm = isset($matches[3]) ? strtoupper($matches[3]) : 'AM';
                        
                        if ($am_pm == 'PM' && $opening_hour < 12) {
                            $opening_hour += 12;
                        } elseif ($am_pm == 'AM' && $opening_hour == 12) {
                            $opening_hour = 0;
                        }
                        
                        $opening_time_minutes = $opening_hour * 60 + $opening_minute;
                        
                        if (preg_match('/(\d+)(?::(\d+))?\s*(AM|PM)?/i', $closing_time, $matches)) {
                            $closing_hour = intval($matches[1]);
                            $closing_minute = isset($matches[2]) ? intval($matches[2]) : 0;
                            $am_pm = isset($matches[3]) ? strtoupper($matches[3]) : 'PM';
                            
                            if ($am_pm == 'PM' && $closing_hour < 12) {
                                $closing_hour += 12;
                            } elseif ($am_pm == 'AM' && $closing_hour == 12) {
                                $closing_hour = 0;
                            }
                            
                            $closing_time_minutes = $closing_hour * 60 + $closing_minute;
                            
                            if ($closing_time_minutes < $opening_time_minutes) {
                                $related_is_open = ($current_time_minutes >= $opening_time_minutes || $current_time_minutes <= $closing_time_minutes);
                            } else {
                                $related_is_open = ($current_time_minutes >= $opening_time_minutes && $current_time_minutes <= $closing_time_minutes);
                            }
                        }
                    }
                }
            }
        }
    }
    
    // Build related business data. Null-coalesce every string field (PHP 8.1+):
    // these are nullable DB columns (business_niche, city, state, phone, site,
    // slug …) rendered later via esc_html()/esc_attr(), and a related business
    // with an un-set field would otherwise pass null to htmlspecialchars().
    $related_businesses[] = [
        'id' => $related_row['id'],
        'name' => $related_row['business_name'] ?? '',
        'category' => $related_row['business_niche'] ?? '',
        'rating' => floatval($related_row['rating'] ?: 0),
        'reviews_count' => intval($related_row['reviews'] ?: 0),
        'address' => $related_address ?? '',
        'city' => $related_row['city'] ?? '',
        'state' => $related_row['state'] ?? '',
        'claimed' => intval($related_row['claimed']) === 1,
        'sponsored' => intval($related_row['sponsored']) === 1,
        'is_open' => $related_is_open,
        'phone' => $related_row['phone'] ?? '',
        'website' => $related_row['site'] ?? '',
        'slug' => $related_row['slug'] ?? '',
        'url' => TURNKEYDIR_Listing::generate_permalink((object)$related_row)
    ];
}

// Display content
$display_content = $content;
if (empty($display_content)) {
    $display_content = "No description has been added for this business yet.";
}

turnkeydir_get_header();

// Fire action hook before listing content
do_action('turnkeydir_before_single_listing', $business->id, $business);

// Ad banner assets (when the Pro add-on is active) are enqueued by the Pro
// ad-banners subsystem on wp_enqueue_scripts; Free enqueues nothing here.

// Get the dynamic colors (re-validated at read; they feed generated CSS)
$glass_background_color = sanitize_hex_color(get_option('turnkeydir_glass_background_color', '#1a1a1a')) ?: '#1a1a1a';
$main_background_color = sanitize_hex_color(get_option('turnkeydir_main_background_color', '#1a1a1a')) ?: '#1a1a1a';
$text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
$accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';

// Convert accent color to RGB for rgba() usage
$accent_hex = ltrim($accent_color, '#');
if (strlen($accent_hex) == 6 && ctype_xdigit($accent_hex)) {
    $accent_r = absint(hexdec(substr($accent_hex, 0, 2)));
    $accent_g = absint(hexdec(substr($accent_hex, 2, 2)));
    $accent_b = absint(hexdec(substr($accent_hex, 4, 2)));
} else {
    // Fallback to orange if hex is invalid
    $accent_r = 255;
    $accent_g = 149;
    $accent_b = 0;
}

// Convert text color to RGB for rgba() usage (for some styling)
$text_hex = ltrim($text_color, '#');
if (strlen($text_hex) == 6 && ctype_xdigit($text_hex)) {
    $text_r = absint(hexdec(substr($text_hex, 0, 2)));
    $text_g = absint(hexdec(substr($text_hex, 2, 2)));
    $text_b = absint(hexdec(substr($text_hex, 4, 2)));
} else {
    // Fallback to white if hex is invalid
    $text_r = 255;
    $text_g = 255;
    $text_b = 255;
}

// Pre-compute CTA color RGB for gradient usage (actual value set later when field is read)
$cta_color_raw = turnkeydir_get_field($business, 'cta_color', '#2563eb');
$cta_hex_val = ltrim($cta_color_raw, '#');
if (strlen($cta_hex_val) == 6 && ctype_xdigit($cta_hex_val)) {
    $cta_r = absint(hexdec(substr($cta_hex_val, 0, 2)));
    $cta_g = absint(hexdec(substr($cta_hex_val, 2, 2)));
    $cta_b = absint(hexdec(substr($cta_hex_val, 4, 2)));
} else {
    $cta_r = 37;
    $cta_g = 99;
    $cta_b = 235;
}
?>

<!--
    CSS status (wp.org Plugin Check — NoInlineStyles)
    ==========================================
    The ~860 lines of inline CSS that used to live here (and at several other
    points in this template) have been extracted to
    public/css/turnkeydir-single-listing-inline.css, with PHP-emitted colour values
    replaced by var(--tkd-...) custom properties (set once via
    wp_add_inline_style() at enqueue time). This saves ~28-34 KB of inline HTML
    per listing pageview and lets the browser cache the rules across the
    directory's 50k-listing target.

    Two small inline blocks intentionally remain further down, both recognized
    critical-render exceptions that must ship in the initial HTML:
    1. the system-font fallback (must apply on first paint), and
    2. the Font Awesome critical-icon @font-face subset (so above-the-fold
       icons render before the deferred full FA stylesheet loads).
-->
<?php
// Block 1 (originally lines 973-1248, root variables + dynamic colour overrides):
// extracted to public/css/turnkeydir-single-listing-inline.css in PR-25 (v2.16.7,
// Phase 3). See that file for the full content.
?>

<?php
// Ad-banner sidebar config drives the sidebar layout (body classes + which
// sidebars render). The Pro add-on attaches its saved config to this filter;
// in Free no callback is attached, so this is the empty default and both
// sidebars stay off (no ad output on Free). Replaces TURNKEYDIR_Ad_Banners::get_config().
$turnkeydir_banners_config = apply_filters('turnkeydir_listing_ad_config', array());
$left_sidebar_enabled = !empty($turnkeydir_banners_config['sidebar_left']['enabled']);
$right_sidebar_enabled = !empty($turnkeydir_banners_config['sidebar_right']['enabled']);

// Set body classes based on sidebar configuration
if (!$left_sidebar_enabled && !$right_sidebar_enabled) {
    add_filter('body_class', function($classes) {
        $classes[] = 'tkd-no-sidebars';
        return $classes;
    });
} elseif (!$left_sidebar_enabled) {
    add_filter('body_class', function($classes) {
        $classes[] = 'tkd-no-left-sidebar';
        return $classes;
    });
} elseif (!$right_sidebar_enabled) {
    add_filter('body_class', function($classes) {
        $classes[] = 'tkd-no-right-sidebar';
        return $classes;
    });
} else {
    add_filter('body_class', function($classes) {
        $classes[] = 'tkd-both-sidebars';
        return $classes;
    });
}

?>


<?php
/*
 * PR-17 (audit §11 Medium):
 *   - Skip-to-content link as the first focusable element so keyboard
 *     users can jump past the theme header straight to the listing.
 *     Visible only on focus (styles in turnkeydir-a11y.css). Targets the
 *     <main id="tkd-main"> landmark below.
 *   - Wrapping the primary listing column in <main> closes the
 *     "single-listing template lacks <main> landmark" finding by
 *     giving assistive tech a real page region to land on.
 */
?>
<a class="tkd-skip-link" href="#tkd-main"><?php esc_html_e('Skip to main content', 'turnkey-directories'); ?></a>

<!-- Glass Card Business Directory -->
<main id="tkd-main" class="glass-business-container" style="display: flex !important; flex-direction: row !important; align-items: flex-start !important; gap: 20px !important; width: 100% !important; max-width: 1600px !important; margin: 0 auto !important; padding: 30px 20px 40px 20px !important; box-sizing: border-box !important; position: relative !important; justify-content: center !important;">
    
    <?php
    // Ensure color variables are available for sidebar partials
    // These were defined earlier but we make them explicit here for the includes
    // Re-fetch from options to ensure fresh values (no caching issues)
    $accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';
    $text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
    
    // Convert accent color to RGB
    $accent_hex = ltrim($accent_color, '#');
    if (strlen($accent_hex) == 6) {
        $accent_r = hexdec(substr($accent_hex, 0, 2));
        $accent_g = hexdec(substr($accent_hex, 2, 2));
        $accent_b = hexdec(substr($accent_hex, 4, 2));
    } else {
        $accent_r = 255;
        $accent_g = 149;
        $accent_b = 0;
    }
    
    $left_sidebar_enabled = !empty($turnkeydir_banners_config['sidebar_left']['enabled']);
    $right_sidebar_enabled = !empty($turnkeydir_banners_config['sidebar_right']['enabled']);
    ?>

    <?php
    // PR-28 (v2.16.12, Phase 6): always include both sidebar partials and
    // let CSS hide them on mobile. Pre-PR-28 this was wrapped in
    // `if ( ! wp_is_mobile() )`, which made the page response vary by
    // user-agent — full-page caches (LiteSpeed Cache, WP Rocket, Cloudflare
    // APO) had to either keep two cached copies per URL or skip mobile
    // entirely. The `.glass-ad-sidebar-left` / `.glass-ad-sidebar-right`
    // wrappers are already hidden inside `turnkeydir-mobile-business-listing.css`'s
    // `@media (max-width: 768px)` block (lines 99-128) with `display:none
    // !important` + max-specificity, so visually nothing changes on mobile;
    // the cost is ~2-3 KB of additional HTML in the mobile response, which
    // is a fair trade for serving one cached page version to every visitor.
    include TURNKEYDIR_PLUGIN_DIR . 'public/templates/partials/left-sidebar.php';
    include TURNKEYDIR_PLUGIN_DIR . 'public/templates/partials/right-sidebar.php';
    ?>

    <div class="glass-main-card" style="flex: 1 !important; max-width: 900px !important; margin: 0 !important; position: relative !important; z-index: 1 !important; order: 2 !important;">
    
    <!-- Business Header Glass Card -->
    <div class="glass-card-wrapper main-card position-center">
        <!-- Glass card -->
        <div class="glass-card-top">
            <!-- Border overlays -->
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            
            <!-- Content -->
            <div class="glass-card-content">
                <!-- Business Name -->
                <h1 class="glass-business-name"><?php echo esc_html($business_name); ?></h1>
                
                <!-- Business Category/Niche with Location -->
            <?php if (!empty($category)): ?>
                    <h2 class="glass-business-subtitle">
                        <?php 
                        // Create location-aware subtitle like demo
                        $location_parts = array_filter([$category, $city, $state]);
                        echo esc_html(implode(' in ', $location_parts));
                        ?>
                    </h2>
            <?php endif; ?>
            
                <!-- Rating and Reviews Section -->
                <?php if ((!empty($combined_rating) && $combined_rating > 0) || !empty($current_listing_id)): ?>
                    <div class="glass-rating-section">
                        <div class="glass-stars">
                            <?php 
                            $rating_value = floatval($combined_rating);
                            $full_stars = floor($rating_value);
                            $half_star = ($rating_value - $full_stars) >= 0.5;
                            $empty_stars = 5 - $full_stars - ($half_star ? 1 : 0);
                            
                            for ($i = 0; $i < $full_stars; $i++) {
                                echo '<span class="glass-star filled">★</span>';
                            }
                            
                            if ($half_star) {
                                echo '<span class="glass-star half">★</span>';
                            }
                            
                            for ($i = 0; $i < $empty_stars; $i++) {
                                echo '<span class="glass-star empty">☆</span>';
                            }
                            ?>
                        </div>
                        <?php if ($combined_rating > 0): ?>
                            <span class="glass-rating-number"><?php echo esc_html( number_format($combined_rating, 1) ); ?></span>
                        <?php endif; ?>
                        
                        <span class="glass-review-wrapper">
                        <?php
                        /*
                         * The link TARGET is chosen from $reviews_link alone, and the
                         * LABEL from $combined_reviews alone. They used to be decided
                         * together: the "0 reviews" branch hard-coded the on-page
                         * anchor, so a listing that had a real Google reviews URL but
                         * a zero count (every imported listing, before the importer
                         * field-alias fix) silently scrolled the visitor to the bottom
                         * of the page instead of opening Google.
                         */
                        $reviews_is_external = ! empty( $reviews_link );
                        $reviews_href        = $reviews_is_external ? $reviews_link : '#tkd-customer-reviews';
                        $reviews_label       = sprintf(
                            /* translators: %s: number of reviews */
                            _n( '%s review', '%s reviews', (int) $combined_reviews, 'turnkey-directories' ),
                            number_format( (int) $combined_reviews )
                        );
                        ?>
                            (<a href="<?php echo esc_url($reviews_href); ?>"
                               <?php if ($reviews_is_external): ?>target="_blank" rel="noopener nofollow"<?php endif; ?>
                               class="glass-reviews-link"><?php echo esc_html($reviews_label); ?></a>)
                        </span>
                </div>
            <?php endif; ?>
            
            <!-- Status Badges -->
            <div class="glass-status-badges">
                <?php if (!empty($normalized_hours)): ?>
                <?php
                // PR-17 (audit §11 High): the previous markup used a
                // `<span role="button">` which fails to announce as a
                // real button to assistive tech and didn't activate on
                // Enter/Space. Native `<button type="button">` solves
                // both at once, gives us free keyboard support, and
                // doesn't need explicit tabindex.
                ?>
                <div class="glass-hours-container">
                    <button type="button"
                          class="glass-status-badge hours-clickable <?php echo esc_attr($is_open ? 'status-open' : 'status-closed'); ?>"
                          id="glass-hours-toggle"
                          aria-label="<?php echo esc_attr($is_open ? __('Open — show hours', 'turnkey-directories') : __('Closed — show hours', 'turnkey-directories')); ?>"
                          aria-expanded="false"
                          aria-controls="glass-hours-dropdown">
                        <i class="fas fa-clock" aria-hidden="true"></i>
                        <?php echo esc_html($is_open ? __('Open', 'turnkey-directories') : __('Closed', 'turnkey-directories')); ?>
                        <i class="fas fa-chevron-down glass-dropdown-arrow" aria-hidden="true"></i>
                    </button>
                    <div class="glass-hours-dropdown" id="glass-hours-dropdown" role="region" aria-labelledby="glass-hours-toggle" aria-hidden="true">
                        <div class="glass-hours-list">
                            <?php 
                            $days_order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                            $today_name = strtolower(gmdate('l'));
                            $today_formatted = ucfirst($today_name);
                            $today_key = $today_name;
                            $today_hours = isset($normalized_hours[$today_key]) ? $normalized_hours[$today_key] : 'Closed';
                            $formatted_today_hours = turnkeydir_format_hours_ampm($today_hours, true);
                            ?>
                            <div class="glass-hours-row glass-today">
                                <span class="glass-day-name"><?php echo esc_html($today_formatted); ?></span>
                                <span class="glass-hours-time"><?php echo esc_html($formatted_today_hours); ?></span>
                            </div>
                            <?php 
                            $today_index = array_search($today_formatted, $days_order);
                            $remaining_days = [];
                            for ($i = 1; $i < 7; $i++) {
                                $next_index = ($today_index + $i) % 7;
                                $remaining_days[] = $days_order[$next_index];
                            }
                            foreach ($remaining_days as $day): 
                                $day_key = strtolower($day);
                                $hours_value = isset($normalized_hours[$day_key]) ? $normalized_hours[$day_key] : 'Closed';
                                $formatted_hours_value = turnkeydir_format_hours_ampm($hours_value, true);
                            ?>
                            <div class="glass-hours-row">
                                <span class="glass-day-name"><?php echo esc_html($day); ?></span>
                                <span class="glass-hours-time"><?php echo esc_html($formatted_hours_value); ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($is_claimed == 1): ?>
                <span class="glass-status-badge status-claimed">
                    <i class="fas fa-shield-alt"></i> Claimed
                </span>
                <?php endif; ?>

                <?php if ($is_sponsored == 1): ?>
                <span class="glass-status-badge status-sponsored">
                    <i class="fas fa-dollar-sign"></i> Sponsored
                </span>
                <?php endif; ?>

                <?php if (!empty($business->verified)): ?>
                <span class="glass-status-badge status-verified">
                    <i class="fas fa-check-circle"></i> Verified
                </span>
                <?php endif; ?>

                <?php if ($is_claimed != 1): ?>
                <?php /* Extension point: add-ons can render a claim button here. */ do_action( 'turnkeydir_listing_claim_cta', $listing_id, 'header' ); ?>
                <?php endif; ?>
            </div>
        
                <!-- Featured Image Section -->
                <?php if (!empty($featured_image)): ?>
                    <div class="glass-featured-image-container">
                        <div class="glass-featured-image">
                        
            
            <?php if ($is_mapillary): ?>
                
                <?php if ($mapillary_type === 'thumbnail'): ?>
                    <!-- Mapillary Thumbnail Image - Static Only -->
                    <img src="<?php echo esc_url($featured_image); ?>"
                         alt="Street View of <?php echo esc_attr($business_name); ?>"
                         class="mapillary-thumbnail"
                         loading="eager"
                         decoding="async"
                         fetchpriority="high">
                <?php else: ?>
                    <!-- PROGRESSIVE LOADING: Show thumbnail first, load the
                         Mapillary embed on click. -->
                    <div class="mapillary-progressive-container"
                         data-embed-url="<?php echo esc_url($mapillary_embed_url); ?>"
                         style="position: relative; width: 100%; height: 100%; cursor: pointer;">
                        
                        <?php if (!empty($mapillary_thumbnail_url)): ?>
                            <!-- Fast-loading thumbnail (shows immediately) -->
                            <img src="<?php echo esc_url($mapillary_thumbnail_url); ?>"
                                 alt="Street View of <?php echo esc_attr($business_name); ?>"
                                 class="mapillary-preview-thumb"
                                 loading="eager"
                                 decoding="async"
                                 fetchpriority="high">
                        <?php else: ?>
                            <!-- Fallback gradient if no thumbnail available -->
                            <div style="width: 100%; height: 100%; background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%); position: absolute; top: 0; left: 0; z-index: 1;"></div>
                        <?php endif; ?>
                        
                        <!-- Click overlay for 360° view -->
                        <div class="mapillary-click-overlay" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 2; display: flex; flex-direction: column; align-items: center; justify-content: center; background: rgba(0,0,0,0.45); transition: background 0.3s ease;">
                            <div class="mapillary-play-button" style="width: 80px; height: 80px; border-radius: 50%; background: rgba(255,255,255,0.95); display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 20px rgba(0,0,0,0.3); transition: transform 0.3s ease, box-shadow 0.3s ease;">
                                <i class="fas fa-street-view" style="font-size: 32px; color: #4ade80; margin-left: 2px;"></i>
                            </div>
                            <?php /* Most Mapillary coverage is flat perspective photography, not
                                     360° panoramas — the old blanket "360° View" label promised
                                     something the majority of listings can't deliver. */ ?>
                            <p style="margin-top: 16px; color: #fff; font-size: 16px; font-weight: 600; text-shadow: 0 2px 4px rgba(0,0,0,0.5);"><?php esc_html_e('Click for Interactive Street View', 'turnkey-directories'); ?></p>
                            <p style="margin-top: 4px; color: #fff; font-size: 13px; text-shadow: 0 1px 2px rgba(0,0,0,0.5);"><?php esc_html_e('Look around and walk down the street', 'turnkey-directories'); ?></p>
                        </div>
                        
                        <!-- Hidden iframe container (shown after click) -->
                        <div class="mapillary-iframe-wrapper" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 3; display: none;">
                            <!-- Loading spinner -->
                            <div class="mapillary-loading-spinner" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; z-index: 1;">
                                <div style="width: 50px; height: 50px; border: 4px solid rgba(255,255,255,0.2); border-top: 4px solid #4ade80; border-radius: 50%; animation: mapillary-spin 1s linear infinite; margin: 0 auto 1rem;"></div>
                                <p style="color: rgba(255,255,255,0.9); font-size: 0.9rem;"><?php esc_html_e('Loading street view…', 'turnkey-directories'); ?></p>
                            </div>
                            <!-- Interactive Mapillary embed. NO min-height: the
                                 featured-image container is ~300px tall with
                                 overflow:hidden, so an oversized iframe was clipped —
                                 the controls were cut off and only the top crop (sky)
                                 showed. The iframe must fill the container exactly. -->
                            <iframe
                                class="mapillary-embed-iframe"
                                allowfullscreen
                                title="Interactive Street View - <?php echo esc_attr($business_name); ?>"
                                allow="accelerometer; gyroscope; magnetometer; fullscreen"
                                style="border:0; width: 100%; height: 100%; opacity: 0; transition: opacity 0.3s ease;"
                                frameborder="0"
                                sandbox="allow-scripts allow-same-origin allow-popups allow-forms">
                            </iframe>
                        </div>
                    </div>
                    
<?php
// Block 2 (mapillary keyframe + hover): extracted to public/css/turnkeydir-single-listing-inline.css
// in PR-25 (v2.16.7, Phase 3). See that file for the full content.
?>
                    
                    <?php
                    // wp.org review: the Mapillary progressive-loader moved to the
                    // enqueued public/js/turnkeydir-single-mapillary-embed.js; still enqueued
                    // here, inside the embed-present branch, so behavior is unchanged.
                    wp_enqueue_script( 'turnkeydir-single-mapillary-embed', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-single-mapillary-embed.js', array(), TURNKEYDIR_VERSION, true );
                    ?>
                <?php endif; ?>
                            <?php else: ?>
                                <img src="<?php echo esc_url($featured_image); ?>" 
                                     alt="<?php echo esc_attr($business_name); ?>" 
                                     loading="lazy"
                                     decoding="async"
                                     fetchpriority="high"
                                     style="width: 100%; height: 100%; object-fit: cover;">
                                     
                                <!-- Action buttons overlay for regular images -->
                                <div class="glass-image-overlay">
                                    <div class="glass-image-overlay-actions">
                                        <button class="glass-image-btn" data-tkd-action="share-location" aria-label="Share location of <?php echo esc_attr($business_name); ?>" type="button">
                                            <i class="fas fa-share"></i>
                                            Share
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
                        <!-- Image Controls and Info -->
                        <div class="glass-image-controls">
                            <?php if ($is_mapillary): ?>
                                <div class="glass-image-info">
                                    <i class="fas fa-street-view"></i>
                                    <span>Street View</span>
            </div>
                            <?php else: ?>
                                <div class="glass-image-info">
                                    <i class="fas fa-camera"></i>
                                    <span>Business Photo</span>
        </div>
                            <?php endif; ?>
                </div>
                </div>
                
                <!-- Fullscreen Modal for Mobile Mapillary Street View -->
                <?php if ($is_mapillary && $mapillary_type === 'embed'): ?>
                <div class="mapillary-fullscreen-modal" id="mapillary-fullscreen-modal" style="display: none;">
                    <div class="mapillary-modal-backdrop"></div>
                    <div class="mapillary-modal-content">
                        <button class="mapillary-modal-close" id="mapillary-modal-close-btn" aria-label="Close street view" style="position: fixed !important; top: 70px !important; right: 16px !important; z-index: 999999 !important; width: 36px !important; height: 36px !important; border-radius: 50% !important; background: rgba(0,0,0,0.4) !important; border: none !important; display: flex !important; align-items: center !important; justify-content: center !important; cursor: pointer !important; box-shadow: 0 2px 8px rgba(0,0,0,0.3) !important; padding: 0 !important; margin: 0 !important; opacity: 1 !important; visibility: visible !important; transition: background 0.2s ease, transform 0.2s ease !important;">
                            <span class="mapillary-close-x" style="position: relative !important; width: 18px !important; height: 18px !important; display: block !important;">
                                <span style="position: absolute !important; top: 50% !important; left: 0 !important; width: 100% !important; height: 2px !important; background: #ffffff !important; transform: translateY(-50%) rotate(45deg) !important; border-radius: 1px !important;"></span>
                                <span style="position: absolute !important; top: 50% !important; left: 0 !important; width: 100% !important; height: 2px !important; background: #ffffff !important; transform: translateY(-50%) rotate(-45deg) !important; border-radius: 1px !important;"></span>
                            </span>
                        </button>
                        <div class="mapillary-modal-iframe-wrapper">
                            <div class="mapillary-modal-loading-spinner">
                                <div class="mapillary-spinner-circle"></div>
                                <p><?php esc_html_e('Loading street view…', 'turnkey-directories'); ?></p>
                            </div>
                            <iframe
                                class="mapillary-modal-iframe"
                                allowfullscreen
                                title="Interactive Street View - <?php echo esc_attr($business_name); ?>"
                                allow="accelerometer; gyroscope; magnetometer; fullscreen"
                                frameborder="0"
                                sandbox="allow-scripts allow-same-origin allow-popups allow-forms">
                            </iframe>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php else: ?>
                    <!-- Fallback for businesses without images -->
                    <div class="glass-featured-image-container">
                        <div class="glass-featured-image glass-no-image">
                            <div class="glass-fallback-content">
                                <i class="fas fa-building glass-fallback-icon"></i>
                                <h3 class="glass-fallback-title"><?php echo esc_html($business_name); ?></h3>
                                <p class="glass-fallback-subtitle">
                                    <?php echo esc_html($category ? $category : 'Business'); ?>
                                    <?php if (!empty($city)): ?>
                                        in <?php echo esc_html($city); ?>
                                    <?php endif; ?>
                                </p>
                                <div class="glass-fallback-message">
                                    <p class="glass-claim-text">
                                        <i class="fas fa-exclamation-circle"></i>
                                        This business has not been claimed yet
                                    </p>
                                    <p class="glass-help-text">
                                        Know this business? Help others by uploading photos
                                    </p>
                                    <p style="margin-top:12px;">
                                        <?php /* Extension point: add-ons can render a claim button here. */ do_action( 'turnkeydir_listing_claim_cta', $listing_id, 'fallback' ); ?>
                                    </p>
            </div>
        </div>
        
                            <!-- Action buttons overlay -->
                            <div class="glass-fallback-actions">
                                <button class="glass-image-btn" data-tkd-action="share-location">
                                    <i class="fas fa-share"></i>
                                    Share
                    </button>
        </div>
                        </div>
                        
                        <div class="glass-image-controls">
                            <div class="glass-image-info">
                                <i class="fas fa-info-circle"></i>
                                <span>No image available</span>
                                </div>
                            </div>
                    </div>
                <?php endif; ?>
            </div>
                                </div>
    </div>
    
    <!-- Ad Banner Card 1 (top) -->
    <?php
    /* Ad zone: top. Pro attaches TURNKEYDIR_Ad_Banners::render_ad_zone (honors the
       per-listing ad_free upgrade). No-op in Free. */
    do_action('turnkeydir_listing_ad_zone', 'top', $listing_id);
    ?>
    
    <!-- Action Buttons Glass Card -->
    <div class="glass-card-wrapper position-center" style="min-height: auto !important; height: auto !important;">
        <div class="glass-card-top" style="min-height: auto !important; height: auto !important;">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-tools"></i> Quick Actions</h3>
                </div>
                <div class="glass-section-content" style="min-height: auto !important; height: auto !important; padding-bottom: 0 !important;">
                    <div class="glass-action-grid" style="margin: 0 !important;">
                        <!-- Book Button (Always Present) -->
                        <?php if (!empty($booking_link)): ?>
                            <a href="<?php echo esc_url($booking_link); ?>" target="_blank" rel="noopener noreferrer" class="glass-action-btn book-btn active" aria-label="Book appointment with <?php echo esc_attr($business_name); ?>">
                                <i class="fas fa-calendar-check" aria-hidden="true"></i>
                                <span>Book</span>
                                        </a>
                                    <?php else: ?>
                            <div class="glass-action-btn book-btn disabled">
                                <i class="fas fa-calendar-check"></i>
                                <span>Book</span>
                                </div>
                        <?php endif; ?>

                        <!-- Website Button (Always Present) -->
                        <?php if (!empty($website)): ?>
                            <a href="<?php echo esc_url($website); ?>" target="_blank" rel="noopener noreferrer" class="glass-action-btn website-btn active" aria-label="Visit website of <?php echo esc_attr($business_name); ?>">
                                <i class="fas fa-globe" aria-hidden="true"></i>
                                <span>Website</span>
                                        </a>
                                    <?php else: ?>
                            <div class="glass-action-btn website-btn disabled">
                                <i class="fas fa-globe"></i>
                                <span>Website</span>
                                </div>
                        <?php endif; ?>

                        <!-- Directions Button (Always Present) -->
                        <?php if (!empty($address_display)): ?>
                            <a href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . urlencode($address_display) ); ?>" target="_blank" rel="noopener noreferrer" class="glass-action-btn directions-btn active" aria-label="Get directions to <?php echo esc_attr($business_name); ?>">
                                <i class="fas fa-directions" aria-hidden="true"></i>
                                <span>Directions</span>
                                        </a>
                                    <?php else: ?>
                            <div class="glass-action-btn directions-btn disabled">
                                <i class="fas fa-directions"></i>
                                <span>Directions</span>
                                </div>
                        <?php endif; ?>

                        <!-- Call Button (Always Present) -->
                        <?php if (!empty($phone)): ?>
                            <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $phone)); ?>" class="glass-action-btn call-btn active" aria-label="Call <?php echo esc_attr($business_name); ?> at <?php echo esc_attr($phone); ?>">
                                <i class="fas fa-phone" aria-hidden="true"></i>
                                <span>Call</span>
                                        </a>
                                    <?php else: ?>
                            <div class="glass-action-btn call-btn disabled">
                                <i class="fas fa-phone"></i>
                                <span>Call</span>
                            </div>
                                    <?php endif; ?>
                    </div>
                </div>
            </div>
                                </div>
                            </div>
                            
    <?php include TURNKEYDIR_PLUGIN_DIR . 'public/templates/partials/business-description.php'; ?>

    <!-- Video Embed -->
    <?php
    $video_url = turnkeydir_get_field($business, 'video_url');
    if (!empty($video_url) && apply_filters('turnkeydir_show_listing_section', true, $listing_id, 'video')):
        $is_youtube = preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $video_url, $yt_matches);
        $is_vimeo = preg_match('/vimeo\.com\/(\d+)/', $video_url, $vm_matches);
    ?>
<?php
// Block 4 (#tkd-video-card): extracted to public/css/turnkeydir-single-listing-inline.css
// in PR-25 (v2.16.7, Phase 3). See that file for the full content.
?>
    <div class="glass-card-wrapper compact-card position-center" id="tkd-video-card">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-video"></i> Business Video</h3>
                </div>
                <div class="glass-section-content">
                    <div class="tkd-video-container">
                        <?php if ($is_youtube): ?>
                            <iframe src="https://www.youtube.com/embed/<?php echo esc_attr($yt_matches[1]); ?>?rel=0"
                                    frameborder="0" allowfullscreen loading="lazy"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"></iframe>
                        <?php elseif ($is_vimeo): ?>
                            <iframe src="https://player.vimeo.com/video/<?php echo esc_attr($vm_matches[1]); ?>"
                                    frameborder="0" allowfullscreen loading="lazy"
                                    allow="autoplay; fullscreen; picture-in-picture"></iframe>
                        <?php else: ?>
                            <video controls preload="metadata">
                                <source src="<?php echo esc_url($video_url); ?>" type="video/mp4">
                                Your browser does not support the video tag.
                            </video>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Custom CTA Banner -->
    <?php
    $cta_type      = turnkeydir_get_field($business, 'cta_type', 'text');
    $cta_text      = turnkeydir_get_field($business, 'cta_text');
    $cta_url       = turnkeydir_get_field($business, 'cta_url');
    $cta_color     = turnkeydir_get_field($business, 'cta_color');
    $cta_desc      = turnkeydir_get_field($business, 'cta_description');
    $cta_btn_text  = turnkeydir_get_field($business, 'cta_button_text');
    $cta_image     = turnkeydir_get_field($business, 'cta_image_url');

    // Use CTA color if set and not white/near-white, otherwise fall back to site accent
    $btn_color = $accent_color;
    if (!empty($cta_color) && $cta_color !== '#ffffff' && $cta_color !== '#fff') {
        $chk = ltrim($cta_color, '#');
        if (strlen($chk) === 6 && ctype_xdigit($chk)) {
            $cr = hexdec(substr($chk, 0, 2));
            $cg = hexdec(substr($chk, 2, 2));
            $cb = hexdec(substr($chk, 4, 2));
            if ($cr < 240 || $cg < 240 || $cb < 240) {
                $btn_color = $cta_color;
            }
        }
    }
    $btn_hex = ltrim($btn_color, '#');
    $br = absint(hexdec(substr($btn_hex, 0, 2)));
    $bg = absint(hexdec(substr($btn_hex, 2, 2)));
    $bb = absint(hexdec(substr($btn_hex, 4, 2)));

    $cta_has_text  = !empty($cta_text) && !empty($cta_url);
    $cta_has_image = !empty($cta_image);
    $cta_show      = apply_filters('turnkeydir_show_listing_section', true, $listing_id, 'cta')
                     && (($cta_type === 'text' && $cta_has_text) || ($cta_type === 'image' && $cta_has_image));

    if ($cta_show):
    ?>
    <div class="glass-card-wrapper banner-card position-center<?php echo esc_attr($cta_type === 'image' ? ' tkd-ad-type-fullbleed' : ''); ?>">
        <?php if ($cta_type === 'image'): ?>
            <div class="tkd-cta-card tkd-cta-card-image" style="border:1px solid rgba(0,0,0,0.08);border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,0.08);">
                <?php if (!empty($cta_url)): ?>
                    <a href="<?php echo esc_url($cta_url); ?>" target="_blank" rel="noopener noreferrer" style="display:block;">
                        <img src="<?php echo esc_url($cta_image); ?>" alt="<?php echo esc_attr($cta_text ?: __('Sponsored', 'turnkey-directories')); ?>" class="tkd-cta-img" />
                    </a>
                <?php else: ?>
                    <img src="<?php echo esc_url($cta_image); ?>" alt="<?php echo esc_attr($cta_text ?: __('Sponsored', 'turnkey-directories')); ?>" class="tkd-cta-img" />
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="tkd-cta-card" style="border:1px solid rgba(0,0,0,0.08);border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,0.08);padding:24px 28px;text-align:center;">
                <?php if (!empty($cta_text)): ?>
                    <h3 class="tkd-cta-title"><?php echo esc_html($cta_text); ?></h3>
                <?php endif; ?>
                <?php if (!empty($cta_desc)): ?>
                    <p class="tkd-cta-desc"><?php echo esc_html($cta_desc); ?></p>
                <?php endif; ?>
                <?php if (!empty($cta_url)): ?>
                    <a href="<?php echo esc_url($cta_url); ?>" target="_blank" rel="noopener noreferrer"
                       class="tkd-cta-button"
                       style="display:inline-flex;align-items:center;gap:8px;padding:12px 24px;border-radius:12px;font-size:0.9rem;font-weight:600;text-decoration:none;white-space:nowrap;cursor:pointer;transition:all 0.3s ease;background:linear-gradient(135deg,rgba(<?php echo esc_attr( "$br,$bg,$bb" ); ?>,0.9),rgba(<?php echo esc_attr( "$br,$bg,$bb" ); ?>,0.7));border:2px solid rgba(<?php echo esc_attr( "$br,$bg,$bb" ); ?>,0.8);color:#fff;text-shadow:0 1px 2px rgba(0,0,0,0.3);box-shadow:0 4px 12px rgba(<?php echo esc_attr( "$br,$bg,$bb" ); ?>,0.4);">
                        <?php echo esc_html($cta_btn_text ?: $cta_text); ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Business Highlights -->
    <?php
    $highlights_json = turnkeydir_get_field($business, 'business_highlights');
    $highlights = !empty($highlights_json) ? json_decode($highlights_json, true) : array();
    if (!empty($highlights) && apply_filters('turnkeydir_show_listing_section', true, $listing_id, 'highlights')):
        $all_highlights = apply_filters('turnkeydir_listing_highlights_registry', array());
    ?>
    <div class="glass-card-wrapper compact-card position-center">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-award"></i> Business Highlights</h3>
                </div>
                <div class="glass-section-content">
                    <div class="glass-highlights-grid">
                        <?php foreach ($highlights as $slug):
                            if (!isset($all_highlights[$slug])) continue;
                            $info = $all_highlights[$slug];
                        ?>
                        <div class="glass-highlight-tag">
                            <i class="fas <?php echo esc_attr($info['icon']); ?>"></i>
                            <span><?php echo esc_html($info['label']); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Business Specialties Glass Card -->
    <?php if (!empty($business_specialties)): ?>
    <div class="glass-card-wrapper compact-card position-center">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <?php
                    // Category-level framing: these tags describe services common to
                    // the niche, not verified attributes of this specific business.
                    ?>
                    <h3><i class="fas fa-tools"></i> <?php
                    if (!empty($category)) {
                        /* translators: %s: business niche/category name */
                        echo esc_html(sprintf(__('Common %s services', 'turnkey-directories'), $category));
                    } else {
                        echo esc_html__('Common services', 'turnkey-directories');
                    }
                    ?></h3>
                </div>
                <div class="glass-section-content">
                    <div class="glass-specialties-grid">
                        <?php foreach ($business_specialties as $specialty): ?>
                        <div class="glass-specialty-tag">
                            <i class="fas fa-check-circle"></i>
                            <span><?php echo esc_html($specialty); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
                    
    <!-- Two Column Layout Container -->
    <div class="glass-two-column-container">
        <!-- Left Column -->
        <div class="glass-column glass-column-left">
            <!-- Business Hours Glass Card -->
                    <?php if (!empty($normalized_hours)): ?>
            <div class="glass-card-wrapper position-center">
                <div class="glass-card-top">
                    <div class="glass-border-overlay-1"></div>
                    <div class="glass-border-overlay-2"></div>
                    <div class="glass-card-content">
                        <div class="glass-section-header">
                            <h3><i class="fas fa-clock"></i> Business Hours</h3>
                            </div>
                        <div class="glass-section-content">
                            <div class="glass-hours-grid">
                                <?php 
                                $today_name = strtolower(gmdate('l'));
                                foreach ($normalized_hours as $day => $hours): 
                                    $is_today = strtolower($day) === $today_name;
                                    $class = $is_today ? ' today' : '';
                                    $display_hours = turnkeydir_format_hours_ampm($hours, false);
                                ?>
                                    <div class="glass-hours-item<?php echo esc_attr( $class ); ?>">
                                        <span class="glass-day"><?php echo esc_html(ucfirst($day)); ?></span>
                                        <span class="glass-hours"><?php echo esc_html($display_hours); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right Column -->
        <div class="glass-column glass-column-right">
            
            <?php include TURNKEYDIR_PLUGIN_DIR . 'public/templates/partials/contact-info.php'; ?>
        
            </div>
        </div>
        
    <!-- Map Glass Card - Wide -->
        <?php if ($has_map): ?>
    <div class="glass-card-wrapper wide-card position-center">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-map"></i> Location & Directions</h3>
                    </div>
                <div class="glass-section-content">
                    <?php
                    ?>
                    <div class="glass-map-container" id="tkd-map" data-lat="<?php echo esc_attr($latitude); ?>" data-lng="<?php echo esc_attr($longitude); ?>" data-title="<?php echo esc_attr($business_name); ?>" style="height: 300px; background: rgba(255,255,255,0.1); border-radius: 12px;">
                        <div style="padding: 20px; text-align: center; color: var(--tkd-text-color);">Loading map...</div>
                    </div>
                    <div class="glass-map-info">
                        <div class="glass-address-info">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo esc_html($address_display); ?></span>
                        </div>
                        <div class="glass-status-indicator <?php echo esc_attr($is_open ? 'open' : 'closed'); ?>">
                            <i class="fas fa-clock"></i>
                            <span><?php echo esc_html($is_open ? __('Open', 'turnkey-directories') : __('Closed', 'turnkey-directories')); ?></span>
                        </div>
                    </div>
                </div>
            </div>
                </div>
    </div>
    <?php endif; ?>
    
    <!-- Ad Banner Card 2 (middle) -->
    <?php
    /* Ad zone: middle. Pro attaches the renderer; no-op in Free. */
    do_action('turnkeydir_listing_ad_zone', 'middle', $listing_id);
    ?>
    
    <!-- Social Media Glass Card - Compact -->
    <div class="glass-card-wrapper compact-card social-card position-center">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-share-alt"></i> Social Media & Online Presence</h3>
                </div>
                <div class="glass-section-content">
                    <div class="glass-social-grid-compact">
                    <?php
                        // Define all social media platforms with their data - like older version
                    $social_platforms = [
                        'facebook' => [
                                'icon' => 'fab fa-facebook-f',
                            'name' => 'Facebook',
                            'url' => $facebook,
                                'available' => !empty($facebook)
                        ],
                        'instagram' => [
                                'icon' => 'fab fa-instagram',
                            'name' => 'Instagram', 
                            'url' => $instagram,
                                'available' => !empty($instagram)
                        ],
                        'twitter' => [
                                'icon' => 'fab fa-twitter',
                            'name' => 'Twitter',
                            'url' => $twitter,
                                'available' => !empty($twitter)
                        ],
                        'linkedin' => [
                                'icon' => 'fab fa-linkedin-in',
                            'name' => 'LinkedIn',
                            'url' => $linkedin,
                                'available' => !empty($linkedin)
                        ],
                        'youtube' => [
                                'icon' => 'fab fa-youtube',
                            'name' => 'YouTube',
                            'url' => $youtube,
                                'available' => !empty($youtube)
                        ],
                        'whatsapp' => [
                                'icon' => 'fab fa-whatsapp',
                            'name' => 'WhatsApp',
                            'url' => $whatsapp,
                                'available' => !empty($whatsapp)
                        ]
                    ];
                    
                    // Display all platforms, available and unavailable
                    foreach ($social_platforms as $key => $platform):
                        ?>
                            <?php if ($platform['available']): ?>
                                <a href="<?php echo esc_url($platform['url']); ?>" target="_blank" rel="noopener noreferrer" class="glass-social-item-refined available social-<?php echo esc_attr($key); ?>">
                                    <i class="<?php echo esc_attr($platform['icon']); ?>"></i>
                                    <span><?php echo esc_html($platform['name']); ?></span>
                                </a>
                            <?php else: ?>
                                <a class="glass-social-item-refined unavailable social-<?php echo esc_attr($key); ?>" aria-disabled="true" title="Social media not available">
                                    <i class="<?php echo esc_attr($platform['icon']); ?>"></i>
                                    <span><?php echo esc_html($platform['name']); ?></span>
                                </a>
                            <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
            </div>
        </div>
        
    <!-- Related Businesses Glass Card - Wide -->
    <?php $related_businesses = apply_filters('turnkeydir_related_businesses', $related_businesses, $listing_id); ?>
    <?php if (!empty($related_businesses)): ?>
    <div class="glass-card-wrapper wide-card position-center">
        <div class="glass-card-top">
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            <div class="glass-card-content">
                <div class="glass-section-header">
                    <h3><i class="fas fa-building"></i> Similar Businesses in <?php echo esc_html($city); ?></h3>
                </div>
                <div class="glass-section-content">
                    <div class="glass-related-grid-single-column">
                        <?php foreach ($related_businesses as $related): ?>
                        <div class="glass-related-item">
                            <!-- SEO Dofollow Link wrapping the entire business name -->
                            <div class="glass-related-header">
                                <h4 class="glass-related-business-name">
                                    <a href="<?php echo esc_url($related['url']); ?>" 
                                       target="_blank" 
                                       rel="dofollow" 
                                       class="glass-business-link">
                                        <?php echo esc_html($related['name']); ?>
                                    </a>
                                </h4>
                                <div class="glass-related-rating">
                                    <span class="glass-stars">
                    <?php
                                        $rating_value = $related['rating'];
                                        for ($i = 1; $i <= 5; $i++): 
                                        ?>
                                            <span class="glass-star <?php echo esc_attr($i <= floor($rating_value) ? 'filled' : 'empty'); ?>">★</span>
                                        <?php endfor; ?>
                                    </span>
                                    <span class="glass-rating-number"><?php echo esc_html( number_format($rating_value, 1) ); ?></span>
                                    <?php if ($related['reviews_count'] > 0): ?>
                                        <span class="glass-reviews-text">(<?php echo esc_html( number_format($related['reviews_count']) ); ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                        </div>
                            
                            <div class="glass-related-info">
                                <!-- Business Category in White for Better Visibility -->
                                <div class="glass-related-category"><?php echo esc_html($related['category']); ?></div>
                                
                                <!-- Address -->
                                <div class="glass-related-address">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo esc_html($related['address']); ?>
                                    </div>
                                
                                <!-- Quick action buttons - BIGGER -->
                                <div class="glass-related-actions">
                                    <?php if (!empty($related['phone'])): ?>
                                        <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $related['phone'])); ?>"
                                           class="glass-quick-action-btn-large call-btn" title="Call">
                                            <i class="fas fa-phone"></i>
                                        </a>
                                <?php endif; ?>
                                    
                                    <?php if (!empty($related['website'])): ?>
                                        <a href="<?php echo esc_url($related['website']); ?>" 
                                           target="_blank" 
                                           rel="noopener" 
                                           class="glass-quick-action-btn-large website-btn" title="Website">
                                            <i class="fas fa-globe"></i>
                                        </a>
                            <?php endif; ?>
                            
                                    <a href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . urlencode($related['address']) ); ?>" 
                                       target="_blank" 
                                       rel="noopener" 
                                       class="glass-quick-action-btn-large directions-btn" title="Directions">
                                        <i class="fas fa-directions"></i>
                                    </a>
                            </div>
                            
                                <!-- Status row with claimed status and open/closed - moved below actions -->
                                <div class="glass-related-status-row">
                                    <!-- Claimed/Unclaimed status -->
                                    <?php if ($related['claimed']): ?>
                                        <span class="glass-status-badge claimed">
                                            <i class="fas fa-shield-check"></i>
                                            Claimed
                                        </span>
                                    <?php else: ?>
                                        <span class="glass-status-badge unclaimed">
                                            <i class="fas fa-exclamation-circle"></i>
                                            Unclaimed
                                        </span>
                            <?php endif; ?>
                            
                                    <!-- Open/Closed status -->
                                    <span class="glass-status-badge <?php echo esc_attr($related['is_open'] ? 'open' : 'closed'); ?>">
                                        <i class="fas fa-clock"></i>
                                        <?php echo esc_html($related['is_open'] ? __('Open', 'turnkey-directories') : __('Closed', 'turnkey-directories')); ?>
                                    </span>
                                    
                                    <!-- Sponsored badge if applicable -->
                                    <?php if ($related['sponsored']): ?>
                                        <span class="glass-status-badge sponsored">
                                            <i class="fas fa-star"></i>
                                            Sponsored
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="glass-related-action">
                                <a href="<?php echo esc_url($related['url']); ?>" 
                                   target="_blank" 
                                   rel="dofollow" 
                                   class="glass-view-btn-small">
                                    <i class="fas fa-eye"></i>
                                    View Details
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                            </div>
                            
                    <?php if (count($related_businesses) < 2): ?>
                    <div class="glass-related-notice">
                        <i class="fas fa-info-circle"></i>
                        <span>More businesses in <?php echo esc_html($city); ?> may be available. Check back later for updates!</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Ad Banner Card 3 (bottom) -->
    <?php
    /* Ad zone: bottom. Pro attaches the renderer; no-op in Free. */
    do_action('turnkeydir_listing_ad_zone', 'bottom', $listing_id);
    ?>

    <!-- Customer Reviews: Pro renders the on-site review card + form via turnkeydir_listing_reviews; Free shows only the static header rating (degrades to imported reviews) - Phase 3 step 8b. -->
    <?php do_action( 'turnkeydir_listing_reviews', $current_listing_id ); ?>



    </div> <!-- End glass-main-card -->

    <!-- Right Sidebar Ad Banner - REMOVED -->
</main> <!-- /#tkd-main (PR-17 audit §11) -->

<!--
    Image Modal for Full Size View.

    PR-17 (audit §11 High + Medium):
      - The close control is now a real <button type="button"> (was a
        non-focusable <span>) so keyboard users can dismiss the modal.
        The .glass-modal-close class is preserved so existing CSS
        styles still apply and openImageModal/closeImageModal in the
        JS below continue to attach to the same selector.
      - role="dialog" + aria-modal="true" + aria-labelledby ties
        screen-reader semantics to the WAI-ARIA Authoring Practices
        Guide dialog pattern. The labelled heading is an
        sr-only <h2> so it does not affect the visible glass-card
        layout but is announced on focus.
      - openImageModal/closeImageModal in the script block at the
        bottom of this file have been augmented to (a) trap focus
        inside the modal, (b) move focus to the close button on
        open, and (c) restore focus to whatever element opened the
        modal on close.
-->
<?php /* Review photo image-modal moved to Pro (rendered with the reviews card) - Phase 3 step 8b. */ ?>

<?php
// PR-20 (audit §6, OffloadedContent + NonEnqueuedStylesheet ERRORs):
// the previous cluster of <link rel="preconnect"> hints to Google
// Fonts and CDN providers was REMOVED. Inter and Font Awesome are
// now bundled under public/vendor/, so the preconnects targeted
// resources we no longer fetch.
//
// We still need a system-font fallback declaration before the
// FontAwesome inline subset block below.
?>
<?php
// System-font fallback + the Font Awesome icon subset (bundled-font path).
// Captured via output buffering and attached to a src-less registered
// handle with wp_add_inline_style (no raw style tags).
ob_start();
?>
/* System font fallback for instant display */
body, .glass-business-name, .glass-business-subtitle {
    font-family: var(--tkd-font-family, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif);
}
/* Font Awesome Critical Icons Only */
@font-face{font-family:"Font Awesome 6 Free";font-style:normal;font-weight:900;font-display:swap;src:url(<?php echo esc_url( TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/webfonts/fa-solid-900.woff2' ); ?>) format("woff2")}
.fas{font-family:"Font Awesome 6 Free";font-weight:900}
.fa-clock:before{content:"\f017"}
.fa-chevron-down:before{content:"\f078"}
.fa-tools:before{content:"\f7d9"}
.fa-calendar-check:before{content:"\f274"}
.fa-globe:before{content:"\f0ac"}
.fa-directions:before{content:"\f5eb"}
.fa-phone:before{content:"\f095"}
.fa-info-circle:before{content:"\f05a"}
.fa-address-book:before{content:"\f2b9"}
.fa-map-marker-alt:before{content:"\f3c5"}
.fa-location-arrow:before{content:"\f124"}
.fa-envelope:before{content:"\f0e0"}
.fa-external-link-alt:before{content:"\f35d"}
.fa-share:before{content:"\f064"}
.fa-plus:before{content:"\002b"}
.fa-camera:before{content:"\f030"}
.fa-street-view:before{content:"\f21d"}
.fa-building:before{content:"\f1ad"}
.fa-exclamation-circle:before{content:"\f06a"}
.fa-shield-check:before{content:"\f2f7"}
.fa-dollar-sign:before{content:"\0024"}
.fa-star:before{content:"\f005"}
.fa-spinner:before{content:"\f110"}
/* Social Media Icons - Brand Font */
@font-face{font-family:"Font Awesome 6 Brands";font-style:normal;font-weight:400;font-display:swap;src:url(<?php echo esc_url( TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/webfonts/fa-brands-400.woff2' ); ?>) format("woff2")}
.fab{font-family:"Font Awesome 6 Brands";font-weight:400}
.fa-facebook-f:before{content:"\f39e"}
.fa-facebook:before{content:"\f09a"}
.fa-instagram:before{content:"\f16d"}
.fa-twitter:before{content:"\f099"}
.fa-linkedin-in:before{content:"\f0e1"}
.fa-linkedin:before{content:"\f08c"}
.fa-youtube:before{content:"\f167"}
.fa-whatsapp:before{content:"\f232"}

/* Additional missing icons */
.fa-upload:before{content:"\f093"}
.fa-image:before{content:"\f03e"}
.fa-file-upload:before{content:"\f574"}
.fa-paperclip:before{content:"\f0c6"}
.fa-paper-plane:before{content:"\f1d8"}
<?php
$turnkeydir_single_font_css = ob_get_clean();
wp_register_style('turnkeydir-single-fonts', false, array(), TURNKEYDIR_VERSION);
wp_enqueue_style('turnkeydir-single-fonts');
wp_add_inline_style('turnkeydir-single-fonts', $turnkeydir_single_font_css);
?>

<!-- Preload Critical Resources -->
<!-- Font preloads removed - fonts load via stylesheets to prevent 404 errors -->

<?php /* Review AJAX config (turnkeydir_ajax) moved to Pro with the reviews card - Phase 3 step 8b. */ ?>

<?php // v2.14.20: inline CSS block extracted to public/css/turnkeydir-listing-template.css — see bin/extract-template-css.py. Enqueued globally. ?>

<!-- 
    Phase 2-8 Note: JavaScript Extraction Candidates
    ==========================================
    This script block contains mostly pure JavaScript that could be extracted:
    - toggleAboutText(), shareLocation() - UI functions
    - initializeAnimations(), createRippleEffect() - Animation utilities
    
    Dependencies on PHP AJAX config defined earlier in the template.
    Functions shareLocation, fallbackCopyTextToClipboard are consolidation 
    candidates for Phase 2-9 shared functions.
-->
<?php
// wp.org review: the single-listing interaction/map scripts moved to the
// enqueued public/js/turnkeydir-single-listing.js; per-page data (accent + bundled
// Leaflet URLs) is attached via wp_add_inline_script + wp_json_encode
// (type-faithful). $accent_color is in scope here.
wp_enqueue_script( 'turnkeydir-single-listing', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-single-listing.js', array(), TURNKEYDIR_VERSION, true );
wp_add_inline_script( 'turnkeydir-single-listing', 'window.turnkeydirSingleListing = ' . wp_json_encode( array(
    'accentColor' => $accent_color,
    'leafletCss'  => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css',
    'leafletJs'   => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js',
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>

<?php
// Generate and output LocalBusiness schema markup for SEO
// Output at end of body to avoid blocking critical rendering path
if ($business && class_exists('TURNKEYDIR_Listing')) {
    try {
        $turnkeydir_schema_array = TURNKEYDIR_Listing::generate_schema_array($business);
        if (!empty($turnkeydir_schema_array)) {
            echo '<script type="application/ld+json">' . "\n";
            // JSON-LD structured data. The JSON_HEX_* flags hex-escape <, >, &,
            // ' and " inside string values, so a literal </script> in any
            // listing field cannot break out of this block.
            echo wp_json_encode($turnkeydir_schema_array, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . "\n";
            echo '</script>' . "\n";
        }
    } catch (\Throwable $e) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('TurnkeyDir Schema output error: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
        }
    }
}
?>

<?php
// Block 7 (review form + similar businesses): extracted to public/css/turnkeydir-single-listing-inline.css
// in PR-25 (v2.16.7, Phase 3). See that file for the full content.
?>

<?php 
// Fire action hook after listing content
do_action('turnkeydir_after_single_listing', $business->id, $business);
?>

<?php if (!$is_claimed): ?>
    <?php /* Extension point: add-ons can render a claim modal here. */ ?>
    <?php do_action( 'turnkeydir_listing_claim_modal', $listing_id ); ?>
<?php endif; ?>

<?php
// Block 9 (mobile @media fixes): extracted to public/css/turnkeydir-single-listing-inline.css
// in PR-25 (v2.16.7, Phase 3). See that file for the full content.
?>

<?php
turnkeydir_get_footer();
?>


<?php
}
turnkeydir_render_single_listing_template();
