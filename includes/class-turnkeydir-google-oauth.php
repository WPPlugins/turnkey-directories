<?php
/**
 * TurnKey Directories Google OAuth Handler
 *
 * Handles OAuth 2.0 authentication for Google Search Console and Analytics.
 * Uses combined scopes for single consent screen.
 *
 * @package TurnKey_Directories
 * @subpackage Integrations
 * @since 2.0.0
 *
 * @example
 * $oauth = new TURNKEYDIR_Google_OAuth();
 * $auth_url = $oauth->get_auth_url();
 * // Redirect user to $auth_url
 * // On callback, call $oauth->handle_callback()
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class TURNKEYDIR_Google_OAuth {

    /**
     * Google OAuth 2.0 endpoints
     */
    const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    const USERINFO_URL = 'https://www.googleapis.com/oauth2/v2/userinfo';

    /**
     * OAuth scopes for GSC and Analytics
     *
     * Note: Using GA4 Data API scope (analytics.readonly) which works for both
     * Universal Analytics (legacy) and GA4 properties.
     *
     * This plugin only requests the read-only reporting scopes it actually
     * uses. Add-ons that need additional Google scopes append them via the
     * turnkeydir_google_oauth_scopes filter (see get_auth_url()).
     */
    private $scopes = array(
        'https://www.googleapis.com/auth/webmasters.readonly',  // Search Console
        'https://www.googleapis.com/auth/analytics.readonly',    // Analytics Data API (GA4)
        'https://www.googleapis.com/auth/userinfo.email',        // User email
    );

    /**
     * Client ID
     * @var string
     */
    private $client_id;

    /**
     * Client Secret
     * @var string
     */
    private $client_secret;

    /**
     * Initialize the OAuth handler
     */
    public function __construct() {
        // Credentials are read (and the secret decrypted) only when needed.
    }

    /**
     * OAuth client ID (loaded on first use).
     *
     * @return string
     */
    private function client_id() {
        if ( null === $this->client_id ) {
            $this->client_id = (string) $this->get_client_id();
        }
        return $this->client_id;
    }

    /**
     * OAuth client secret (decrypted on first use).
     *
     * @return string
     */
    private function client_secret() {
        if ( null === $this->client_secret ) {
            $this->client_secret = (string) $this->get_client_secret();
        }
        return $this->client_secret;
    }

    /**
     * Initialize hooks and handlers
     */
    public static function init() {
        $instance = new self();
        
        // Handle OAuth callback
        add_action( 'admin_init', array( $instance, 'handle_callback' ) );
        
        // Register AJAX handlers
        add_action( 'wp_ajax_turnkeydir_google_disconnect', array( $instance, 'ajax_disconnect' ) );
        
        
        add_action( 'wp_ajax_turnkeydir_get_ga4_properties', array( $instance, 'ajax_get_ga4_properties' ) );
        add_action( 'wp_ajax_turnkeydir_save_ga4_property', array( $instance, 'ajax_save_ga4_property' ) );
        add_action( 'wp_ajax_turnkeydir_save_gsc_property', array( $instance, 'ajax_save_gsc_property' ) );
        add_action( 'wp_ajax_turnkeydir_get_gsc_sites', array( $instance, 'ajax_get_gsc_sites' ) );
        
        return $instance;
    }

    /**
     * Get client ID from config or database
     *
     * @return string Client ID
     */
    private function get_client_id() {
        // First check wp-config.php constant
        if ( defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' ) && TURNKEYDIR_GOOGLE_CLIENT_ID ) {
            return TURNKEYDIR_GOOGLE_CLIENT_ID;
        }
        
        // Fallback to database option
        return get_option( 'turnkeydir_google_client_id', '' );
    }

    /**
     * Get client secret from config or database
     *
     * @return string Client secret
     */
    private function get_client_secret() {
        // First check wp-config.php constant
        if ( defined( 'TURNKEYDIR_GOOGLE_CLIENT_SECRET' ) && TURNKEYDIR_GOOGLE_CLIENT_SECRET ) {
            return TURNKEYDIR_GOOGLE_CLIENT_SECRET;
        }
        
        // Fallback to encrypted option (transparent migration of legacy plaintext).
        return turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
    }

    /**
     * Get the OAuth redirect URI
     *
     * @return string Redirect URI
     */
    public function get_redirect_uri() {
        return admin_url( 'admin.php?page=turnkeydir-wizard&action=google_callback' );
    }

    /**
     * Check if OAuth credentials are configured
     *
     * @return bool True if credentials are set
     */
    public function has_credentials() {
        return '' !== $this->client_id() && '' !== $this->client_secret();
    }

    /**
     * Generate OAuth authorization URL with combined scopes
     *
     * @return string|false OAuth authorization URL or false if not configured
     */
    public function get_auth_url() {
        if ( ! $this->has_credentials() ) {
            return false;
        }

        // Generate state parameter for CSRF protection, bound to the admin
        // who initiated the flow so another session cannot complete it.
        $state = wp_create_nonce( 'turnkeydir_google_oauth_state' );
        set_transient( 'turnkeydir_google_oauth_state_' . get_current_user_id(), $state, 600 ); // 10 minutes

        /**
         * Filter: turnkeydir_google_oauth_scopes — add-ons append the extra Google
         * OAuth scopes they need (e.g. the Pro add-on adds the Indexing API
         * scope). The free plugin requests only its own read-only scopes.
         *
         * @param string[] $scopes Scope URLs requested on the consent screen.
         */
        $scopes = apply_filters( 'turnkeydir_google_oauth_scopes', $this->scopes );

        $params = array(
            'client_id'              => $this->client_id(),
            'redirect_uri'           => $this->get_redirect_uri(),
            'response_type'          => 'code',
            'scope'                  => implode( ' ', array_unique( array_filter( (array) $scopes ) ) ),
            'access_type'            => 'offline',
            'prompt'                 => 'consent',
            'state'                  => $state,
            'include_granted_scopes' => 'true',
        );

        return self::AUTH_URL . '?' . http_build_query( $params );
    }

    /**
     * Handle OAuth callback from Google
     */
    public function handle_callback() {
        // Check if this is a Google OAuth callback
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'turnkeydir-wizard' ) {
            return;
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if ( ! isset( $_GET['action'] ) || $_GET['action'] !== 'google_callback' ) {
            return;
        }

        // Only administrators may complete the connection: the callback
        // exchanges the code and stores site-wide tokens, so it must carry
        // the same capability gate as the settings screens that start it.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Verify the state parameter first: every response Google sends back
        // (success or error) carries the state this user was given.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the OAuth state parameter is the CSRF check.
        $state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
        $stored_state = get_transient( 'turnkeydir_google_oauth_state_' . get_current_user_id() );

        if ( empty( $state ) || ! is_string( $stored_state ) || ! hash_equals( $stored_state, $state ) ) {
            $this->redirect_with_message( 'error', __( 'Invalid state parameter. Please try again.', 'turnkey-directories' ) );
            return;
        }

        // Delete the state transient
        delete_transient( 'turnkeydir_google_oauth_state_' . get_current_user_id() );

        // Check for error response
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state verified above.
        if ( isset( $_GET['error'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state verified above.
            $error = sanitize_text_field( wp_unslash( $_GET['error'] ) );
            $this->store_error( $error );
            $this->redirect_with_message( 'error', $this->get_error_message( $error ) );
            return;
        }

        // Check for authorization code
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state verified above.
        if ( ! isset( $_GET['code'] ) ) {
            $this->redirect_with_message( 'error', __( 'No authorization code received.', 'turnkey-directories' ) );
            return;
        }

        // Exchange code for tokens
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        $code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
        $result = $this->exchange_code_for_token( $code );

        if ( is_wp_error( $result ) ) {
            $this->redirect_with_message( 'error', $result->get_error_message() );
            return;
        }

        // Get user info
        $user_info = $this->get_user_info( $result['access_token'] );
        if ( $user_info && isset( $user_info['email'] ) ) {
            update_option( 'turnkeydir_google_user_email', sanitize_email( $user_info['email'] ) );
        }

        // Success - redirect with success message
        $this->redirect_with_message( 'success', __( 'Google account connected successfully!', 'turnkey-directories' ) );
    }

    /**
     * Exchange authorization code for tokens
     *
     * @param string $code Authorization code from Google
     * @return array|WP_Error Token data or error
     */
    public function exchange_code_for_token( $code ) {
        $response = wp_remote_post( self::TOKEN_URL, array(
            'timeout' => 30,
            'body'    => array(
                'code'          => $code,
                'client_id'     => $this->client_id(),
                'client_secret' => $this->client_secret(),
                'redirect_uri'  => $this->get_redirect_uri(),
                'grant_type'    => 'authorization_code',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            turnkeydir_debug_log( 'TurnkeyDir Google OAuth Error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            return new WP_Error( 'token_exchange_failed', __( 'Failed to connect to Google. Please try again.', 'turnkey-directories' ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            $error_msg = isset( $body['error_description'] ) ? $body['error_description'] : $body['error'];
            turnkeydir_debug_log( 'TurnkeyDir Google OAuth Token Error: ' . $error_msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            return new WP_Error( 'token_error', __( 'Google authentication failed: ', 'turnkey-directories' ) . $error_msg );
        }

        if ( ! isset( $body['access_token'] ) ) {
            return new WP_Error( 'no_token', __( 'No access token received from Google.', 'turnkey-directories' ) );
        }

        // Store tokens
        $this->store_tokens( $body );

        return $body;
    }

    /**
     * Store OAuth tokens in database
     *
     * @param array $tokens Token data from Google
     */
    private function store_tokens( $tokens ) {
        // Store access token (encrypted at rest)
        turnkeydir_set_secret( 'turnkeydir_google_access_token', sanitize_text_field( $tokens['access_token'] ) );

        // Store refresh token if provided (only on initial auth)
        if ( isset( $tokens['refresh_token'] ) ) {
            turnkeydir_set_secret( 'turnkeydir_google_refresh_token', sanitize_text_field( $tokens['refresh_token'] ) );
        }
        
        // Store expiry time
        $expires_in = isset( $tokens['expires_in'] ) ? intval( $tokens['expires_in'] ) : 3600;
        update_option( 'turnkeydir_google_token_expires', time() + $expires_in );
        
        // Store connection timestamp
        update_option( 'turnkeydir_google_connected_at', time() );
        
        // Clear any previous errors
        delete_option( 'turnkeydir_google_last_error' );
    }

    /**
     * Get user info from Google
     *
     * @param string $access_token Access token
     * @return array|false User info or false on failure
     */
    private function get_user_info( $access_token ) {
        $response = wp_remote_get( self::USERINFO_URL, array(
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        
        if ( isset( $body['error'] ) ) {
            return false;
        }

        return $body;
    }

    /**
     * Refresh the access token
     *
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function refresh_access_token() {
        $refresh_token = turnkeydir_get_secret( 'turnkeydir_google_refresh_token' );
        
        if ( empty( $refresh_token ) ) {
            return new WP_Error( 'no_refresh_token', __( 'No refresh token available. Please reconnect Google.', 'turnkey-directories' ) );
        }

        $response = wp_remote_post( self::TOKEN_URL, array(
            'timeout' => 30,
            'body'    => array(
                'client_id'     => $this->client_id(),
                'client_secret' => $this->client_secret(),
                'refresh_token' => $refresh_token,
                'grant_type'    => 'refresh_token',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            turnkeydir_debug_log( 'TurnkeyDir Google Token Refresh Error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            return new WP_Error( 'refresh_failed', __( 'Failed to refresh Google token.', 'turnkey-directories' ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            // If refresh token is invalid, user needs to reconnect
            if ( $body['error'] === 'invalid_grant' ) {
                $this->disconnect();
                return new WP_Error( 'invalid_grant', __( 'Your Google connection has expired. Please reconnect.', 'turnkey-directories' ) );
            }
            
            return new WP_Error( 'refresh_error', $body['error_description'] ?? $body['error'] );
        }

        // A reply without a token (a Google outage page, a proxy error) is a
        // temporary failure: keep the stored tokens and try again later.
        if ( ! is_array( $body ) || empty( $body['access_token'] ) || ! is_string( $body['access_token'] ) ) {
            return new WP_Error( 'refresh_failed', __( 'Failed to refresh Google token.', 'turnkey-directories' ) );
        }

        // Store new tokens (refresh token is not returned on refresh)
        $this->store_tokens( $body );

        return true;
    }

    /**
     * Get a valid access token, refreshing if necessary
     *
     * @return string|false Access token or false on failure
     */
    public function get_valid_access_token() {
        $access_token = turnkeydir_get_secret( 'turnkeydir_google_access_token' );
        $expires = get_option( 'turnkeydir_google_token_expires', 0 );

        if ( empty( $access_token ) ) {
            return false;
        }

        // Check if token is expired (with 5-minute buffer)
        if ( time() > ( $expires - 300 ) ) {
            $result = $this->refresh_access_token();
            if ( is_wp_error( $result ) ) {
                return false;
            }
            $access_token = turnkeydir_get_secret( 'turnkeydir_google_access_token' );
        }

        return $access_token;
    }

    /**
     * Check if Google is connected
     *
     * Presence check ONLY — tokens exist in the database. They may still be
     * dead (e.g. the OAuth client was recreated in Google Cloud, which
     * invalidates every refresh token it issued). Status surfaces should use
     * is_connected_verified() so stale state cannot read as "connected".
     *
     * @return bool True if tokens are present
     */
    public function is_connected() {
        $access_token = turnkeydir_get_secret( 'turnkeydir_google_access_token' );
        $refresh_token = turnkeydir_get_secret( 'turnkeydir_google_refresh_token' );

        return ! empty( $access_token ) && ! empty( $refresh_token );
    }

    /**
     * Like is_connected(), but PROVES the tokens still work: forces a token
     * refresh when the access token is past expiry. A dead refresh token
     * fails with invalid_grant, which auto-disconnects (see
     * refresh_access_token), so stale "connected" state self-heals the first
     * time any status surface asks.
     *
     * Cost: zero remote calls while the access token is fresh (< ~1h old);
     * one token-endpoint POST when expired; nothing at all once
     * disconnected. Intended for admin status surfaces (wizard, sitemap tab,
     * health page) — front-end code should keep using is_connected().
     *
     * @return bool
     */
    public function is_connected_verified() {
        if ( ! $this->is_connected() ) {
            return false;
        }
        if ( false !== $this->get_valid_access_token() ) {
            return true;
        }
        // The refresh failed. invalid_grant has already cleared the tokens
        // (disconnect()), so this reports false. A transient network failure
        // leaves the tokens in place — keep reporting connected rather than
        // flapping the UI on a blip.
        return $this->is_connected();
    }

    /**
     * Disconnect Google account
     */
    public function disconnect() {
        delete_option( 'turnkeydir_google_access_token' );
        delete_option( 'turnkeydir_google_refresh_token' );
        delete_option( 'turnkeydir_google_token_expires' );
        delete_option( 'turnkeydir_google_user_email' );
        delete_option( 'turnkeydir_google_connected_at' );
        delete_option( 'turnkeydir_google_last_error' );
        delete_option( 'turnkeydir_gsc_verified_site_url' );
        delete_option( 'turnkeydir_ga4_property_id' );
    }

    /**
     * Get connected user email
     *
     * @return string|false User email or false if not connected
     */
    public function get_connected_email() {
        return get_option( 'turnkeydir_google_user_email', false );
    }

    /**
     * Store error for display
     *
     * @param string $error Error code
     */
    private function store_error( $error ) {
        update_option( 'turnkeydir_google_last_error', sanitize_text_field( $error ) );
    }

    /**
     * Get user-friendly error message
     *
     * @param string $error Error code
     * @return string Error message
     */
    private function get_error_message( $error ) {
        $messages = array(
            'access_denied' => __( 'You denied permission. TurnKey Directories needs access to Google Search Console and Analytics to track your directory performance.', 'turnkey-directories' ),
            'invalid_grant' => __( 'Your Google connection expired. Please reconnect.', 'turnkey-directories' ),
            'invalid_client' => __( 'Invalid OAuth configuration. Please check your Google API credentials.', 'turnkey-directories' ),
            'invalid_request' => __( 'Invalid request. Please try again.', 'turnkey-directories' ),
            'unauthorized_client' => __( 'This application is not authorized. Please check your Google API configuration.', 'turnkey-directories' ),
        );

        /* translators: %s: dynamic value */
        return isset( $messages[ $error ] ) ? $messages[ $error ] : sprintf( esc_html__( 'Google authentication error: %s', 'turnkey-directories' ), $error );
    }

    /**
     * Redirect back to the wizard after the OAuth callback.
     *
     * The callback request happens inside the popup that the wizard opened,
     * so we send the popup to the wizard page itself (a normal admin page
     * with the standard enqueue pipeline). The wizard's own enqueued script
     * sees popup=1 in the URL, notifies the opener via postMessage and
     * closes the popup; when the flow ran without a popup the redirect
     * simply lands the user on the wizard's Google step, where the stored
     * message renders as a notice. (The opener keeps its own return=dashboard
     * flag on that redirect: turnkeydir-wizard-google.js.)
     *
     * @param string $type Message type (success, error, warning)
     * @param string $message Message to display
     */
    private function redirect_with_message( $type, $message ) {
        set_transient( 'turnkeydir_google_oauth_message_' . get_current_user_id(), array(
            'type'    => $type,
            'message' => $message,
        ), 60 );

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'     => 'turnkeydir-wizard',
                    'section'  => 'google',
                    'oauth'    => rawurlencode( $type ),
                    'popup'    => '1',
                    // The step nonce lets this visit save the resume point
                    // (the step also renders without it).
                    '_wpnonce' => wp_create_nonce( 'turnkeydir_wizard_step' ),
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Get and clear stored message
     *
     * @return array|false Message data or false
     */
    public function get_message() {
        $message = get_transient( 'turnkeydir_google_oauth_message_' . get_current_user_id() );
        if ( $message ) {
            delete_transient( 'turnkeydir_google_oauth_message_' . get_current_user_id() );
        }
        return $message;
    }

    /**
     * AJAX handler for disconnecting Google
     */
    public function ajax_disconnect() {
        check_ajax_referer( 'turnkeydir_wizard_nonce', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $this->disconnect();
        
        wp_send_json_success( array(
            'message' => __( 'Google account disconnected.', 'turnkey-directories' ),
        ) );
    }

    /**
     * Get Search Console sites for the connected account
     *
     * @return array|WP_Error List of sites or error
     */
    public function get_search_console_sites() {
        $access_token = $this->get_valid_access_token();
        
        if ( ! $access_token ) {
            return new WP_Error( 'not_connected', __( 'Google is not connected.', 'turnkey-directories' ) );
        }

        $response = wp_remote_get( 'https://www.googleapis.com/webmasters/v3/sites', array(
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            if ( isset( $body['error']['code'] ) && $body['error']['code'] === 403 ) {
                /* translators: %s: Google Search Console URL (plain HTTPS link inside translated sentence). */
                return new WP_Error( 'no_gsc_property', sprintf( esc_html__( 'No Search Console property found. <a href="%s" target="_blank">Set one up here</a>.', 'turnkey-directories' ),
                    'https://search.google.com/search-console/welcome'
                ) );
            }
            return new WP_Error( 'api_error', $body['error']['message'] ?? __( 'Unknown API error', 'turnkey-directories' ) );
        }

        return isset( $body['siteEntry'] ) ? $body['siteEntry'] : array();
    }

    /**
     * Get GA4 properties from the connected Google account
     *
     * Tries the GA4 Admin API first. If that API is not enabled in the
     * Cloud project, returns an error with instructions.
     *
     * @return array|WP_Error List of properties or error
     */
    public function get_ga4_properties() {
        $access_token = $this->get_valid_access_token();

        if ( ! $access_token ) {
            return new WP_Error( 'not_connected', __( 'Google is not connected.', 'turnkey-directories' ) );
        }

        $response = wp_remote_get( 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries', array(
            'timeout' => 20,
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            turnkeydir_debug_log( 'TurnkeyDir GA4 Properties Error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== (int) $code ) {
            turnkeydir_debug_log( 'TurnkeyDir GA4 Properties Response (HTTP ' . $code . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only, status code only
        }

        if ( isset( $body['error'] ) ) {
            $message   = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Unknown API error', 'turnkey-directories' );
            $api_error = isset( $body['error']['status'] ) ? $body['error']['status'] : '';

            // Detect "API not enabled" error and give clear instructions
            if ( $code === 403 || strpos( $message, 'not been used' ) !== false || strpos( $message, 'disabled' ) !== false || strpos( $message, 'PERMISSION_DENIED' ) !== false || $api_error === 'PERMISSION_DENIED' ) {
                return new WP_Error( 'api_not_enabled', sprintf(
                    /* translators: %s: URL to enable the API */
                    __( 'The Google Analytics Admin API is not enabled in your Cloud project. Please enable it at: %s — Then wait 1-2 minutes and try again. You can also enter your Property ID manually below.', 'turnkey-directories' ),
                    'https://console.cloud.google.com/apis/library/analyticsadmin.googleapis.com'
                ) );
            }

            return new WP_Error( 'api_error', $message );
        }

        $properties = array();
        if ( isset( $body['accountSummaries'] ) ) {
            foreach ( $body['accountSummaries'] as $account ) {
                $account_name = isset( $account['displayName'] ) ? $account['displayName'] : '';
                if ( isset( $account['propertySummaries'] ) ) {
                    foreach ( $account['propertySummaries'] as $prop ) {
                        $property_id = str_replace( 'properties/', '', $prop['property'] );
                        $properties[] = array(
                            'property_id'  => $property_id,
                            'display_name' => isset( $prop['displayName'] ) ? $prop['displayName'] : '',
                            'account_name' => $account_name,
                        );
                    }
                }
            }
        }

        return $properties;
    }

    /**
     * AJAX handler for fetching GA4 properties
     *
     * Returns properties on success, or an error message with instructions.
     */
    public function ajax_get_ga4_properties() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $properties = $this->get_ga4_properties();

        if ( is_wp_error( $properties ) ) {
            wp_send_json_error( array(
                'message' => $properties->get_error_message(),
                'code'    => $properties->get_error_code(),
            ) );
            return;
        }

        wp_send_json_success( $properties );
    }

    /**
     * AJAX handler for saving selected GA4 property
     *
     * Accepts either a property selected from the dropdown or a manually
     * entered numeric property ID.
     */
    public function ajax_save_ga4_property() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $property_id = isset( $_POST['property_id'] ) ? sanitize_text_field( wp_unslash( $_POST['property_id'] ) ) : '';

        if ( empty( $property_id ) ) {
            wp_send_json_error( __( 'No property ID provided.', 'turnkey-directories' ) );
            return;
        }

        // Allow "skip" to proceed without GA4 (Search Console only)
        if ( $property_id === 'skip' ) {
            update_option( 'turnkeydir_ga4_property_id', 'none' );
            wp_send_json_success( array(
                'message' => __( 'GA4 skipped. Search Console data will be used.', 'turnkey-directories' ),
            ) );
            return;
        }

        // Strip any non-numeric characters (user might paste "properties/123456789")
        $property_id = preg_replace( '/[^0-9]/', '', $property_id );

        if ( empty( $property_id ) ) {
            wp_send_json_error( __( 'Invalid property ID. Please enter a numeric GA4 property ID.', 'turnkey-directories' ) );
            return;
        }

        update_option( 'turnkeydir_ga4_property_id', $property_id );

        wp_send_json_success( array(
            'message' => __( 'GA4 property saved successfully.', 'turnkey-directories' ),
        ) );
    }

    /**
     * AJAX handler for fetching GSC sites list
     */
    public function ajax_get_gsc_sites() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $sites = $this->get_search_console_sites();

        if ( is_wp_error( $sites ) ) {
            wp_send_json_error( array( 'message' => $sites->get_error_message() ) );
            return;
        }

        wp_send_json_success( array( 'sites' => $sites ) );
    }

    /**
     * AJAX handler for saving selected GSC property
     *
     * Accepts a site URL from the dropdown or manual entry.
     */
    public function ajax_save_gsc_property() {
        check_ajax_referer( 'turnkeydir_analytics_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $site_url = isset( $_POST['site_url'] ) ? sanitize_text_field( wp_unslash( $_POST['site_url'] ) ) : '';

        if ( empty( $site_url ) ) {
            wp_send_json_error( __( 'No site URL provided.', 'turnkey-directories' ) );
            return;
        }

        // Allow "skip" to proceed without GSC
        if ( $site_url === 'skip' ) {
            update_option( 'turnkeydir_gsc_verified_site_url', 'none' );
            wp_send_json_success( array(
                'message' => __( 'GSC skipped. GA4 data will be used.', 'turnkey-directories' ),
            ) );
            return;
        }

        update_option( 'turnkeydir_gsc_verified_site_url', $site_url );

        wp_send_json_success( array(
            'message' => __( 'Search Console property saved successfully.', 'turnkey-directories' ),
        ) );
    }
}

// Hooks are registered once, from TURNKEYDIR_Core::run().
