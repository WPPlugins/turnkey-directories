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


// $wizard / $current_step are set by render_wizard_page() (the step being
// shown, not the saved resume point).
if ( ! isset( $wizard ) || ! ( $wizard instanceof TURNKEYDIR_Installation_Wizard ) ) {
    $wizard = TURNKEYDIR_Installation_Wizard::instance();
}
$current_step   = $wizard->get_current_step();
$progress       = $wizard->get_progress();
$prev_url       = $wizard->prev_url();
// "Finish setup →" skips the add-on sub-steps (e.g. column mapping), which
// only open from an import card with a file ready.
$finish_url     = $wizard->next_url();
$from_dashboard = $wizard->is_return_dashboard();

// The manual card opens Add Listing in wizard mode: its breadcrumb and Cancel
// come back here, and a saved listing offers "Continue setup".
$add_listing_args = array( 'page' => 'turnkeydir-add-listing', 'from' => 'wizard' );
if ( $from_dashboard ) {
    $add_listing_args['return'] = 'dashboard';
}
$add_listing_url = add_query_arg( $add_listing_args, admin_url( 'admin.php' ) );

// Add-ons can report an import job in progress via these filters; when one is
// active the import-source option cards below are hidden for that render.
$turnkeydir_scrape_in_progress = (bool) apply_filters( 'turnkeydir_wizard_scrape_in_progress', false );
$turnkeydir_csv_import_active  = (bool) apply_filters( 'turnkeydir_wizard_csv_import_active_upload', false );
$turnkeydir_has_bulk_cards     = has_action( 'turnkeydir_wizard_csv_import_option_card' ) || has_action( 'turnkeydir_wizard_scrape_option_card' );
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

                <?php if ( $turnkeydir_has_bulk_cards ) : ?>
                    <noscript>
                        <div class="tkd-wizard-warning">
                            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                            <p><?php esc_html_e( 'Bulk import needs JavaScript. Turn it on in your browser, or add listings one at a time below.', 'turnkey-directories' ); ?></p>
                        </div>
                    </noscript>
                <?php endif; ?>

                <div class="tkd-import-options">
                    <!-- Manual create (Free) -->
                    <div class="tkd-import-option" data-option="manual">
                        <div class="tkd-option-icon">
                            <span class="dashicons dashicons-plus-alt2"></span>
                        </div>
                        <h3><?php esc_html_e( 'Add a Listing Manually', 'turnkey-directories' ); ?></h3>
                        <p><?php esc_html_e( 'Create a business listing one at a time with a simple form.', 'turnkey-directories' ); ?></p>
                        <a href="<?php echo esc_url( $add_listing_url ); ?>" class="tkd-btn-compact tkd-btn-primary">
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

            <div class="tkd-wizard-info tkd-wizard-data-note">
                <p><strong><?php esc_html_e( 'Note:', 'turnkey-directories' ); ?></strong> <?php esc_html_e( 'You can add more listings at any time, and re-run this wizard from the Setup Wizard tab on the dashboard.', 'turnkey-directories' ); ?></p>
            </div>

            <div class="tkd-wizard-navigation">
                <?php if ( '' !== $prev_url ) : ?>
                    <a href="<?php echo esc_url( $prev_url ); ?>" class="tkd-btn-compact">
                        <?php esc_html_e( '← Previous', 'turnkey-directories' ); ?>
                    </a>
                <?php else : ?>
                    <span></span>
                <?php endif; ?>

                <div class="tkd-nav-right">
                    <a href="<?php echo esc_url( $finish_url ); ?>" class="tkd-btn-compact tkd-wizard-finish">
                        <?php echo $from_dashboard ? esc_html__( 'Back to dashboard', 'turnkey-directories' ) : esc_html__( 'Finish setup →', 'turnkey-directories' ); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php do_action( 'turnkeydir_wizard_scrape_modal' ); ?>

