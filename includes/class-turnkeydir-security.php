<?php
/**
 * Security utility functions for Turnkey Directories plugin
 *
 * @link       https://turnkeydirectories.com
 * @since      2.0.0
 *
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/includes
 */


if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Security class for the plugin
 *
 * This class contains helper functions for security operations like 
 * sanitization, validation, and capability checks.
 *
 * @since      2.0.0
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/includes
 * @author     turnkey.directories
 */
class TURNKEYDIR_Security {

    /**
     * Cache for rate limiting
     *
     * @since  2.0.0
     * @access private
     * @var    array
     */
    private static $rate_limit_cache = array();
    
    /**
     * Blocked IP cache
     * 
     * @since  2.0.0
     * @access private
     * @var    array
     */
    private static $blocked_ips = array();
    
    /**
     * Suspicious request log
     * 
     * @since  2.1.0
     * @access private
     * @var    array
     */
    private static $suspicious_requests = array();
    
    /**
     * Initialize security functionality
     * 
     * @since 2.1.0
     */
    public static function init() {
        // Load blocked IPs from option if available
        $blocked = get_option('turnkeydir_blocked_ips', array());
        if (is_array($blocked)) {
            self::$blocked_ips = $blocked;
        }
        
        // Check if current IP is blocked
        $current_ip = self::get_client_ip();
        if (in_array($current_ip, self::$blocked_ips)) {
            // PR-6: prefer wp_die() over die() so WordPress can render
            // the response with the standard error template, set the
            // correct status code, and respect themes that filter
            // wp_die output. Plugin Check flags raw die().
            wp_die(
                esc_html__( 'Access denied. Your IP address has been blocked due to suspicious activity.', 'turnkey-directories' ),
                esc_html__( 'Access Denied', 'turnkey-directories' ),
                array( 'response' => 403 )
            );
        }
        
        // Add X-Frame-Options header to prevent clickjacking
        add_action('send_headers', array(__CLASS__, 'add_security_headers'));
    }
    
    /**
     * Add security headers to prevent common attacks
     *
     * @since 2.1.0
     */
    public static function add_security_headers() {
        // Prevent clickjacking
        header('X-Frame-Options: SAMEORIGIN');

        // Prevent content type sniffing
        header('X-Content-Type-Options: nosniff');

        // Enable XSS protection in browsers
        header('X-XSS-Protection: 1; mode=block');
    }

