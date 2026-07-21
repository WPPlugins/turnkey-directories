<?php

/**
 * Shared listing-creation core for the Free plugin.
 *
 * Holds the reusable listing-creation logic (slug generation, data
 * sanitization, single-row insert) plus the Mapillary image-fetch machinery.
 * Both the manual "Add a Listing" form (Free) and the bulk CSV/XLSX importer
 * (Pro add-on) build listings through this class, so the insert/sanitize/slug
 * behavior stays identical across both paths.
 *
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/includes
 */
// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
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

class TURNKEYDIR_Listing_Core {

    // Constants for cron hook
    const MAPILLARY_CRON_HOOK = 'turnkeydir_fetch_mapillary_image';

    /**
     * Required columns for a listing
     */
    private static $required_columns = array(
        'business_niche', 'country', 'state', 'city', 'business_name'
    );

    /**
     * Initialize the listing core - register Mapillary hooks.
     */
    public static function init() {
        // Register cron hook for Mapillary image fetching
        add_action(self::MAPILLARY_CRON_HOOK, array(__CLASS__, 'turnkeydir_fetch_mapillary_image_task'), 10, 1);

        // Register another hook to check for pending Mapillary jobs on admin init
        add_action('admin_init', array(__CLASS__, 'check_pending_mapillary_jobs'));
    }

    /**
     * Create a single new listing in the database.
     *
     * The single-row insert used by BOTH the manual "Add a Listing" form
     * (Free) and the bulk importer (Pro). Mirrors the per-row insert logic
     * from the importer's process_batch() so behavior is identical.
     *
     * @param array $data Raw listing field data (field_name => value).
     * @return int|WP_Error The new listing ID on success, WP_Error on failure.
     */
    public static function create_new_listing($data) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // Get all possible field names from the database table
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
        $field_definitions = TURNKEYDIR_Activator::get_all_possible_listing_fields();

        // Create mapping of field names to their types for validation
        $field_types = array();
        foreach ($field_definitions as $field) {
            $field_types[$field['name']] = $field['type'];
        }

        // Transform and sanitize the listing data
        $sanitized_listing = self::sanitize_listing_data($data, $field_types);

        // Make sure required fields are present
        foreach (self::$required_columns as $required_field) {
            if (empty($sanitized_listing[$required_field])) {
                return new WP_Error('turnkeydir_missing_required', "Required field '{$required_field}' is missing.");
            }
        }

        // Generate slug if not provided
        if (!isset($sanitized_listing['slug']) || empty($sanitized_listing['slug'])) {
            $sanitized_listing['slug'] = self::generate_slug((object)$sanitized_listing);
        }

