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
     * Memoised "incoming key => real schema column" map. Built once per
     * request from the schema's own `synonyms` lists. See field_alias_map().
     *
     * @var array<string,string>|null
     */
    private static $field_alias_map = null;

    /**
     * Incoming keys that have no schema column and never had one. They are
     * dropped outright rather than aliased — leaving them in the row would
     * put a non-existent column into the importer's multi-row INSERT and
     * fail the whole 50-row chunk.
     *
     * @var string[]
     */
    private static $field_alias_drop = array( 'street_view' );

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

        // Ensure the slug is unique (-2, -3, … on collisions).
        $sanitized_listing['slug'] = self::unique_slug($sanitized_listing['slug']);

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

        // Its image tier (stored as 9 = unknown by the INSERT); purges its
        // page and its niche and city pages, which now list it.
        TURNKEYDIR_Listing_Image::touch(array((int) $listing_id));

        return (int) $listing_id;
    }

    /**
     * Clear the cached single-listing transient for a slug.
     *
     * Drops the entry TURNKEYDIR_Listing::get_listing_by_slug() caches, so the
     * next read sees the listing's new state.
     *
     * @param string $slug The listing slug.
     * @return void
     */
    public static function clear_listing_cache($slug) {
        if (empty($slug)) {
            return;
        }
        if (class_exists('TURNKEYDIR_Cache')) {
            TURNKEYDIR_Cache::delete('listing_slug_' . md5((string) $slug));
        }
        // Key used up to 3.1.3.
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
     * Make a listing slug unique by appending -2, -3, … on collision.
     *
     * Used by listing creation, the listing editor and the slug migration,
     * so every path keeps the same guarantee (two businesses with the same
     * name in the same city get distinct URLs).
     *
     * @param string $slug       Desired slug.
     * @param int    $exclude_id Listing id to ignore (the listing being edited).
     * @return string
     */
    public static function unique_slug($slug, $exclude_id = 0) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $base   = (string) $slug;
        $slug   = $base;
        $suffix = 1;
        while ((int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE slug = %s AND id != %d",
            $slug,
            (int) $exclude_id
        )) > 0) {
            $suffix++;
            $slug = $base . '-' . $suffix;
        }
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
     * Build (once per request) the map of alternative field names to the real
     * schema column they mean.
     *
     * WHY THIS EXISTS: the Pro column mapper (TURNKEYDIR_Column_Mapper) names its
     * fields for the UI, not for the database — it emits `reviews_count`,
     * `website`, `email`, `description`, `hours`, `image_url`, `booking_link`
     * where the table has `reviews`, `site`, `email_1`, `about`,
     * `working_hours`, `photo`, `booking_appointment_link`. Every one of those
     * used to fall through sanitize_listing_data()'s "unknown field" branch and
     * be discarded in silence, so eight mapped columns never reached the
     * database on ANY import.
     *
     * The map is derived from the schema's own `synonyms` lists rather than
     * hard-coded, so adding a synonym in get_all_possible_listing_fields() is
     * all it takes to teach the importer a new alias.
     *
     * @return array<string,string> alias => schema column name
     */
    private static function field_alias_map() {
        if (null !== self::$field_alias_map) {
            return self::$field_alias_map;
        }

        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
        $field_definitions = TURNKEYDIR_Activator::get_all_possible_listing_fields();

        $columns = [];
        foreach ($field_definitions as $field) {
            $columns[$field['name']] = true;
        }

        $map = [];
        foreach ($field_definitions as $field) {
            if (empty($field['synonyms']) || !is_array($field['synonyms'])) {
                continue;
            }
            foreach ($field['synonyms'] as $synonym) {
                // A name that is itself a column always means that column
                // (`photo` is both a column and a plausible synonym), and the
                // first field to claim a synonym keeps it.
                if (isset($columns[$synonym]) || isset($map[$synonym])) {
                    continue;
                }
                $map[$synonym] = $field['name'];
            }
        }

        self::$field_alias_map = $map;

        return $map;
    }

    /**
     * Rewrite a raw row's keys to real schema column names.
     *
     * Real column names pass through untouched. An alias only FILLS a column —
     * it never overwrites a value the source already supplied under the real
     * name, so a row carrying both `full_address`→address and `street` keeps
     * the complete address.
     *
     * @param array $listing     Raw listing data (field => value).
     * @param array $field_types name => SQL type, i.e. the set of real columns.
     * @return array Row with alias keys resolved.
     */
    private static function resolve_field_aliases($listing, $field_types) {
        $aliases  = self::field_alias_map();
        $resolved = [];

        foreach ($listing as $field => $value) {
            // Already a real column: nothing to do.
            if (isset($field_types[$field])) {
                $resolved[$field] = $value;
                continue;
            }

            if (in_array($field, self::$field_alias_drop, true)) {
                continue;
            }

            // Not an alias either: leave it in place so the sanitizer below
            // applies its own (unchanged) unknown-field handling.
            if (!isset($aliases[$field])) {
                $resolved[$field] = $value;
                continue;
            }

            $target = $aliases[$field];

            // The source already supplied the real column — it wins.
            if (isset($listing[$target]) && '' !== $listing[$target] && null !== $listing[$target]) {
                continue;
            }
            if (!isset($resolved[$target]) || '' === $resolved[$target] || null === $resolved[$target]) {
                $resolved[$target] = $value;
            }
        }

        return $resolved;
    }

    /**
     * Sanitize and transform listing data for database insertion
     *
     * @param array $listing Raw listing data
     * @param array $field_types Array mapping field names to their database types
     * @return array Sanitized listing data
     */
    /**
     * Sanitize one value posted from the listing editor, by field type.
     *
     * @param string $field Field name.
     * @param mixed  $value Raw (unslashed) value.
     * @param string $type  Editor field type: text, textarea, url, email, number.
     * @return string
     */
    public static function sanitize_editor_value($field, $value, $type = 'text') {
        $value = is_scalar($value) ? (string) $value : '';

        if ('cta_color' === $field) {
            return (string) sanitize_hex_color(trim($value));
        }

        switch ($type) {
            case 'url':
                return esc_url_raw(trim($value), array('http', 'https'));
            case 'email':
                return sanitize_email($value);
            case 'textarea':
                return sanitize_textarea_field($value);
            case 'number':
                $number = str_replace(',', '.', trim($value));
                if ('' === $number || !is_numeric($number)) {
                    return '';
                }
                $number = (float) $number;
                if ('rating' === $field) {
                    $number = max(0, min(5, $number));
                } elseif ('latitude' === $field && ($number < -90 || $number > 90)) {
                    return '';
                } elseif ('longitude' === $field && ($number < -180 || $number > 180)) {
                    return '';
                } elseif ('reviews' === $field) {
                    $number = max(0, (int) $number);
                }
                return (string) $number;
            default:
                return sanitize_text_field($value);
        }
    }

    public static function sanitize_listing_data($listing, $field_types) {
        $sanitized = [];

        // Resolve mapper/export field names to real schema columns FIRST, so
        // the loop below only ever sees names the table actually has.
        $listing = self::resolve_field_aliases($listing, $field_types);

        // First, copy all data from the listing - we'll sanitize as needed
        // REMOVED: Excessive debug logging that was slowing down imports
        foreach ($listing as $field => $value) {
            // Skip if value is null or empty string
            if ($value === null || $value === '') {
                continue;
            }

            // Not a schema column, and resolve_field_aliases() above already had
            // its chance to translate it — drop it. It must NOT be kept: the
            // importer builds its multi-row INSERT from the union of these keys,
            // so one non-existent column fails the whole 50-row chunk. (The old
            // mapillary_image_url/photo/street_view/reviews_link whitelist here
            // was that hazard; the first two are real columns and the last two
            // are handled by the alias map and the drop list.)
            if (!isset($field_types[$field])) {
                continue;
            }

            $type = $field_types[$field];

            // Sanitize based on field type
            if (stripos($type, 'VARCHAR') !== false || stripos($type, 'TEXT') !== false) {
                // Text fields - sanitize as text
                $sanitized[$field] = sanitize_text_field($value);

                // Special handling for URLs. `reviews_url` replaces the old
                // `reviews_link` entry (that name is now an alias resolved
                // upstream) — it is rendered as a real outbound link on the
                // listing page, so it has to be escaped like the rest.
                if (in_array($field, ['site', 'mapillary_image_url', 'photo', 'reviews_url', 'booking_appointment_link', 'cta_url', 'video_url', 'cta_image_url', 'custom_featured_image'], true)) {
                    $sanitized[$field] = esc_url_raw($value, array('http', 'https'));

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

                if ($field === 'cta_color') {
                    $sanitized[$field] = (string) sanitize_hex_color($value);
                }

                // Special handling for email
                if ($field === 'email_1') {
                    $sanitized[$field] = sanitize_email($value);
                }

                // Special handling for working hours
                if ($field === 'working_hours') {
                    $sanitized[$field] = self::format_working_hours($value);
                }

                // The business's time zone: only a known IANA name, and only
                // once the column exists (before the 3.1 upgrade has added it,
                // an INSERT naming it would fail the whole chunk).
                if ($field === 'time_zone') {
                    $turnkeydir_zone = (class_exists('TURNKEYDIR_Timezone') && TURNKEYDIR_Timezone::has_column())
                        ? TURNKEYDIR_Timezone::normalize($value)
                        : '';
                    if ('' === $turnkeydir_zone) {
                        unset($sanitized[$field]);
                    } else {
                        $sanitized[$field] = $turnkeydir_zone;
                    }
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

        // Expand day abbreviations to full names.
        //
        // The \b after each abbreviation is what makes this safe: it stops the
        // pattern matching INSIDE an already-spelled-out day. A plain
        // str_replace('Mon' => 'Monday') turned "Monday" into "Mondayday" and
        // "Tuesday" into "Tuesdaysday" — which is what every already-correct
        // source file got. Longer forms are listed first so "Tues"/"Thurs"
        // win over "Tue"/"Thu".
        $day_expansions = [
            'Mon'    => 'Monday',
            'Tues'   => 'Tuesday',
            'Tue'    => 'Tuesday',
            'Wednes' => 'Wednesday',
            'Weds'   => 'Wednesday',
            'Wed'    => 'Wednesday',
            'Thurs'  => 'Thursday',
            'Thur'   => 'Thursday',
            'Thu'    => 'Thursday',
            'Fri'    => 'Friday',
            'Satur'  => 'Saturday',
            'Sat'    => 'Saturday',
            'Sun'    => 'Sunday',
        ];

        $pattern = '/\b(' . implode('|', array_keys($day_expansions)) . ')\b/i';

        $expanded = preg_replace_callback(
            $pattern,
            function ($matches) use ($day_expansions) {
                foreach ($day_expansions as $abbr => $full) {
                    if (0 === strcasecmp($abbr, $matches[1])) {
                        return $full;
                    }
                }
                return $matches[1];
            },
            $hours_text
        );

        // preg_replace_callback returns null on failure (e.g. backtrack limit
        // on a pathological cell) — never hand null back as "formatted hours".
        return (null === $expanded) ? $hours_text : $expanded;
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

        // While the fast street-view search runs (after an import), it takes
        // this listing too instead of stopping for it.
        if (TURNKEYDIR_Mapillary_API::fast_running()) {
            TURNKEYDIR_Mapillary_API::start_fast_pass('listing', 'missing');
            turnkeydir_debug_log("[Cron] Listing ID $listing_id added to the running street-view search");
            return false;
        }

        // The background job is paused (Mapillary refused the token, or
        // kept failing): no requests now; the job checks the listing later.
        if (get_transient(TURNKEYDIR_Mapillary_API::REFRESH_PAUSE)) {
            turnkeydir_debug_log("[Cron] Mapillary lookup for listing ID $listing_id left to the background job (paused)");
            return false;
        }

        // The same search the background job runs, under its lock (waiting
        // up to 10 seconds; a running renewal makes way). It stores the
        // photo with its Mapillary image ID ('0' when there is no street
        // view nearby), the listing's image tier, and purges the listing's
        // own, niche and city pages when its photo changed. A listing it
        // couldn't do (busy, API error) is picked up by the background job.
        $outcome = TURNKEYDIR_Mapillary_API::refresh_listing($listing_id, 10);
        turnkeydir_debug_log("[Cron] Mapillary lookup for listing ID $listing_id: " . $outcome['result']);
        return 'renewed' === $outcome['result'];
    }

    /**
     * Keep the street-view photo job alive (admin_init, every 10 minutes).
     *
     * Listings without a photo yet (bulk imports bypass insert_listing())
     * and expiring photo links are handled by the hourly renewal job
     * (TURNKEYDIR_Mapillary_API::refresh_stored_images()); this makes sure
     * it is scheduled and kicks WP-Cron when it has stalled.
     */
    public static function check_pending_mapillary_jobs() {
        // Administrators in wp-admin only: admin_init also fires for every
        // anonymous admin-ajax.php request.
        if (wp_doing_ajax() || !current_user_can('manage_options')) {
            return;
        }

        // Throttle: once per 10 minutes.
        if (get_transient('turnkeydir_mapillary_last_check')) {
            return;
        }
        set_transient('turnkeydir_mapillary_last_check', time(), 10 * MINUTE_IN_SECONDS);

        TURNKEYDIR_Mapillary_API::admin_check();
    }
}