    /**
     * Get client IP address
     *
     * REMOTE_ADDR is the only address the web server itself vouches for.
     * Proxy-supplied headers (CF-Connecting-IP, X-Forwarded-For) are
     * client-controlled and trivially spoofable, and this IP feeds security
     * decisions (rate limiting, the admin IP blocklist), so those headers
     * are only consulted when the site owner explicitly opts in via the
     * `turnkeydir_trust_proxy_ip_headers` filter (for sites genuinely behind a
     * trusted reverse proxy / Cloudflare).
     *
     * @since 2.1.0
     * @return string|false Validated client IP address, or false if invalid
     */
    public static function get_client_ip() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        if (apply_filters('turnkeydir_trust_proxy_ip_headers', false)) {
            if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
            } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                // First IP in the chain is the original client
                $ip_list = explode(',', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])));
                $ip = trim($ip_list[0]);
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP);
    }
    
    /**
     * Add an IP to the blocklist
     * 
     * @since 2.1.0
     * @param string $ip IP address to block
     * @param string $reason Reason for blocking
     * @return bool Success status
     */
    public static function block_ip($ip, $reason = '') {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        
        if (!in_array($ip, self::$blocked_ips)) {
            self::$blocked_ips[] = $ip;
            
            // Log the block with timestamp and reason
            $blocked_log = get_option('turnkeydir_ip_block_log', array());
            $blocked_log[] = array(
                'ip' => $ip,
                'time' => current_time('mysql'),
                'reason' => $reason
            );
            
            // Keep log size manageable
            if (count($blocked_log) > 1000) {
                array_shift($blocked_log);
            }
            
            // Save updated lists
            update_option('turnkeydir_blocked_ips', self::$blocked_ips);
            update_option('turnkeydir_ip_block_log', $blocked_log);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Log suspicious request for analysis
     * 
     * @since 2.1.0
     * @param string $type Type of suspicious activity
     * @param array $data Additional data about the request
     */
    public static function log_suspicious_request($type, $data = array()) {
        $log_data = array(
            'time' => current_time('mysql'),
            'ip' => self::get_client_ip(),
            'type' => $type,
            'user_id' => get_current_user_id(),
            'request_uri' => turnkeydir_request_uri(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
            'data' => $data
        );
        
        $log = get_option('turnkeydir_security_log', array());
        $log[] = $log_data;
        
        // Keep log size manageable
        if (count($log) > 1000) {
            array_shift($log);
        }
        
        update_option('turnkeydir_security_log', $log);
    }

    /**
     * Safely output data with proper escaping based on context
     *
     * @since  2.0.0
     * @param  mixed  $data    The data to be escaped
     * @param  string $context The context for escaping (text, url, attr, html, js)
     * @return string          The escaped data
     */
    public static function safe_output( $data, $context = 'text' ) {
        if ( is_null( $data ) || $data === '' ) {
            return '';
        }
        
        switch ( $context ) {
            case 'url':
                return esc_url( $data );
            case 'attr':
                return esc_attr( $data );
            case 'html':
                return wp_kses_post( $data );
            case 'js':
                return esc_js( $data );
            case 'textarea':
                return sanitize_textarea_field( $data );
            case 'filename':
                return sanitize_file_name( $data );
            case 'json':
                // For safely outputting JSON data in a script tag
                return wp_json_encode($data);
            case 'email':
                return sanitize_email($data);
            case 'raw': // Use sparingly - for cases when you've manually sanitized
                return $data;
            default:
                return esc_html( $data );
        }
    }
    
    /**
     * Get user field safely with escaping based on context
     *
     * @since  2.0.0
     * @param  object $data    The object containing the field
     * @param  string $key     The field key to retrieve
     * @param  string $context The context for escaping
     * @param  mixed  $default Default value if field doesn't exist
     * @return string          The safely escaped field value
     */
    public static function get_field( $data, $key, $context = 'text', $default = '' ) {
        // First get the raw value
        if ( is_object( $data ) ) {
            $value = isset( $data->$key ) && $data->$key !== '' && $data->$key !== null ? $data->$key : $default;
        } elseif ( is_array( $data ) ) {
            $value = isset( $data[$key] ) && $data[$key] !== '' && $data[$key] !== null ? $data[$key] : $default;
        } else {
            $value = $default;
        }
        
        // Then escape it
        return self::safe_output( $value, $context );
    }
    
    /**
     * Verify if the current user has admin access
     *
     * @since  2.0.0
     * @param  string $capability The capability to check (default: manage_options)
     * @return bool               True if user has access, false otherwise
     */
    public static function user_can_access( $capability = 'manage_options' ) {
        return current_user_can( $capability );
    }
    
    /**
     * Verify nonce for security
     *
     * @since  2.0.0
     * @param  string $nonce   The nonce to verify
     * @param  string $action  The action tied to the nonce
     * @return bool            True if nonce is valid, false otherwise
     */
    public static function verify_nonce( $nonce, $action ) {
        // Defense-in-depth: unslash + sanitize before verifying, in case a caller
        // passes a raw superglobal. Nonces are alphanumeric tokens, so this is a
        // no-op for already-clean values but guarantees a safe string is verified.
        $nonce = sanitize_text_field( wp_unslash( $nonce ) );
        return wp_verify_nonce( $nonce, $action );
    }
    
    /**
     * Rate limiting for API requests with in-memory cache for performance
     *
     * @since  2.0.0
     * @param  string  $key         A unique key for this rate limit
     * @param  integer $max_count   Maximum number of hits allowed
     * @param  integer $time_period Time period in seconds
     * @return boolean              True if within rate limit, false if exceeded
     */
    public static function check_rate_limit( $key = '', $max_count = 50, $time_period = 3600 ) {
        $ip = self::get_client_ip();
        $cache_key = 'turnkeydir_rate_limit_' . md5( $ip . $key );
        
        // Check in-memory cache first for performance
        if ( isset( self::$rate_limit_cache[$cache_key] ) ) {
            $data = self::$rate_limit_cache[$cache_key];
            
            // Check if we've exceeded the rate limit
            if ( $data['count'] > $max_count ) {
                // Log rate limit breach
                self::log_suspicious_request('rate_limit_exceeded', array(
                    'limit_key' => $key,
                    'max_count' => $max_count,
                    'current_count' => $data['count']
                ));
                return false;
            }
            
            // Check if the time period has expired
            if ( time() - $data['time'] > $time_period ) {
                // Reset if time period expired
                self::$rate_limit_cache[$cache_key] = array(
                    'count' => 1,
                    'time'  => time()
                );
                return true;
            }
            
            // Increment the counter
            self::$rate_limit_cache[$cache_key]['count']++;
            return true;
        }
        
        // Not in memory, check transient
        $count = get_transient( $cache_key );
        
        if ( false === $count ) {
            // First hit, set the counter
            set_transient( $cache_key, 1, $time_period );
            
            // Also cache in memory
            self::$rate_limit_cache[$cache_key] = array(
                'count' => 1,
                'time'  => time()
            );
            
            return true;
        } elseif ( $count > $max_count ) {
            // Exceeded rate limit
            // Log rate limit breach
            self::log_suspicious_request('rate_limit_exceeded', array(
                'limit_key' => $key,
                'max_count' => $max_count,
                'current_count' => $count
            ));
            return false;
        } else {
            // Increment the counter
            set_transient( $cache_key, $count + 1, $time_period );
            
            // Update memory cache
            self::$rate_limit_cache[$cache_key] = array(
                'count' => $count + 1,
                'time'  => time() - ( $time_period - get_option( '_transient_timeout_' . $cache_key ) - time() )
            );
            
            return true;
        }
    }
    
    /**
     * Sanitize and validate database inputs
     *
     * @since  2.0.0
     * @param  mixed  $input   The input to sanitize
     * @param  string $type    Type of data: 'int', 'float', 'text', 'email', etc.
     * @return mixed           Sanitized input
     */
    public static function sanitize_input( $input, $type = 'text' ) {
        switch ( $type ) {
            case 'int':
                return intval( $input );
            case 'float':
                return floatval( $input );
            case 'email':
                return sanitize_email( $input );
            case 'url':
                return esc_url_raw( $input );
            case 'html':
                return wp_kses_post( $input );
            case 'textarea':
                return sanitize_textarea_field( $input );
            case 'key':
                return sanitize_key( $input );
            case 'file_path':
                return self::sanitize_file_path($input);
            case 'filename':
                return sanitize_file_name($input);
            case 'color':
                return sanitize_hex_color($input);
            case 'date':
                return self::sanitize_date($input);
            case 'boolean':
                return (bool) $input;
            default:
                return sanitize_text_field( $input );
        }
    }
    
    /**
     * Sanitize a date string
     * 
     * @since 2.1.0
     * @param string $date Date string to sanitize
     * @return string Sanitized date in Y-m-d format or empty string if invalid
     */
    public static function sanitize_date($date) {
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return '';
        }
        return gmdate('Y-m-d', $timestamp);
    }
    
    /**
     * Sanitize a file path for security
     * 
     * @since 2.1.0
     * @param string $path File path to sanitize
     * @return string Sanitized file path
     */
    public static function sanitize_file_path($path) {
        // Remove any null bytes which can be used for directory traversal
        $path = str_replace("\0", '', $path);
        
        // Remove any directory traversal attempts
        $path = preg_replace('#/\.+/#', '/', $path);
        
        // Remove Windows drive letters
        $path = preg_replace('#^[a-zA-Z]:/#', '/', $path);
        
        // Normalize slashes
        $path = str_replace('\\', '/', $path);
        
        // Remove multiple slashes
        $path = preg_replace('#/{2,}#', '/', $path);
        
        return $path;
    }
    
    /**
     * Validate an uploaded file for security
     * 
     * @since 2.1.0
     * @param array $file File data from $_FILES
     * @param array $allowed_types Allowed MIME types
     * @param int $max_size Maximum file size in bytes
     * @return array|WP_Error Validated file data or error
     */
    public static function validate_uploaded_file($file, $allowed_types = array(), $max_size = 0) {
        // Check if file was uploaded properly
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            return new WP_Error('upload_error', 'No file was uploaded or upload failed.');
        }

        // The client-supplied file name is untrusted input: unslash and
        // sanitize it FIRST, before any use (wp_check_filetype below).
        $client_name = isset($file['name']) ? sanitize_file_name(wp_unslash($file['name'])) : '';
        if ($client_name === '') {
            return new WP_Error('upload_error', 'The uploaded file has no usable file name.');
        }

        // Set default allowed types if not specified
        if (empty($allowed_types)) {
            $allowed_types = array(
                'image/jpeg',
                'image/png',
                'image/gif',
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'text/csv'
            );
        }
        
        // Set default max size if not specified
        if ($max_size <= 0) {
            $max_size = 10 * 1024 * 1024; // 10 MB
        }
        
        // Check file size
        if ($file['size'] > $max_size) {
            return new WP_Error('file_too_large', 'The uploaded file exceeds the maximum allowed size.');
        }
        
        // Check file type using WP's wp_check_filetype function
        $filetype = wp_check_filetype(basename($client_name));
        if (empty($filetype['ext']) || empty($filetype['type'])) {
            return new WP_Error('invalid_filetype', 'The uploaded file type is not allowed.');
        }
        
        // Check if the detected MIME type is in our allowed list
        if (!in_array($filetype['type'], $allowed_types)) {
            return new WP_Error('invalid_filetype', 'The uploaded file type is not allowed.');
        }
        
        // For images, use getimagesize to validate real images
        if (strpos($filetype['type'], 'image/') === 0) {
            $image_info = @getimagesize($file['tmp_name']);
            if (!$image_info) {
                return new WP_Error('invalid_image', 'The uploaded file is not a valid image.');
            }
        }
        
        // For Excel and CSV files, add additional checks here
        if (in_array($filetype['type'], array('application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv'))) {
            // Check for potentially dangerous content in CSV/Excel files
            // This is a simple example, more thorough checking would be needed
            $content = file_get_contents($file['tmp_name'], false, null, 0, 1024);
            if (strpos($content, '<?php') !== false || strpos($content, '<?=') !== false || strpos($content, '<script') !== false) {
                return new WP_Error('dangerous_content', 'The uploaded file contains potentially dangerous content.');
            }
        }
        
        // Return validated file info
        return array(
            'name' => $client_name,
            'type' => $filetype['type'],
            'tmp_name' => $file['tmp_name'],
            'size' => $file['size'],
            'ext' => $filetype['ext']
        );
    }
} 