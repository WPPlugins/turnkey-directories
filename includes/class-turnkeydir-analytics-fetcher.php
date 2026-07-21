<?php
/**
 * Analytics Data Fetcher
 *
 * Core engine that fetches data from Google Search Console and GA4 Data API,
 * then stores it in local database tables for fast dashboard rendering.
 *
 * @package TurnKey_Directories
 * @subpackage Analytics
 * @since 2.0.5
 */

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

class TURNKEYDIR_Analytics_Fetcher {

    /** GSC search analytics endpoint */
    const GSC_API_URL = 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';

    /** GA4 Data API endpoint */
    const GA4_API_URL = 'https://analyticsdata.googleapis.com/v1beta/properties/%s:runReport';

    /** Maximum retries for rate-limited requests */
    const MAX_RETRIES = 3;

    /**
     * Period definitions mapped to day counts (aligned with GSC conventions)
     * @var array
     */
    private static $periods = array(
        '7d'  => 7,
        '28d' => 28,
        '90d' => 90,
    );

    /**
     * Run a full analytics sync (called by cron or manual refresh)
     *
     * @return array Summary of sync results
     */
    public static function sync_all() {
        // v2.14.19: short-circuit on public-facing page loads. wp_cron can fire
        // synchronously during page rendering — without this guard a logged-in
        // admin's page view could trigger up to ~30s of Google API calls (5s
        // timeout × ~6 sequential calls). The scheduled cron run still works
        // (DOING_CRON is true there), as does admin-initiated sync (is_admin()).
        if ( ! ( defined( 'DOING_CRON' ) && DOING_CRON ) && ! is_admin() ) {
            return array( 'status' => 'skipped', 'reason' => 'not_cron_context' );
        }

        // v2.14.19: in-flight lock + post-failure backoff. Prevents a slow run
        // from being re-entered on a concurrent page-load, and skips the run
        // entirely for 15 min after a failure so the cost can't compound.
        $lock_key    = 'turnkeydir_cron_lock_sync_analytics';
        $backoff_key = 'turnkeydir_cron_backoff_sync_analytics';
        if ( get_transient( $lock_key ) || get_transient( $backoff_key ) ) {
            return array( 'status' => 'skipped', 'reason' => 'locked_or_backoff' );
        }
        set_transient( $lock_key, 1, 5 * MINUTE_IN_SECONDS );

        try {
        $oauth = new TURNKEYDIR_Google_OAuth();

        if ( ! $oauth->is_connected() ) {
            self::log_sync( 'skipped', 'Google account not connected' );
            return array( 'status' => 'skipped', 'reason' => 'not_connected' );
        }

        $access_token = $oauth->get_valid_access_token();
        if ( ! $access_token ) {
            self::log_sync( 'error', 'Could not obtain valid access token' );
            return array( 'status' => 'error', 'reason' => 'token_failed' );
        }

        $property_id = get_option( 'turnkeydir_ga4_property_id', '' );
        $results     = array( 'gsc' => array(), 'ga4' => array() );

        // Resolve the correct GSC site URL (auto-detect if not saved)
        $site_url = self::resolve_gsc_site_url( $access_token );
        self::log_sync( 'info', 'GSC site URL resolved to: ' . ( $site_url ?: 'none' ) );

        // Fetch GSC data (skip if "none" / skipped or empty)
        if ( $site_url && $site_url !== 'none' ) {
            $results['gsc']['daily']     = self::fetch_gsc_daily( $access_token, $site_url );
            $results['gsc']['queries']   = self::fetch_gsc_dimension( $access_token, $site_url, 'query' );
            $results['gsc']['pages']     = self::fetch_gsc_dimension( $access_token, $site_url, 'page' );
            $results['gsc']['countries'] = self::fetch_gsc_dimension( $access_token, $site_url, 'country' );

            // Log GSC results for debugging
            $gsc_daily_count = is_wp_error( $results['gsc']['daily'] )
                ? 'ERROR: ' . $results['gsc']['daily']->get_error_message()
                : $results['gsc']['daily'];
            self::log_sync( 'info', 'GSC daily rows: ' . $gsc_daily_count );
        } else {
            self::log_sync( 'warning', 'No GSC site URL found. Skipping GSC data fetch.' );
        }

        // Fetch GA4 data (skip if property is "none" or empty)
        if ( $property_id && $property_id !== 'none' ) {
            $results['ga4']['daily']     = self::fetch_ga4_daily( $access_token, $property_id );
            $results['ga4']['pages']     = self::fetch_ga4_pages( $access_token, $property_id );
            $results['ga4']['countries'] = self::fetch_ga4_countries( $access_token, $property_id );
        }

        // Match pages to listings
        self::match_pages_to_listings();

        // Update sync timestamp
        update_option( 'turnkeydir_analytics_last_sync', current_time( 'timestamp' ) );
        self::log_sync( 'success', 'Sync completed successfully' );

        do_action( 'turnkeydir_analytics_synced', $results );

        // v2.14.19: if any individual fetch returned a WP_Error, back off for
        // 15 min before next attempt so a broken Google connection doesn't
        // bleed through to every page-load that triggers cron.
        $has_errors = false;
        foreach ( array( 'gsc', 'ga4' ) as $group ) {
            if ( ! empty( $results[ $group ] ) && is_array( $results[ $group ] ) ) {
                foreach ( $results[ $group ] as $sub ) {
                    if ( is_wp_error( $sub ) ) {
                        $has_errors = true;
                        break 2;
                    }
                }
            }
        }
        if ( $has_errors ) {
            set_transient( $backoff_key, 1, 15 * MINUTE_IN_SECONDS );
        }

        return array( 'status' => 'success', 'results' => $results );
        } finally {
            delete_transient( $lock_key );
        }
    }

