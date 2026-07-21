<?php
/**
 * Batch Processor for Mapillary Images
 * 
 * Processes businesses in batches to populate mapillary_image_url in database
 * This improves page load performance by avoiding API calls during rendering
 * 
 * @package TurnkeyDir
 * @since 2.1.0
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

class TURNKEYDIR_Mapillary_Batch_Processor {

    const BATCH_SIZE = 75; // Process 75 businesses per batch (increased from 10 for better throughput)
    const OPTION_NAME = 'turnkeydir_mapillary_batch_status';
    const CRON_HOOK = 'turnkeydir_process_mapillary_batch';

    /**
     * Initialize the batch processor
     */
    public static function init() {
        // Register cron hook for batch processing (the interactive Mapillary
        // refresh in Settings drives its own AJAX flow via TURNKEYDIR_Admin).
        add_action(self::CRON_HOOK, array(__CLASS__, 'process_batch'));

        // Auto-resume if there's a pending batch
        add_action('admin_init', array(__CLASS__, 'maybe_resume_batch'));
    }

    /**
     * Process a batch of businesses
     */
    public static function process_batch() {
        // Check if Mapillary is enabled
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = $mapillary_enabled ? turnkeydir_get_secret('turnkeydir_mapillary_client_token', '') : '';
        
        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            turnkeydir_debug_log('[Mapillary Batch] Skipping batch - Mapillary not enabled');
            delete_option(self::OPTION_NAME);
            return;
        }

        $status = get_option(self::OPTION_NAME, null);
        
        if ($status === null) {
            turnkeydir_debug_log('[Mapillary Batch] No active batch found');
            return;
        }

        // Check if already complete
        if ($status['processed'] >= $status['total']) {
            turnkeydir_debug_log('[Mapillary Batch] Batch already complete');
            return;
        }

        // Get next batch of businesses
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $where_clause = "
            WHERE latitude IS NOT NULL 
            AND longitude IS NOT NULL
            AND (mapillary_image_url IS NULL OR mapillary_image_url = '' OR mapillary_image_url = '0')
            AND id > %d
        ";
        
        $prepare_values = array($status['last_processed_id']);
        
        // Optionally filter by category
        if (!empty($status['category_filter'])) {
            $where_clause .= " AND business_niche = %s";
            $prepare_values[] = $status['category_filter'];
        }
        
        $where_clause .= " ORDER BY id ASC LIMIT %d";
        $prepare_values[] = self::BATCH_SIZE;
        
        $query = "SELECT id, business_name, latitude, longitude FROM $table_name " . $where_clause;
        $businesses = $wpdb->get_results($wpdb->prepare($query, $prepare_values));

        if (empty($businesses)) {
            turnkeydir_debug_log('[Mapillary Batch] No more businesses to process');
            $status['processed'] = $status['total']; // Mark as complete
            update_option(self::OPTION_NAME, $status);
            // Shown on the Health page's "last batch run" row.
            update_option('turnkeydir_mapillary_last_batch_run', time(), false);
            return;
        }

        // Process each business
        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-mapillary-api.php';
        
        foreach ($businesses as $business) {
            try {
                // Create business object for API call
                $business_obj = (object) array(
                    'id' => $business->id,
                    'latitude' => $business->latitude,
                    'longitude' => $business->longitude,
                    'mapillary_image_url' => '' // Empty to force fetch
                );
                
                // Fetch image (this will update database)
                $image_data = TURNKEYDIR_Mapillary_API::get_business_featured_image($business_obj, 720, true);
                
                if (!empty($image_data['url'])) {
                    $status['successful']++;
                    turnkeydir_debug_log(sprintf('[Mapillary Batch] Successfully processed business ID %d', $business->id));
                } else {
                    $status['failed']++;
                    turnkeydir_debug_log(sprintf('[Mapillary Batch] No image found for business ID %d', $business->id));
                }
                
                $status['processed']++;
                $status['last_processed_id'] = $business->id;
                
                // Update status periodically
                if ($status['processed'] % 5 == 0) {
                    update_option(self::OPTION_NAME, $status);
                }
                
                // Small delay to avoid API rate limits
                // Reduced delay: 0.2 seconds (200ms) between API calls
                // With 75 listings per batch and 2 API calls each = 150 calls per batch
                // At 0.2s delay = 30 seconds per batch, well under 10,000/minute limit
                usleep(200000); // 0.2 second delay between API calls
                
            } catch (Exception $e) {
                $status['failed']++;
                $status['processed']++;
                $status['last_processed_id'] = $business->id;
                turnkeydir_debug_log(sprintf('[Mapillary Batch] Error processing business ID %d: %s', $business->id, $e->getMessage()));
            }
        }
        
        // Update status
        update_option(self::OPTION_NAME, $status);
        
        // Schedule next batch if there are more to process
        if ($status['processed'] < $status['total']) {
            // Reduced delay: 30-90 seconds between batches (was 2-5 minutes)
            // This allows faster processing while still respecting rate limits
            $delay = 30 + wp_rand(0, 60); // 30-90 seconds
            wp_schedule_single_event(time() + $delay, self::CRON_HOOK);
            turnkeydir_debug_log(sprintf('[Mapillary Batch] Scheduled next batch in %d seconds. Progress: %d/%d', $delay, $status['processed'], $status['total']));
        } else {
            turnkeydir_debug_log(sprintf('[Mapillary Batch] Batch complete! Processed: %d, Successful: %d, Failed: %d', 
                $status['processed'], $status['successful'], $status['failed']));
        }
    }

    /**
     * Resume batch processing if there's a pending batch
     * This helps if WP-Cron was interrupted
     */
    public static function maybe_resume_batch() {
        // Only run in admin area
        if (!is_admin()) {
            return;
        }

        // Only run occasionally (not every admin page load)
        $last_check = get_transient('turnkeydir_mapillary_batch_last_check');
        if ($last_check && (time() - $last_check) < 300) { // Check every 5 minutes max
            return;
        }
        
        set_transient('turnkeydir_mapillary_batch_last_check', time(), 600);

        $status = get_option(self::OPTION_NAME, null);
        
        if ($status === null) {
            return;
        }

        // Check if batch is still active but no cron scheduled
        if ($status['processed'] < $status['total'] && !wp_next_scheduled(self::CRON_HOOK)) {
            turnkeydir_debug_log('[Mapillary Batch] Resuming interrupted batch');
            wp_schedule_single_event(time() + 5, self::CRON_HOOK);
        }
    }

    /**
     * Get statistics about businesses needing Mapillary images
     */
    public static function get_statistics() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $stats = array(
            'total_with_coords' => 0,
            'total_with_images' => 0,
            'total_needing_images' => 0,
            'by_category' => array()
        );
        
        // Get overall stats
        // SECURITY NOTE: Static aggregate queries, no user input - table name from constant
        $stats['total_with_coords'] = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM $table_name
            WHERE latitude IS NOT NULL 
            AND longitude IS NOT NULL
        ");
        
        $stats['total_with_images'] = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM $table_name
            WHERE latitude IS NOT NULL 
            AND longitude IS NOT NULL
            AND mapillary_image_url IS NOT NULL 
            AND mapillary_image_url != '' 
            AND mapillary_image_url != '0'
        ");
        
        $stats['total_needing_images'] = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM $table_name
            WHERE latitude IS NOT NULL 
            AND longitude IS NOT NULL
            AND (mapillary_image_url IS NULL OR mapillary_image_url = '' OR mapillary_image_url = '0')
        ");
        
        // Get stats by category
        // SECURITY NOTE: Static aggregate query, no user input
        $category_stats = $wpdb->get_results("
            SELECT 
                business_niche,
                COUNT(*) as total,
                SUM(CASE WHEN mapillary_image_url IS NOT NULL AND mapillary_image_url != '' AND mapillary_image_url != '0' THEN 1 ELSE 0 END) as with_images,
                SUM(CASE WHEN (mapillary_image_url IS NULL OR mapillary_image_url = '' OR mapillary_image_url = '0') AND latitude IS NOT NULL AND longitude IS NOT NULL THEN 1 ELSE 0 END) as needing_images
            FROM $table_name
            WHERE business_niche IS NOT NULL AND business_niche != ''
            GROUP BY business_niche
            ORDER BY needing_images DESC
            LIMIT 20
        ", ARRAY_A);
        
        $stats['by_category'] = $category_stats;
        
        return $stats;
    }
}

// Initialize the batch processor
TURNKEYDIR_Mapillary_Batch_Processor::init();
