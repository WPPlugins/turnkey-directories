<?php
/**
 * Handles communication with the Mapillary API.
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Mapillary_API {

    const API_ENDPOINT = 'https://graph.mapillary.com/images';
    const STATS_OPTION = 'turnkeydir_mapillary_api_stats';

    /**
     * Finds the closest Mapillary image near given coordinates.
     * Uses progressive bbox expansion and retry logic with exponential backoff.
     *
     * @param float $latitude The latitude.
     * @param float $longitude The longitude.
     * @param string $client_token The Mapillary Client Token.
     * @param int $max_retries Maximum number of retries for rate limit errors (default: 3).
     * @return array|null Array with image data or null if not found or error.
     */
    public static function find_closest_image_key($latitude, $longitude, $client_token, $max_retries = 3) {
        if (empty($client_token) || !is_numeric($latitude) || !is_numeric($longitude)) {
            turnkeydir_debug_log('[Mapillary] Missing client token or invalid coordinates');
            return null;
        }

        // Progressive bbox expansion: try multiple sizes if first search fails
        // Mapillary limit: bbox must be smaller than 0.01 degrees square
        // We'll try: 0.01 (0.0004 sq deg), 0.02 (0.0016 sq deg), 0.05 (0.01 sq deg - at limit)
        $bbox_sizes = array(0.01, 0.02, 0.05);
        
        foreach ($bbox_sizes as $radius_degrees) {
            $min_lon = $longitude - $radius_degrees;
            $min_lat = $latitude - $radius_degrees;
            $max_lon = $longitude + $radius_degrees;
            $max_lat = $latitude + $radius_degrees;

            $bbox = sprintf('%f,%f,%f,%f', $min_lon, $min_lat, $max_lon, $max_lat);

            // Try the request with retry logic
            $result = self::_make_mapillary_request($bbox, $client_token, $max_retries, $radius_degrees);
            
            if ($result !== null) {
                return $result;
            }
            
            // If no result and this wasn't the last size, try next size
            if ($radius_degrees < 0.05) {
                turnkeydir_debug_log("[Mapillary] No image found with bbox radius {$radius_degrees}, trying larger bbox");
            }
        }
        
        // No image found with any bbox size
        turnkeydir_debug_log("[Mapillary] No Mapillary image found near coordinates [$latitude, $longitude] after trying all bbox sizes");
        return null;
    }
    
    /**
     * Makes a Mapillary API request with retry logic and exponential backoff.
     * 
     * @param string $bbox Bounding box string.
     * @param string $client_token Mapillary Client Token.
     * @param int $max_retries Maximum retry attempts.
     * @param float $radius_degrees Current bbox radius for logging.
     * @return array|null Image data or null.
     */
    private static function _make_mapillary_request($bbox, $client_token, $max_retries, $radius_degrees) {
        $request_url = add_query_arg(
            array(
                'access_token' => $client_token,
                'fields'       => 'id,is_pano', // Get both image ID and panoramic flag
                'bbox'         => $bbox,
                'limit'        => 1 // Get only the closest one (Mapillary sorts by proximity automatically)
                // Removed 'sort_by' => 'distance' as Mapillary may not support it or sorts automatically
            ),
            self::API_ENDPOINT
        );

        $attempt = 0;
        $base_delay = 1; // Start with 1 second delay
        
        while ($attempt <= $max_retries) {
            if ($attempt > 0) {
                // Exponential backoff: 1s, 2s, 4s, 8s
                $delay = $base_delay * pow(2, $attempt - 1);
                turnkeydir_debug_log("[Mapillary] Retry attempt $attempt after {$delay}s delay (bbox radius: {$radius_degrees})");
                sleep($delay);
            } else {
                // Redact the access token before logging — API credentials must
                // never land in debug.log.
                turnkeydir_debug_log('[Mapillary] Request URL', preg_replace('/access_token=[^&]+/', 'access_token=REDACTED', $request_url));
            }

            $response = wp_remote_get($request_url, array('timeout' => 5));

            if (is_wp_error($response)) {
                $error_message = $response->get_error_message();
                turnkeydir_debug_log('[Mapillary] API Request Error', $error_message);
                
                // Don't retry on network errors unless it's a timeout
                if (strpos($error_message, 'timeout') === false) {
                    return null;
                }
                
                $attempt++;
                continue;
            }

            $status_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            turnkeydir_debug_log('[Mapillary] Response Status', $status_code);
            
            // Track request
            if ($attempt === 0) {
                self::track_statistics('request');
            }
            
            // Success case
            if ($status_code === 200 && !empty($data['data']) && isset($data['data'][0]['id'])) {
                $image_data = $data['data'][0];
                $image_type = !empty($image_data['is_pano']) ? '360° panoramic' : 'regular photo';
                turnkeydir_debug_log("[Mapillary] Found {$image_type} image with ID", $image_data['id']);
                self::track_statistics('success');
                return $image_data;
            }
            
            // Rate limit error - retry with exponential backoff
            if ($status_code === 429) {
                turnkeydir_debug_log('[Mapillary] Rate limit exceeded (429). Will retry with exponential backoff.');
                self::track_statistics('rate_limit');
                if ($attempt < $max_retries) {
                    $attempt++;
                    continue;
                } else {
                    turnkeydir_debug_log('[Mapillary] Max retries reached for rate limit. Giving up.');
                    return null;
                }
            }
            
            // Authentication errors - don't retry
            if ($status_code === 401 || $status_code === 403) {
                turnkeydir_debug_log('[Mapillary] Authentication error. Check your Client Token');
                self::track_statistics('error', array('status' => $status_code));
                return null;
            }
            
            // No data found - this is not an error, just no coverage
            if ($status_code === 200 && (empty($data['data']) || !isset($data['data'][0]['id']))) {
                turnkeydir_debug_log('[Mapillary] No images found in bbox (status 200, empty data)');
                self::track_statistics('no_coverage');
                return null;
            }
            
            // Other errors - log and return null
            turnkeydir_debug_log('[Mapillary] API Error', "Status: $status_code Body: " . substr($body, 0, 200));
            self::track_statistics('error', array('status' => $status_code));
            return null;
        }
        
        return null;
    }

    /**
     * Generates the embeddable image URL for a Mapillary image.
     *
     * @param string $image_key The Mapillary image key (ID).
     * @param bool $is_pano Whether the image is a 360° panoramic image.
     * @return string The embeddable image URL.
     */
    public static function get_image_embed_url($image_key, $is_pano = false) {
        if (empty($image_key)) {
            return '';
        }
        
        // Use the working legacy method for interactive street view
        return self::get_legacy_embed_url($image_key, $is_pano);
    }

    /**
     * Get the legacy embed URL (keeping for backwards compatibility)
     * NOTE: This may fail due to iframe restrictions
     * 
     * @param string $image_key The Mapillary image key (ID).
     * @param bool $is_pano Whether the image is a 360° panoramic image.
     * @param string|null $view_mode Optional view mode override ('classic', 'split', 'full-image', 'photo'). If null, uses settings.
     * @return string The embeddable image URL.
     */
    public static function get_legacy_embed_url($image_key, $is_pano = false, $view_mode = null) {
        if (empty($image_key)) {
            return '';
        }
        
        // Use provided view mode or get from settings
        if ($view_mode === null) {
            $view_mode = get_option('turnkeydir_mapillary_view_mode', 'classic');
        }
        
        // Map view mode to embed URL style parameter
        // Mapillary embed URL supports: 'classic', 'photo', and 'split'
        // According to Mapillary docs, split view shows map and image side by side
        switch ($view_mode) {
            case 'split':
                // Split view - shows map and image side by side
                // This is the correct parameter for split view according to Mapillary documentation
                $style = 'split';
                break;
            case 'full-image':
            case 'photo':
                // Full-image view - use 'photo' style (image only, no map overlay)
                $style = 'photo';
                break;
            case 'classic':
            default:
                // Classic view - use 'classic' style (image with toggleable map at bottom)
                // Note: This applies to both panoramas and regular images when classic mode is selected
                $style = 'classic';
                break;
        }
        
        // Generate the embed URL with the selected style
        $embed_url = sprintf(
            'https://www.mapillary.com/embed?image_key=%s&style=%s',
            esc_attr($image_key), // Use esc_attr for safety in HTML attributes
            esc_attr($style)
        );
        
        return $embed_url;
    }

    /**
     * Legacy method that accepts just image key for backwards compatibility
     *
     * @param string $image_key The Mapillary image key (ID).
     * @return string The embeddable image URL (defaults to photo style).
     */
    public static function get_legacy_image_embed_url($image_key) {
        return self::get_image_embed_url($image_key, false);
    }

     /**
     * Generates the direct thumbnail URL for a Mapillary image key.
     * This is more reliable than iframe embeds which may be blocked.
     * Uses caching to avoid repeated API calls and includes retry logic.
     *
     * @param string $image_key The Mapillary image key (ID).
     * @param int $width The desired thumbnail width (e.g., 256, 1024, 2048).
     * @param int $max_retries Maximum retry attempts for rate limit errors (default: 2).
     * @return string The direct thumbnail image URL.
     */
    public static function get_image_thumbnail_url($image_key, $width = 1024, $max_retries = 1) {
        if (empty($image_key)) {
            return '';
        }
        
        // Check cache first (7 day cache - CDN thumbnail URLs have expiring signatures)
        $cache_key = 'turnkeydir_thumb_' . md5($image_key . '_' . $width);
        $cached_url = get_transient($cache_key);
        if ($cached_url !== false) {
            return $cached_url;
        }
        
        // Use the API to get the thumbnail URL
        $client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
        if (empty($client_token)) {
            return '';
        }
        
        // Determine thumbnail field based on width
        $thumbnail_field = 'thumb_1024_url'; // Default
        if ($width <= 256) {
            $thumbnail_field = 'thumb_256_url';
        } elseif ($width <= 1024) {
            $thumbnail_field = 'thumb_1024_url';
        } else {
            $thumbnail_field = 'thumb_2048_url';
        }
        
        // Request thumbnail URL from API with retry logic
        $request_url = add_query_arg(
            array(
                'access_token' => $client_token,
                'fields' => 'id,thumb_256_url,thumb_1024_url,thumb_2048_url,thumb_original_url'
            ),
            'https://graph.mapillary.com/' . $image_key
        );
        
        $attempt = 0;
        $base_delay = 1;
        
        while ($attempt <= $max_retries) {
            if ($attempt > 0) {
                $delay = $base_delay * pow(2, $attempt - 1);
                turnkeydir_debug_log("[Mapillary] Retrying thumbnail fetch (attempt $attempt) after {$delay}s");
                sleep($delay);
            }
            
            $response = wp_remote_get($request_url, array('timeout' => 5));
            
            if (is_wp_error($response)) {
                $error_message = $response->get_error_message();
                turnkeydir_debug_log('[Mapillary] Thumbnail API Request Error', $error_message);
                
                // Don't retry on non-timeout network errors
                if (strpos($error_message, 'timeout') === false) {
                    set_transient($cache_key, '', HOUR_IN_SECONDS);
                    return '';
                }
                
                $attempt++;
                continue;
            }
            
            $status_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            
            // Track request (only on first attempt)
            if ($attempt === 0) {
                self::track_statistics('request');
            }
            
            // Rate limit - retry with exponential backoff
            if ($status_code === 429) {
                turnkeydir_debug_log('[Mapillary] Thumbnail API rate limit (429). Will retry.');
                self::track_statistics('rate_limit');
                if ($attempt < $max_retries) {
                    $attempt++;
                    continue;
                } else {
                    turnkeydir_debug_log('[Mapillary] Max retries reached for thumbnail rate limit.');
                    set_transient($cache_key, '', HOUR_IN_SECONDS);
                    return '';
                }
            }
            
            // Success case
            if ($status_code === 200 && is_array($data)) {
                $thumbnail_url = '';
                
                // Try the requested field first
                if (isset($data[$thumbnail_field])) {
                    $thumbnail_url = $data[$thumbnail_field];
                } else {
                    // Try alternative field names
                    $fallback_fields = ['thumb_1024_url', 'thumb_256_url', 'thumb_2048_url', 'thumb_original_url'];
                    foreach ($fallback_fields as $field) {
                        if (isset($data[$field])) {
                            $thumbnail_url = $data[$field];
                            break;
                        }
                    }
                }
                
                if (!empty($thumbnail_url)) {
                    self::track_statistics('success');
                }
                
                // Cache the result (7 days for successful, 1 hour for empty)
                // CDN thumbnail URLs contain expiring signatures; don't cache longer than they live
                $cache_duration = !empty($thumbnail_url) ? (7 * DAY_IN_SECONDS) : HOUR_IN_SECONDS;
                set_transient($cache_key, $thumbnail_url, $cache_duration);
                
                return $thumbnail_url;
            }
            
            // Authentication errors - don't retry
            if ($status_code === 401 || $status_code === 403) {
                turnkeydir_debug_log('[Mapillary] Thumbnail API authentication error');
                self::track_statistics('error', array('status' => $status_code));
                set_transient($cache_key, '', HOUR_IN_SECONDS);
                return '';
            }
            
            // Other errors
            turnkeydir_debug_log('[Mapillary] Thumbnail API Error', "Status: $status_code");
            self::track_statistics('error', array('status' => $status_code));
            set_transient($cache_key, '', HOUR_IN_SECONDS);
            return '';
        }
        
        // Max retries reached
        set_transient($cache_key, '', HOUR_IN_SECONDS);
        return '';
    }
    
    /**
     * Check if a URL is a valid Mapillary embed URL
     */
    public static function is_mapillary_embed_url($url) {
        return !empty($url) && strpos($url, 'mapillary.com/embed') !== false;
    }
    
    /**
     * Check if a URL is a valid Mapillary thumbnail URL.
     * Classifies STORED thumbnail URLs (Mapillary serves its imagery from
     * Meta-hosted image URLs); no request is made here.
     */
    public static function is_mapillary_thumbnail_url($url) {
        if (empty($url)) {
            return false;
        }

        // Substring markers of Meta-hosted Mapillary image URLs
        $is_cdn = (
            strpos($url, 'scontent') !== false || 
            strpos($url, 'fbcdn.net') !== false ||
            strpos($url, 'lookaside') !== false
        );
        
        // Also check for Mapillary domain thumbnails
        $is_mapillary_domain = (strpos($url, 'mapillary') !== false) && (
            strpos($url, 'thumb') !== false || 
            strpos($url, '.jpg') !== false
        );
        
        return $is_cdn || $is_mapillary_domain;
    }
    
    /**
     * Get Mapillary URL with appropriate view mode based on page context
     * This ensures stored embed URLs are regenerated with the correct view mode
     * 
     * @param string $stored_url The stored Mapillary URL from database
     * @param string $context Page context: 'single-listing' (uses settings), 'city-page' (force split), 'search-page' (force thumbnail)
     * @param object|null $business Optional business object with latitude/longitude (for looking up image_key when needed)
     * @return string The URL with appropriate view mode applied
     */
    public static function get_mapillary_url_with_view_mode($stored_url, $context = 'single-listing', $business = null) {
        if (empty($stored_url)) {
            return '';
        }
        
        $is_thumbnail = (strpos($stored_url, 'fbcdn.net') !== false || 
                         strpos($stored_url, 'scontent') !== false);
        // Check for various Mapillary embed/app URL formats
        $is_embed = (strpos($stored_url, 'mapillary.com/embed') !== false ||
                     strpos($stored_url, 'mapillary.com/app') !== false ||
                     (strpos($stored_url, 'mapillary.com') !== false && strpos($stored_url, 'image_key=') !== false));
        
        $image_key = null;
        
        // Extract image_key from embed URL - try multiple patterns
        if ($is_embed) {
            // Try image_key parameter first (most common)
            if (preg_match('/[?&]image_key=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
            // Try image_id parameter (alternative format)
            elseif (preg_match('/[?&]image_id=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
            // Try path-based format: /embed/IMAGE_ID
            elseif (preg_match('/\/embed\/([a-zA-Z0-9]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
        }
        
        // Handle different page contexts
        switch ($context) {
            case 'search-page':
                // Search pages: always use full-image (photo) view - image only, no map overlay
                if ($is_thumbnail) {
                    return $stored_url; // Thumbnails are fine for search pages (static images)
                }
                // If it's an embed, regenerate with full-image/photo style
                if ($is_embed && !empty($image_key)) {
                    return self::get_legacy_embed_url($image_key, false, 'photo');
                }
                return $stored_url;
                
            case 'city-page':
                // City pages: always use split view (convert thumbnails to embeds if possible)
                if ($is_embed && !empty($image_key)) {
                    // Already an embed, regenerate with split view
                    $is_pano = (strpos($stored_url, 'style=classic') !== false && 
                               strpos($stored_url, 'style=photo') === false);
                    $split_url = self::get_legacy_embed_url($image_key, $is_pano, 'split');
                    // Verify the URL was generated correctly
                    if (strpos($split_url, 'style=split') !== false) {
                        return $split_url;
                    }
                    // Fallback: if split didn't work, try classic (should always work)
                    return self::get_legacy_embed_url($image_key, $is_pano, 'classic');
                } elseif ($is_thumbnail) {
                    // Thumbnail - try to get image_key from business coordinates if available
                    if (empty($image_key) && $business && 
                        !empty($business->latitude) && !empty($business->longitude) &&
                        is_numeric($business->latitude) && is_numeric($business->longitude)) {
                        // Check cache first to avoid API calls
                        $cache_key = 'turnkeydir_mapillary_biz_v2_' . md5($business->id . '_' . $business->latitude . '_' . $business->longitude);
                        $cached_data = get_transient($cache_key);
                        
                        if ($cached_data !== false && is_array($cached_data) && !empty($cached_data['image_id'])) {
                            $image_key = $cached_data['image_id'];
                        } else {
                            // Look up image_key from coordinates (only if not cached)
                            $client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
                            if (!empty($client_token)) {
                                $image_data = self::find_closest_image_key(
                                    floatval($business->latitude),
                                    floatval($business->longitude),
                                    $client_token
                                );
                                if ($image_data && isset($image_data['id'])) {
                                    $image_key = $image_data['id'];
                                }
                            }
                        }
                    }
                    
                    // If we now have image_key, convert to split view embed
                    if (!empty($image_key)) {
                        // Default to non-pano for thumbnails (we can't tell from thumbnail URL)
                        $split_url = self::get_legacy_embed_url($image_key, false, 'split');
                        // Verify the URL was generated correctly
                        if (strpos($split_url, 'style=split') !== false) {
                            return $split_url;
                        }
                        // Fallback: if split didn't work, try classic
                        return self::get_legacy_embed_url($image_key, false, 'classic');
                    }
                    // If we can't get image_key, return thumbnail as-is (better than nothing)
                    return $stored_url;
                }
                return $stored_url;
                
            case 'single-listing':
            default:
                // Single listing pages: use dashboard settings for view mode
                $view_mode = get_option('turnkeydir_mapillary_view_mode', 'classic');
                
                // If we have an embed URL with image_key, regenerate with current view mode
                if ($is_embed && !empty($image_key)) {
                    return self::get_legacy_embed_url($image_key, false, $view_mode);
                }
                
                // If we have a thumbnail, try to convert to embed with user's preferred view mode
                if ($is_thumbnail && $business && 
                    !empty($business->latitude) && !empty($business->longitude) &&
                    is_numeric($business->latitude) && is_numeric($business->longitude)) {
                    
                    // Check cache first to avoid API calls
                    $cache_key = 'turnkeydir_mapillary_biz_v2_' . md5($business->id . '_' . $business->latitude . '_' . $business->longitude);
                    $cached_data = get_transient($cache_key);
                    
                    if ($cached_data !== false && is_array($cached_data) && !empty($cached_data['image_id'])) {
                        $image_key = $cached_data['image_id'];
                    } else {
                        // Look up image_key from coordinates (only if not cached)
                        $client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
                        if (!empty($client_token)) {
                            $image_data = self::find_closest_image_key(
                                floatval($business->latitude),
                                floatval($business->longitude),
                                $client_token
                            );
                            if ($image_data && isset($image_data['id'])) {
                                $image_key = $image_data['id'];
                            }
                        }
                    }
                    
                    // If we now have image_key, generate embed with user's selected view mode
                    if (!empty($image_key)) {
                        return self::get_legacy_embed_url($image_key, false, $view_mode);
                    }
                }
                
                // Return original URL if we can't convert
                return $stored_url;
        }
    }
    
    /**
     * Get a working Mapillary URL (thumbnail or embed)
     * This method tries multiple approaches to get a working URL
     */
    public static function get_working_mapillary_url($image_key, $is_pano = false) {
        if (empty($image_key)) {
            return '';
        }
        
        // Try thumbnail first (more reliable)
        $thumbnail_url = self::get_image_thumbnail_url($image_key, 1024);
        if (!empty($thumbnail_url)) {
            return $thumbnail_url;
        }
        
        // Fallback to embed URL (may be blocked)
        return self::get_legacy_embed_url($image_key, $is_pano);
    }
    
    /**
     * Get featured image for business listing with caching
     * Optimized for search/niche pages with multiple businesses
     * PERFORMANCE OPTIMIZED: Extends cache and stores results permanently
     * 
     * @param object $business Business data object with latitude/longitude
     * @param int $cache_hours Cache duration in hours (default: 720 = 30 days)
     * @param bool $update_database Whether to permanently store the result in the database (default: true)
     * @param string $context Page context: 'single-listing' (uses settings), 'city-page' (force split), 'search-page' (force thumbnail)
     * @return array Array with 'url', 'is_mapillary', 'is_embed', and 'image_id' keys
     */
    public static function get_business_featured_image($business, $cache_hours = 720, $update_database = true, $context = 'single-listing') {
        $result = array(
            'url' => '',
            'is_mapillary' => false,
            'is_embed' => false,
            'image_id' => ''
        );
        
        if (!$business || !is_object($business)) {
            return $result;
        }
        
        // Check if business already has stored Mapillary image
        $stored_url = !empty($business->mapillary_image_url) ? trim($business->mapillary_image_url) : '';
        $is_mapillary_stored = !empty($stored_url) && (
            strpos($stored_url, 'mapillary.com') !== false ||
            strpos($stored_url, 'scontent') !== false ||
            strpos($stored_url, 'fbcdn.net') !== false ||
            strpos($stored_url, 'lookaside') !== false
        );
        
        if ($is_mapillary_stored) {
            $is_embed_url = (strpos($stored_url, 'mapillary.com/embed') !== false);
            $is_cdn_thumbnail = (
                strpos($stored_url, 'fbcdn.net') !== false || 
                strpos($stored_url, 'scontent') !== false ||
                strpos($stored_url, 'lookaside') !== false
            );
            
            // If it's an embed URL, regenerate it with context-appropriate view mode
            if ($is_embed_url && preg_match('/image_key=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
                
                $new_url = self::get_mapillary_url_with_view_mode($stored_url, $context);
                
                if (!empty($new_url) && $new_url !== $stored_url) {
                    $result['url'] = $new_url;
                    $result['is_mapillary'] = true;
                    $result['is_embed'] = (strpos($new_url, 'mapillary.com/embed') !== false);
                    $result['image_id'] = $image_key;
                    
                    if ($context === 'single-listing' && $update_database && isset($business->id)) {
                        self::update_business_mapillary_url($business->id, $new_url);
                    }
                    
                    return $result;
                }
            }
            
            // For CDN thumbnails, use stored URL directly (it's a direct image URL)
            $result['url'] = $stored_url;
            $result['is_mapillary'] = true;
            $result['is_embed'] = $is_embed_url;
            
            if (preg_match('/image_key=([^&]+)/', $stored_url, $matches)) {
                $result['image_id'] = $matches[1];
            }
            
            return $result;
        }
        
        // Check if we have usable coordinates and Mapillary is enabled.
        // Reject missing/non-numeric coords AND the (0,0) "not geocoded"
        // sentinel. We test the numeric value (not empty()) on purpose: $wpdb
        // returns coordinates as strings, and empty("0.00000000") is FALSE, so
        // an ungeocoded listing coming from a DB query (e.g. the Mapillary
        // batch processor) would otherwise slip through and fire a doomed API
        // lookup for (0,0). A real business is never at exactly lat/lng 0.
        if (!isset($business->latitude) || !isset($business->longitude) ||
            !is_numeric($business->latitude) || !is_numeric($business->longitude) ||
            (float) $business->latitude === 0.0 || (float) $business->longitude === 0.0) {
            // Fallback to existing photo if available
            if (!empty($business->photo)) {
                $result['url'] = $business->photo;
            }
            return $result;
        }
        
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
        
        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            // Fallback to existing photo if available
            if (!empty($business->photo)) {
                $result['url'] = $business->photo;
            }
            return $result;
        }
        
        // Check cache first for performance - using extended cache
        $cache_key = 'turnkeydir_mapillary_biz_v2_' . md5($business->id . '_' . $business->latitude . '_' . $business->longitude);
        $cached_data = get_transient($cache_key);
        
        if ($cached_data !== false && is_array($cached_data)) {
            return $cached_data;
        }
        
        // Fetch from Mapillary API
        $image_data = self::find_closest_image_key(
            floatval($business->latitude), 
            floatval($business->longitude), 
            $mapillary_client_token
        );
        
        if ($image_data && isset($image_data['id'])) {
            $result['image_id'] = $image_data['id'];
            $is_pano = !empty($image_data['is_pano']);
            
            // ALWAYS prefer thumbnail over iframe for faster loading
            $thumbnail_url = self::get_image_thumbnail_url($image_data['id'], 1024);
            
            if (!empty($thumbnail_url)) {
                $result['url'] = $thumbnail_url;
                $result['is_mapillary'] = true;
                $result['is_embed'] = false;
                
                // Optionally permanently store in database to avoid future API calls
                if ($update_database && isset($business->id)) {
                    self::update_business_mapillary_url($business->id, $thumbnail_url);
                }
            } else {
                // Only use embed URL as last resort (slower loading)
                $embed_url = self::get_image_embed_url($image_data['id'], $is_pano);
                if (!empty($embed_url)) {
                    $result['url'] = $embed_url;
                    $result['is_mapillary'] = true;
                    $result['is_embed'] = true;
                    
                    // Store embed URL if no thumbnail available
                    if ($update_database && isset($business->id)) {
                        self::update_business_mapillary_url($business->id, $embed_url);
                    }
                }
            }
        }
        
        // If no Mapillary image found, fallback to existing photo
        if (empty($result['url']) && !empty($business->photo)) {
            $result['url'] = $business->photo;
        }
        
        // Cache the result (7 days max since CDN thumbnail URLs have expiring signatures)
        $max_cache = 7 * 24; // 7 days in hours
        $effective_hours = min($cache_hours, $max_cache);
        $cache_duration = $effective_hours * HOUR_IN_SECONDS;
        set_transient($cache_key, $result, $cache_duration);
        
        return $result;
    }
    
    /**
     * Update business Mapillary URL in database
     * This stores the URL permanently to avoid repeated API calls
     * 
     * @param int $business_id Business ID
     * @param string $mapillary_url Mapillary URL to store
     * @return bool Success status
     */
    private static function update_business_mapillary_url($business_id, $mapillary_url) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $updated = $wpdb->update(
            $table_name,
            array('mapillary_image_url' => $mapillary_url),
            array('id' => $business_id),
            array('%s'),
            array('%d')
        );
        
        if ($updated !== false) {
            turnkeydir_debug_log("[Mapillary] Permanently stored Mapillary URL for business ID", $business_id);
            return true;
        }
        
        return false;
    }
    
    /**
     * Track API statistics for monitoring
     * 
     * @param string $event_type Type of event: 'request', 'success', 'rate_limit', 'error', 'no_coverage'
     * @param array $data Additional data to log
     */
    private static function track_statistics($event_type, $data = array()) {
        $stats = get_option(self::STATS_OPTION, array(
            'total_requests' => 0,
            'successful' => 0,
            'rate_limited' => 0,
            'errors' => 0,
            'no_coverage' => 0,
            'last_reset' => time(),
            'by_hour' => array()
        ));
        
        // Reset daily stats if it's been more than 24 hours
        if (time() - $stats['last_reset'] > DAY_IN_SECONDS) {
            $stats['by_hour'] = array();
            $stats['last_reset'] = time();
        }
        
        // Update counters
        switch ($event_type) {
            case 'request':
                $stats['total_requests']++;
                break;
            case 'success':
                $stats['successful']++;
                break;
            case 'rate_limit':
                $stats['rate_limited']++;
                break;
            case 'error':
                $stats['errors']++;
                break;
            case 'no_coverage':
                $stats['no_coverage']++;
                break;
        }
        
        // Track by hour for rate limit monitoring
        $current_hour = gmdate('Y-m-d H:00:00');
        if (!isset($stats['by_hour'][$current_hour])) {
            $stats['by_hour'][$current_hour] = array(
                'requests' => 0,
                'rate_limited' => 0
            );
        }
        
        if ($event_type === 'request') {
            $stats['by_hour'][$current_hour]['requests']++;
        }
        if ($event_type === 'rate_limit') {
            $stats['by_hour'][$current_hour]['rate_limited']++;
        }
        
        // Keep only last 24 hours
        $stats['by_hour'] = array_slice($stats['by_hour'], -24, 24, true);
        
        update_option(self::STATS_OPTION, $stats);
    }
    
    /**
     * Get API statistics for admin dashboard
     * 
     * @return array Statistics array
     */
    public static function get_statistics() {
        return get_option(self::STATS_OPTION, array(
            'total_requests' => 0,
            'successful' => 0,
            'rate_limited' => 0,
            'errors' => 0,
            'no_coverage' => 0,
            'last_reset' => time(),
            'by_hour' => array()
        ));
    }
    
    /**
     * Reset API statistics
     */
    public static function reset_statistics() {
        delete_option(self::STATS_OPTION);
    }

} // End class TURNKEYDIR_Mapillary_API 