    // ─── GSC Fetchers ────────────────────────────────────────────────

    /**
     * Fetch daily GSC metrics for the last 90 days
     */
    private static function fetch_gsc_daily( $token, $site_url ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_daily';

        // GSC data has a 2-3 day delay, so end at 3 days ago
        $end_date   = gmdate( 'Y-m-d', strtotime( '-3 days' ) );
        $start_date = gmdate( 'Y-m-d', strtotime( '-93 days' ) );

        $body = array(
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => array( 'date' ),
            'rowLimit'   => 1000,
        );

        $data = self::gsc_request( $token, $site_url, $body );

        if ( is_wp_error( $data ) ) {
            turnkeydir_debug_log( 'TurnkeyDir GSC daily fetch error for ' . $site_url . ': ' . $data->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            self::log_sync( 'error', 'GSC daily: ' . $data->get_error_message() );
            return $data;
        }

        if ( empty( $data['rows'] ) ) {
            turnkeydir_debug_log( 'TurnkeyDir GSC daily: No rows returned for ' . $site_url . '. Response: ' . wp_json_encode( $data ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            self::log_sync( 'warning', 'GSC daily: 0 rows returned' );
            return 0;
        }

        $now       = current_time( 'mysql' );
        $inserted  = 0;
        foreach ( $data['rows'] as $row ) {
            $date        = $row['keys'][0];
            $clicks      = intval( $row['clicks'] );
            $impressions = intval( $row['impressions'] );
            $ctr         = floatval( $row['ctr'] );
            $position    = floatval( $row['position'] );

            // Use INSERT ... ON DUPLICATE KEY UPDATE so GA4 columns are preserved
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table} (date, gsc_clicks, gsc_impressions, gsc_ctr, gsc_position, synced_at)
                 VALUES (%s, %d, %d, %f, %f, %s)
                 ON DUPLICATE KEY UPDATE
                    gsc_clicks = VALUES(gsc_clicks),
                    gsc_impressions = VALUES(gsc_impressions),
                    gsc_ctr = VALUES(gsc_ctr),
                    gsc_position = VALUES(gsc_position),
                    synced_at = VALUES(synced_at)",
                $date, $clicks, $impressions, $ctr, $position, $now
            ) );
            $inserted++;
        }

        self::log_sync( 'info', 'GSC daily: stored ' . $inserted . ' rows' );
        return $inserted;
    }

