<?php
/**
 * Analytics Dashboard Admin Controller
 *
 * Handles AJAX endpoints for the analytics dashboard tab,
 * including data retrieval, manual sync, and GA4 property setup.
 *
 * @package TurnKey_Directories
 * @subpackage Admin
 * @since 2.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class TURNKEYDIR_Analytics_Admin {

    /**
     * Initialize AJAX handlers
     */
    public function __construct() {
        add_action( 'wp_ajax_turnkeydir_analytics_get_data', array( $this, 'ajax_get_data' ) );
        add_action( 'wp_ajax_turnkeydir_analytics_sync', array( $this, 'ajax_sync' ) );
        add_action( 'wp_ajax_turnkeydir_analytics_export_csv', array( $this, 'ajax_export_csv' ) );
    }

    /**
     * AJAX: Get analytics dashboard data for a given period or custom date range
     *
     * Returns KPIs, chart data, top queries, pages, countries, and listing pages.
     */
    public function ajax_get_data() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $period     = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '28d';
        $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : null;
        $end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : null;

        if ( ! in_array( $period, array( '7d', '28d', '90d', 'custom' ), true ) ) {
            $period = '28d';
        }

        if ( $period === 'custom' && $start_date && $end_date ) {
            $span = ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS;
            if ( $span < 0 || $span > 90 ) {
                wp_send_json_error( __( 'Custom range must be between 1 and 90 days.', 'turnkey-directories' ) );
                return;
            }
            $dim_period = TURNKEYDIR_Analytics_Fetcher::nearest_period( $start_date, $end_date );
        } else {
            $start_date = null;
            $end_date   = null;
            $dim_period = $period;
        }

        $data = array(
            'kpi'           => TURNKEYDIR_Analytics_Fetcher::get_kpi_summary( $period, $start_date, $end_date ),
            'chart'         => TURNKEYDIR_Analytics_Fetcher::get_chart_data( $period, $start_date, $end_date ),
            'queries'       => TURNKEYDIR_Analytics_Fetcher::get_top_queries( $dim_period ),
            'pages'         => TURNKEYDIR_Analytics_Fetcher::get_top_pages( $dim_period ),
            'countries'     => TURNKEYDIR_Analytics_Fetcher::get_top_countries( $dim_period ),
            'listing_pages' => TURNKEYDIR_Analytics_Fetcher::get_top_listing_pages( $dim_period ),
            'last_sync'     => TURNKEYDIR_Analytics_Fetcher::get_last_sync_label(),
            'has_data'      => TURNKEYDIR_Analytics_Fetcher::has_data(),
        );

        wp_send_json_success( $data );
    }

    /**
     * AJAX: Trigger a manual analytics sync
     */
    public function ajax_sync() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $result = TURNKEYDIR_Analytics_Fetcher::sync_all();

        if ( $result['status'] === 'success' ) {
            wp_send_json_success( array(
                'message'   => __( 'Analytics data synced successfully.', 'turnkey-directories' ),
                'last_sync' => TURNKEYDIR_Analytics_Fetcher::get_last_sync_label(),
            ) );
        } else {
            $reason = isset( $result['reason'] ) ? $result['reason'] : 'unknown';
            $messages = array(
                'not_connected' => __( 'Google account is not connected. Please connect in the Setup Wizard.', 'turnkey-directories' ),
                'token_failed'  => __( 'Could not refresh access token. Please reconnect your Google account.', 'turnkey-directories' ),
            );
            $message = isset( $messages[ $reason ] ) ? $messages[ $reason ] : __( 'Sync failed. Check the sync log for details.', 'turnkey-directories' );
            wp_send_json_error( $message );
        }
    }

    /**
     * AJAX: Export analytics data as CSV
     */
    public function ajax_export_csv() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $type       = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'queries';
        $period     = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '28d';
        $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : null;
        $end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : null;

        if ( $period === 'custom' && $start_date && $end_date ) {
            $period = TURNKEYDIR_Analytics_Fetcher::nearest_period( $start_date, $end_date );
        } elseif ( ! in_array( $period, array( '7d', '28d', '90d' ), true ) ) {
            $period = '28d';
        }

        switch ( $type ) {
            case 'queries':
                $data    = TURNKEYDIR_Analytics_Fetcher::get_top_queries( $period, 500 );
                $headers = array( 'Query', 'Clicks', 'Impressions', 'CTR', 'Position' );
                $keys    = array( 'query', 'clicks', 'impressions', 'ctr', 'position' );
                break;
            case 'pages':
                $data    = TURNKEYDIR_Analytics_Fetcher::get_top_pages( $period, 500 );
                $headers = array( 'Page URL', 'Clicks', 'Impressions', 'CTR', 'Position', 'Pageviews', 'Users' );
                $keys    = array( 'page_url', 'gsc_clicks', 'gsc_impressions', 'gsc_ctr', 'gsc_position', 'ga4_pageviews', 'ga4_users' );
                break;
            case 'countries':
                $data    = TURNKEYDIR_Analytics_Fetcher::get_top_countries( $period, 250 );
                $headers = array( 'Country', 'Clicks', 'Impressions', 'Users', 'Sessions' );
                $keys    = array( 'country', 'gsc_clicks', 'gsc_impressions', 'ga4_users', 'ga4_sessions' );
                break;
            default:
                wp_send_json_error( __( 'Invalid export type.', 'turnkey-directories' ) );
                return;
        }

        // Build CSV string
        $csv_lines = array();
        $csv_lines[] = implode( ',', $headers );

        foreach ( $data as $row ) {
            $values = array();
            foreach ( $keys as $key ) {
                $val = isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
                // Neutralize spreadsheet formula injection: GSC query strings
                // are typed by arbitrary web searchers, and a cell beginning
                // with = + - @ or a tab executes as a formula when the export
                // opens in Excel/Google Sheets. Prefix a single quote so it
                // renders as literal text (same guard as the listings export).
                if ( $val !== '' && in_array( $val[0], array( '=', '+', '-', '@', "\t" ), true ) ) {
                    $val = "'" . $val;
                }
                // Escape values containing commas or quotes
                if ( strpos( $val, ',' ) !== false || strpos( $val, '"' ) !== false || strpos( $val, "\n" ) !== false ) {
                    $val = '"' . str_replace( '"', '""', $val ) . '"';
                }
                $values[] = $val;
            }
            $csv_lines[] = implode( ',', $values );
        }

        wp_send_json_success( array(
            'csv'      => implode( "\n", $csv_lines ),
            'filename' => "tkd-analytics-{$type}-{$period}.csv",
        ) );
    }
}

// Initialize the analytics admin controller
new TURNKEYDIR_Analytics_Admin();
