<?php
/**
 * Setup Wizard Tab
 * Shows wizard status and provides access to standalone wizard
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


// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

// Check if wizard is completed
$wizard_completed = get_option('turnkeydir_wizard_completed', false);
$wizard_step = get_option('turnkeydir_wizard_step', 1);
$turnkeydir_wizard_total = ( new TURNKEYDIR_Installation_Wizard() )->get_total_steps();

// Get current configuration status
$google_oauth = new TURNKEYDIR_Google_OAuth();
$google_connected = $google_oauth->is_connected();
$google_email = $google_oauth->get_connected_email();
$mapillary_enabled = !empty(turnkeydir_get_secret('turnkeydir_mapillary_client_token', ''));

global $wpdb;
$table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
$listing_count = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
?>
<div class="tkd-setup-wizard-tab">
    <div class="tkd-tab-header" style="max-width:900px;margin:0 auto;">
        <h2 style="font-size:20px;font-family:'Montserrat',sans-serif;font-weight:700;color:#1d2327;margin:0 0 4px;"><?php esc_html_e('Setup Wizard', 'turnkey-directories'); ?></h2>
        <p class="tkd-tab-description" style="color:#646970;font-size:13px;margin:0;"><?php esc_html_e('Configure your directory and connect all necessary services.', 'turnkey-directories'); ?></p>
    </div>

    <?php if ($wizard_completed): ?>
        <!-- Wizard Completed - Show Status -->
        <div class="tkd-wizard-completed-card">
            <div class="tkd-status-header">
                <div class="tkd-status-icon success">
                    <span class="dashicons dashicons-yes-alt"></span>
                </div>
                <div>
                    <h3><?php esc_html_e('Setup Wizard Completed', 'turnkey-directories'); ?></h3>
                    <p><?php esc_html_e('Your directory has been configured and is ready to use.', 'turnkey-directories'); ?></p>
                </div>
            </div>

            <div class="tkd-config-status">
                <h4><?php esc_html_e('Current Configuration:', 'turnkey-directories'); ?></h4>
                
                <div class="tkd-status-grid">
                    <!-- Google Integration Status -->
                    <div class="tkd-status-item <?php echo $google_connected ? 'connected' : 'not-connected'; ?>">
                        <div class="tkd-status-icon-small">
                            <span class="dashicons <?php echo $google_connected ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                        </div>
                        <div class="tkd-status-details">
                            <strong><?php esc_html_e('Google Integration', 'turnkey-directories'); ?></strong>
                            <?php if ($google_connected && $google_email): ?>
                                <span class="tkd-status-value connected"><?php echo esc_html($google_email); ?></span>
                            <?php else: ?>
                                <span class="tkd-status-value"><?php esc_html_e('Not connected', 'turnkey-directories'); ?></span>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=turnkeydir-wizard&step=2'), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-status-action">
                                    <?php esc_html_e('Connect Now', 'turnkey-directories'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Mapillary Status -->
                    <div class="tkd-status-item <?php echo $mapillary_enabled ? 'connected' : 'not-connected'; ?>">
                        <div class="tkd-status-icon-small">
                            <span class="dashicons <?php echo $mapillary_enabled ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                        </div>
                        <div class="tkd-status-details">
                            <strong><?php esc_html_e('Mapillary Images', 'turnkey-directories'); ?></strong>
                            <span class="tkd-status-value <?php echo $mapillary_enabled ? 'connected' : ''; ?>">
                                <?php echo $mapillary_enabled ? esc_html__('Enabled', 'turnkey-directories') : esc_html__('Not configured', 'turnkey-directories'); ?>
                            </span>
                            <?php if (!$mapillary_enabled): ?>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=turnkeydir-wizard&step=3'), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-status-action">
                                    <?php esc_html_e('Configure', 'turnkey-directories'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>


                    <!-- Business Listings Status -->
                    <div class="tkd-status-item <?php echo $listing_count > 0 ? 'connected' : 'not-connected'; ?>">
                        <div class="tkd-status-icon-small">
                            <span class="dashicons <?php echo $listing_count > 0 ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                        </div>
                        <div class="tkd-status-details">
                            <strong><?php esc_html_e('Business Listings', 'turnkey-directories'); ?></strong>
                            <span class="tkd-status-value <?php echo $listing_count > 0 ? 'connected' : ''; ?>">
                                <?php echo esc_html( number_format($listing_count) ); ?> <?php esc_html_e('listings', 'turnkey-directories'); ?>
                            </span>
                            <?php if ($listing_count == 0): ?>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=turnkeydir-wizard&step=4'), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-status-action">
                                    <?php esc_html_e('Add Listings', 'turnkey-directories'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tkd-wizard-actions">
                <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=turnkeydir-wizard&step=1'), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e('Open Setup Wizard', 'turnkey-directories'); ?>
                </a>
                <button type="button" id="tkd-restart-wizard" class="tkd-btn-compact">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e('Restart Wizard', 'turnkey-directories'); ?>
                </button>
            </div>
        </div>

    <?php else: ?>
        <!-- Wizard Not Completed - Show CTA -->
        <div class="tkd-wizard-cta-card">
            <div class="tkd-cta-icon">
                <span class="dashicons dashicons-admin-tools"></span>
            </div>
            
            <h3><?php esc_html_e('Get Started with Setup Wizard', 'turnkey-directories'); ?></h3>
            <p><?php esc_html_e('The setup wizard will guide you through configuring your business directory in just a few steps.', 'turnkey-directories'); ?></p>

            <div class="tkd-wizard-steps-preview">
                <div class="tkd-step-preview">
                    <span class="dashicons dashicons-admin-links"></span>
                    <strong><?php esc_html_e('Google Integration', 'turnkey-directories'); ?></strong>
                    <span><?php esc_html_e('Connect Search Console & Analytics', 'turnkey-directories'); ?></span>
                </div>
                <div class="tkd-step-preview">
                    <span class="dashicons dashicons-camera"></span>
                    <strong><?php esc_html_e('Mapillary Setup', 'turnkey-directories'); ?></strong>
                    <span><?php esc_html_e('Free street view images', 'turnkey-directories'); ?></span>
                </div>
                <div class="tkd-step-preview">
                    <span class="dashicons dashicons-database-import"></span>
                    <strong><?php esc_html_e('Add Listings', 'turnkey-directories'); ?></strong>
                    <span><?php esc_html_e('Add your first business listings', 'turnkey-directories'); ?></span>
                </div>
            </div>

            <div class="tkd-wizard-progress-info">
                <p>
                    <span class="dashicons dashicons-info"></span>
                    <?php /* translators: %1$d: current step, %2$d: total steps */ ?>
                    <?php printf( esc_html__('Current progress: Step %1$d of %2$d', 'turnkey-directories'),
                        (int) min( max(1, $wizard_step), $turnkeydir_wizard_total ),
                        (int) $turnkeydir_wizard_total
                    ); ?>
                </p>
            </div>

            <div class="tkd-wizard-actions">
                <a href="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=turnkeydir-wizard&step=' . max(1, $wizard_step)), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php echo $wizard_step > 1 ? esc_html__('Continue Setup Wizard', 'turnkey-directories') : esc_html__('Start Setup Wizard', 'turnkey-directories'); ?>
                </a>
                <button type="button" class="tkd-btn-compact" id="tkd-reset-wizard">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e('Start from Beginning', 'turnkey-directories'); ?>
                </button>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