    /**
     * Fetch GSC data for a specific dimension (query, page, country)
     * across all three periods (7d, 28d, 90d)
     */
    private static function fetch_gsc_dimension( $token, $site_url, $dimension ) {
        global $wpdb;
        $counts = array();

        foreach ( self::$periods as $period => $days ) {
            // GSC data has a 2-3 day processing delay
            $end_date   = gmdate( 'Y-m-d', strtotime( '-3 days' ) );
            $start_date = gmdate( 'Y-m-d', strtotime( '-' . ( $days + 3 ) . ' days' ) );

            $body = array(
                'startDate'  => $start_date,
                'endDate'    => $end_date,
                'dimensions' => array( $dimension ),
                'rowLimit'   => 500,
            );

            $data = self::gsc_request( $token, $site_url, $body );

            if ( is_wp_error( $data ) ) {
                turnkeydir_debug_log( 'TurnkeyDir GSC dimension ' . $dimension . ' (' . $period . ') error: ' . $data->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
                $counts[ $period ] = 0;
                continue;
            }

            if ( empty( $data['rows'] ) ) {
                // Empty result is a normal state for new properties — not logged.
                $counts[ $period ] = 0;
                continue;
            }

            // Determine target table
            $table = self::get_table_for_dimension( $dimension );

            // Clear old data for this period
            $wpdb->delete( $table, array( 'period' => $period ) );

            $now = current_time( 'mysql' );
            foreach ( $data['rows'] as $row ) {
                $insert = array(
                    'period'          => $period,
                    'synced_at'       => $now,
                );

                // Set the dimension column
                switch ( $dimension ) {
                    case 'query':
                        $insert['query']      = $row['keys'][0];
                        $insert['clicks']     = intval( $row['clicks'] );
                        $insert['impressions'] = intval( $row['impressions'] );
                        $insert['ctr']        = floatval( $row['ctr'] );
                        $insert['position']   = floatval( $row['position'] );
                        break;
                    case 'page':
                        // Normalize full URL to path only for consistent matching with GA4
                        $full_url = $row['keys'][0];
                        $path     = wp_parse_url( $full_url, PHP_URL_PATH );
                        $insert['page_url']       = $path ?: $full_url;
                        $insert['gsc_clicks']     = intval( $row['clicks'] );
                        $insert['gsc_impressions'] = intval( $row['impressions'] );
                        $insert['gsc_ctr']        = floatval( $row['ctr'] );
                        $insert['gsc_position']   = floatval( $row['position'] );
                        break;
                    case 'country':
                        $insert['country']        = strtolower( $row['keys'][0] );
                        $insert['gsc_clicks']     = intval( $row['clicks'] );
                        $insert['gsc_impressions'] = intval( $row['impressions'] );
                        break;
                }

                $wpdb->insert( $table, $insert );
            }

            $counts[ $period ] = count( $data['rows'] );
        }

        return $counts;
    }

    // ─── GA4 Fetchers ────────────────────────────────────────────────

    /**
     * Fetch daily GA4 metrics for the last 90 days
     */
    private static function fetch_ga4_daily( $token, $property_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_daily';

        $body = array(
            'dateRanges' => array( array(
                'startDate' => '90daysAgo',
                'endDate'   => 'yesterday',
            ) ),
            'dimensions' => array( array( 'name' => 'date' ) ),
            'metrics'    => array(
                array( 'name' => 'activeUsers' ),
                array( 'name' => 'newUsers' ),
                array( 'name' => 'sessions' ),
                array( 'name' => 'screenPageViews' ),
                array( 'name' => 'bounceRate' ),
                array( 'name' => 'averageSessionDuration' ),
                array( 'name' => 'engagedSessions' ),
            ),
            'limit' => 1000,
        );

        $data = self::ga4_request( $token, $property_id, $body );
        if ( is_wp_error( $data ) || empty( $data['rows'] ) ) {
            return $data;
        }

        $now = current_time( 'mysql' );
        foreach ( $data['rows'] as $row ) {
            $raw_date = $row['dimensionValues'][0]['value'];
            $date     = substr( $raw_date, 0, 4 ) . '-' . substr( $raw_date, 4, 2 ) . '-' . substr( $raw_date, 6, 2 );
            $metrics  = $row['metricValues'];

            // Use REPLACE to upsert (merge with GSC data already stored)
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table} (date, ga4_users, ga4_new_users, ga4_sessions, ga4_pageviews, ga4_bounce_rate, ga4_avg_session_duration, ga4_engaged_sessions, synced_at)
                 VALUES (%s, %d, %d, %d, %d, %f, %f, %d, %s)
                 ON DUPLICATE KEY UPDATE
                    ga4_users = VALUES(ga4_users),
                    ga4_new_users = VALUES(ga4_new_users),
                    ga4_sessions = VALUES(ga4_sessions),
                    ga4_pageviews = VALUES(ga4_pageviews),
                    ga4_bounce_rate = VALUES(ga4_bounce_rate),
                    ga4_avg_session_duration = VALUES(ga4_avg_session_duration),
                    ga4_engaged_sessions = VALUES(ga4_engaged_sessions),
                    synced_at = VALUES(synced_at)",
                $date,
                intval( $metrics[0]['value'] ?? 0 ),
                intval( $metrics[1]['value'] ?? 0 ),
                intval( $metrics[2]['value'] ?? 0 ),
                intval( $metrics[3]['value'] ?? 0 ),
                floatval( $metrics[4]['value'] ?? 0 ),
                floatval( $metrics[5]['value'] ?? 0 ),
                intval( $metrics[6]['value'] ?? 0 ),
                $now
            ) );
        }

        return count( $data['rows'] );
    }

    /**
     * Fetch GA4 page-level metrics across all periods
     */
    private static function fetch_ga4_pages( $token, $property_id ) {
        global $wpdb;
        $table  = $wpdb->prefix . 'turnkeydir_analytics_pages';
        $counts = array();

        foreach ( self::$periods as $period => $days ) {
            $body = array(
                'dateRanges' => array( array(
                    'startDate' => $days . 'daysAgo',
                    'endDate'   => 'yesterday',
                ) ),
                'dimensions' => array( array( 'name' => 'pagePath' ) ),
                'metrics'    => array(
                    array( 'name' => 'screenPageViews' ),
                    array( 'name' => 'activeUsers' ),
                    array( 'name' => 'averageSessionDuration' ),
                ),
                'limit' => 500,
            );

            $data = self::ga4_request( $token, $property_id, $body );
            if ( is_wp_error( $data ) || empty( $data['rows'] ) ) {
                $counts[ $period ] = 0;
                continue;
            }

            $now = current_time( 'mysql' );
            foreach ( $data['rows'] as $row ) {
                $page_url = $row['dimensionValues'][0]['value'];
                $metrics  = $row['metricValues'];

                // Update existing GSC row or insert new GA4-only row
                $existing = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE page_url = %s AND period = %s",
                    $page_url, $period
                ) );

                if ( $existing ) {
                    $wpdb->update( $table, array(
                        'ga4_pageviews'       => intval( $metrics[0]['value'] ?? 0 ),
                        'ga4_users'           => intval( $metrics[1]['value'] ?? 0 ),
                        'ga4_avg_time_on_page' => floatval( $metrics[2]['value'] ?? 0 ),
                        'synced_at'           => $now,
                    ), array( 'id' => $existing ) );
                } else {
                    $wpdb->insert( $table, array(
                        'page_url'            => $page_url,
                        'period'              => $period,
                        'ga4_pageviews'       => intval( $metrics[0]['value'] ?? 0 ),
                        'ga4_users'           => intval( $metrics[1]['value'] ?? 0 ),
                        'ga4_avg_time_on_page' => floatval( $metrics[2]['value'] ?? 0 ),
                        'synced_at'           => $now,
                    ) );
                }
            }

            $counts[ $period ] = count( $data['rows'] );
        }

        return $counts;
    }

    /**
     * Fetch GA4 country-level metrics across all periods
     */
    private static function fetch_ga4_countries( $token, $property_id ) {
        global $wpdb;
        $table  = $wpdb->prefix . 'turnkeydir_analytics_countries';
        $counts = array();

        foreach ( self::$periods as $period => $days ) {
            $body = array(
                'dateRanges' => array( array(
                    'startDate' => $days . 'daysAgo',
                    'endDate'   => 'yesterday',
                ) ),
                'dimensions' => array( array( 'name' => 'country' ) ),
                'metrics'    => array(
                    array( 'name' => 'activeUsers' ),
                    array( 'name' => 'sessions' ),
                ),
                'limit' => 250,
            );

            $data = self::ga4_request( $token, $property_id, $body );
            if ( is_wp_error( $data ) || empty( $data['rows'] ) ) {
                $counts[ $period ] = 0;
                continue;
            }

            $now = current_time( 'mysql' );
            foreach ( $data['rows'] as $row ) {
                $country = strtolower( $row['dimensionValues'][0]['value'] );
                $metrics = $row['metricValues'];

                // Update existing GSC row or insert new
                $existing = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE LOWER(country) = %s AND period = %s",
                    $country, $period
                ) );

                if ( $existing ) {
                    $wpdb->update( $table, array(
                        'ga4_users'    => intval( $metrics[0]['value'] ?? 0 ),
                        'ga4_sessions' => intval( $metrics[1]['value'] ?? 0 ),
                        'synced_at'    => $now,
                    ), array( 'id' => $existing ) );
                } else {
                    $wpdb->insert( $table, array(
                        'country'      => $country,
                        'period'       => $period,
                        'ga4_users'    => intval( $metrics[0]['value'] ?? 0 ),
                        'ga4_sessions' => intval( $metrics[1]['value'] ?? 0 ),
                        'synced_at'    => $now,
                    ) );
                }
            }

            $counts[ $period ] = count( $data['rows'] );
        }

        return $counts;
    }

    // ─── Listing URL Matching ────────────────────────────────────────

    /**
     * Match page URLs in analytics_pages to listing IDs in turnkeydir_listings
     *
     * Extracts the slug from each page URL and looks it up in the listings table.
     */
    public static function match_pages_to_listings() {
        global $wpdb;
        $pages_table    = $wpdb->prefix . 'turnkeydir_analytics_pages';
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $pages = $wpdb->get_results(
            "SELECT id, page_url FROM {$pages_table} WHERE listing_id IS NULL"
        );

        if ( empty( $pages ) ) {
            return;
        }

        $slugs = $wpdb->get_results(
            "SELECT id, slug FROM {$listings_table}",
            OBJECT_K
        );

        // Index by slug string for O(1) lookup
        $slug_map = array();
        foreach ( $slugs as $listing ) {
            $clean = trim( $listing->slug, '/' );
            if ( $clean !== '' ) {
                $slug_map[ $clean ] = $listing->id;
            }
        }

        foreach ( $pages as $page ) {
            $path = wp_parse_url( $page->page_url, PHP_URL_PATH );
            if ( ! $path ) {
                continue;
            }

            $segments   = explode( '/', trim( $path, '/' ) );
            $last_slug  = end( $segments );
            $listing_id = null;

            // Try full path match first, then match the final URL segment
            $full_path = trim( $path, '/' );
            if ( isset( $slug_map[ $full_path ] ) ) {
                $listing_id = $slug_map[ $full_path ];
            } elseif ( $last_slug && isset( $slug_map[ $last_slug ] ) ) {
                $listing_id = $slug_map[ $last_slug ];
            }

            if ( $listing_id ) {
                $wpdb->update(
                    $pages_table,
                    array( 'listing_id' => $listing_id ),
                    array( 'id' => $page->id )
                );
            }
        }
    }

    // ─── API Request Helpers ─────────────────────────────────────────

    /**
     * Make a Search Console API request with retry logic
     */
    private static function gsc_request( $token, $site_url, $body ) {
        $url = sprintf( self::GSC_API_URL, rawurlencode( $site_url ) );
        // Success-path request URLs are not logged (9+ lines per sync);
        // api_request() logs failures with the URL and HTTP code.
        return self::api_request( $url, $token, $body );
    }

    /**
     * Make a GA4 Data API request with retry logic
     */
    private static function ga4_request( $token, $property_id, $body ) {
        $url = sprintf( self::GA4_API_URL, $property_id );

        return self::api_request( $url, $token, $body );
    }

    /**
     * Generic API POST request with exponential backoff retry
     */
    private static function api_request( $url, $token, $body ) {
        $retry_delay = 1;

        for ( $attempt = 0; $attempt < self::MAX_RETRIES; $attempt++ ) {
            // v2.14.19: was 30s. With 3 retries that could spend 90s per call on the request
            // path if wp_cron fires during a logged-in admin's page view. 5s is plenty for
            // healthy Google APIs (typical <1s) and bounds the worst case.
            $response = wp_remote_post( $url, array(
                'timeout' => 5,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ),
                'body' => wp_json_encode( $body ),
            ) );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            $code = wp_remote_retrieve_response_code( $response );

            // Rate limited - retry with backoff
            if ( $code === 429 && $attempt < self::MAX_RETRIES - 1 ) {
                sleep( $retry_delay );
                $retry_delay *= 2;
                continue;
            }

            $data = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( $code >= 400 ) {
                $message = isset( $data['error']['message'] ) ? $data['error']['message'] : "HTTP {$code}";
                // PR-6: route through turnkeydir_debug_log instead of unconditional
                // error_log. The WP_Error return value is what callers act
                // on; the log is purely diagnostic.
                turnkeydir_debug_log( 'API error (HTTP ' . $code . ') for ' . $url, $message );
                return new WP_Error( 'api_error', $message );
            }

            return $data;
        }

        return new WP_Error( 'max_retries', __( 'Max retries exceeded for API request.', 'turnkey-directories' ) );
    }

    // ─── Data Retrieval (for dashboard) ──────────────────────────────

    /**
     * Get KPI summary for a given period or custom date range
     *
     * @param string      $period     '7d', '28d', '90d', or 'custom'
     * @param string|null $start_date Start date (Y-m-d) for custom range
     * @param string|null $end_date   End date (Y-m-d) for custom range
     * @return array KPI data with current and previous period values
     */
    public static function get_kpi_summary( $period = '28d', $start_date = null, $end_date = null ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_daily';

        if ( $period === 'custom' && $start_date && $end_date ) {
            $days = max( 1, (int) ( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1 );
            $prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
            $prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );
        } else {
            $days       = self::$periods[ $period ] ?? 28;
            $end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
            $start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
            $prev_end   = gmdate( 'Y-m-d', strtotime( '-' . ( $days + 1 ) . ' days' ) );
            $prev_start = gmdate( 'Y-m-d', strtotime( '-' . ( $days * 2 ) . ' days' ) );
        }

        $kpi_sql = "SELECT
                COALESCE(SUM(gsc_clicks), 0) as clicks,
                COALESCE(SUM(gsc_impressions), 0) as impressions,
                COALESCE(SUM(ga4_users), 0) as visitors,
                COALESCE(SUM(ga4_sessions), 0) as sessions,
                COALESCE(SUM(ga4_pageviews), 0) as pageviews,
                CASE WHEN SUM(ga4_sessions) > 0
                    THEN SUM(ga4_bounce_rate * ga4_sessions) / SUM(ga4_sessions)
                    ELSE 0 END as bounce_rate,
                CASE WHEN SUM(ga4_sessions) > 0
                    THEN SUM(ga4_avg_session_duration * ga4_sessions) / SUM(ga4_sessions)
                    ELSE 0 END as avg_session_duration,
                CASE WHEN SUM(gsc_impressions) > 0
                    THEN SUM(gsc_clicks) / SUM(gsc_impressions)
                    ELSE 0 END as avg_ctr,
                CASE WHEN COUNT(CASE WHEN gsc_position > 0 THEN 1 END) > 0
                    THEN SUM(CASE WHEN gsc_position > 0 THEN gsc_position ELSE 0 END) / COUNT(CASE WHEN gsc_position > 0 THEN 1 END)
                    ELSE 0 END as avg_position
            FROM {$table}
            WHERE date BETWEEN %s AND %s";

        // Current period
        $current = $wpdb->get_row( $wpdb->prepare( $kpi_sql, $start_date, $end_date ), ARRAY_A );

        // Previous period (same length, immediately before current)
        $previous = $wpdb->get_row( $wpdb->prepare( $kpi_sql, $prev_start, $prev_end ), ARRAY_A );

        return array(
            'current'  => $current,
            'previous' => $previous,
        );
    }

    /**
     * Get daily chart data for a given period or custom date range
     *
     * @param string      $period     '7d', '28d', '90d', or 'custom'
     * @param string|null $start_date Start date (Y-m-d) for custom range
     * @param string|null $end_date   End date (Y-m-d) for custom range
     * @return array Daily data points
     */
    public static function get_chart_data( $period = '28d', $start_date = null, $end_date = null ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_daily';

        if ( ! ( $period === 'custom' && $start_date && $end_date ) ) {
            $days       = self::$periods[ $period ] ?? 28;
            $end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
            $start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
        }

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT date, gsc_clicks, gsc_impressions, gsc_position,
                    ga4_users, ga4_sessions, ga4_pageviews, ga4_bounce_rate
             FROM {$table}
             WHERE date BETWEEN %s AND %s
             ORDER BY date ASC",
            $start_date, $end_date
        ), ARRAY_A );
    }

    /**
     * Map a custom date range to the nearest stored dimension period
     *
     * @param string $start_date Y-m-d
     * @param string $end_date   Y-m-d
     * @return string '7d', '28d', or '90d'
     */
    public static function nearest_period( $start_date, $end_date ) {
        $days = max( 1, (int) ( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1 );
        if ( $days <= 14 ) {
            return '7d';
        }
        if ( $days <= 60 ) {
            return '28d';
        }
        return '90d';
    }

    /**
     * Get top queries for a given period
     *
     * @param string $period '7d', '28d', or '90d'
     * @param int    $limit  Number of results
     * @return array Query rows
     */
    public static function get_top_queries( $period = '28d', $limit = 20 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_queries';

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT query, clicks, impressions, ctr, position
             FROM {$table}
             WHERE period = %s
             ORDER BY clicks DESC
             LIMIT %d",
            $period, $limit
        ), ARRAY_A );
    }

    /**
     * Get top pages for a given period
     *
     * @param string $period '7d', '28d', or '90d'
     * @param int    $limit  Number of results
     * @return array Page rows
     */
    public static function get_top_pages( $period = '28d', $limit = 20 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_pages';

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT page_url, gsc_clicks, gsc_impressions, gsc_ctr, gsc_position,
                    ga4_pageviews, ga4_users, ga4_avg_time_on_page, listing_id
             FROM {$table}
             WHERE period = %s
             ORDER BY GREATEST(COALESCE(gsc_clicks, 0), COALESCE(ga4_pageviews, 0)) DESC
             LIMIT %d",
            $period, $limit
        ), ARRAY_A );
    }

    /**
     * Get top listing pages (pages matched to listings)
     *
     * @param string $period '7d', '28d', or '90d'
     * @param int    $limit  Number of results
     * @return array Listing page rows with listing name
     */
    public static function get_top_listing_pages( $period = '28d', $limit = 20 ) {
        global $wpdb;
        $pages_table    = $wpdb->prefix . 'turnkeydir_analytics_pages';
        $listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT p.page_url, p.gsc_clicks, p.gsc_impressions, p.gsc_position,
                    p.ga4_pageviews, p.ga4_users, p.listing_id,
                    l.business_name, l.business_niche, l.city, l.state
             FROM {$pages_table} p
             INNER JOIN {$listings_table} l ON p.listing_id = l.id
             WHERE p.period = %s AND p.listing_id IS NOT NULL
             ORDER BY GREATEST(COALESCE(p.gsc_clicks, 0), COALESCE(p.ga4_pageviews, 0)) DESC
             LIMIT %d",
            $period, $limit
        ), ARRAY_A );
    }

    /**
     * Get top countries for a given period
     *
     * @param string $period '7d', '28d', or '90d'
     * @param int    $limit  Number of results
     * @return array Country rows
     */
    public static function get_top_countries( $period = '28d', $limit = 15 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'turnkeydir_analytics_countries';

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT country, gsc_clicks, gsc_impressions, ga4_users, ga4_sessions
             FROM {$table}
             WHERE period = %s
             ORDER BY GREATEST(COALESCE(gsc_clicks, 0), COALESCE(ga4_users, 0)) DESC
             LIMIT %d",
            $period, $limit
        ), ARRAY_A );
    }

    // ─── Utility Methods ─────────────────────────────────────────────

    /**
     * Resolve the correct GSC site URL for API calls
     *
     * GSC properties can be registered as:
     *   - Domain property: "sc-domain:example.com"
     *   - URL prefix: "https://example.com/" or "http://example.com/"
     *
     * This method checks for a saved property first, then auto-detects
     * by querying the GSC sites list and matching against the site domain.
     *
     * @param string $access_token Valid OAuth access token
     * @return string|false The GSC site URL or false if not found
     */
    private static function resolve_gsc_site_url( $access_token ) {
        // Check if already saved and verified
        $saved = get_option( 'turnkeydir_gsc_verified_site_url', '' );
        if ( ! empty( $saved ) ) {
            return $saved; // Returns "none" if skipped, which sync_all checks
        }

        // Check the old settings field
        $property = get_option( 'turnkeydir_search_console_property', '' );
        if ( ! empty( $property ) ) {
            update_option( 'turnkeydir_gsc_verified_site_url', $property );
            return $property;
        }

        // Auto-detect: fetch all GSC sites and find the best match
        $oauth = new TURNKEYDIR_Google_OAuth();
        $sites = $oauth->get_search_console_sites();

        if ( is_wp_error( $sites ) || empty( $sites ) ) {
            turnkeydir_debug_log( 'TurnkeyDir GSC: Could not fetch sites list. Error: ' . ( is_wp_error( $sites ) ? $sites->get_error_message() : 'empty' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            // Last resort: try home_url as URL prefix
            return home_url( '/' );
        }

        // Extract the domain from the WordPress site URL
        $home       = home_url();
        $parsed     = wp_parse_url( $home );
        $site_host  = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';
        // Strip www. for matching
        $bare_host  = preg_replace( '/^www\./', '', $site_host );

        turnkeydir_debug_log( 'TurnkeyDir GSC: Looking for site matching host: ' . $bare_host ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
        turnkeydir_debug_log( 'TurnkeyDir GSC: Available sites: ' . wp_json_encode( $sites ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only

        $best_match = false;

        foreach ( $sites as $site ) {
            $site_url = isset( $site['siteUrl'] ) ? $site['siteUrl'] : '';

            // Domain property match: "sc-domain:example.com"
            if ( strpos( $site_url, 'sc-domain:' ) === 0 ) {
                $domain = str_replace( 'sc-domain:', '', $site_url );
                $domain = strtolower( trim( $domain ) );
                if ( $domain === $bare_host || $domain === $site_host ) {
                    $best_match = $site_url;
                    break; // Domain properties are the best match
                }
            }

            // URL prefix match
            $site_parsed = wp_parse_url( $site_url );
            $site_domain = isset( $site_parsed['host'] ) ? strtolower( $site_parsed['host'] ) : '';
            $site_domain_bare = preg_replace( '/^www\./', '', $site_domain );

            if ( $site_domain_bare === $bare_host || $site_domain === $site_host ) {
                $best_match = $site_url;
                // Don't break -- keep looking for a domain property which is better
            }
        }

        if ( $best_match ) {
            // Save for future use so we don't re-query every sync
            update_option( 'turnkeydir_gsc_verified_site_url', $best_match );
            turnkeydir_debug_log( 'TurnkeyDir GSC: Matched site URL: ' . $best_match ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            return $best_match;
        }

        turnkeydir_debug_log( 'TurnkeyDir GSC: No matching site found for ' . $bare_host ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
        // Fallback to home URL
        return home_url( '/' );
    }

    /**
     * Get the database table name for a GSC dimension
     */
    private static function get_table_for_dimension( $dimension ) {
        global $wpdb;
        switch ( $dimension ) {
            case 'query':
                return $wpdb->prefix . 'turnkeydir_analytics_queries';
            case 'page':
                return $wpdb->prefix . 'turnkeydir_analytics_pages';
            case 'country':
                return $wpdb->prefix . 'turnkeydir_analytics_countries';
            default:
                return $wpdb->prefix . 'turnkeydir_analytics_queries';
        }
    }

    /**
     * Log sync events for debugging
     */
    private static function log_sync( $status, $message ) {
        $log = get_option( 'turnkeydir_analytics_sync_log', array() );

        $log[] = array(
            'status'    => $status,
            'message'   => $message,
            'timestamp' => current_time( 'mysql' ),
        );

        // Keep only the last 50 entries
        if ( count( $log ) > 50 ) {
            $log = array_slice( $log, -50 );
        }

        update_option( 'turnkeydir_analytics_sync_log', $log );
    }

    /**
     * Check if analytics data has been synced at least once
     *
     * @return bool
     */
    public static function has_data() {
        return (bool) get_option( 'turnkeydir_analytics_last_sync', false );
    }

    /**
     * Get the last sync timestamp as human-readable string
     *
     * @return string
     */
    public static function get_last_sync_label() {
        $last_sync = get_option( 'turnkeydir_analytics_last_sync', 0 );
        if ( ! $last_sync ) {
            return __( 'Never', 'turnkey-directories' );
        }
        return human_time_diff( $last_sync, current_time( 'timestamp' ) ) . ' ' . __( 'ago', 'turnkey-directories' );
    }

    /**
     * One-time migration: rename period '30d' rows to '28d' in dimension tables.
     *
     * Called from the versioned upgrade ladder in
     * TURNKEYDIR_Activator::check_database_upgrades(). Each table is
     * existence-checked first: on a fresh install the activation sequence
     * reaches the ladder before create_analytics_tables() has run, and a
     * fresh install has no '30d' rows to migrate anyway — probing a missing
     * table would emit a wpdb error notice during activation.
     */
    public static function maybe_migrate_28d() {
        if ( get_option( 'turnkeydir_analytics_migrated_28d' ) ) {
            return;
        }

        global $wpdb;
        $tables = array(
            $wpdb->prefix . 'turnkeydir_analytics_queries',
            $wpdb->prefix . 'turnkeydir_analytics_pages',
            $wpdb->prefix . 'turnkeydir_analytics_countries',
        );

        foreach ( $tables as $table ) {
            $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
            if ( $exists !== $table ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from $wpdb->prefix + fixed literal; one-time schema-data migration with only literal values.
            $wpdb->query( "UPDATE {$table} SET period = '28d' WHERE period = '30d'" );
        }

        update_option( 'turnkeydir_analytics_migrated_28d', true );
    }
}
