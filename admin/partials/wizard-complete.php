<?php
/**
 * Wizard final step: Complete
 * Celebration page with brand-styled summary cards
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.


// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

$wizard       = new TURNKEYDIR_Installation_Wizard();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$current_step = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : $wizard->get_total_steps();
$current_step = min( max( 1, $current_step ), $wizard->get_total_steps() );
$progress     = 100;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$just_imported  = isset( $_GET['imported'] ) && '1' === $_GET['imported'];
$import_summary = get_option( 'turnkeydir_last_import_summary', array() );

update_option( 'turnkeydir_wizard_completed', true );

$google_oauth     = new TURNKEYDIR_Google_OAuth();
$google_connected = $google_oauth->is_connected();
$mapillary_enabled = ! empty( turnkeydir_get_secret( 'turnkeydir_mapillary_client_token', '' ) );
$listings_count   = 0;

global $wpdb;
$table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) === $table_name ) {
    $listings_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );
}

// Public-facing directory URL: the generated niche page (e.g. /roofing-contractor/),
// falling back to the site home if no niche page has been created yet.
$niche_info         = class_exists( 'TURNKEYDIR_Niche_Page_Manager' ) ? TURNKEYDIR_Niche_Page_Manager::get_current_niche_info() : array();
$view_directory_url = ! empty( $niche_info['page_url'] ) ? $niche_info['page_url'] : home_url( '/' );
?>
<div class="tkd-wizard-wrap">
    <div class="tkd-wizard-header">
        <h1><?php echo esc_html( $wizard->get_step_title( $current_step ) ); ?></h1>
        <p class="tkd-wizard-subtitle"><?php esc_html_e( 'Congratulations! Your directory is ready to use.', 'turnkey-directories' ); ?></p>
    </div>

    <div class="tkd-wizard-progress">
        <div class="tkd-progress-bar">
            <div class="tkd-progress-fill" style="width: 100%"></div>
        </div>
        <?php /* translators: %d, %d: dynamic value */ ?>
        <div class="tkd-progress-text"><?php echo esc_html( sprintf( esc_html__( 'Step %1$d of %2$d', 'turnkey-directories' ), $current_step, $wizard->get_total_steps() ) ); ?></div>
    </div>

    <div class="tkd-wizard-content">
        <div class="tkd-wizard-step-content tkd-wizard-complete">

            <!-- Celebration icon -->
            <div class="tkd-celebration-wrapper tkd-animate-in">
                <div class="tkd-complete-icon">
                    <span class="dashicons dashicons-yes-alt"></span>
                </div>
            </div>

            <h2><?php esc_html_e( "You're All Set!", 'turnkey-directories' ); ?></h2>

            <?php if ( $just_imported && ! empty( $import_summary ) ) : ?>
                <div class="tkd-wizard-success" style="margin: 20px auto; max-width: 400px;">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <div>
                        <p><strong><?php esc_html_e( 'Import Successful!', 'turnkey-directories' ); ?></strong></p>
                        <p><?php printf(
                            /* translators: %d: dynamic value */
                            esc_html__( '%d business listings were imported.', 'turnkey-directories' ),
                            isset( $import_summary['count'] ) ? intval( $import_summary['count'] ) : 0
                        ); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <p><?php esc_html_e( "Your TurnKey Directories plugin has been successfully configured. Here's a summary of your setup:", 'turnkey-directories' ); ?></p>

            <!-- Configuration Summary -->
            <div class="tkd-config-summary tkd-animate-in">
                <div class="tkd-summary-item <?php echo $google_connected ? 'configured' : 'not-configured'; ?>">
                    <span class="dashicons <?php echo $google_connected ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"></span>
                    <span><?php esc_html_e( 'Google Integration', 'turnkey-directories' ); ?></span>
                    <span class="tkd-summary-status"><?php echo $google_connected ? esc_html__( 'Connected', 'turnkey-directories' ) : esc_html__( 'Not configured', 'turnkey-directories' ); ?></span>
                </div>
                <div class="tkd-summary-item <?php echo $mapillary_enabled ? 'configured' : 'not-configured'; ?>">
                    <span class="dashicons <?php echo $mapillary_enabled ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"></span>
                    <span><?php esc_html_e( 'Mapillary Images', 'turnkey-directories' ); ?></span>
                    <span class="tkd-summary-status"><?php echo $mapillary_enabled ? esc_html__( 'Enabled', 'turnkey-directories' ) : esc_html__( 'Not configured', 'turnkey-directories' ); ?></span>
                </div>
                <div class="tkd-summary-item <?php echo $listings_count > 0 ? 'configured' : 'not-configured'; ?>">
                    <span class="dashicons <?php echo $listings_count > 0 ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"></span>
                    <span><?php esc_html_e( 'Business Listings', 'turnkey-directories' ); ?></span>
                    <span class="tkd-summary-status"><?php echo esc_html( number_format( $listings_count ) ); ?></span>
                </div>
            </div>

            <h3><?php esc_html_e( "What's Next?", 'turnkey-directories' ); ?></h3>

            <div class="tkd-next-steps">
                <div class="tkd-next-step tkd-animate-in tkd-stagger-1">
                    <span class="dashicons dashicons-list-view"></span>
                    <h4><?php esc_html_e( 'Manage Listings', 'turnkey-directories' ); ?></h4>
                    <p><?php esc_html_e( 'View, edit, and organize your business listings.', 'turnkey-directories' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-dashboard&tab=listings' ) ); ?>" class="tkd-btn-compact">
                        <?php esc_html_e( 'Go to Listings', 'turnkey-directories' ); ?>
                    </a>
                </div>

                <div class="tkd-next-step tkd-animate-in tkd-stagger-2">
                    <span class="dashicons dashicons-admin-settings"></span>
                    <h4><?php esc_html_e( 'Customize Settings', 'turnkey-directories' ); ?></h4>
                    <p><?php esc_html_e( 'Adjust colors, fonts, and other appearance settings.', 'turnkey-directories' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-dashboard&tab=settings' ) ); ?>" class="tkd-btn-compact">
                        <?php esc_html_e( 'Go to Settings', 'turnkey-directories' ); ?>
                    </a>
                </div>

                <div class="tkd-next-step tkd-animate-in tkd-stagger-3">
                    <span class="dashicons dashicons-visibility"></span>
                    <h4><?php esc_html_e( 'View Directory', 'turnkey-directories' ); ?></h4>
                    <p><?php esc_html_e( 'See how your directory looks to visitors.', 'turnkey-directories' ); ?></p>
                    <a href="<?php echo esc_url( $view_directory_url ); ?>" target="_blank" class="tkd-btn-compact">
                        <?php esc_html_e( 'View Directory', 'turnkey-directories' ); ?>
                        <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;margin-left:3px;"></span>
                    </a>
                </div>
            </div>

            <div class="tkd-wizard-actions" style="text-align: center; border-top: none;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-dashboard' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                    <?php esc_html_e( 'Go to Dashboard', 'turnkey-directories' ); ?>
                </a>
            </div>

            <p style="margin-top: 30px; text-align: center; color: #646970;">
                <small>
                    <?php printf(
                        /* translators: %s: dynamic value */
                        esc_html__( 'Need to change something? You can always adjust your settings from the %s page.', 'turnkey-directories' ),
                        '<a href="' . esc_url( admin_url( 'admin.php?page=turnkeydir-dashboard&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'turnkey-directories' ) . '</a>'
                    ); ?>
                </small>
            </p>
        </div>
    </div>
</div>

<?php
wp_enqueue_script( 'turnkeydir-wizard-complete', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-wizard-complete.js', array(), TURNKEYDIR_VERSION, true );
?>
