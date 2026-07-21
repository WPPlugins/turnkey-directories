<?php
/**
 * Wizard Step 1: Welcome — compact above-fold layout
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.



$wizard       = new TURNKEYDIR_Installation_Wizard();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$current_step = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1;
$current_step = min( max( 1, $current_step ), $wizard->get_total_steps() );
$progress     = $wizard->get_progress();
?>
<div class="tkd-wizard-wrap">
    <div class="tkd-wizard-header">
        <h1><?php echo esc_html( $wizard->get_step_title( $current_step ) ); ?></h1>
        <p class="tkd-wizard-subtitle"><?php esc_html_e( "Let's get your business directory up and running in just a few steps.", 'turnkey-directories' ); ?></p>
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
            <h2><?php esc_html_e( 'Welcome!', 'turnkey-directories' ); ?></h2>
            <p><?php esc_html_e( 'This wizard will configure your directory in a few minutes:', 'turnkey-directories' ); ?></p>

            <ul class="tkd-wizard-features">
                <li>
                    <span class="dashicons dashicons-admin-links"></span>
                    <div>
                        <strong><?php esc_html_e( 'Google Integration', 'turnkey-directories' ); ?></strong>
                        <p><?php esc_html_e( 'Search Console & Analytics', 'turnkey-directories' ); ?></p>
                    </div>
                </li>
                <li>
                    <span class="dashicons dashicons-camera"></span>
                    <div>
                        <strong><?php esc_html_e( 'Mapillary Setup', 'turnkey-directories' ); ?></strong>
                        <p><?php esc_html_e( 'Free street view images', 'turnkey-directories' ); ?></p>
                    </div>
                </li>
                <li>
                    <span class="dashicons dashicons-upload"></span>
                    <div>
                        <strong><?php esc_html_e( 'Add Your Listings', 'turnkey-directories' ); ?></strong>
                        <p><?php esc_html_e( 'Add your first listings manually; add-ons can import in bulk', 'turnkey-directories' ); ?></p>
                    </div>
                </li>
                <li>
                    <span class="dashicons dashicons-networking"></span>
                    <div>
                        <strong><?php esc_html_e( 'Sitemap Generation', 'turnkey-directories' ); ?></strong>
                        <p><?php esc_html_e( 'Auto-generate for search engines', 'turnkey-directories' ); ?></p>
                    </div>
                </li>
            </ul>

            <div class="tkd-wizard-actions">
                <button type="button" class="tkd-btn-compact tkd-btn-primary tkd-wizard-next">
                    <?php esc_html_e( 'Get Started', 'turnkey-directories' ); ?>
                </button>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=turnkeydir-wizard&skip=1' ), 'turnkeydir_skip_wizard' ) ); ?>" class="tkd-btn-compact">
                    <?php esc_html_e( 'Skip Setup', 'turnkey-directories' ); ?>
                </a>
            </div>
        </div>
    </div>
</div>