        // Ensure the slug is unique. If a listing already exists with this slug,
        // append -2, -3, … until we find a free one (manual create can collide
        // with imported listings or earlier manual entries).
        $base_slug = $sanitized_listing['slug'];
        $suffix = 1;
        while ((int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE slug = %s",
            $sanitized_listing['slug']
        )) > 0) {
            $suffix++;
            $sanitized_listing['slug'] = $base_slug . '-' . $suffix;
        }

        // Set default values for system fields
        $sanitized_listing['is_edited'] = 0;
        $sanitized_listing['created_at'] = current_time('mysql');
        $sanitized_listing['updated_at'] = current_time('mysql');

        // Build the SQL for this particular row
        $field_names = array_keys($sanitized_listing);
        $field_values = array_values($sanitized_listing);

        $placeholders = array();
        $sql_values = array();

        foreach ($field_names as $i => $field) {
            if (isset($field_types[$field])) {
                $type = $field_types[$field];
                if (stripos($type, 'DECIMAL') !== false || stripos($type, 'FLOAT') !== false) {
                    $placeholders[] = '%f';
                } else if (stripos($type, 'INT') !== false) {
                    $placeholders[] = '%d';
                } else {
                    $placeholders[] = '%s';
                }
                $sql_values[] = $field_values[$i];
            } else {
                // For fields not in schema, default to string
                $placeholders[] = '%s';
                $sql_values[] = $field_values[$i];
            }
        }

        // Execute the SQL (simple like old version)
        $sql = "INSERT INTO $table_name (" . implode(', ', $field_names) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $prepared_sql = $wpdb->prepare($sql, $sql_values);

        if ($prepared_sql === false) {
            return new WP_Error('turnkeydir_prepare_failed', 'Error preparing SQL query: ' . $wpdb->last_error);
        }

        $result = $wpdb->query($prepared_sql);

        if ($result === false) {
            return new WP_Error('turnkeydir_insert_failed', 'Database insert failed: ' . $wpdb->last_error);
        }

        $listing_id = $wpdb->insert_id;
        if (!$listing_id) {
            return new WP_Error('turnkeydir_no_insert_id', 'Failed to get insert ID after successful insert.');
        }

        // Check if we need to schedule Mapillary lookup.
        // Require both coordinates present, numeric, AND non-zero:
        // a 0 in either coordinate is the "not geocoded" sentinel
        // (see turnkeydir_fetch_mapillary_image_task) and would otherwise
        // queue a fetch that can never succeed.
        $has_coordinates = isset($sanitized_listing['latitude']) &&
                           isset($sanitized_listing['longitude']) &&
                           is_numeric($sanitized_listing['latitude']) &&
                           is_numeric($sanitized_listing['longitude']) &&
                           (float) $sanitized_listing['latitude'] !== 0.0 &&
                           (float) $sanitized_listing['longitude'] !== 0.0;

        if ($has_coordinates) {
            $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
            $mapillary_client_token = $mapillary_enabled ? turnkeydir_get_secret('turnkeydir_mapillary_client_token', '') : '';

            if ($mapillary_enabled && !empty($mapillary_client_token)) {
                if (!wp_next_scheduled(self::MAPILLARY_CRON_HOOK, array($listing_id))) {
                    wp_schedule_single_event(time() + 5, self::MAPILLARY_CRON_HOOK, array($listing_id));
                }
            }
        }

        // Clear caches so the new listing is visible immediately.
        if (class_exists('TURNKEYDIR_Directory')) {
            TURNKEYDIR_Directory::clear_cache();
        }
        if (class_exists('TURNKEYDIR_Dynamic_Routing')) {
            TURNKEYDIR_Dynamic_Routing::clear_country_cache();
        }

        return (int) $listing_id;
    }

    /**
     * Clear the cached single-listing transient for a slug.
     *
     * Mirrors the cache key format used by TURNKEYDIR_Listing::get_listing_by_slug()
     * (transient keyed on the md5 of the slug). Used by the claim-badge fix
     * to force a fresh read after a listing's state changes.
     *
     * @param string $slug The listing slug.
     * @return void
     */
    public static function clear_listing_cache($slug) {
        if (empty($slug)) {
            return;
        }
        delete_transient('turnkeydir_listing_' . md5($slug));
    }

    /**
     * Generate slug for a listing
     *
     * @param object $listing The listing data
     * @return string The generated slug
     */
    public static function generate_slug($listing) {
        // Format each component to create a clean URL
        $business_niche = sanitize_title($listing->business_niche);
        $country = sanitize_title($listing->country);
        $state = sanitize_title($listing->state);
        $city = sanitize_title($listing->city);
        $business_name = sanitize_title($listing->business_name);

        // Add fallbacks for empty values
        if (empty($business_niche)) $business_niche = 'uncategorized';
        if (empty($country)) $country = 'unknown-country';
        if (empty($state)) $state = 'unknown-state';
        if (empty($city)) $city = 'unknown-city';

        // Build the new slug with all components in the correct order
        $slug = sprintf(
            '%s/%s/%s/%s/%s',
            $business_niche,
            $country,
            $state,
            $city,
            $business_name
        );

        // PR-18 (audit §13 Critical): the `turnkeydir_listing_slug` filter
        // was documented in TURNKEYDIR_Hooks since 1.x but never actually
        // applied here, in the REST API, or in the listing editor.
        // Apply it now at the canonical slug-generation site so the
        // documented contract is honored.
        $listing_data = is_object($listing) ? get_object_vars($listing) : (array) $listing;
        $slug = (string) apply_filters('turnkeydir_listing_slug', $slug, $listing_data);

        return $slug;
    }

    /**
     * Check if a URL is from Mapillary
     *
     * @param string $url The URL to check
     * @return bool True if the URL is from Mapillary, false otherwise
     */
    public static function is_mapillary_url($url) {
        return !empty($url) && (strpos($url, 'mapillary.com') !== false);
    }

    /**
     * Sanitize and transform listing data for database insertion
     *
     * @param array $listing Raw listing data
     * @param array $field_types Array mapping field names to their database types
     * @return array Sanitized listing data
     */
    public static function sanitize_listing_data($listing, $field_types) {
        $sanitized = [];

        // First, copy all data from the listing - we'll sanitize as needed
        // REMOVED: Excessive debug logging that was slowing down imports
        foreach ($listing as $field => $value) {
            // Skip if value is null or empty string
            if ($value === null || $value === '') {
                continue;
            }

            // If field doesn't exist in our schema, check if it's a special case
            if (!isset($field_types[$field])) {
                // Directly add some important fields even if they're not in the schema
                if (in_array($field, ['mapillary_image_url', 'photo', 'street_view', 'reviews_link'])) {
                    $sanitized[$field] = sanitize_text_field($value);
                }
                continue;
            }

            $type = $field_types[$field];

            // Sanitize based on field type
            if (stripos($type, 'VARCHAR') !== false || stripos($type, 'TEXT') !== false) {
                // Text fields - sanitize as text
                $sanitized[$field] = sanitize_text_field($value);

                // Special handling for URLs
                if (in_array($field, ['site', 'mapillary_image_url', 'photo', 'reviews_link', 'street_view', 'booking_appointment_link'])) {
                    $sanitized[$field] = esc_url_raw($value);

                    // Extra check for mapillary_image_url - only allow genuine Mapillary URLs
                    if ($field === 'mapillary_image_url' && !self::is_mapillary_url($value)) {
                        // Not a Mapillary URL, remove it completely
                        unset($sanitized[$field]);
                        // REMOVED: Debug log that was called for every listing
                    }
                }

                // Special handling for social media URLs
                if (in_array($field, ['facebook', 'instagram', 'linkedin', 'twitter', 'youtube', 'medium', 'github'])) {
                    $sanitized[$field] = self::sanitize_social_url($value, $field);
                }

                // Special handling for email
                if ($field === 'email_1') {
                    $sanitized[$field] = sanitize_email($value);
                }

                // Special handling for working hours
                if ($field === 'working_hours') {
                    $sanitized[$field] = self::format_working_hours($value);
                }

            } else if (stripos($type, 'DECIMAL') !== false || stripos($type, 'FLOAT') !== false) {
                // Numeric fields with decimal points
                $clean_value = str_replace(',', '.', $value); // Convert comma decimal separators
                if (is_numeric($clean_value)) {
                    $sanitized[$field] = floatval($clean_value);
                }

                // Special handling for ratings to ensure they're in range
                if ($field === 'rating' && isset($sanitized[$field])) {
                    $sanitized[$field] = max(0, min(5, $sanitized[$field]));
                }

                // Special handling for coordinates to ensure they're valid
                if (($field === 'latitude' || $field === 'longitude') && isset($sanitized[$field])) {
                    if ($field === 'latitude' && ($sanitized[$field] < -90 || $sanitized[$field] > 90)) {
                        // Invalid latitude
                        unset($sanitized[$field]);
                    }
                    if ($field === 'longitude' && ($sanitized[$field] < -180 || $sanitized[$field] > 180)) {
                        // Invalid longitude
                        unset($sanitized[$field]);
                    }
                }

            } else if (stripos($type, 'INT') !== false || stripos($type, 'TINYINT') !== false) {
                // Integer fields
                if (is_numeric($value)) {
                    $sanitized[$field] = intval($value);
                }

                // Special handling for boolean fields
                if (in_array($field, ['verified', 'sponsored', 'is_edited'])) {
                    // Convert various boolean representations to 0/1
                    if (is_string($value)) {
                        $value = strtolower(trim($value));
                        if (in_array($value, ['yes', 'true', '1', 'on', 'y'])) {
                            $sanitized[$field] = 1;
                        } else if (in_array($value, ['no', 'false', '0', 'off', 'n'])) {
                            $sanitized[$field] = 0;
                        } else {
                            $sanitized[$field] = intval(!!$value); // Force to 0 or 1
                        }
                    } else {
                        $sanitized[$field] = intval(!!$value); // Force to 0 or 1
                    }
                }

            } else if (stripos($type, 'DATETIME') !== false) {
                // Date fields
                if (strtotime($value)) {
                    $sanitized[$field] = gmdate('Y-m-d H:i:s', strtotime($value));
                }
            }
        }

        // Add the slug field directly from the listing data if it exists
        if (isset($listing['slug']) && !empty($listing['slug'])) {
            $sanitized['slug'] = sanitize_text_field($listing['slug']);
        }

        // REMOVED: Excessive debug logging that was slowing down imports

        return $sanitized;
    }

    /**
     * Sanitize and validate a social media URL
     *
     * @param string $url Raw URL to sanitize
     * @param string $platform Platform name (facebook, twitter, etc.)
     * @return string|null Sanitized URL or null if invalid
     */
    private static function sanitize_social_url($url, $platform) {
        if (empty($url)) {
            return null;
        }

        // Basic sanitization
        $url = esc_url_raw(trim($url));

        // Check for common issues and fix them
        switch ($platform) {
            case 'facebook':
                // Handle different Facebook URL formats
                if (strpos($url, 'facebook.com') === false && strpos($url, 'fb.com') === false) {
                    if (strpos($url, 'facebook.com/') === false && strpos($url, 'fb.com/') === false) {
                        // If it's just a username/page ID, add the facebook.com prefix
                        if (!preg_match('#^https?://#i', $url)) {
                            $url = 'https://facebook.com/' . $url;
                        }
                    }
                }
                break;

            case 'instagram':
                // Handle different Instagram URL formats
                if (strpos($url, 'instagram.com') === false) {
                    if (strpos($url, '@') === 0) {
                        // Handle @username format
                        $url = 'https://instagram.com/' . substr($url, 1);
                    } elseif (!preg_match('#^https?://#i', $url)) {
                        // If it's just a username, add the instagram.com prefix
                        $url = 'https://instagram.com/' . $url;
                    }
                }
                break;

            case 'twitter':
                // Handle different Twitter URL formats
                if (strpos($url, 'twitter.com') === false && strpos($url, 'x.com') === false) {
                    if (strpos($url, '@') === 0) {
                        // Handle @username format
                        $url = 'https://twitter.com/' . substr($url, 1);
                    } elseif (!preg_match('#^https?://#i', $url)) {
                        // If it's just a username, add the twitter.com prefix
                        $url = 'https://twitter.com/' . $url;
                    }
                }
                break;

            case 'linkedin':
                // Handle different LinkedIn URL formats
                if (strpos($url, 'linkedin.com') === false) {
                    if (!preg_match('#^https?://#i', $url)) {
                        // If it's just a username/id, add the linkedin.com prefix
                        if (strpos($url, 'in/') === 0) {
                            $url = 'https://linkedin.com/' . $url;
                        } else {
                            $url = 'https://linkedin.com/in/' . $url;
                        }
                    }
                }
                break;

            case 'youtube':
                // Handle different YouTube URL formats
                if (strpos($url, 'youtube.com') === false && strpos($url, 'youtu.be') === false) {
                    if (!preg_match('#^https?://#i', $url)) {
                        if (strpos($url, '@') === 0) {
                            // Handle @channel format
                            $url = 'https://youtube.com/' . $url;
                        } else {
                            $url = 'https://youtube.com/channel/' . $url;
                        }
                    }
                }
                break;

            // Add cases for other platforms as needed
        }

        return $url;
    }

    /**
     * Format working hours text
     *
     * @param string $hours_text Raw hours text
     * @return string Formatted hours text
     */
    private static function format_working_hours($hours_text) {
        if (empty($hours_text)) {
            return null;
        }

        $hours_text = sanitize_text_field($hours_text);

        // Try to identify and standardize common formats
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $formatted = '';

        // Check if contains day abbreviations and expand them
        foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $abbr) {
            $hours_text = str_replace($abbr, $days[$i], $hours_text);
        }

        // Return the standardized text
        return $hours_text;
    }

    /**
     * Cron task to fetch Mapillary image for a single listing
     *
     * @param int $listing_id The ID of the listing to process.
     * @return bool True if successful, false otherwise
     */
    public static function turnkeydir_fetch_mapillary_image_task($listing_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $listing_id = intval($listing_id);

        turnkeydir_debug_log("[Cron] Starting Mapillary fetch for listing ID", $listing_id);

        // Get listing coordinates
        $listing_coords = $wpdb->get_row($wpdb->prepare(
            "SELECT id, business_name, latitude, longitude FROM $table_name WHERE id = %d",
            $listing_id
        ));

        if (!$listing_coords) {
            turnkeydir_debug_log("[Cron] Listing ID $listing_id not found in database");
            return false;
        }

        if (!isset($listing_coords->latitude) || !isset($listing_coords->longitude) ||
            !is_numeric($listing_coords->latitude) || !is_numeric($listing_coords->longitude)) {
            turnkeydir_debug_log("[Cron] Listing ID $listing_id missing valid coordinates", [
                'latitude' => isset($listing_coords->latitude) ? $listing_coords->latitude : 'NULL',
                'longitude' => isset($listing_coords->longitude) ? $listing_coords->longitude : 'NULL'
            ]);
            return false;
        }

        // Skip the (0,0) "no geocode" sentinel. A real business is never at
        // exactly latitude 0 / longitude 0 (that point is in the Gulf of
        // Guinea), so a 0 in either coordinate means the listing was never
        // geocoded. Without this guard every fetch fails ("No Mapillary image
        // found near coordinates (0, 0)") and the listing is rescheduled
        // forever — debug-log spam + wasted API calls. Matches the same
        // latitude != 0 AND longitude != 0 filter the scheduler queries use.
        if ( (float) $listing_coords->latitude === 0.0 || (float) $listing_coords->longitude === 0.0 ) {
            turnkeydir_debug_log("[Cron] Skipping Mapillary fetch for listing ID $listing_id: not geocoded (coordinates 0,0)");
            return false;
        }

        // Get Mapillary settings
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = $mapillary_enabled ? turnkeydir_get_secret('turnkeydir_mapillary_client_token', '') : '';

        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            turnkeydir_debug_log("[Cron] Mapillary disabled or token missing for listing ID $listing_id");
            return false;
        }

        $latitude = floatval($listing_coords->latitude);
        $longitude = floatval($listing_coords->longitude);

        turnkeydir_debug_log("[Cron] Fetching Mapillary image for: " .
                 (isset($listing_coords->business_name) ? $listing_coords->business_name : 'unknown') .
                 " at coordinates [$latitude, $longitude]");

        try {
            // First, check if TURNKEYDIR_Mapillary_API class exists
            if (!class_exists('TURNKEYDIR_Mapillary_API')) {
                // Try to include it if not autoloaded
                require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-mapillary-api.php';
                if (!class_exists('TURNKEYDIR_Mapillary_API')) {
                    throw new Exception("Mapillary API class not found. Check includes.");
                }
            }

            // Use the proper API method that handles thumbnails and database updates
            $business_obj = (object) array(
                'id' => $listing_id,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'mapillary_image_url' => '' // Empty to force fetch
            );

            // This method handles thumbnail vs embed, caches, and database updates
            $image_data = TURNKEYDIR_Mapillary_API::get_business_featured_image($business_obj, 720, true);

            if (!empty($image_data['url'])) {
                $mapillary_image_url = $image_data['url'];
                turnkeydir_debug_log("[Cron] Found Mapillary image URL for listing ID $listing_id: $mapillary_image_url (is_mapillary: " . ($image_data['is_mapillary'] ? 'yes' : 'no') . ", is_embed: " . ($image_data['is_embed'] ? 'yes' : 'no') . ")");

                // The database update should have been done by get_business_featured_image
                // But verify it was saved
                $current_url = $wpdb->get_var($wpdb->prepare(
                    "SELECT mapillary_image_url FROM $table_name WHERE id = %d",
                    $listing_id
                ));

                if ($current_url !== $mapillary_image_url) {
                    // If not saved, update manually (shouldn't happen, but safety check)
                    $update_result = $wpdb->update(
                        $table_name,
                        array('mapillary_image_url' => $mapillary_image_url),
                        array('id' => $listing_id),
                        array('%s'),
                        array('%d')
                    );

                    if ($update_result === false) {
                        turnkeydir_debug_log("[Cron] Database update failed: " . $wpdb->last_error);
                    }
                }

                // Clear the cache for this listing
                if (class_exists('TURNKEYDIR_Directory')) {
                    TURNKEYDIR_Directory::clear_listing_cache($listing_id);
                }

                turnkeydir_debug_log("[Cron] Successfully fetched and stored Mapillary image for listing ID $listing_id");
                return true;
            } else {
                turnkeydir_debug_log("[Cron] No Mapillary image found near coordinates ($latitude, $longitude) for listing ID $listing_id");
                return false;
            }
        } catch (Exception $e) {
            turnkeydir_debug_log("[Cron] Exception during Mapillary fetch for listing ID $listing_id", $e->getMessage());
            return false;
        }
    }

    /**
     * Check for pending Mapillary jobs and reschedule them if needed
     * This helps ensure that jobs aren't lost if the server restarts/WP-Cron fails
     */
    public static function check_pending_mapillary_jobs() {
        // Only run if Mapillary is enabled
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = $mapillary_enabled ? turnkeydir_get_secret('turnkeydir_mapillary_client_token', '') : '';

        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            return;
        }

        // Throttle: only run once per 2 minutes to avoid overloading admin_init
        $last_check = get_transient('turnkeydir_mapillary_last_check');
        if ($last_check) {
            return;
        }
        set_transient('turnkeydir_mapillary_last_check', time(), 120);

        // Get listings with coordinates but no Mapillary URL
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // SECURITY NOTE: Static query with no user input - table name from constant
        // Exclude the (0,0) "not geocoded" sentinel (latitude != 0 AND
        // longitude != 0) — same filter as schedule_mapillary_cron_jobs().
        // Without it, ungeocoded listings never get an image, so this query
        // re-selects and reschedules them on every run (the forever-loop that
        // spammed "No Mapillary image found near coordinates (0, 0)").
        $pending_listings = $wpdb->get_results("
            SELECT id, latitude, longitude
            FROM $table_name
            WHERE latitude IS NOT NULL
            AND longitude IS NOT NULL
            AND latitude != 0 AND longitude != 0
            AND (mapillary_image_url IS NULL OR mapillary_image_url = '')
            ORDER BY id ASC
            LIMIT 300
        ");

        if (!empty($pending_listings)) {
            turnkeydir_debug_log("Found " . count($pending_listings) . " listings that need Mapillary images");

            $scheduled_count = 0;
            foreach ($pending_listings as $listing) {
                $next = wp_next_scheduled(self::MAPILLARY_CRON_HOOK, array($listing->id));

                // Clear stale events that are more than 10 minutes overdue
                if ($next && $next < (time() - 600)) {
                    wp_clear_scheduled_hook(self::MAPILLARY_CRON_HOOK, array($listing->id));
                    $next = false;
                }

                // Schedule if not already scheduled
                if (!$next) {
                    $delay = 5 + wp_rand(0, 60);
                    wp_schedule_single_event(time() + $delay, self::MAPILLARY_CRON_HOOK, array($listing->id));
                    $scheduled_count++;
                }
            }

            if ($scheduled_count > 0) {
                turnkeydir_debug_log("Scheduled Mapillary fetch for {$scheduled_count} listings");
                // Kick WP-Cron so events fire even on low-traffic sites
                spawn_cron();
            }
        }
    }
}
