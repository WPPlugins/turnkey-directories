<?php
/**
 * Wizard Step 4: Data Import
 *
 * The wizard offers manual listing creation; add-ons can inject additional
 * import-source cards through the action hooks below.
 *
 * @package TurnKey_Directories
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.


$wizard = new TURNKEYDIR_Installation_Wizard();
// The wizard controller validates and persists the current step before
// rendering this partial (see TURNKEYDIR_Installation_Wizard), so read it from there.
$current_step = min( max( 1, (int) get_option( 'turnkeydir_wizard_step', 4 ) ), $wizard->get_total_steps() );
$progress = $wizard->get_progress();

// Add-ons can report an import job in progress via these filters; when one is
// active the import-source option cards below are hidden for that render.
$turnkeydir_scrape_in_progress = (bool) apply_filters( 'turnkeydir_wizard_scrape_in_progress', false );
$turnkeydir_csv_import_active  = (bool) apply_filters( 'turnkeydir_wizard_csv_import_active_upload', false );
?>
<div class="tkd-wizard-wrap">
    <div class="tkd-wizard-header">
        <h1><?php echo esc_html( $wizard->get_step_title( $current_step ) ); ?></h1>
        <p class="tkd-wizard-subtitle"><?php esc_html_e( 'Choose how you want to populate your directory with business listings.', 'turnkey-directories' ); ?></p>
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
            
            <?php do_action( 'turnkeydir_wizard_scrape_job_status' ); ?>

            <?php if ( ! $turnkeydir_scrape_in_progress && ! $turnkeydir_csv_import_active ) : ?>
                <!-- Import Options -->
                <h2><?php esc_html_e( 'Add Your Listings', 'turnkey-directories' ); ?></h2>
                <p><?php esc_html_e( 'Get started by adding your first business listing:', 'turnkey-directories' ); ?></p>

                <div class="tkd-import-options">
                    <!-- Manual create (Free) -->
                    <div class="tkd-import-option" data-option="manual">
                        <div class="tkd-option-icon">
                            <span class="dashicons dashicons-plus-alt2"></span>
                        </div>
                        <h3><?php esc_html_e( 'Add a Listing Manually', 'turnkey-directories' ); ?></h3>
                        <p><?php esc_html_e( 'Create a business listing one at a time with a simple form.', 'turnkey-directories' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-add-listing' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            <?php esc_html_e( 'Add your first listing manually', 'turnkey-directories' ); ?>
                        </a>
                    </div>

                    <?php
                    // Extension points: add-ons inject additional import-source
                    // cards here. Renders nothing when no add-on is hooked.
                    do_action( 'turnkeydir_wizard_csv_import_option_card' );
                    do_action( 'turnkeydir_wizard_scrape_option_card' );
                    ?>
                </div>
            <?php endif; ?>

            <div class="tkd-wizard-info" style="margin-top: 20px;">
                <p><strong><?php esc_html_e( 'Note:', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'You can add more listings at any time, and re-run this wizard from the Setup Wizard tab on the dashboard.', 'turnkey-directories' ); ?></p>
            </div>

            <div class="tkd-wizard-navigation">
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=turnkeydir-wizard&step=' . ( $current_step - 1 ) ), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-btn-compact">
                    <?php esc_html_e( '← Previous', 'turnkey-directories' ); ?>
                </a>

                <div class="tkd-nav-right">
                    <button type="button" class="tkd-btn-compact tkd-wizard-skip-step">
                        <?php esc_html_e( 'Skip This Step', 'turnkey-directories' ); ?>
                    </button>

                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=turnkeydir-wizard&step=' . ( $current_step + 1 ) ), 'turnkeydir_wizard_step' ) ); ?>" class="tkd-btn-compact tkd-btn-primary tkd-wizard-next" style="display: none;">
                        <?php esc_html_e( 'Continue →', 'turnkey-directories' ); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php do_action( 'turnkeydir_wizard_scrape_modal' ); ?>

