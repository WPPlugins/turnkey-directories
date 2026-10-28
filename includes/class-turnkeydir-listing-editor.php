<?php

/**
 * Handles editing functionality for business listings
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

class TURNKEYDIR_Listing_Editor {

    /**
     * Get a single listing with all its data, including overrides
     *
     * @param int $listing_id The ID of the listing to retrieve
     * @return object|null The listing data or null if not found
     */
    public static function get_listing($listing_id) {
        global $wpdb;
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        
        // Get the base listing data
        $listing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $listings_table WHERE id = %d", $listing_id));
        
        if (!$listing) {
            return null;
        }
        
        // Get any overrides for this listing
        $overrides = $wpdb->get_results($wpdb->prepare(
            "SELECT field_name, field_value FROM $overrides_table WHERE listing_id = %d",
            $listing_id
        ), OBJECT_K);
        
        // Apply overrides to the listing data
        if (!empty($overrides)) {
            foreach ($overrides as $field => $override) {
                if (property_exists($listing, $field)) {
                    $listing->$field = $override->field_value;
                }
            }
        }
        
        return $listing;
    }

    /**
     * Get the original (base) listing data without overrides applied
     *
     * @param int $listing_id The ID of the listing
     * @return object|null The raw listing data or null
     */
    public static function get_original_listing($listing_id) {
        global $wpdb;
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $listings_table WHERE id = %d", $listing_id));
    }

    /**
     * Get the list of overridden field names for a listing
     *
     * @param int $listing_id The ID of the listing
     * @return array Associative array of field_name => field_value for all overrides
     */
    public static function get_overrides($listing_id) {
        global $wpdb;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT field_name, field_value, modified_at, modified_by FROM $overrides_table WHERE listing_id = %d",
            $listing_id
        ));
        
        $overrides = array();
        if (!empty($rows)) {
            foreach ($rows as $row) {
                $overrides[$row->field_name] = array(
                    'value' => $row->field_value,
                    'modified_at' => $row->modified_at,
                    'modified_by' => $row->modified_by
                );
            }
        }
        return $overrides;
    }

    /**
     * AJAX handler for reverting a single field to its original value
     */
    public static function ajax_revert_field() {
        check_admin_referer('turnkeydir_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'turnkey-directories'));
        }
        
        $listing_id = isset($_POST['listing_id']) ? intval($_POST['listing_id']) : 0;
        $field_name = isset($_POST['field_name']) ? sanitize_text_field( wp_unslash( $_POST['field_name'] ) ) : '';
        
        if ($listing_id <= 0 || empty($field_name)) {
            wp_send_json_error(__('Invalid parameters.', 'turnkey-directories'));
        }
        
        $valid_fields = array_column(self::get_editable_fields(), 'name');
        if (!in_array($field_name, $valid_fields)) {
            wp_send_json_error(__('Invalid field name.', 'turnkey-directories'));
        }
        
        $result = self::delete_override($listing_id, $field_name);
        
        if ($result) {
            $original = self::get_original_listing($listing_id);
            $original_value = isset($original->$field_name) ? $original->$field_name : '';
            
            wp_send_json_success(array(
                'message' => __('Field reverted to original value.', 'turnkey-directories'),
                'original_value' => $original_value
            ));
        } else {
            wp_send_json_error(__('Failed to revert field.', 'turnkey-directories'));
        }
    }
    
    /**
     * Save edits to a listing
     *
     * @param int         $listing_id  The ID of the listing to edit
     * @param array       $data        The data to save (field_name => value pairs)
     * @param string|null $image_shown The listing's own image as the editing
     *                                 form showed it. When given, the posted
     *                                 custom_featured_image counts as changed
     *                                 only when it differs from it, so a form
     *                                 opened before the image was changed
     *                                 elsewhere doesn't bring the old image
     *                                 back. Null compares with the stored value.
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public static function save_listing($listing_id, $data, $image_shown = null) {
        global $wpdb;
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        
        // Validate listing exists
        $listing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $listings_table WHERE id = %d",
            $listing_id
        ));
        
        if (!$listing) {
            return new WP_Error('invalid_listing', __('The specified listing does not exist.', 'turnkey-directories'));
        }
        
        // Get current user ID
        $current_user_id = get_current_user_id();
        
        // Fire hook before listing update
        do_action('turnkeydir_before_listing_update', $listing_id, $data);

        // The street-view column belongs to the photo job (it is not an
        // editable field any more): never stored as an override, which
        // directory cards and the order of listings would not see.
        unset($data['mapillary_image_url']);

        // The listing's own image is stored in the main table by
        // TURNKEYDIR_Listing_Image (never as an override); an emptied field
        // removes it. Only when it changed: compared with the value the form
        // showed ($image_shown), else the current value (an older version's
        // override wins, as on the page). Posted back untouched it may differ
        // only in how '&' is written or in what the URL check changes (a
        // space in the address). Saved before the other fields, outside
        // their transaction: removing an image deletes its file and
        // refreshes the listing's pages, which a rollback can't undo.
        $has_own_image = '' !== trim((string) $listing->custom_featured_image);
        if (array_key_exists('custom_featured_image', $data)) {
            $posted_image = trim((string) $data['custom_featured_image']);
            unset($data['custom_featured_image']);

            if (null !== $image_shown) {
                $shown_image = trim((string) $image_shown);
            } else {
                $shown_image = $wpdb->get_var($wpdb->prepare(
                    "SELECT field_value FROM $overrides_table WHERE listing_id = %d AND field_name = %s",
                    $listing_id,
                    'custom_featured_image'
                ));
                $shown_image = trim((string) (null !== $shown_image ? $shown_image : $listing->custom_featured_image));
            }
            $amp       = array('&#038;', '&#38;', '&amp;');
            $unchanged = str_replace($amp, '&', $posted_image) === str_replace($amp, '&', $shown_image)
                || ('' !== $posted_image && esc_url_raw($shown_image, array('http', 'https')) === $posted_image);
            if (!$unchanged) {
                $image_result = '' === $posted_image
                    ? TURNKEYDIR_Listing_Image::clear_custom_image($listing_id, 'admin')
                    : TURNKEYDIR_Listing_Image::set_custom_image($listing_id, $posted_image, 'admin');
                if (is_wp_error($image_result)) {
                    return new WP_Error('save_failed', $image_result->get_error_message());
                }
                $has_own_image = '' !== $posted_image;
            }
        }

        // Begin transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            // Mark the listing as edited
            $update_result = $wpdb->update(
                $listings_table,
                ['is_edited' => 1],
                ['id' => $listing_id],
                ['%d'],
                ['%d']
            );
            
            // SECURITY FIX: Check for database errors
            if ($update_result === false && $wpdb->last_error) {
                throw new Exception('Failed to mark listing as edited: ' . $wpdb->last_error);
            }
            
            // Check if any of the components of the slug have changed
            $slug_components_changed = false;
            $new_listing_data = (array)$listing;
            
            // Fields that affect the slug
            $slug_fields = ['business_name', 'business_niche', 'country', 'state', 'city'];
            
            // Apply the changes to our temporary object to check if slug components changed
            foreach ($slug_fields as $field) {
                if (isset($data[$field]) && $data[$field] !== $listing->$field) {
                    $new_listing_data[$field] = $data[$field];
                    $slug_components_changed = true;
                }
            }
            
            // If slug components changed, generate a new slug and update the main record
            if ($slug_components_changed) {
                // Create a temporary object with updated data
                $updated_listing = (object)$new_listing_data;
                
                // Same slug rules as listing creation: generate_slug() (which
                // applies the turnkeydir_listing_slug filter) + de-duplication.
                $new_slug = TURNKEYDIR_Listing_Core::unique_slug(
                    TURNKEYDIR_Listing_Core::generate_slug($updated_listing),
                    $listing_id
                );

                // Update the slug in the database
                $slug_update_result = $wpdb->update(
                    $listings_table,
                    ['slug' => $new_slug],
                    ['id' => $listing_id],
                    ['%s'],
                    ['%d']
                );
                
                // SECURITY FIX: Check for database errors
                if ($slug_update_result === false && $wpdb->last_error) {
                    throw new Exception('Failed to update listing slug: ' . $wpdb->last_error);
                }
                
                // Update the listing object's slug for cache clearing
                $listing->slug = $new_slug;
            }
            
            // Status flags must be written to the main table so SQL ORDER BY / WHERE can use them
            $status_fields = ['claimed', 'sponsored', 'verified', 'priority_boost'];
            foreach ($status_fields as $sf) {
                if (array_key_exists($sf, $data)) {
                    $wpdb->update(
                        $listings_table,
                        [$sf => intval($data[$sf])],
                        ['id' => $listing_id],
                        ['%d'],
                        ['%d']
                    );
                }
            }

            // Coordinates too: city maps, distance search and the street-view
            // photo job read them from the main table. A listing moved by more
            // than 25 m (half the photo search radius) from where its photo was
            // found (the main-table position) gets a new street-view photo at
            // its new location.
            $refresh_photo = false;
            $coords_valid  = isset($data['latitude'], $data['longitude']) && is_numeric($data['latitude']) && is_numeric($data['longitude']);
            $coords_moved  = false;
            if ($coords_valid) {
                $new_lat = (float) $data['latitude'];
                $new_lng = (float) $data['longitude'];
                if (abs($new_lat - (float) $listing->latitude) > 0.0000001 || abs($new_lng - (float) $listing->longitude) > 0.0000001) {
                    $coords_moved = true;
                    $old_lat = (float) $listing->latitude;
                    $old_lng = (float) $listing->longitude;
                    $dy    = ($new_lat - $old_lat) * 111320;
                    $dx    = ($new_lng - $old_lng) * 111320 * cos(deg2rad($new_lat));
                    $moved = 0.0 === $old_lat || 0.0 === $old_lng || $dx * $dx + $dy * $dy > 25 * 25;

                    // Only the photo job's own values: an image an older
                    // version kept in the street-view column stays until the
                    // one-time update of 3.1.4 moves it.
                    $managed = 'street' === TURNKEYDIR_Listing_Image::street_column_kind($listing->mapillary_image_url);

                    $coordinates = array('latitude' => sprintf('%.7F', $new_lat), 'longitude' => sprintf('%.7F', $new_lng));
                    if ($moved && $managed) {
                        $coordinates['mapillary_image_url'] = null;
                        if (TURNKEYDIR_Mapillary_API::has_key_column()) {
                            $coordinates['mapillary_image_key'] = null;
                        }
                        $refresh_photo = true;
                    }
                    if (false === $wpdb->update($listings_table, $coordinates, ['id' => $listing_id]) && $wpdb->last_error) {
                        throw new Exception('Failed to update listing coordinates: ' . $wpdb->last_error);
                    }
                }
            }

            // Process each field -- only create overrides for values that differ from the original
            foreach ($data as $field_name => $field_value) {
                $original_value = property_exists($listing, $field_name) ? (string) $listing->$field_name : '';
                $new_value = (string) $field_value;

                // Valid coordinates (in the main table now, above). A listing
                // moved by hand keeps both as overrides: they mark the
                // position as edited, so an update import never moves it
                // back. A Save that leaves it in place ("30.264892" is
                // "30.2648920") stores nothing and keeps the lock an earlier
                // move (or 3.1.3) made.
                $is_coord = $coords_valid && in_array($field_name, array('latitude', 'longitude'), true);
                if ($is_coord) {
                    if (!$coords_moved) {
                        continue;
                    }
                    $field_value = sprintf('%.7F', (float) $field_value);
                }

                $existing_override = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM $overrides_table WHERE listing_id = %d AND field_name = %s",
                    $listing_id, $field_name
                ));

                // The same value written differently is no change: browsers
                // post line breaks as \r\n, a rating of "5.0" comes back as
                // "5", and the description is saved through wp_kses_post()
                // ("&" becomes "&amp;"). Moved coordinates are always stored
                // as a pair (above).
                $compare = 'about' === $field_name ? wp_kses_post($original_value) : $original_value;
                $same = !$is_coord && (
                    $new_value === $original_value
                    || str_replace("\r\n", "\n", $new_value) === str_replace("\r\n", "\n", $compare)
                    || (in_array($field_name, array('rating', 'reviews'), true) && is_numeric($new_value) && is_numeric($original_value)
                        && abs((float) $new_value - (float) $original_value) < 0.000001));

                if ($same) {
                    // Value matches original -- remove any existing override
                    if ($existing_override) {
                        $wpdb->delete(
                            $overrides_table,
                            ['listing_id' => $listing_id, 'field_name' => $field_name],
                            ['%d', '%s']
                        );
                    }
                    continue;
                }

                if ($existing_override) {
                    $update_result = $wpdb->update(
                        $overrides_table,
                        [
                            'field_value' => $field_value,
                            'modified_at' => current_time('mysql'),
                            'modified_by' => $current_user_id
                        ],
                        [
                            'listing_id' => $listing_id,
                            'field_name' => $field_name
                        ],
                        ['%s', '%s', '%d'],
                        ['%d', '%s']
                    );

                    if ($update_result === false && $wpdb->last_error) {
                        throw new Exception('Failed to update override: ' . $wpdb->last_error);
                    }
                } else {
                    $insert_result = $wpdb->insert(
                        $overrides_table,
                        [
                            'listing_id' => $listing_id,
                            'field_name' => $field_name,
                            'field_value' => $field_value,
                            'modified_at' => current_time('mysql'),
                            'modified_by' => $current_user_id
                        ],
                        ['%d', '%s', '%s', '%s', '%d']
                    );

                    if ($insert_result === false && $wpdb->last_error) {
                        throw new Exception('Failed to insert override: ' . $wpdb->last_error);
                    }
                }
            }
            
            // Edited while overrides remain or the listing has its own image
            // (worked out again here: removing the image above cleared the
            // flag before this save's overrides were written).
            $remaining = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $overrides_table WHERE listing_id = %d",
                $listing_id
            ));
            $wpdb->update(
                $listings_table,
                ['is_edited' => (intval($remaining) > 0 || $has_own_image) ? 1 : 0],
                ['id' => $listing_id],
                ['%d'],
                ['%d']
            );
            
            // Commit transaction
            $wpdb->query('COMMIT');

            // The stored image tier (a moved listing lost its street-view
            // photo); purges the niche and city pages when it changed.
            TURNKEYDIR_Listing_Image::touch(array((int) $listing_id));

            if ($refresh_photo) {
                // Find the moved listing's new street-view photo soon.
                TURNKEYDIR_Mapillary_API::schedule_refresh(true);
            }

            // Fire hook after listing update
            do_action('turnkeydir_after_listing_update', $listing_id, $data);
            
            // Build listing URL for targeted full-page cache purge
            $listing_url = '';
            if (class_exists('TURNKEYDIR_Listing')) {
                $listing_url = TURNKEYDIR_Listing::get_listing_permalink($listing);
            }

            // Clear the cache for this specific listing
            if (class_exists('TURNKEYDIR_Directory')) {
                TURNKEYDIR_Directory::clear_listing_cache($listing_id, $listing->slug, $listing_url);
            }
            
            // Clear nearby business suggestions cache
            if (class_exists('TURNKEYDIR_Listing')) {
                TURNKEYDIR_Listing::clear_related_cache($listing_id);
            }
            
            return true;
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $wpdb->query('ROLLBACK');
            return new WP_Error('save_failed', $e->getMessage());
        }
    }
    
    /**
     * Delete an override for a specific field
     *
     * @param int $listing_id The listing ID
     * @param string $field_name The field name to remove override for
     * @return bool True on success, false on failure
     */
    public static function delete_override($listing_id, $field_name) {
        global $wpdb;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        // Get the listing slug for cache clearing
        $listing_slug = $wpdb->get_var($wpdb->prepare(
            "SELECT slug FROM $listings_table WHERE id = %d",
            $listing_id
        ));
        
        $result = $wpdb->delete(
            $overrides_table,
            [
                'listing_id' => $listing_id,
                'field_name' => $field_name
            ],
            ['%d', '%s']
        );
        
        // Check if this was the last override for this listing
        $remaining_overrides = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $overrides_table WHERE listing_id = %d",
            $listing_id
        ));

        // No overrides left: not edited any more, unless the listing has
        // its own image (same rule as save_listing()).
        if ($remaining_overrides == 0) {
            $own_image = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT custom_featured_image FROM $listings_table WHERE id = %d",
                $listing_id
            ));
            $wpdb->update(
                $listings_table,
                ['is_edited' => '' !== trim($own_image) ? 1 : 0],
                ['id' => $listing_id],
                ['%d'],
                ['%d']
            );
        }
        
        // Build listing URL for targeted full-page cache purge
        $listing_url = '';
        if (class_exists('TURNKEYDIR_Listing')) {
            $full_listing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $listings_table WHERE id = %d", $listing_id
            ));
            if ($full_listing) {
                $listing_url = TURNKEYDIR_Listing::get_listing_permalink($full_listing);
            }
        }

        // Clear cache for this specific listing
        if (class_exists('TURNKEYDIR_Directory')) {
            TURNKEYDIR_Directory::clear_listing_cache($listing_id, $listing_slug, $listing_url);
        }
        
        // Clear nearby business suggestions cache
        if (class_exists('TURNKEYDIR_Listing')) {
            TURNKEYDIR_Listing::clear_related_cache($listing_id);
        }
        
        return $result !== false;
    }
    
    /**
     * Get a list of all editable fields
     * 
     * @return array Array of field definitions with name, label, and type
     */
    public static function get_editable_fields() {
        return [
            // Mandatory fields
            [
                'name' => 'business_name',
                'label' => __('Business Name', 'turnkey-directories'),
                'type' => 'text',
                'required' => true
            ],
            [
                'name' => 'business_niche',
                'label' => __('Business Category', 'turnkey-directories'),
                'type' => 'text',
                'required' => true
            ],
            [
                'name' => 'country',
                'label' => __('Country', 'turnkey-directories'),
                'type' => 'text',
                'required' => true
            ],
            [
                'name' => 'state',
                'label' => __('State/Province', 'turnkey-directories'),
                'type' => 'text',
                'required' => true
            ],
            [
                'name' => 'city',
                'label' => __('City', 'turnkey-directories'),
                'type' => 'text',
                'required' => true
            ],
            
            // Address fields
            [
                'name' => 'address',
                'label' => __('Street Address', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'postal_code',
                'label' => __('Postal Code', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            
            // Contact information
            [
                'name' => 'phone',
                'label' => __('Phone Number', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'email_1',
                'label' => __('Email Address', 'turnkey-directories'),
                'type' => 'email',
                'required' => false
            ],
            [
                'name' => 'site',
                'label' => __('Website', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            
            // Content
            [
                'name' => 'about',
                'label' => __('Description', 'turnkey-directories'),
                'type' => 'textarea',
                'required' => false
            ],
            [
                'name' => 'working_hours',
                'label' => __('Working Hours', 'turnkey-directories'),
                'type' => 'textarea',
                'required' => false
            ],
            
            // Rating and reviews
            [
                'name' => 'rating',
                'label' => __('Rating', 'turnkey-directories'),
                'type' => 'number',
                'required' => false,
                'min' => 0,
                'max' => 5,
                'step' => 0.1
            ],
            [
                'name' => 'reviews',
                'label' => __('Number of Reviews', 'turnkey-directories'),
                'type' => 'number',
                'required' => false,
                'min' => 0,
                'step' => 1
            ],
            [
                'name' => 'reviews_url',
                'label' => __('Reviews URL', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            
            // Location coordinates
            [
                'name' => 'latitude',
                'label' => __('Latitude', 'turnkey-directories'),
                'type' => 'number',
                'required' => false,
                'step' => 'any'
            ],
            [
                'name' => 'longitude',
                'label' => __('Longitude', 'turnkey-directories'),
                'type' => 'number',
                'required' => false,
                'step' => 'any'
            ],
            
            // Social media
            [
                'name' => 'facebook',
                'label' => __('Facebook', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'instagram',
                'label' => __('Instagram', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'linkedin',
                'label' => __('LinkedIn', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'twitter',
                'label' => __('Twitter', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'youtube',
                'label' => __('YouTube', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'whatsapp',
                'label' => __('WhatsApp', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'medium',
                'label' => __('Medium', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'github',
                'label' => __('GitHub', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            
            // Status fields
            [
                'name' => 'claimed',
                'label' => __('Claimed', 'turnkey-directories'),
                'type' => 'checkbox',
                'required' => false
            ],
            [
                'name' => 'sponsored',
                'label' => __('Sponsored', 'turnkey-directories'),
                'type' => 'checkbox',
                'required' => false
            ],
            [
                'name' => 'verified',
                'label' => __('Verified', 'turnkey-directories'),
                'type' => 'checkbox',
                'required' => false
            ],
            [
                'name' => 'priority_boost',
                'label' => __('Priority Boost', 'turnkey-directories'),
                'type' => 'checkbox',
                'required' => false
            ],
            
            // Feature fields
            [
                'name' => 'video_url',
                'label' => __('Video URL', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'cta_text',
                'label' => __('CTA Button Text', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'cta_url',
                'label' => __('CTA Button URL', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'cta_color',
                'label' => __('CTA Button Color', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'cta_type',
                'label' => __('CTA Content Type', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'cta_description',
                'label' => __('CTA Description', 'turnkey-directories'),
                'type' => 'textarea',
                'required' => false
            ],
            [
                'name' => 'cta_button_text',
                'label' => __('CTA Button Label', 'turnkey-directories'),
                'type' => 'text',
                'required' => false
            ],
            [
                'name' => 'cta_image_url',
                'label' => __('CTA Banner Image URL', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'business_highlights',
                'label' => __('Business Highlights', 'turnkey-directories'),
                'type' => 'textarea',
                'required' => false
            ],
            
            // Action links
            [
                'name' => 'booking_appointment_link',
                'label' => __('Booking Link', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            
            // Image: the listing's own image (stored in the main table, see
            // save_listing()). The street-view photo (mapillary_image_url)
            // is found and kept current by the photo job, not edited here.
            [
                'name' => 'custom_featured_image',
                'label' => __('Custom Featured Image (Owner)', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ]
        ];
    }
    


    /**
     * AJAX handler for saving listing edits
     */
    public static function ajax_save_listing() {
        // Check nonce for security
        check_admin_referer('turnkeydir_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }
        
        // Get listing ID and form data
        $listing_id = isset($_POST['listing_id']) ? intval($_POST['listing_id']) : 0;
        
        if ($listing_id <= 0) {
            wp_send_json_error(__('Invalid listing ID', 'turnkey-directories'));
            return;
        }
        
        // Get editable fields
        $editable_fields = self::get_editable_fields();
        $field_names = array_column($editable_fields, 'name');
        
        // Build a map of field types for special handling
        $field_types = array();
        foreach ($editable_fields as $fd) {
            $field_types[$fd['name']] = $fd['type'];
        }
        
        // Collect data to save
        $data_to_save = array();
        foreach ($field_names as $field) {
            if ($field === 'about') {
                continue; // handled below
            }
            
            // Checkbox fields: unchecked = not in POST, treat as '0'
            if (isset($field_types[$field]) && $field_types[$field] === 'checkbox') {
                $data_to_save[$field] = isset($_POST[$field]) ? '1' : '0';
                continue;
            }
            
            if (isset($_POST[$field])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by type in sanitize_editor_value().
                $data_to_save[$field] = TURNKEYDIR_Listing_Core::sanitize_editor_value($field, wp_unslash($_POST[$field]), isset($field_types[$field]) ? $field_types[$field] : 'text');
            }
        }
        
        if (isset($_POST['about'])) {
            $data_to_save['about'] = wp_kses_post( wp_unslash( $_POST['about'] ) );
        }

        // The listing's own image as the form showed it (a hidden field):
        // only a change made in this form is saved.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the posted image field, never stored.
        $image_shown = isset($_POST['custom_featured_image_shown']) ? trim((string) wp_unslash($_POST['custom_featured_image_shown'])) : null;

        // A pasted value that isn't a web address (a data: link, a file
        // path such as C:\...) comes out of the URL check empty, which would
        // remove the listing's image: refuse it and save nothing, unless it
        // is the value the form showed (unchanged).
        if (isset($_POST['custom_featured_image'], $data_to_save['custom_featured_image']) && '' === $data_to_save['custom_featured_image']) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the value the form showed, never stored.
            $typed_image = trim((string) wp_unslash($_POST['custom_featured_image']));
            if ('' !== $typed_image) {
                if (null === $image_shown || $typed_image !== $image_shown) {
                    wp_send_json_error(__('That isn\'t a web address of a picture. Paste a link that starts with https://, or upload the picture instead.', 'turnkey-directories'));
                }
                unset($data_to_save['custom_featured_image']);
            }
        }

        // Save the data
        $result = self::save_listing($listing_id, $data_to_save, $image_shown);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success(array(
                'message' => __('Listing updated successfully.', 'turnkey-directories'),
                'redirect' => admin_url('admin.php?page=turnkeydir-dashboard&tab=listings&message=updated')
            ));
        }
    }

    /**
     * AJAX handler (turnkeydir_clear_listing_image): remove a listing's own
     * image. Answers with the image the listing shows now
     * (TURNKEYDIR_Listing_Image::resolve(), context admin: url, source,
     * tier, embed_url, image_key, badge) plus a message.
     */
    public static function ajax_clear_listing_image() {
        if (!check_ajax_referer('turnkeydir_nonce', 'nonce', false)) {
            // Usually a page left open too long (Edit Listing shows this).
            wp_send_json_error(__('Your session has expired. Reload the page.', 'turnkey-directories'), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'turnkey-directories'), 403);
        }

        $listing_id = isset($_POST['listing_id']) ? absint(wp_unslash($_POST['listing_id'])) : 0;
        if ($listing_id <= 0) {
            wp_send_json_error(__('Invalid listing ID', 'turnkey-directories'));
        }

        $result = TURNKEYDIR_Listing_Image::clear_custom_image($listing_id, 'admin');
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        $image            = TURNKEYDIR_Listing_Image::resolve(self::get_listing($listing_id), 'admin');
        $image['message'] = __('Custom image removed.', 'turnkey-directories');
        wp_send_json_success($image);
    }

    /**
     * AJAX handler (turnkeydir_mapillary_check_listing): Edit Listing's
     * "Look up now" - search the listing's street-view photo now
     * (TURNKEYDIR_Mapillary_API::refresh_listing()). Nonce turnkeydir_nonce
     * (the editor's), manage_options.
     *
     * Answers with result (see refresh_listing()), ok (whether Mapillary
     * answered), street (TURNKEYDIR_Mapillary_API::listing_street_status():
     * state, text, can_lookup, link), image (TURNKEYDIR_Listing_Image::resolve(),
     * context admin), a message and message_type (success when a photo was
     * found, info when there is none nearby, else error).
     */
    public static function ajax_mapillary_check_listing() {
        if (!check_ajax_referer('turnkeydir_nonce', 'nonce', false)) {
            wp_send_json_error(__('Your session has expired. Reload the page.', 'turnkey-directories'), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'turnkey-directories'), 403);
        }
        $listing_id = isset($_POST['listing_id']) ? absint(wp_unslash($_POST['listing_id'])) : 0;
        if ($listing_id <= 0 || !self::get_listing($listing_id)) {
            wp_send_json_error(__('Invalid listing ID', 'turnkey-directories'));
        }

        // Up to 15 seconds for the lock (a running search makes way) plus
        // the searches themselves.
        if (function_exists('set_time_limit')) {
            @set_time_limit(60); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- bounded single-listing lookup; best effort on restricted hosts.
        }
        $outcome = TURNKEYDIR_Mapillary_API::refresh_listing($listing_id, 15);
        $listing = self::get_listing($listing_id);
        $street  = TURNKEYDIR_Mapillary_API::listing_street_status($listing);

        $messages = array(
            'none'        => __('No street-view photo was found near this listing.', 'turnkey-directories'),
            'skipped'     => __('The listing changed while it was checked. Reload the page and try again.', 'turnkey-directories'),
            'no_location' => __('This listing has no map location. Set it in the Location section, save, and try again.', 'turnkey-directories'),
            'no_token'    => __('Street view is off: add a Mapillary token in Settings first, then try again.', 'turnkey-directories'),
            'busy'        => __('The street-view search is busy. Try again in a minute.', 'turnkey-directories'),
            'auth'        => __('Mapillary refused the token. Check the Mapillary token in Settings.', 'turnkey-directories'),
            'rate'        => __('Mapillary is busy right now. Try again in a few minutes.', 'turnkey-directories'),
            'missing'     => __('The specified listing does not exist.', 'turnkey-directories'),
            'updating'    => __('The one-time image update after the plugin update hasn\'t reached this listing yet. Try again in a few minutes.', 'turnkey-directories'),
            'error'       => __('Mapillary could not be reached. Try again later.', 'turnkey-directories'),
        );
        $result  = $outcome['result'];
        $message = isset($messages[$result]) ? $messages[$result] : $messages['error'];
        // success only when a photo was found; "none nearby" is information.
        $type = 'error';
        if ('renewed' === $result) {
            $type    = 'success';
            $message = 'found' === $street['state']
                ? __('Street-view photo found and saved.', 'turnkey-directories')
                : __('The street-view photo was checked.', 'turnkey-directories');
        } elseif ('none' === $result) {
            $type = 'info';
        }

        wp_send_json_success(array(
            'result'       => $result,
            'ok'           => in_array($result, array('renewed', 'none'), true),
            'street'       => $street,
            'image'        => TURNKEYDIR_Listing_Image::resolve($listing, 'admin'),
            'message'      => $message,
            'message_type' => $type,
        ));
    }

    /**
     * AJAX handler for creating a brand-new listing (manual "Add a Listing").
     *
     * Mirrors ajax_save_listing(): same nonce action and capability check, but
     * collects the posted fields and hands them to TURNKEYDIR_Listing_Core::create_new_listing()
     * to insert a single new row (the shared path also used by the Pro importer).
     */
    public static function ajax_create_listing() {
        // Check nonce for security (same action as the editor's other handlers)
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'turnkeydir_nonce')) {
            wp_send_json_error(__('Security check failed.', 'turnkey-directories'));
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'turnkey-directories'));
            return;
        }

        // Get editable fields
        $editable_fields = self::get_editable_fields();
        $field_names = array_column($editable_fields, 'name');

        // Build a map of field types for special handling
        $field_types = array();
        foreach ($editable_fields as $fd) {
            $field_types[$fd['name']] = $fd['type'];
        }

        // Collect the posted fields to create the listing from
        $data = array();
        foreach ($field_names as $field) {
            if ($field === 'about') {
                continue; // handled below
            }

            // Checkbox fields: unchecked = not in POST, treat as '0'
            if (isset($field_types[$field]) && $field_types[$field] === 'checkbox') {
                $data[$field] = isset($_POST[$field]) ? '1' : '0';
                continue;
            }

            if (isset($_POST[$field])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by type in sanitize_editor_value().
                $data[$field] = TURNKEYDIR_Listing_Core::sanitize_editor_value($field, wp_unslash($_POST[$field]), isset($field_types[$field]) ? $field_types[$field] : 'text');
            }
        }

        if (isset($_POST['about'])) {
            $data['about'] = wp_kses_post( wp_unslash( $_POST['about'] ) );
        }

        // Create the listing through the shared core.
        if (!class_exists('TURNKEYDIR_Listing_Core')) {
            require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-listing-core.php';
        }
        $result = TURNKEYDIR_Listing_Core::create_new_listing($data);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            $id = (int) $result;

            // Listing lifecycle: consumed by the sitemap auto-regenerate
            // (TURNKEYDIR_Sitemap::init) and available to add-ons.
            do_action('turnkeydir_listing_created', $id, $data);

            wp_send_json_success(array(
                'message'    => __('Listing created successfully.', 'turnkey-directories'),
                'listing_id' => $id,
                'redirect'   => admin_url('admin.php?page=turnkeydir-edit-listing&id=' . $id),
            ));
        }
    }
}