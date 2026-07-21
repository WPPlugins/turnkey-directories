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
     * @param int $listing_id The ID of the listing to edit
     * @param array $data The data to save (field_name => value pairs)
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public static function save_listing($listing_id, $data) {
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
                
                // Generate new slug using the TURNKEYDIR_Listing class
                require_once TURNKEYDIR_PLUGIN_DIR . 'public/class-turnkeydir-listing.php';
                
                // Get URL components from the updated listing data
                $business_niche = sanitize_title($updated_listing->business_niche);
                $country = sanitize_title($updated_listing->country);
                $state = sanitize_title($updated_listing->state);
                $city = sanitize_title($updated_listing->city);
                $business_name = sanitize_title($updated_listing->business_name);
                
                // Add fallbacks for empty values
                if (empty($business_niche)) $business_niche = 'uncategorized';
                if (empty($country)) $country = 'unknown-country';
                if (empty($state)) $state = 'unknown-state';
                if (empty($city)) $city = 'unknown-city';
                
                // Build new slug with all components in the correct order
                $new_slug = sprintf(
                    '%s/%s/%s/%s/%s',
                    $business_niche,
                    $country,
                    $state,
                    $city,
                    $business_name
                );

                // PR-18 (audit §13 Critical): apply the documented
                // `turnkeydir_listing_slug` filter so portal-driven slug
                // changes go through the same extension surface as
                // importer-generated slugs.
                $new_slug = (string) apply_filters('turnkeydir_listing_slug', $new_slug, $new_listing_data);
                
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

            // Process each field -- only create overrides for values that differ from the original
            foreach ($data as $field_name => $field_value) {
                $original_value = property_exists($listing, $field_name) ? (string) $listing->$field_name : '';
                $new_value = (string) $field_value;

                $existing_override = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM $overrides_table WHERE listing_id = %d AND field_name = %s",
                    $listing_id, $field_name
                ));

                if ($new_value === $original_value) {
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
            
            // Check if any overrides remain -- if not, clear the is_edited flag
            $remaining = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $overrides_table WHERE listing_id = %d",
                $listing_id
            ));
            if (intval($remaining) === 0) {
                $wpdb->update(
                    $listings_table,
                    ['is_edited' => 0],
                    ['id' => $listing_id],
                    ['%d'],
                    ['%d']
                );
            }
            
            // Commit transaction            
            $wpdb->query('COMMIT');
            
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
        
        // If no overrides left, update is_edited flag
        if ($remaining_overrides == 0) {
            $wpdb->update(
                $listings_table,
                ['is_edited' => 0],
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
            
            // Image
            [
                'name' => 'mapillary_image_url',
                'label' => __('Featured Image URL', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ],
            [
                'name' => 'custom_featured_image',
                'label' => __('Custom Featured Image (Owner)', 'turnkey-directories'),
                'type' => 'url',
                'required' => false
            ]
        ];
    }
    
    /**
     * Upload and attach an image to a listing
     * 
     * @param int $listing_id The listing ID
     * @param array $file The uploaded file data from $_FILES
     * @return string|WP_Error Image URL on success, WP_Error on failure
     */
    public static function upload_image($listing_id, $file) {
        // Check if the file is valid
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            return new WP_Error('invalid_file', __('No file was uploaded.', 'turnkey-directories'));
        }

        // PR-20 (audit §6, ForbiddenFunctions ERROR): replaced the previous
        // `move_uploaded_file()` call with `wp_handle_upload()`. We point
        // `wp_handle_upload` at the existing per-listing subdirectory under
        // TURNKEYDIR_IMPORTS_DIR via a temporary upload_dir filter so historical
        // URL paths (`turnkeydir-imports/listing-<id>/image-…`) keep working for
        // existing listings.
        $listing_id_int = (int) $listing_id;
        $custom_subdir  = '/turnkeydir-imports/listing-' . $listing_id_int;
        $custom_filter  = static function ( $dirs ) use ( $custom_subdir ) {
            $base_basedir = wp_upload_dir( null, false )['basedir'];
            $base_baseurl = wp_upload_dir( null, false )['baseurl'];
            $dirs['subdir'] = $custom_subdir;
            $dirs['path']   = $base_basedir . $custom_subdir;
            $dirs['url']    = $base_baseurl . $custom_subdir;
            return $dirs;
        };
        add_filter( 'upload_dir', $custom_filter );

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $movefile = wp_handle_upload( $file, array( 'test_form' => false ) );
        remove_filter( 'upload_dir', $custom_filter );

        if ( ! $movefile || isset( $movefile['error'] ) ) {
            $msg = isset( $movefile['error'] ) ? (string) $movefile['error'] : __( 'Failed to upload image.', 'turnkey-directories' );
            return new WP_Error( 'upload_failed', $msg );
        }

        $upload_url = $movefile['url'];

        self::save_listing( $listing_id, array( 'mapillary_image_url' => $upload_url ) );

        return $upload_url;
    }

    /**
     * Handle quick edit for listings
     * 
     * @param int $listing_id The ID of the listing to edit
     * @param array $fields Array of fields to update (field_name => value)
     * @return boolean|WP_Error True on success, WP_Error on failure
     */
    public static function quick_edit_save($listing_id, $fields) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        
        // Verify listing exists
        $listing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, slug FROM $table_name WHERE id = %d", 
            $listing_id
        ));
        
        if (!$listing) {
            return new WP_Error('listing_not_found', __('Listing not found.', 'turnkey-directories'));
        }
        
        // Get the current time for updates
        $current_time = current_time('mysql');
        $current_user_id = get_current_user_id();
        
        // Start transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            // Mark listing as edited
            $update_result = $wpdb->update(
                $table_name,
                array('is_edited' => 1),
                array('id' => $listing_id)
            );
            
            // SECURITY FIX: Check for database errors
            if ($update_result === false && $wpdb->last_error) {
                throw new Exception('Failed to mark listing as edited: ' . $wpdb->last_error);
            }
            
            // Save each field as an override
            foreach ($fields as $field_name => $value) {
                if (empty($value)) {
                    continue; // Skip empty values
                }
                
                // Check if override already exists
                $override_exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM $overrides_table WHERE listing_id = %d AND field_name = %s",
                    $listing_id, $field_name
                ));
                
                // SECURITY FIX: Check for database errors
                if ($wpdb->last_error) {
                    throw new Exception('Failed to check override existence: ' . $wpdb->last_error);
                }
                
                if ($override_exists) {
                    // Update existing override
                    $override_update_result = $wpdb->update(
                        $overrides_table,
                        array(
                            'field_value' => $value,
                            'modified_at' => $current_time,
                            'modified_by' => $current_user_id
                        ),
                        array(
                            'listing_id' => $listing_id,
                            'field_name' => $field_name
                        )
                    );
                    
                    // SECURITY FIX: Check for database errors
                    if ($override_update_result === false && $wpdb->last_error) {
                        throw new Exception('Failed to update override: ' . $wpdb->last_error);
                    }
                } else {
                    // Insert new override
                    $override_insert_result = $wpdb->insert(
                        $overrides_table,
                        array(
                            'listing_id' => $listing_id,
                            'field_name' => $field_name,
                            'field_value' => $value,
                            'modified_at' => $current_time,
                            'modified_by' => $current_user_id
                        )
                    );
                    
                    // SECURITY FIX: Check for database errors
                    if ($override_insert_result === false && $wpdb->last_error) {
                        throw new Exception('Failed to insert override: ' . $wpdb->last_error);
                    }
                }
            }
            
            // Commit transaction            
            $wpdb->query('COMMIT');
            
            // Fire hook after listing update
            do_action('turnkeydir_after_listing_update', $listing_id, $fields);
            
            // Build listing URL for targeted full-page cache purge
            $listing_url = '';
            if (class_exists('TURNKEYDIR_Listing')) {
                $full_listing = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table_name WHERE id = %d", $listing_id
                ));
                if ($full_listing) {
                    $listing_url = TURNKEYDIR_Listing::get_listing_permalink($full_listing);
                }
            }

            // Clear cache for this listing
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
            
            return new WP_Error('save_failed', __('Failed to save listing changes.', 'turnkey-directories'));
        }
    }

    /**
     * AJAX handler for saving listing edits
     */
    public static function ajax_save_listing() {
        // Check nonce for security
        check_admin_referer('turnkeydir_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        // Get listing ID and form data
        $listing_id = isset($_POST['listing_id']) ? intval($_POST['listing_id']) : 0;
        
        if ($listing_id <= 0) {
            wp_send_json_error('Invalid listing ID');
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
                $data_to_save[$field] = sanitize_text_field( wp_unslash( $_POST[$field] ) );
            }
        }
        
        if (isset($_POST['about'])) {
            $data_to_save['about'] = wp_kses_post( wp_unslash( $_POST['about'] ) );
        }
        
        // Save the data
        $result = self::save_listing($listing_id, $data_to_save);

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
            wp_send_json_error('Permission denied');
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
                $data[$field] = sanitize_text_field(wp_unslash($_POST[$field]));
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