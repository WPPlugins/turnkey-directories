<?php
/**
 * Setup Wizard Tab
 * Shows the three setup sections (Google, Mapillary, Listings) with their
 * state; each opens on its own and comes back here when saved.
 *
 * @package TurnKey_Directories
 * @since 2.0.0
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from admin-tabs.php inside TURNKEYDIR_Admin::render_dashboard() — method scope, not global.

$setup_wizard     = TURNKEYDIR_Installation_Wizard::instance();
$wizard_completed = (bool) get_option( 'turnkeydir_wizard_completed', false );
$resume_slug      = $setup_wizard->get_resume_slug();
$resume_url       = $setup_wizard->get_step_url( $resume_slug );
?>
<div class="tkd-setup-wizard-tab">
    <div class="tkd-tab-header tkd-setup-header">
        <div>
            <h2 class="tkd-setup-title"><?php esc_html_e( 'Setup Wizard', 'turnkey-directories' ); ?></h2>
            <p class="tkd-tab-description tkd-setup-desc"><?php esc_html_e( 'Connect your services and add your listings. Open any part on its own.', 'turnkey-directories' ); ?></p>
        </div>
        <?php if ( $wizard_completed ) : ?>
            <span class="tkd-setup-status is-complete">
                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                <?php esc_html_e( 'Setup complete', 'turnkey-directories' ); ?>
            </span>
        <?php else : ?>
            <span class="tkd-setup-status is-incomplete">
                <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                <?php esc_html_e( 'Setup not finished', 'turnkey-directories' ); ?>
            </span>
        <?php endif; ?>
    </div>

    <?php
    $turnkeydir_section_cards = $setup_wizard->get_sections();
    include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/wizard-section-cards.php';
    ?>

    <div class="tkd-setup-footer">
        <?php if ( ! $wizard_completed ) : ?>
            <a href="<?php echo esc_url( $resume_url ); ?>" class="tkd-btn-compact tkd-btn-primary">
                <span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
                <?php esc_html_e( 'Continue setup', 'turnkey-directories' ); ?>
            </a>
        <?php endif; ?>
        <button type="button" id="tkd-restart-wizard" class="tkd-btn-compact">
            <span class="dashicons dashicons-update" aria-hidden="true"></span>
            <?php esc_html_e( 'Run full setup again', 'turnkey-directories' ); ?>
        </button>
        <p class="tkd-setup-footer-note"><?php esc_html_e( 'Running the full setup again keeps your Google connection, Mapillary key, listings and scrape results.', 'turnkey-directories' ); ?></p>
    </div>
</div>

<?php
// wp.org Plugin Check (NoInlineStyles): this tab's CSS (and the spinner the
// script below used to inject) ships in admin/css/turnkeydir-admin-extracted.css,
// enqueued on all TurnkeyDir admin pages by TURNKEYDIR_Admin::enqueue_styles().
?>

<?php
wp_enqueue_script( 'turnkeydir-setup-wizard-tab', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-setup-wizard-tab.js', array( 'jquery' ), turnkeydir_asset_version( 'admin/js/turnkeydir-setup-wizard-tab.js' ), true );
wp_add_inline_script( 'turnkeydir-setup-wizard-tab', 'window.turnkeydirSetupWizardTab = ' . wp_json_encode( array(
	'confirmRestart' => __( 'Start again from the first step? Your Google connection, Mapillary key, listings and scrape results are kept.', 'turnkey-directories' ),
	'resetting'      => __( 'Resetting...', 'turnkey-directories' ),
	'nonce'          => wp_create_nonce( 'turnkeydir_restart_wizard' ),
	// JS redirect target (built with add_query_arg, so no HTML entities).
	'redirectUrl'    => $setup_wizard->get_step_url( 'welcome' ),
	'failedReset'    => __( 'Failed to reset wizard.', 'turnkey-directories' ),
	'networkError'   => __( 'Network error. Please try again.', 'turnkey-directories' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>
