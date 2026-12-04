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
    const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /**
     * Google Cloud page where the OAuth app's publishing status is set
     * (Testing / In production).
     */
    const AUDIENCE_URL = 'https://console.cloud.google.com/auth/audience';

    /**
     * Option holding the record of a connection that GOOGLE ended
     * (invalid_grant on refresh). Never written by a manual disconnect.
     * Shape: see get_ended_connection().
     */
    const ENDED_OPTION = 'turnkeydir_google_ended';

    /**
     * Option holding the message of the last failed token refresh.
     */
    const REFRESH_ERROR_OPTION = 'turnkeydir_google_last_refresh_error';

    /**
     * Option set once this site's turnkeydir_google_connected_at was checked
     * for a value written by a version before 3.1.11 (see
     * forget_legacy_connect_time()).
     */
    const CONNECT_TIME_CHECKED_OPTION = 'turnkeydir_google_connected_at_checked';

    /**
     * Whether the "Google ended the connection" notice shows on this
     * request (worked out once, see should_show_ended_notice()).
     *
     * @var bool|null
     */
    private $ended_notice_visible = null;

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
        self::forget_legacy_connect_time();

        $instance = new self();

        // Handle OAuth callback
        add_action( 'admin_init', array( $instance, 'handle_callback' ) );
        
        // Register AJAX handlers
        add_action( 'wp_ajax_turnkeydir_google_disconnect', array( $instance, 'ajax_disconnect' ) );
        
        
        add_action( 'wp_ajax_turnkeydir_get_ga4_properties', array( $instance, 'ajax_get_ga4_properties' ) );
        add_action( 'wp_ajax_turnkeydir_save_ga4_property', array( $instance, 'ajax_save_ga4_property' ) );
        add_action( 'wp_ajax_turnkeydir_save_gsc_property', array( $instance, 'ajax_save_gsc_property' ) );
        add_action( 'wp_ajax_turnkeydir_get_gsc_sites', array( $instance, 'ajax_get_gsc_sites' ) );

        // "Google ended the connection" notice for administrators.
        add_action( 'admin_notices', array( $instance, 'render_ended_notice' ) );
        add_action( 'admin_enqueue_scripts', array( $instance, 'enqueue_ended_notice_script' ) );
        add_action( 'wp_ajax_turnkeydir_google_dismiss_ended', array( $instance, 'ajax_dismiss_ended' ) );

        return $instance;
    }

    /**
     * Versions before 3.1.11 rewrote turnkeydir_google_connected_at with
     * every token refresh, so on a site updated while connected it holds
     * the time of the last refresh, not when the connection was made. A
     * connection Google then ends at the 7-day "Testing" limit would read as
     * a day or two old, and the owner would not be pointed at the Audience
     * page. The first request on this version forgets such a value, so the
     * connect time counts as unknown (0) until the next connection.
     *
     * A refresh wrote the connect time together with
     * turnkeydir_google_token_expires (one token lifetime, at most an hour,
     * later); only such a value is forgotten. Afterwards this costs one
     * autoloaded option read per request.
     */
    private static function forget_legacy_connect_time() {
        if ( get_option( self::CONNECT_TIME_CHECKED_OPTION, false ) ) {
            return;
        }
        $connected_at = (int) get_option( 'turnkeydir_google_connected_at', 0 );
        $expires      = (int) get_option( 'turnkeydir_google_token_expires', 0 );
        if ( $connected_at > 0 && $expires >= $connected_at && $expires - $connected_at <= 2 * HOUR_IN_SECONDS ) {
            delete_option( 'turnkeydir_google_connected_at' );
        }
        update_option( self::CONNECT_TIME_CHECKED_OPTION, 1, true );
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

        // The account connected before: still stored when Google ended that
        // connection (clear_tokens() keeps it), else from the ended record.
        $previous_email = (string) get_option( 'turnkeydir_google_user_email', '' );
        if ( '' === $previous_email ) {
            $ended          = $this->get_ended_connection();
            $previous_email = null !== $ended ? $ended['email'] : '';
        }

        // Get user info
        $user_info = $this->get_user_info( $result['access_token'] );
        $new_email = ( is_array( $user_info ) && isset( $user_info['email'] ) && is_string( $user_info['email'] ) ) ? sanitize_email( $user_info['email'] ) : '';
        if ( '' !== $new_email ) {
            update_option( 'turnkeydir_google_user_email', $new_email );
        } else {
            // Unknown account: never show the previous account as connected.
            delete_option( 'turnkeydir_google_user_email' );
        }

        // Another Google account may not see the Search Console site and GA4
        // property picked before: forget them. The same account keeps them,
        // so data flows again without picking them again.
        if ( '' !== $previous_email && '' !== $new_email && strtolower( $previous_email ) !== strtolower( $new_email ) ) {
            delete_option( 'turnkeydir_gsc_verified_site_url' );
            delete_option( 'turnkeydir_ga4_property_id' );
        }

        // A new connection: earlier problems no longer apply.
        delete_option( self::ENDED_OPTION );
        delete_option( self::REFRESH_ERROR_OPTION );
        delete_option( 'turnkeydir_google_last_error' );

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

        // A new connection starts here. Refreshes keep this time, so the age
        // of a connection Google ends can be told (7 days = app in Testing).
        update_option( 'turnkeydir_google_connected_at', time() );

        return $body;
    }

    /**
     * Store OAuth tokens in database
     *
     * Used for a new connection and for every refresh, so it never touches
     * turnkeydir_google_connected_at (set by exchange_code_for_token()).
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
            $this->store_refresh_error(
                sprintf(
                    /* translators: %s: the network error, e.g. "cURL error 28: Operation timed out" */
                    __( 'Google could not be reached to renew the access token (%s). The plugin tries again later.', 'turnkey-directories' ),
                    $response->get_error_message()
                )
            );
            return new WP_Error( 'refresh_failed', __( 'Failed to refresh Google token.', 'turnkey-directories' ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            // Google refused the refresh token (expired or revoked): the
            // connection is over. Record why, then clear only the tokens —
            // the account email and the Search Console site / GA4 property
            // stay, so reconnecting the same account restores the data flow.
            if ( $body['error'] === 'invalid_grant' ) {
                // Google refused the token this request sent. If the stored
                // one changed while it waited, the owner reconnected (a new
                // token) or disconnected (none, and no record: a concurrent
                // refresh that got the same answer records the end before
                // it clears the token). Leave that alone.
                if ( function_exists( 'turnkeydir_secret_evict_option_caches' ) ) {
                    turnkeydir_secret_evict_option_caches( 'turnkeydir_google_refresh_token' );
                }
                wp_cache_delete( self::ENDED_OPTION, 'options' );
                $stored = (string) turnkeydir_get_secret( 'turnkeydir_google_refresh_token' );
                if ( $stored !== (string) $refresh_token && ( '' !== $stored || null === $this->get_ended_connection() ) ) {
                    return new WP_Error( 'refresh_failed', __( 'Failed to refresh Google token.', 'turnkey-directories' ) );
                }

                $created = false;
                $ended   = $this->record_ended_connection( $body, $created );
                $this->clear_tokens();
                $message = $this->get_ended_message( $ended );
                $this->store_refresh_error( $message );
                // Only the request that recorded the end emails the admin. A
                // concurrent refresh with the same token finds the record,
                // possibly while the first email is still going out.
                if ( $created ) {
                    $this->maybe_send_ended_email( $ended );
                }
                return new WP_Error( 'invalid_grant', $message );
            }

            $error_code  = is_scalar( $body['error'] ) ? (string) $body['error'] : 'unknown_error';
            $description = isset( $body['error_description'] ) && is_scalar( $body['error_description'] ) ? (string) $body['error_description'] : '';
            if ( '' !== $description ) {
                $refresh_error = sprintf(
                    /* translators: 1: Google's error code, e.g. invalid_client, 2: Google's description of the error */
                    __( 'Google refused to renew the access token (%1$s): %2$s', 'turnkey-directories' ),
                    $error_code,
                    $description
                );
            } else {
                $refresh_error = sprintf(
                    /* translators: %s: Google's error code, e.g. invalid_client */
                    __( 'Google refused to renew the access token (%s).', 'turnkey-directories' ),
                    $error_code
                );
            }
            $this->store_refresh_error( $refresh_error );

            return new WP_Error( 'refresh_error', $body['error_description'] ?? $body['error'] );
        }

        // A reply without a token (a Google outage page, a proxy error) is a
        // temporary failure: keep the stored tokens and try again later.
        if ( ! is_array( $body ) || empty( $body['access_token'] ) || ! is_string( $body['access_token'] ) ) {
            $this->store_refresh_error(
                sprintf(
                    /* translators: %d: HTTP status code of Google's reply */
                    __( 'Google sent no access token when the plugin tried to renew it (HTTP %d). The plugin tries again later.', 'turnkey-directories' ),
                    (int) wp_remote_retrieve_response_code( $response )
                )
            );
            return new WP_Error( 'refresh_failed', __( 'Failed to refresh Google token.', 'turnkey-directories' ) );
        }

        // Store new tokens (refresh token is not returned on refresh)
        $this->store_tokens( $body );

        if ( '' !== $this->get_last_refresh_error() ) {
            delete_option( self::REFRESH_ERROR_OPTION );
        }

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
            // The access token is gone but a refresh token may still work:
            // ask Google for a new access token instead of giving up.
            if ( '' === (string) turnkeydir_get_secret( 'turnkeydir_google_refresh_token' ) ) {
                return false;
            }
            $result = $this->refresh_access_token();
            if ( is_wp_error( $result ) ) {
                return false;
            }
            $access_token = turnkeydir_get_secret( 'turnkeydir_google_access_token' );
            return empty( $access_token ) ? false : $access_token;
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
     * fails with invalid_grant, which records why and clears the tokens (see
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
            // Only the access token lost (the refresh token survives):
            // get_valid_access_token() renews it, else this stays false.
            if ( '' === (string) turnkeydir_get_secret( 'turnkeydir_google_refresh_token' ) ) {
                return false;
            }
            $this->get_valid_access_token();
            return $this->is_connected();
        }
        if ( false !== $this->get_valid_access_token() ) {
            return true;
        }
        // The refresh failed. invalid_grant has already cleared the tokens
        // (clear_tokens()), so this reports false. A transient network failure
        // leaves the tokens in place — keep reporting connected rather than
        // flapping the UI on a blip.
        return $this->is_connected();
    }

    /**
     * Disconnect Google account
     *
     * The full disconnect, for the Disconnect button, "Clear credentials"
     * and credential changes: tokens, account, chosen Search Console site
     * and GA4 property, and the record of a connection Google ended. The
     * token is revoked at Google first (best effort).
     */
    public function disconnect() {
        $this->revoke_token();

        delete_option( 'turnkeydir_google_access_token' );
        delete_option( 'turnkeydir_google_refresh_token' );
        delete_option( 'turnkeydir_google_token_expires' );
        delete_option( 'turnkeydir_google_user_email' );
        delete_option( 'turnkeydir_google_connected_at' );
        delete_option( 'turnkeydir_google_last_error' );
        delete_option( 'turnkeydir_gsc_verified_site_url' );
        delete_option( 'turnkeydir_ga4_property_id' );
        delete_option( self::ENDED_OPTION );
        delete_option( self::REFRESH_ERROR_OPTION );
    }

    /**
     * Forget the tokens of a connection Google ended (invalid_grant).
     *
     * Unlike disconnect(), keeps the account email, the chosen Search
     * Console site and GA4 property and the last OAuth error, so the owner
     * sees which account to reconnect and the same account picks up where
     * it stopped.
     */
    private function clear_tokens() {
        delete_option( 'turnkeydir_google_access_token' );
        delete_option( 'turnkeydir_google_refresh_token' );
        delete_option( 'turnkeydir_google_token_expires' );
        delete_option( 'turnkeydir_google_connected_at' );
    }

    /**
     * Ask Google to revoke the stored token before it is deleted, so it
     * stops counting against Google's limit of live tokens per account and
     * OAuth client (the oldest is dropped silently past it). Revoking the
     * refresh token also ends its access tokens. Best effort: a short
     * timeout, and any failure is ignored (the disconnect goes ahead).
     */
    private function revoke_token() {
        try {
            $token = (string) turnkeydir_get_secret( 'turnkeydir_google_refresh_token', '' );
            if ( '' === $token ) {
                $token = (string) turnkeydir_get_secret( 'turnkeydir_google_access_token', '' );
            }
            if ( '' === $token ) {
                return;
            }

            $response = wp_remote_post( self::REVOKE_URL, array(
                'timeout' => 5,
                'headers' => array(
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ),
                'body'    => array(
                    'token' => $token,
                ),
            ) );

            if ( is_wp_error( $response ) ) {
                turnkeydir_debug_log( 'TurnkeyDir Google token revoke failed: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            } elseif ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
                // 400 invalid_token: Google had already ended it. Nothing to do.
                turnkeydir_debug_log( 'TurnkeyDir Google token revoke answered HTTP ' . (int) wp_remote_retrieve_response_code( $response ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only, status code only
            }
        } catch ( \Throwable $e ) {
            // Never let the revoke stop the disconnect.
            unset( $e );
        }
    }

    /* ------------------------------------------------------------------
     *  Connection ended by Google
     * ----------------------------------------------------------------*/

    /**
     * The connection Google ended (refresh refused with invalid_grant), or
     * null. Cleared by a new connection and by disconnect().
     *
     * @return array|null {
     *     @type int    $time         When the plugin learned it.
     *     @type string $code         Google's error code, e.g. invalid_grant.
     *     @type string $description  Google's error_description.
     *     @type int    $connected_at When that connection had been made (0 = unknown).
     *     @type string $email        The Google account that was connected.
     *     @type bool   $testing      It ended 6.5-10 days after it was made
     *                                (Google's 7-day limit for apps in Testing).
     *     @type bool   $notified     The email to the site admin was sent.
     *     @type bool   $dismissed    An admin dismissed the admin notice.
     * }
     */
    public function get_ended_connection() {
        $raw = get_option( self::ENDED_OPTION, null );
        if ( ! is_array( $raw ) || empty( $raw ) ) {
            return null;
        }
        return $this->normalize_ended( $raw );
    }

    /**
     * Every key of an ended-connection record, typed.
     *
     * @param array $raw Stored record.
     * @return array
     */
    private function normalize_ended( $raw ) {
        $raw = is_array( $raw ) ? $raw : array();
        return array(
            'time'         => isset( $raw['time'] ) ? (int) $raw['time'] : 0,
            'code'         => isset( $raw['code'] ) && is_scalar( $raw['code'] ) ? (string) $raw['code'] : '',
            'description'  => isset( $raw['description'] ) && is_scalar( $raw['description'] ) ? (string) $raw['description'] : '',
            'connected_at' => isset( $raw['connected_at'] ) ? max( 0, (int) $raw['connected_at'] ) : 0,
            'email'        => isset( $raw['email'] ) && is_string( $raw['email'] ) ? $raw['email'] : '',
            'testing'      => ! empty( $raw['testing'] ),
            'notified'     => ! empty( $raw['notified'] ),
            'dismissed'    => ! empty( $raw['dismissed'] ),
        );
    }

    /**
     * Store the record of a connection Google ended, before the tokens are
     * cleared. When a record is already there (two refreshes raced on the
     * same dead token) it is kept as it is, so only one email goes out.
     *
     * @param array $body    Google's error reply.
     * @param bool  $created Set to true when this call stored the record.
     * @return array The record.
     */
    private function record_ended_connection( $body, &$created = false ) {
        $created  = false;
        $existing = $this->get_ended_connection();
        if ( null !== $existing ) {
            return $existing;
        }

        $now          = time();
        $connected_at = max( 0, (int) get_option( 'turnkeydir_google_connected_at', 0 ) );
        $age          = $connected_at > 0 ? $now - $connected_at : -1;
        $description  = isset( $body['error_description'] ) && is_scalar( $body['error_description'] ) ? sanitize_text_field( (string) $body['error_description'] ) : '';
        $description  = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 300 ) : substr( $description, 0, 300 );

        $ended = array(
            'time'         => $now,
            'code'         => substr( sanitize_text_field( is_scalar( $body['error'] ) ? (string) $body['error'] : 'invalid_grant' ), 0, 64 ),
            'description'  => $description,
            'connected_at' => $connected_at,
            'email'        => sanitize_email( (string) get_option( 'turnkeydir_google_user_email', '' ) ),
            // Google ends connections of apps in "Testing" 7 days after
            // consent; the plugin notices at the next refresh (cron runs
            // daily), so 6.5-10 days is that limit.
            'testing'      => $connected_at > 0 && $age >= (int) ( 6.5 * DAY_IN_SECONDS ) && $age <= 10 * DAY_IN_SECONDS,
            'notified'     => false,
            'dismissed'    => false,
        );
        update_option( self::ENDED_OPTION, $ended, false );
        $created = true;

        return $ended;
    }

    /**
     * Whether to point the owner at Google Cloud's Audience page: the
     * connection ended at the 7-day Testing limit, or its age is unknown.
     *
     * @param array $ended Ended-connection record.
     * @return bool
     */
    private function ended_points_to_testing( $ended ) {
        return ! empty( $ended['testing'] ) || empty( $ended['connected_at'] );
    }

    /**
     * Why Google ended the connection and what to do, as plain text (no
     * HTML; escape it for output).
     *
     * @param array|null $ended Record from get_ended_connection(); null reads it.
     * @return string '' when there is no ended connection.
     */
    public function get_ended_message( $ended = null ) {
        if ( null === $ended ) {
            $ended = $this->get_ended_connection();
        } elseif ( is_array( $ended ) && ! empty( $ended ) ) {
            $ended = $this->normalize_ended( $ended );
        } else {
            $ended = null;
        }
        if ( null === $ended ) {
            return '';
        }

        $date  = $this->format_date( $ended['time'] > 0 ? $ended['time'] : time() );
        $email = $ended['email'];

        // The day count needs the connect time; without it (a damaged record)
        // the general wording is used.
        if ( $ended['testing'] && $ended['connected_at'] > 0 ) {
            // Whole days (Google ends it at day 7 and the plugin notices within
            // the next day), never below the 7-day limit this message explains.
            $days = max( 7, (int) floor( max( 0, $ended['time'] - $ended['connected_at'] ) / DAY_IN_SECONDS ) );
            if ( '' !== $email ) {
                return sprintf(
                    /* translators: 1: Google account email address, 2: date, 3: number of days the connection lasted */
                    __( 'Google ended the connection to %1$s on %2$s, %3$d days after it was made. That is the 7-day limit Google sets for apps in "Testing" mode. In Google Cloud, open Google Auth Platform → Audience and click "Publish app", then reconnect here.', 'turnkey-directories' ),
                    $email,
                    $date,
                    $days
                );
            }
            return sprintf(
                /* translators: 1: date, 2: number of days the connection lasted */
                __( 'Google ended the connection on %1$s, %2$d days after it was made. That is the 7-day limit Google sets for apps in "Testing" mode. In Google Cloud, open Google Auth Platform → Audience and click "Publish app", then reconnect here.', 'turnkey-directories' ),
                $date,
                $days
            );
        }

        $reason = '' !== $ended['description'] ? $ended['description'] : ( '' !== $ended['code'] ? $ended['code'] : 'invalid_grant' );
        if ( '' !== $email ) {
            return sprintf(
                /* translators: 1: Google account email address, 2: date, 3: Google's reason, e.g. "Token has been expired or revoked." */
                __( 'Google ended the connection to %1$s on %2$s (%3$s). If your Google Cloud app\'s Audience page shows "Testing", Google ends connections after 7 days: click "Publish app" there, then reconnect here.', 'turnkey-directories' ),
                $email,
                $date,
                $reason
            );
        }
        return sprintf(
            /* translators: 1: date, 2: Google's reason, e.g. "Token has been expired or revoked." */
            __( 'Google ended the connection on %1$s (%2$s). If your Google Cloud app\'s Audience page shows "Testing", Google ends connections after 7 days: click "Publish app" there, then reconnect here.', 'turnkey-directories' ),
            $date,
            $reason
        );
    }

    /**
     * A Unix timestamp as a date in the site's date format and time zone.
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    private function format_date( $timestamp ) {
        $format = (string) get_option( 'date_format', '' );
        if ( '' === $format ) {
            $format = 'F j, Y';
        }
        // wp_date() takes a real Unix timestamp (date_i18n() expects one
        // shifted by the site's offset).
        if ( function_exists( 'wp_date' ) ) {
            $date = wp_date( $format, (int) $timestamp );
            if ( is_string( $date ) && '' !== $date ) {
                return $date;
            }
        }
        return date_i18n( $format, (int) $timestamp + (int) ( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) );
    }

    /**
     * The setup wizard's Google step, where the owner reconnects.
     *
     * @return string
     */
    public function get_reconnect_url() {
        return admin_url( 'admin.php?page=turnkeydir-wizard&section=google' );
    }

    /**
     * Google Cloud's Audience page (publishing status of the OAuth app).
     *
     * @return string
     */
    public function get_audience_url() {
        return self::AUDIENCE_URL;
    }

    /**
     * Message of the last failed token refresh ('' when the last refresh
     * worked or none failed yet).
     *
     * @return string
     */
    public function get_last_refresh_error() {
        $value = get_option( self::REFRESH_ERROR_OPTION, '' );
        return is_string( $value ) ? $value : '';
    }

    /**
     * Remember why a token refresh failed (shown on the status screens and
     * in the analytics sync log).
     *
     * @param string $message Plain text.
     */
    private function store_refresh_error( $message ) {
        $message = sanitize_text_field( (string) $message );
        $message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 1000 ) : substr( $message, 0, 1000 );
        if ( $message !== $this->get_last_refresh_error() ) {
            update_option( self::REFRESH_ERROR_OPTION, $message, false );
        }
    }

    /**
     * Email the site admin once per ended connection (called by the request
     * that recorded it). The record's 'notified' flag is set only when
     * wp_mail() accepted the message. A failed send is not retried (the
     * tokens are gone, so no later refresh reaches Google); the admin
     * notice and the status screens still say what happened.
     *
     * @param array $ended Ended-connection record.
     */
    private function maybe_send_ended_email( $ended ) {
        $ended = $this->normalize_ended( $ended );
        if ( $ended['notified'] || ! function_exists( 'wp_mail' ) ) {
            return;
        }

        /**
         * Filter: turnkeydir_google_ended_email — whether to email the site
         * admin that Google ended the Search Console / Analytics connection.
         *
         * @param bool  $send  Send the email (default true).
         * @param array $ended The ended-connection record (see get_ended_connection()).
         */
        if ( ! apply_filters( 'turnkeydir_google_ended_email', true, $ended ) ) {
            return;
        }

        $to = (string) get_option( 'admin_email', '' );
        if ( '' === $to || ! is_email( $to ) ) {
            return;
        }

        $site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        if ( '' === trim( $site ) ) {
            $site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        }

        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%s] Google Search Console and Analytics disconnected', 'turnkey-directories' ),
            $site
        );

        $body  = $this->get_ended_message( $ended );
        /* translators: %s: URL of the setup wizard's Google step */
        $body .= "\n\n" . sprintf( __( 'Reconnect: %s', 'turnkey-directories' ), $this->get_reconnect_url() );
        if ( $this->ended_points_to_testing( $ended ) ) {
            /* translators: %s: URL of the Audience page in Google Cloud */
            $body .= "\n" . sprintf( __( 'Google Cloud Audience: %s', 'turnkey-directories' ), $this->get_audience_url() );
        }

        if ( true === wp_mail( $to, $subject, $body ) ) {
            $current = $this->get_ended_connection();
            if ( null !== $current ) {
                $current['notified'] = true;
                update_option( self::ENDED_OPTION, $current, false );
            }
        }
    }

    /**
     * Whether the "Google ended the connection" admin notice shows: for
     * administrators, while a record exists that nobody dismissed and the
     * site has not connected again. Never in the setup wizard (its Google
     * step and tile say it, and the OAuth popup lands there).
     *
     * @return bool
     */
    private function should_show_ended_notice() {
        if ( null !== $this->ended_notice_visible ) {
            return $this->ended_notice_visible;
        }
        $this->ended_notice_visible = false;

        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which admin page this is; no state change.
        $page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'turnkeydir-wizard' === $page ) {
            return false;
        }
        $ended = $this->get_ended_connection();
        if ( null === $ended || $ended['dismissed'] || $this->is_connected() ) {
            return false;
        }

        $this->ended_notice_visible = true;
        return true;
    }

    /**
     * admin_notices: "Google disconnected" with the reason and the way back.
     */
    public function render_ended_notice() {
        if ( ! $this->should_show_ended_notice() ) {
            return;
        }
        $ended = $this->get_ended_connection();
        if ( null === $ended ) {
            return;
        }
        ?>
        <div class="notice notice-warning is-dismissible turnkeydir-google-ended-notice">
            <p>
                <strong><?php esc_html_e( 'TurnKey Directories:', 'turnkey-directories' ); ?> <?php esc_html_e( 'Google disconnected', 'turnkey-directories' ); ?></strong>
            </p>
            <p><?php echo esc_html( $this->get_ended_message( $ended ) ); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( $this->get_reconnect_url() ); ?>"><?php esc_html_e( 'Reconnect Google', 'turnkey-directories' ); ?></a>
                <?php if ( $this->ended_points_to_testing( $ended ) ) : ?>
                    <a class="button" href="<?php echo esc_url( $this->get_audience_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Google Cloud Audience', 'turnkey-directories' ); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    /**
     * admin_enqueue_scripts: when the notice shows, a small handler on core's
     * "common" script (loaded on every admin page; it adds the notice's
     * dismiss button) remembers the dismissal.
     */
    public function enqueue_ended_notice_script() {
        if ( ! $this->should_show_ended_notice() ) {
            return;
        }
        wp_enqueue_script( 'common' );
        wp_add_inline_script(
            'common',
            sprintf(
                '(function ($) {' .
                    'if (!$) { return; }' .
                    '$(document).on("click", ".turnkeydir-google-ended-notice .notice-dismiss", function () {' .
                        '$.post(window.ajaxurl || %1$s, { action: "turnkeydir_google_dismiss_ended", nonce: %2$s });' .
                    '});' .
                '}(window.jQuery));',
                wp_json_encode( admin_url( 'admin-ajax.php' ) ),
                wp_json_encode( wp_create_nonce( 'turnkeydir_google_dismiss_ended' ) )
            )
        );
    }

    /**
     * AJAX: an administrator dismissed the "Google disconnected" notice.
     */
    public function ajax_dismiss_ended() {
        check_ajax_referer( 'turnkeydir_google_dismiss_ended', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ), 403 );
            return;
        }

        $ended = $this->get_ended_connection();
        if ( null !== $ended ) {
            $ended['dismissed'] = true;
            update_option( self::ENDED_OPTION, $ended, false );
        }

        wp_send_json_success();
    }

    /**
     * Get connected user email
     *
     * The address stays after Google ends a connection (so the owner sees
     * which account to reconnect); check is_connected() before showing it
     * as connected.
     *
     * @return string|false User email or false if none is stored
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
