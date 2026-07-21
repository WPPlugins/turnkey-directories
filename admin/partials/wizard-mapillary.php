<?php
/**
 * Wizard Step 3: Mapillary Setup — compact single card
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.



$wizard            = new TURNKEYDIR_Installation_Wizard();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$current_step      = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 3;
$current_step      = min( max( 1, $current_step ), $wizard->get_total_steps() );
$progress          = $wizard->get_progress();
$mapillary_token   = turnkeydir_get_secret( 'turnkeydir_mapillary_client_token', '' );
$is_configured     = ! empty( $mapillary_token );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$from_google_oauth = isset( $_GET['oauth'] ) && 'success' === $_GET['oauth'];
?>
<div class="tkd-wizard-wrap">
    <div class="tkd-wizard-header">
        <h1><?php echo esc_html( $wizard->get_step_title( $current_step ) ); ?></h1>
        <p class="tkd-wizard-subtitle"><?php esc_html_e( 'Free street view images for your listings', 'turnkey-directories' ); ?></p>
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

            <?php if ( $from_google_oauth ) : ?>
                <div class="tkd-wizard-success">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <p><strong><?php esc_html_e( 'Google connected!', 'turnkey-directories' ); ?></strong> <?php esc_html_e( "Now let's set up Mapillary.", 'turnkey-directories' ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( $is_configured ) : ?>
                <div class="tkd-wizard-success">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <p><strong><?php esc_html_e( 'Mapillary is configured!', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'Street view images will be added automatically.', 'turnkey-directories' ); ?></p>
                </div>
            <?php endif; ?>

            <!-- Two-column layout: instructions left, form right -->
            <div class="tkd-mapillary-layout">
                <div class="tkd-mapillary-instructions">
                    <h2><?php esc_html_e( 'Get Your Free API Key', 'turnkey-directories' ); ?></h2>
                    <p class="tkd-muted"><?php esc_html_e( 'Mapillary provides free street-level images for your listings.', 'turnkey-directories' ); ?></p>

                    <ol class="tkd-compact-steps">
                        <li>
                            <a href="https://www.mapillary.com/dashboard/developers" target="_blank" rel="noopener noreferrer" class="tkd-btn-compact">
                                <?php esc_html_e( 'Open Mapillary Dashboard', 'turnkey-directories' ); ?>
                                <span class="dashicons dashicons-external" style="font-size:12px;width:12px;height:12px;vertical-align:text-bottom;margin-left:2px;"></span>
                            </a>
                            <span class="tkd-step-hint"><?php esc_html_e( 'Free sign-up, 30 seconds', 'turnkey-directories' ); ?></span>
                        </li>
                        <li><?php esc_html_e( 'Sign up or log in to your account', 'turnkey-directories' ); ?></li>
                        <li><?php esc_html_e( 'Create a new application (any name)', 'turnkey-directories' ); ?></li>
                        <li><?php esc_html_e( 'Copy your Client Token:', 'turnkey-directories' ); ?> <code style="font-size:11px;">MLY|123...|abc...</code></li>
                    </ol>
                </div>

                <div class="tkd-mapillary-form-card">
                    <form id="tkd-mapillary-form" class="tkd-wizard-form">
                        <div class="tkd-form-field">
                            <label for="mapillary_api_key"><?php esc_html_e( 'Mapillary Client Token', 'turnkey-directories' ); ?></label>
                            <?php
                            // The stored token is a secret, so the field renders
                            // empty; a blank save keeps the saved token
                            // (process_step_data() only overwrites on a
                            // non-empty submission).
                            ?>
                            <input
                                type="text"
                                id="mapillary_api_key"
                                name="mapillary_api_key"
                                value=""
                                placeholder="<?php echo $is_configured ? esc_attr__( 'Saved — enter a new value to replace', 'turnkey-directories' ) : 'MLY|...'; ?>"
                                class="regular-text"
                                autocomplete="off"
                                style="max-width:100%;"
                            />
                            <p class="description"><?php esc_html_e( 'Starts with "MLY|"', 'turnkey-directories' ); ?></p>
                        </div>

                        <div class="tkd-wizard-actions" style="border-top:none;margin-top:8px;padding-top:0;">
                            <button type="button" class="tkd-btn-compact tkd-btn-primary tkd-wizard-save-step" data-step="<?php echo esc_attr( $current_step ); ?>">
                                <span class="dashicons dashicons-yes"></span>
                                <?php echo $is_configured ? esc_html__( 'Update & Continue', 'turnkey-directories' ) : esc_html__( 'Save & Continue', 'turnkey-directories' ); ?>
                            </button>
                            <button type="button" class="tkd-btn-compact tkd-wizard-skip-step">
                                <?php esc_html_e( 'Skip', 'turnkey-directories' ); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="tkd-wizard-navigation">
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=turnkeydir-wizard&step=' . ( $current_step - 1 ) ), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-btn-compact">
                    <?php esc_html_e( '← Previous', 'turnkey-directories' ); ?>
                </a>
            </div>
        </div>
    </div>
</div>
<?php
// wp.org Plugin Check (NoInlineStyles): the .tkd-mapillary-* CSS that used to
// live in an inline style here now ships in admin/css/turnkeydir-admin-extracted.css,
// enqueued on all TurnkeyDir admin pages by TURNKEYDIR_Admin::enqueue_styles().
?>