// wp.org Plugin Check (NoInlineStyles): the .tkd-setup-wizard / .tkd-status / .tkd-cta
// CSS that used to live in an inline style here now ships in
// admin/css/turnkeydir-admin-extracted.css, enqueued on all TurnkeyDir admin pages by
// TURNKEYDIR_Admin::enqueue_styles().
?>

<?php
wp_enqueue_script( 'turnkeydir-setup-wizard-tab', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-setup-wizard-tab.js', array( 'jquery' ), TURNKEYDIR_VERSION, true );
wp_add_inline_script( 'turnkeydir-setup-wizard-tab', 'window.turnkeydirSetupWizardTab = ' . wp_json_encode( array(
	'confirmRestart' => esc_html__( 'This will clear all wizard progress and saved credentials (Google, etc.) and start fresh. Continue?', 'turnkey-directories' ),
	'resetting'      => esc_html__( 'Resetting...', 'turnkey-directories' ),
	'nonce'          => wp_create_nonce( 'turnkeydir_nonce' ),
	// JS redirect target — build the nonce with add_query_arg (wp_nonce_url
	// HTML-entity-encodes the ampersands, which breaks location.href).
	'redirectUrl'    => add_query_arg( '_wpnonce', wp_create_nonce( 'turnkeydir_wizard_step' ), admin_url( 'admin.php?page=turnkeydir-wizard&step=1' ) ),
	'failedReset'    => esc_html__( 'Failed to reset wizard.', 'turnkey-directories' ),
	'networkError'   => esc_html__( 'Network error. Please try again.', 'turnkey-directories' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>
