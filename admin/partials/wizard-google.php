<?php
/**
 * Wizard Step 2: Google Integration — Wide Horizontal Layout
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.



// $wizard / $current_step are set by render_wizard_page().
if ( ! isset( $wizard ) || ! ( $wizard instanceof TURNKEYDIR_Installation_Wizard ) ) {
    $wizard = TURNKEYDIR_Installation_Wizard::instance();
}
$current_step  = $wizard->get_current_step();
$progress      = $wizard->get_progress();
$prev_url      = $wizard->prev_url();
$next_url      = $wizard->next_url();
$from_dashboard = $wizard->is_return_dashboard();

$google_oauth      = new TURNKEYDIR_Google_OAuth();
// VERIFIED check: dead tokens (recreated Google Cloud client) auto-disconnect
// here, so this page can never show a stale "connected" state that hides the
// authorize button — the exact lockout the founder hit in §14 testing.
// render_wizard_page() runs it before the toolbar (so the toolbar's Google
// pill agrees with this step) and passes the result as $google_verified.
$google_connected  = ( isset( $google_verified ) && is_bool( $google_verified ) ) ? $google_verified : $google_oauth->is_connected_verified();
$google_email      = $google_oauth->get_connected_email();
$has_credentials   = $google_oauth->has_credentials();
$oauth_message     = $google_oauth->get_message();

// Google Auth Platform's Audience page: test users and "Publish app".
$audience_url = method_exists( $google_oauth, 'get_audience_url' ) ? (string) $google_oauth->get_audience_url() : 'https://console.cloud.google.com/auth/audience';

// Google ended the connection itself (for example the 7-day limit for apps
// in "Testing"): the reason is shown above the connect button. Read after
// is_connected_verified(), which is what can end it. The method_exists()
// guards keep this page working with an OAuth class without these methods.
$google_ended_message = '';
if ( ! $google_connected && method_exists( $google_oauth, 'get_ended_connection' ) && method_exists( $google_oauth, 'get_ended_message' ) ) {
    $google_ended = $google_oauth->get_ended_connection();
    if ( ! empty( $google_ended ) ) {
        $google_ended_message = (string) $google_oauth->get_ended_message( $google_ended );
    }
}

$client_id           = defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' ) ? TURNKEYDIR_GOOGLE_CLIENT_ID : get_option( 'turnkeydir_google_client_id', '' );
$client_secret       = defined( 'TURNKEYDIR_GOOGLE_CLIENT_SECRET' ) ? TURNKEYDIR_GOOGLE_CLIENT_SECRET : turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
$credentials_in_config = defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' );
$redirect_uri        = admin_url( 'admin.php?page=turnkeydir-wizard&action=google_callback' );

// Result of the no-JS fallback save (handle_wizard_actions), if one just ran.
$turnkeydir_creds_notice = get_transient( 'turnkeydir_google_creds_notice' );
if ( $turnkeydir_creds_notice ) {
    delete_transient( 'turnkeydir_google_creds_notice' );
}

?>
<div class="tkd-wizard-wrap tkd-wizard-wide">
    <div class="tkd-wizard-header">
        <h1><?php echo esc_html( $wizard->get_step_title( $current_step ) ); ?></h1>
        <p class="tkd-wizard-subtitle"><?php esc_html_e( 'Connect Search Console & Analytics in 3 steps', 'turnkey-directories' ); ?></p>
    </div>

    <div class="tkd-wizard-progress">
        <div class="tkd-progress-bar">
            <div class="tkd-progress-fill" style="width: <?php echo esc_attr( $progress ); ?>%"></div>
        </div>
        <?php /* translators: %d, %d: dynamic value */ ?>
        <div class="tkd-progress-text"><?php echo esc_html( sprintf( esc_html__( 'Step %1$d of %2$d', 'turnkey-directories' ), $current_step, $wizard->get_total_steps() ) ); ?></div>
    </div>

    <div class="tkd-wizard-content">
        <div class="tkd-wizard-step-content">

            <?php if ( $oauth_message ) : ?>
                <div class="tkd-wizard-<?php echo esc_attr( $oauth_message['type'] ); ?>">
                    <?php if ( 'success' === $oauth_message['type'] ) : ?>
                        <span class="dashicons dashicons-yes-alt"></span>
                    <?php else : ?>
                        <span class="dashicons dashicons-warning"></span>
                    <?php endif; ?>
                    <p><?php echo esc_html( $oauth_message['message'] ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( $turnkeydir_creds_notice ) : ?>
                <div class="tkd-wizard-<?php echo 'success' === $turnkeydir_creds_notice['type'] ? 'success' : 'error'; ?>">
                    <?php if ( 'success' === $turnkeydir_creds_notice['type'] ) : ?>
                        <span class="dashicons dashicons-yes-alt"></span>
                    <?php else : ?>
                        <span class="dashicons dashicons-warning"></span>
                    <?php endif; ?>
                    <p><?php echo esc_html( $turnkeydir_creds_notice['message'] ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( $google_connected ) : ?>
                <!-- Connected State -->
                <div class="tkd-wizard-success tkd-google-connected">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <div class="tkd-connected-info">
                        <p><strong><?php esc_html_e( 'Google account connected!', 'turnkey-directories' ); ?></strong></p>
                        <?php if ( $google_email ) : ?>
                            <p class="tkd-connected-email">
                                <span class="dashicons dashicons-admin-users"></span>
                                <?php echo esc_html( $google_email ); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tkd-wizard-info" style="margin-top: 10px;">
                    <span class="dashicons dashicons-info"></span>
                    <p><?php esc_html_e( 'Search Console and Analytics are now available in your dashboard.', 'turnkey-directories' ); ?></p>
                </div>

                <div class="tkd-wizard-actions tkd-connect-action" style="margin-top: 10px;">
                    <button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-connect-google" data-auth-url="<?php echo esc_url( $google_oauth->get_auth_url() ); ?>">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e( 'Reconnect Google Account', 'turnkey-directories' ); ?>
                    </button>
                    <button type="button" class="tkd-btn-compact" id="tkd-disconnect-google">
                        <span class="dashicons dashicons-no"></span>
                        <?php esc_html_e( 'Disconnect', 'turnkey-directories' ); ?>
                    </button>
                </div>
                <p class="tkd-hint-text">
                    <?php esc_html_e( 'Google data not syncing, or did you recreate your Google Cloud credentials? Click "Reconnect Google Account" to authorize again.', 'turnkey-directories' ); ?>
                </p>
                <p class="tkd-hint-text">
                    <?php esc_html_e( 'If Google disconnects after about 7 days, your Google Cloud app is still in Testing — publish it under Audience.', 'turnkey-directories' ); ?>
                    <?php esc_html_e( 'After publishing, click "Reconnect Google Account" once: a connection made while the app was in Testing still ends after 7 days.', 'turnkey-directories' ); ?>
                    <a href="<?php echo esc_url( $audience_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Audience page', 'turnkey-directories' ); ?></a>
                </p>

            <?php else : ?>
                <?php if ( '' !== $google_ended_message ) : ?>
                    <!-- Google ended the connection: say why, above the connect button -->
                    <div class="tkd-wizard-error tkd-google-ended">
                        <span class="dashicons dashicons-warning"></span>
                        <div>
                            <p><strong><?php esc_html_e( 'Google disconnected', 'turnkey-directories' ); ?></strong></p>
                            <p style="margin-top:4px;"><?php echo esc_html( $google_ended_message ); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Setup Steps — Accordion -->
                <div class="tkd-setup-container">

                    <?php if ( ! $has_credentials ) : ?>
                        <div class="tkd-accordion-container" id="tkd-google-accordion">

                            <!-- Step 1: Enable APIs -->
                            <div class="tkd-substep-accordion tkd-substep-active" data-substep="1">
                                <div class="tkd-accordion-header">
                                    <span class="tkd-accordion-number">1</span>
                                    <span class="tkd-accordion-title"><?php esc_html_e( 'Enable Google APIs', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-accordion-status"><?php esc_html_e( 'Current', 'turnkey-directories' ); ?></span>
                                    <span class="dashicons dashicons-arrow-down-alt2 tkd-accordion-chevron"></span>
                                </div>
                                <div class="tkd-accordion-body">
                                    <div class="tkd-step1-layout">
                                        <div class="tkd-step1-intro">
                                            <p><?php esc_html_e( 'Enable 3 APIs in Google Cloud Console:', 'turnkey-directories' ); ?></p>
                                            <a href="https://console.cloud.google.com/apis/library" target="_blank" class="tkd-btn-compact tkd-btn-primary tkd-external-link">
                                                <span class="dashicons dashicons-external"></span>
                                                <?php esc_html_e( 'Open API Library', 'turnkey-directories' ); ?>
                                            </a>
                                        </div>

                                        <div class="tkd-api-cards-row">
                                            <div class="tkd-api-card">
                                                <div class="tkd-api-card-number">A</div>
                                                <div class="tkd-api-card-body">
                                                    <div class="tkd-copy-field">
                                                        <code class="tkd-api-name">Search Console API</code>
                                                        <button type="button" class="tkd-btn-compact tkd-copy-btn" data-copy="Search Console API">
                                                            <span class="dashicons dashicons-admin-page"></span>
                                                            <?php esc_html_e( 'Copy', 'turnkey-directories' ); ?>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="tkd-api-card">
                                                <div class="tkd-api-card-number">B</div>
                                                <div class="tkd-api-card-body">
                                                    <div class="tkd-copy-field">
                                                        <code class="tkd-api-name">Google Analytics Data API</code>
                                                        <button type="button" class="tkd-btn-compact tkd-copy-btn" data-copy="Google Analytics Data API">
                                                            <span class="dashicons dashicons-admin-page"></span>
                                                            <?php esc_html_e( 'Copy', 'turnkey-directories' ); ?>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="tkd-api-card">
                                                <div class="tkd-api-card-number">C</div>
                                                <div class="tkd-api-card-body">
                                                    <div class="tkd-copy-field">
                                                        <code class="tkd-api-name">Google Analytics Admin API</code>
                                                        <button type="button" class="tkd-btn-compact tkd-copy-btn" data-copy="Google Analytics Admin API">
                                                            <span class="dashicons dashicons-admin-page"></span>
                                                            <?php esc_html_e( 'Copy', 'turnkey-directories' ); ?>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                        <p class="tkd-hint-text"><?php esc_html_e( 'In the API Library, search each name, click the result, then click "Enable". (Or open "Enabled APIs & services" and use "+ Enable APIs and services".)', 'turnkey-directories' ); ?></p>
                                    </div>

                                    <button type="button" class="tkd-substep-advance" data-next="2">
                                        <span class="dashicons dashicons-yes"></span>
                                        <?php esc_html_e( "Done — Next", 'turnkey-directories' ); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Step 2: Configure OAuth (Google Auth Platform) — 2-column layout -->
                            <div class="tkd-substep-accordion tkd-substep-collapsed" data-substep="2">
                                <div class="tkd-accordion-header">
                                    <span class="tkd-accordion-number">2</span>
                                    <span class="tkd-accordion-title"><?php esc_html_e( 'Configure OAuth (Google Auth Platform)', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-accordion-status"><?php esc_html_e( 'Pending', 'turnkey-directories' ); ?></span>
                                    <span class="dashicons dashicons-arrow-down-alt2 tkd-accordion-chevron"></span>
                                </div>
                                <div class="tkd-accordion-body">
                                    <div class="tkd-consent-grid">
                                        <!-- Left column: quick steps -->
                                        <div class="tkd-consent-col">
                                            <h4 class="tkd-consent-col-title">
                                                <span class="dashicons dashicons-admin-settings"></span>
                                                <?php esc_html_e( 'Configure', 'turnkey-directories' ); ?>
                                            </h4>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">2A</span>
                                                <div>
                                                    <p><?php esc_html_e( 'Open Google Auth Platform → "Branding", then click "Get started"', 'turnkey-directories' ); ?></p>
                                                    <a href="https://console.cloud.google.com/auth/branding" target="_blank" class="tkd-btn-compact">
                                                        <span class="dashicons dashicons-external"></span>
                                                        <?php esc_html_e( 'Open', 'turnkey-directories' ); ?>
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">2B</span>
                                                <div><p><?php esc_html_e( 'App Information: enter an App name (any) + User support email', 'turnkey-directories' ); ?> <strong>&rarr; <?php esc_html_e( 'Next', 'turnkey-directories' ); ?></strong></p></div>
                                            </div>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">2C</span>
                                                <div><p><?php esc_html_e( 'Audience:', 'turnkey-directories' ); ?> <strong><?php esc_html_e( 'External', 'turnkey-directories' ); ?></strong> <strong>&rarr; <?php esc_html_e( 'Next', 'turnkey-directories' ); ?></strong></p></div>
                                            </div>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">2D</span>
                                                <div><p><?php esc_html_e( 'Contact Information: your email → Next. Then agree to the "User Data Policy" → Continue → Create', 'turnkey-directories' ); ?></p></div>
                                            </div>
                                        </div>

                                        <!-- Right column: critical action -->
                                        <div class="tkd-consent-col tkd-consent-col-important">
                                            <h4 class="tkd-consent-col-title tkd-consent-col-title-warn">
                                                <span class="dashicons dashicons-warning"></span>
                                                <?php esc_html_e( 'Critical Steps', 'turnkey-directories' ); ?>
                                            </h4>

                                            <div class="tkd-critical-step">
                                                <div class="tkd-mini-step tkd-mini-step-highlight">
                                                    <span class="tkd-mini-step-num tkd-mini-step-num-warn">2E</span>
                                                    <div>
                                                        <p><strong><?php esc_html_e( 'Add yourself as a test user (for now)', 'turnkey-directories' ); ?></strong></p>
                                                        <p><?php esc_html_e( 'Go to the "Audience" tab → under "Test users" click "Add users" → enter your email → Save:', 'turnkey-directories' ); ?></p>
                                                        <div class="tkd-copy-field">
                                                            <code><?php echo esc_html( wp_get_current_user()->user_email ); ?></code>
                                                            <button type="button" class="tkd-btn-compact tkd-copy-btn" data-copy="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
                                                                <span class="dashicons dashicons-admin-page"></span>
                                                                <?php esc_html_e( 'Copy', 'turnkey-directories' ); ?>
                                                            </button>
                                                        </div>
                                                        <a href="<?php echo esc_url( $audience_url ); ?>" target="_blank" class="tkd-btn-compact" style="margin-top:4px;">
                                                            <span class="dashicons dashicons-external"></span>
                                                            <?php esc_html_e( 'Open Audience', 'turnkey-directories' ); ?>
                                                        </a>
                                                        <div class="tkd-warning-note">
                                                            <span class="dashicons dashicons-warning"></span>
                                                            <?php esc_html_e( 'While the app is in "Testing", only test users can connect. Without this you get an "Access blocked" error. Step 2F takes the app out of Testing.', 'turnkey-directories' ); ?>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="tkd-mini-step tkd-mini-step-highlight">
                                                    <span class="tkd-mini-step-num tkd-mini-step-num-warn">2F</span>
                                                    <div>
                                                        <p><strong><?php esc_html_e( 'Publish the app (stops the weekly disconnect)', 'turnkey-directories' ); ?></strong></p>
                                                        <p><?php esc_html_e( 'On the same "Audience" page, under "Publishing status", click "Publish app" → Confirm. It then says "In production".', 'turnkey-directories' ); ?></p>
                                                        <a href="<?php echo esc_url( $audience_url ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-btn-compact">
                                                            <span class="dashicons dashicons-external"></span>
                                                            <?php esc_html_e( 'Open Audience page', 'turnkey-directories' ); ?>
                                                        </a>
                                                        <div class="tkd-warning-note">
                                                            <span class="dashicons dashicons-warning"></span>
                                                            <?php esc_html_e( 'Google ends the connection of an app left in "Testing" after 7 days.', 'turnkey-directories' ); ?>
                                                        </div>
                                                        <p style="margin-top:6px;"><?php esc_html_e( 'When you connect, Google shows "Google hasn\'t verified this app". Click "Advanced" → "Go to [your app name] (unsafe)". It is your own app, so this is safe. Verification is not needed for your own use.', 'turnkey-directories' ); ?></p>
                                                    </div>
                                                </div>

                                                <div class="tkd-mini-step">
                                                    <span class="tkd-mini-step-num">2G</span>
                                                    <div><p><?php esc_html_e( 'Scopes (optional): the plugin requests the scopes it needs at sign-in, so you can skip the "Data Access" tab.', 'turnkey-directories' ); ?></p></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="button" class="tkd-substep-advance" data-next="3">
                                        <span class="dashicons dashicons-yes"></span>
                                        <?php esc_html_e( "Done — Next", 'turnkey-directories' ); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Step 3: Create OAuth Client — 2-column layout -->
                            <div class="tkd-substep-accordion tkd-substep-collapsed" data-substep="3">
                                <div class="tkd-accordion-header">
                                    <span class="tkd-accordion-number">3</span>
                                    <span class="tkd-accordion-title"><?php esc_html_e( 'Create Credentials', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-accordion-status"><?php esc_html_e( 'Pending', 'turnkey-directories' ); ?></span>
                                    <span class="dashicons dashicons-arrow-down-alt2 tkd-accordion-chevron"></span>
                                </div>
                                <div class="tkd-accordion-body">
                                    <div class="tkd-credentials-grid">
                                        <!-- Left: instructions -->
                                        <div class="tkd-credentials-instructions">
                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">3A</span>
                                                <div>
                                                    <p><?php esc_html_e( 'Open Google Auth Platform → "Clients"', 'turnkey-directories' ); ?></p>
                                                    <a href="https://console.cloud.google.com/auth/clients" target="_blank" class="tkd-btn-compact">
                                                        <span class="dashicons dashicons-external"></span>
                                                        <?php esc_html_e( 'Open', 'turnkey-directories' ); ?>
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">3B</span>
                                                <div><p><?php esc_html_e( 'Click "Create client" (or "Credentials" → "Create credentials" → "OAuth client ID")', 'turnkey-directories' ); ?></p></div>
                                            </div>

                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">3C</span>
                                                <div><p><?php esc_html_e( 'Application type:', 'turnkey-directories' ); ?> <strong><?php esc_html_e( 'Web application', 'turnkey-directories' ); ?></strong></p></div>
                                            </div>

                                            <div class="tkd-mini-step tkd-mini-step-highlight">
                                                <span class="tkd-mini-step-num tkd-mini-step-num-warn">3D</span>
                                                <div>
                                                    <p><strong><?php esc_html_e( 'Under "Authorized redirect URIs" click "Add URI" and paste this:', 'turnkey-directories' ); ?></strong></p>
                                                    <div class="tkd-copy-field tkd-redirect-uri-highlight">
                                                        <code><?php echo esc_html( $redirect_uri ); ?></code>
                                                        <button type="button" class="tkd-btn-compact tkd-btn-primary tkd-copy-btn" data-copy="<?php echo esc_attr( $redirect_uri ); ?>">
                                                            <span class="dashicons dashicons-admin-page"></span>
                                                            <?php esc_html_e( 'Copy URI', 'turnkey-directories' ); ?>
                                                        </button>
                                                    </div>
                                                    <div class="tkd-danger-box">
                                                        <span class="dashicons dashicons-warning"></span>
                                                        <span><?php esc_html_e( '"redirect_uri_mismatch"? Copy using button — must match exactly.', 'turnkey-directories' ); ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Right: credentials form -->
                                        <div class="tkd-credentials-form-panel">
                                            <div class="tkd-mini-step">
                                                <span class="tkd-mini-step-num">3E</span>
                                                <div><p><?php esc_html_e( 'Click "Create", then paste credentials below:', 'turnkey-directories' ); ?></p></div>
                                            </div>

                                            <?php
                                            // method="post" + the hidden marker make this a REAL form:
                                            // when the inline AJAX handler is not running (any reason),
                                            // the native submit hits the server-side fallback in
                                            // handle_wizard_actions() and still saves — instead of the
                                            // browser doing a bare reload that stores nothing.
                                            ?>
                                            <form id="tkd-google-credentials-form" class="tkd-credentials-form" method="post" action="<?php echo esc_url( $wizard->get_step_url( 'google', $wizard->get_return_args() ) ); ?>">
                                                <?php wp_nonce_field( 'turnkeydir_wizard_google_creds' ); ?>
                                                <input type="hidden" name="turnkeydir_google_creds_fallback" value="1" />
                                                <?php
                                                // The secret field below renders empty even when a value is
                                                // stored (the decrypted secret must never reach the browser);
                                                // this marker tells the save handlers that a blank submission
                                                // means "keep the stored secret", not "clear it".
                                                $turnkeydir_has_saved_secret = ! $credentials_in_config && '' !== $client_secret;
                                                ?>
                                                <?php if ( $turnkeydir_has_saved_secret ) : ?>
                                                    <input type="hidden" name="client_secret_saved" value="1" />
                                                <?php endif; ?>
                                                <div class="tkd-form-field">
                                                    <label for="turnkeydir_google_client_id">
                                                        <?php esc_html_e( 'Client ID', 'turnkey-directories' ); ?>
                                                        <span class="tkd-required">*</span>
                                                    </label>
                                                    <input
                                                        type="text"
                                                        id="turnkeydir_google_client_id"
                                                        name="client_id"
                                                        value="<?php echo esc_attr( $client_id ); ?>"
                                                        placeholder="<?php echo esc_attr( '123456789.apps.googleusercontent.com' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- example Google Client ID; nothing is loaded from this host. ?>"
                                                        class="widefat"
                                                        <?php echo $credentials_in_config ? 'disabled' : ''; ?>
                                                    />
                                                </div>

                                                <div class="tkd-form-field">
                                                    <label for="turnkeydir_google_client_secret">
                                                        <?php esc_html_e( 'Client Secret', 'turnkey-directories' ); ?>
                                                        <span class="tkd-required">*</span>
                                                    </label>
                                                    <input
                                                        type="text"
                                                        id="turnkeydir_google_client_secret"
                                                        name="client_secret"
                                                        value=""
                                                        autocomplete="off"
                                                        placeholder="<?php echo '' !== $client_secret ? esc_attr__( 'Saved — enter a new value to replace', 'turnkey-directories' ) : 'GOCSPX-xxxxxxxxxxxxx'; ?>"
                                                        class="widefat"
                                                        <?php echo $credentials_in_config ? 'disabled' : ''; ?>
                                                    />
                                                </div>

                                                <?php if ( ! $credentials_in_config ) : ?>
                                                    <div class="tkd-form-actions">
                                                        <button type="submit" class="tkd-btn-compact tkd-btn-primary" id="tkd-save-credentials">
                                                            <span class="dashicons dashicons-yes"></span>
                                                            <?php esc_html_e( 'Save Credentials', 'turnkey-directories' ); ?>
                                                        </button>
                                                        <span class="tkd-security-note">
                                                            <span class="dashicons dashicons-lock"></span>
                                                            <?php esc_html_e( 'Stored securely in your database.', 'turnkey-directories' ); ?>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div><!-- .tkd-accordion-container -->

                        <?php if ( $has_credentials && ! $google_connected ) : ?>
                            <!-- Connect Account -->
                            <div class="tkd-substep-accordion tkd-substep-active" data-substep="connect" style="margin-top: 8px;">
                                <div class="tkd-accordion-header">
                                    <span class="tkd-accordion-number">
                                        <span class="dashicons dashicons-admin-links" style="font-size:14px;width:14px;height:14px;"></span>
                                    </span>
                                    <span class="tkd-accordion-title"><?php esc_html_e( 'Connect Your Google Account', 'turnkey-directories' ); ?></span>
                                    <span class="tkd-accordion-status"><?php esc_html_e( 'Ready', 'turnkey-directories' ); ?></span>
                                    <span class="dashicons dashicons-arrow-down-alt2 tkd-accordion-chevron"></span>
                                </div>
                                <div class="tkd-accordion-body" style="max-height:3000px;padding:12px;overflow:visible;">
                                    <div class="tkd-ready-to-connect">
                                        <button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-connect-google" data-auth-url="<?php echo esc_url( $google_oauth->get_auth_url() ); ?>">
                                            <span class="dashicons dashicons-admin-links"></span>
                                            <?php esc_html_e( 'Connect Google Account', 'turnkey-directories' ); ?>
                                        </button>
                                        <p class="tkd-privacy-note">
                                            <span class="dashicons dashicons-shield"></span>
                                            <?php esc_html_e( 'Read-only access. We cannot modify or delete any data.', 'turnkey-directories' ); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Help Section -->
                        <div class="tkd-help-section">
                            <details>
                                <summary>
                                    <span class="dashicons dashicons-sos"></span>
                                    <?php esc_html_e( 'Need help? Tutorials & FAQs', 'turnkey-directories' ); ?>
                                </summary>
                                <div class="tkd-help-content">
                                    <div class="tkd-help-grid">
                                        <div class="tkd-help-col">
                                            <h4><?php esc_html_e( 'Video & Guides', 'turnkey-directories' ); ?></h4>
                                            <div class="tkd-video-links">
                                                <a href="https://www.youtube.com/watch?v=YW_j5h8_vag" target="_blank" class="tkd-video-link">
                                                    <span class="dashicons dashicons-video-alt3"></span>
                                                    <span><?php esc_html_e( 'Video: How to Enable Google APIs', 'turnkey-directories' ); ?></span>
                                                </a>
                                                <a href="https://turnkeydirectories.com/getting-started/" target="_blank" class="tkd-video-link">
                                                    <span class="dashicons dashicons-media-document"></span>
                                                    <span><?php esc_html_e( 'Written Guide with Screenshots', 'turnkey-directories' ); ?></span>
                                                </a>
                                                <a href="https://support.google.com/googleapi/answer/6158849" target="_blank" class="tkd-video-link">
                                                    <span class="dashicons dashicons-book"></span>
                                                    <span><?php esc_html_e( 'Official Google OAuth Docs', 'turnkey-directories' ); ?></span>
                                                </a>
                                            </div>
                                        </div>
                                        <div class="tkd-help-col">
                                            <h4><?php esc_html_e( 'Common Questions', 'turnkey-directories' ); ?></h4>
                                            <ul class="tkd-faq-list">
                                                <li><strong><?php esc_html_e( 'Need a Google Cloud account?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'No — use your regular Google account, it\'s free.', 'turnkey-directories' ); ?></li>
                                                <li><strong><?php esc_html_e( 'Cost?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Free. These APIs have no charge.', 'turnkey-directories' ); ?></li>
                                                <li><strong><?php esc_html_e( '"Access blocked"?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Your app is still in "Testing". Add your email as a test user (Step 2E) or publish the app (Step 2F).', 'turnkey-directories' ); ?></li>
                                                <li><strong><?php esc_html_e( 'Disconnected after 7 days?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Your app is still in "Testing". Publish it (Step 2F), then reconnect.', 'turnkey-directories' ); ?></li>
                                                <li><strong><?php esc_html_e( '"Google hasn\'t verified this app"?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Normal for your own app. Click "Advanced" → "Go to [your app name] (unsafe)".', 'turnkey-directories' ); ?></li>
                                                <li><strong><?php esc_html_e( 'Made a mistake?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Click "Clear Credentials & Start Over" below.', 'turnkey-directories' ); ?></li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </div>

                    <?php else : ?>
                        <!-- Already has credentials — show connect button -->
                        <div class="tkd-ready-to-connect">
                            <?php if ( '' === $google_ended_message ) : ?>
                                <div class="tkd-wizard-success" style="margin-bottom:8px;">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <p><?php esc_html_e( 'Credentials configured! Connect your Google account.', 'turnkey-directories' ); ?></p>
                                </div>
                            <?php endif; ?>

                            <div class="tkd-wizard-warning" style="margin-bottom:8px;">
                                <span class="dashicons dashicons-warning"></span>
                                <div>
                                    <p><strong><?php esc_html_e( 'Publish your Google Cloud app.', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Google ends the connection of an app left in "Testing" after 7 days. On the Audience page, click "Publish app" → Confirm.', 'turnkey-directories' ); ?></p>
                                    <p style="margin-top:6px;"><strong><?php esc_html_e( '"Access blocked"?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'The app is still in "Testing". Publish it, or add your email as a test user for now:', 'turnkey-directories' ); ?></p>
                                    <div class="tkd-copy-field">
                                        <code><?php echo esc_html( wp_get_current_user()->user_email ); ?></code>
                                        <button type="button" class="tkd-btn-compact tkd-copy-btn" data-copy="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
                                            <span class="dashicons dashicons-admin-page"></span>
                                            <?php esc_html_e( 'Copy', 'turnkey-directories' ); ?>
                                        </button>
                                    </div>
                                    <p style="margin-top:6px;"><strong><?php esc_html_e( '"Google hasn\'t verified this app"?', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Normal for your own app. Click "Advanced" → "Go to [your app name] (unsafe)".', 'turnkey-directories' ); ?></p>
                                    <a href="<?php echo esc_url( $audience_url ); ?>" target="_blank" rel="noopener noreferrer" class="tkd-btn-compact" style="margin-top:4px;">
                                        <span class="dashicons dashicons-external"></span>
                                        <?php esc_html_e( 'Open Audience page', 'turnkey-directories' ); ?>
                                    </a>
                                </div>
                            </div>

                            <div class="tkd-connect-action">
                                <button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-connect-google" data-auth-url="<?php echo esc_url( $google_oauth->get_auth_url() ); ?>">
                                    <span class="dashicons dashicons-admin-links"></span>
                                    <?php esc_html_e( 'Connect Google Account', 'turnkey-directories' ); ?>
                                </button>
                            </div>

                            <p class="tkd-privacy-note">
                                <span class="dashicons dashicons-shield"></span>
                                <?php esc_html_e( 'Read-only access. Your data stays private.', 'turnkey-directories' ); ?>
                            </p>

                            <?php if ( ! $credentials_in_config ) : ?>
                                <div class="tkd-reset-section">
                                    <details>
                                        <summary class="tkd-reset-toggle">
                                            <span class="dashicons dashicons-warning"></span>
                                            <?php esc_html_e( 'Reset credentials', 'turnkey-directories' ); ?>
                                        </summary>
                                        <div class="tkd-reset-content">
                                            <button type="button" class="tkd-btn-compact" id="tkd-clear-google-credentials">
                                                <span class="dashicons dashicons-trash"></span>
                                                <?php esc_html_e( 'Clear Credentials & Start Over', 'turnkey-directories' ); ?>
                                            </button>
                                        </div>
                                    </details>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endif; ?>

            <div class="tkd-wizard-navigation">
                <?php if ( '' !== $prev_url ) : ?>
                    <a href="<?php echo esc_url( $prev_url ); ?>" class="tkd-btn-compact">
                        <?php esc_html_e( '← Previous', 'turnkey-directories' ); ?>
                    </a>
                <?php else : ?>
                    <span></span>
                <?php endif; ?>

                <div class="tkd-nav-right">
                    <?php if ( $from_dashboard ) : ?>
                        <a href="<?php echo esc_url( $next_url ); ?>" class="tkd-btn-compact tkd-btn-primary">
                            <?php esc_html_e( 'Back to dashboard', 'turnkey-directories' ); ?>
                        </a>
                    <?php else : ?>
                        <a href="<?php echo esc_url( $next_url ); ?>" class="tkd-btn-compact tkd-wizard-skip-step">
                            <?php esc_html_e( 'Skip This Step', 'turnkey-directories' ); ?>
                        </a>

                        <?php if ( $google_connected ) : ?>
                            <a href="<?php echo esc_url( $next_url ); ?>" class="tkd-btn-compact tkd-btn-primary">
                                <?php esc_html_e( 'Continue →', 'turnkey-directories' ); ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// wp.org Plugin Check (NoInlineStyles): the wide-wizard / API-card / consent /
// credentials CSS that used to live in an inline style here now ships in
// admin/css/turnkeydir-admin-extracted.css, enqueued on all TurnkeyDir admin pages by
// TURNKEYDIR_Admin::enqueue_styles().
?>

<?php
wp_enqueue_script( 'turnkeydir-wizard-google', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-wizard-google.js', array( 'jquery' ), turnkeydir_asset_version( 'admin/js/turnkeydir-wizard-google.js' ), true );
wp_add_inline_script( 'turnkeydir-wizard-google', 'window.turnkeydirWizardGoogle = ' . wp_json_encode( array(
    'copied'            => __( 'Copied!', 'turnkey-directories' ),
    'manualCopy'        => __( 'Please manually copy: ', 'turnkey-directories' ),
    'enterBoth'         => __( 'Please enter both Client ID and Client Secret.', 'turnkey-directories' ),
    'clientIdSuffix'    => __( 'Client ID should end with .apps.googleusercontent.com', 'turnkey-directories' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Google Client ID format hint; nothing is loaded from this host.
    'saving'            => __( 'Saving...', 'turnkey-directories' ),
    'credSaved'         => __( 'Credentials saved! The page will reload.', 'turnkey-directories' ),
    'errorPrefix'       => __( 'Error: ', 'turnkey-directories' ),
    'failedSave'        => __( 'Failed to save.', 'turnkey-directories' ),
    'networkRetry'      => __( 'Network error. Please try again.', 'turnkey-directories' ),
    'oauthUrlMissing'   => __( 'Google OAuth URL not available. Please save credentials first.', 'turnkey-directories' ),
    'popupBlocked'      => __( 'Popup was blocked! Please allow popups for this site.', 'turnkey-directories' ),
    'waitingAuth'       => __( 'Waiting for authorization...', 'turnkey-directories' ),
    'confirmDisconnect' => __( 'Are you sure you want to disconnect your Google account?', 'turnkey-directories' ),
    'disconnecting'     => __( 'Disconnecting...', 'turnkey-directories' ),
    'failedDisconnect'  => __( 'Failed to disconnect.', 'turnkey-directories' ),
    'networkError'      => __( 'Network error.', 'turnkey-directories' ),
    'confirmClear'      => __( 'This will delete your saved credentials. Continue?', 'turnkey-directories' ),
    'clearing'          => __( 'Clearing...', 'turnkey-directories' ),
    'credCleared'       => __( 'Credentials cleared! Page will reload.', 'turnkey-directories' ),
    'failed'            => __( 'Failed.', 'turnkey-directories' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>
