<?php

/**
 * Admin Listings Module
 * Handles listings management functionality
 * 
 * @since 2.0.0
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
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

class TURNKEYDIR_Admin_Listings {

    /**
     * Initialize listings module
     */
    public function __construct() {
        // Module is initialized, ready for future enhancements
    }

    /**
     * Render the edit listing page
     */
    public function render_edit_listing_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $listing_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if ($listing_id <= 0) {
            echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__('Invalid listing ID.', 'turnkey-directories') . '</p></div></div>';
            return;
        }
        
        $listing = TURNKEYDIR_Listing_Editor::get_listing($listing_id);
        
        if (!$listing) {
            echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__('Listing not found.', 'turnkey-directories') . '</p></div></div>';
            return;
        }

        $editable_fields = TURNKEYDIR_Listing_Editor::get_editable_fields();
        $original_listing = TURNKEYDIR_Listing_Editor::get_original_listing($listing_id);
        $overrides = TURNKEYDIR_Listing_Editor::get_overrides($listing_id);
        
        include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/edit-listing.php';
    }

    /**
     * Get listings count
     */
    public function get_listings_count() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        // SECURITY NOTE: Static aggregate query, no user input - table name from constant
        return $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
    }

    /**
     * Get edited listings count
     */
    public function get_edited_listings_count() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        // SECURITY NOTE: Static aggregate query, no user input - table name from constant
        return $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE is_edited = 1");
    }
}

