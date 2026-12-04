<?php
/**
 * Setup wizard toolbar: brand, section pills (Google / Mapillary / Listings)
 * and "Exit setup", plus the leave dialog.
 *
 * Printed by TURNKEYDIR_Installation_Wizard::render_wizard_page() above every
 * step, add-on steps included (the Pro column-mapping step gets it too), and
 * left out of the Google sign-in popup.
 *
 * "Exit setup" is a plain link to the leave endpoint, so it works without
 * JavaScript (each running job then gets its default choice). With
 * JavaScript, turnkeydir-wizard.js asks what is still going and, if anything
 * is, opens the dialog below, which posts the owner's choices instead.
 *
 * Opened from Manage Listings (source/origin=listings, Pro's Bulk Upload),
 * the bar has no setup brand or pills, only "Back to Manage Listings".
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Installation_Wizard::render_wizard_page() — method scope, not global.

if ( ! isset( $wizard ) || ! ( $wizard instanceof TURNKEYDIR_Installation_Wizard ) ) {
    $wizard = TURNKEYDIR_Installation_Wizard::instance();
}

$toolbar_slug     = $wizard->get_current_slug();
$toolbar_section  = $wizard->get_section_of( $toolbar_slug );
$toolbar_args     = $wizard->get_return_args();
$toolbar_sections = $wizard->get_sections();

// Plain-language state names, read out after each pill's label.
$toolbar_state_text = array(
    'done'      => __( 'done', 'turnkey-directories' ),
    'partial'   => __( 'almost done', 'turnkey-directories' ),
    'todo'      => __( 'not set up yet', 'turnkey-directories' ),
    'running'   => __( 'running', 'turnkey-directories' ),
    'attention' => __( 'needs a look', 'turnkey-directories' ),
);
$toolbar_state_icon = array(
    'done'      => 'dashicons-yes',
    'running'   => 'dashicons-update',
    'attention' => 'dashicons-warning',
);

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing flag; no state change.
$toolbar_from_listings = ( isset( $_GET['source'] ) && is_scalar( $_GET['source'] ) && 'listings' === sanitize_key( wp_unslash( $_GET['source'] ) ) ) || ( isset( $_GET['origin'] ) && is_scalar( $_GET['origin'] ) && 'listings' === sanitize_key( wp_unslash( $_GET['origin'] ) ) );
?>
<nav class="tkd-wizard-topbar<?php echo $toolbar_from_listings ? ' is-listings' : ''; ?>" aria-label="<?php echo $toolbar_from_listings ? esc_attr__( 'Bulk Upload', 'turnkey-directories' ) : esc_attr__( 'Setup sections', 'turnkey-directories' ); ?>">
    <?php if ( ! $toolbar_from_listings ) : ?>
        <a class="tkd-wizard-brand" href="<?php echo esc_url( $wizard->get_step_url( 'welcome' ) ); ?>">
            <img src="<?php echo esc_url( TURNKEYDIR_PLUGIN_URL . 'admin/images/turnkeydir-lockup.svg' ); ?>" alt="<?php esc_attr_e( 'TurnKey Directories setup', 'turnkey-directories' ); ?>" width="197" height="28" />
        </a>
    <?php endif; ?>

    <?php if ( ! empty( $toolbar_sections ) && ! $toolbar_from_listings ) : ?>
        <ol class="tkd-wizard-sections">
            <?php foreach ( $toolbar_sections as $toolbar_key => $toolbar_item ) : ?>
                <?php
                $toolbar_is_current = ( $toolbar_key === $toolbar_section );
                $toolbar_classes    = array( 'tkd-wizard-section-pill', 'is-state-' . $toolbar_item['state'] );
                if ( $toolbar_is_current ) {
                    $toolbar_classes[] = 'is-current';
                }
                if ( in_array( $toolbar_item['state'], array( 'done', 'running', 'attention' ), true ) ) {
                    $toolbar_classes[] = 'is-' . $toolbar_item['state'];
                }
                ?>
                <li>
                    <a class="<?php echo esc_attr( implode( ' ', $toolbar_classes ) ); ?>"
                       href="<?php echo esc_url( $wizard->get_step_url( $toolbar_key, $toolbar_args ) ); ?>"
                       <?php echo $toolbar_is_current ? 'aria-current="step"' : ''; ?>
                       title="<?php echo esc_attr( $toolbar_item['summary'] ); ?>">
                        <span class="dashicons <?php echo esc_attr( $toolbar_item['icon'] ); ?>" aria-hidden="true"></span>
                        <span class="tkd-pill-label"><?php echo esc_html( $toolbar_item['label'] ); ?></span>
                        <?php if ( isset( $toolbar_state_icon[ $toolbar_item['state'] ] ) ) : ?>
                            <span class="tkd-pill-state dashicons <?php echo esc_attr( $toolbar_state_icon[ $toolbar_item['state'] ] ); ?>" aria-hidden="true"></span>
                        <?php endif; ?>
                        <span class="screen-reader-text">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: section state, e.g. "done" or "not set up yet" */
                                    __( 'Status: %s', 'turnkey-directories' ),
                                    ! empty( $toolbar_item['state_label'] )
                                        ? $toolbar_item['state_label']
                                        : ( isset( $toolbar_state_text[ $toolbar_item['state'] ] ) ? $toolbar_state_text[ $toolbar_item['state'] ] : $toolbar_item['state'] )
                                )
                            );
                            ?>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <a class="tkd-btn-compact tkd-wizard-exit" href="<?php echo esc_url( $wizard->leave_url() ); ?>">
        <?php if ( $toolbar_from_listings ) : ?>
            <span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
            <span class="tkd-exit-label"><?php esc_html_e( 'Back to Manage Listings', 'turnkey-directories' ); ?></span>
            <span class="tkd-exit-label-short" aria-hidden="true"><?php esc_html_e( 'Back', 'turnkey-directories' ); ?></span>
        <?php else : ?>
            <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            <span class="tkd-exit-label"><?php esc_html_e( 'Exit setup', 'turnkey-directories' ); ?></span>
            <span class="tkd-exit-label-short" aria-hidden="true"><?php esc_html_e( 'Exit', 'turnkey-directories' ); ?></span>
        <?php endif; ?>
    </a>
</nav>

<dialog id="tkd-wizard-leave" class="tkd-wizard-dialog" aria-labelledby="tkd-wizard-leave-title">
    <form class="tkd-wizard-leave-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="turnkeydir_wizard_leave" />
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'turnkeydir_wizard_leave' ) ); ?>" />
        <input type="hidden" name="from" value="<?php echo esc_attr( $toolbar_slug ); ?>" />
        <input type="hidden" name="to" value="dashboard" />
        <?php if ( $toolbar_from_listings ) : ?>
            <input type="hidden" name="source" value="listings" />
        <?php endif; ?>

        <?php if ( $toolbar_from_listings ) : ?>
            <h2 id="tkd-wizard-leave-title"><?php esc_html_e( 'Leave Bulk Upload?', 'turnkey-directories' ); ?></h2>
        <?php else : ?>
            <h2 id="tkd-wizard-leave-title"><?php esc_html_e( 'Leave setup?', 'turnkey-directories' ); ?></h2>
            <p class="tkd-leave-saved"><?php esc_html_e( 'What you have set up so far is saved. You can come back any time from the dashboard.', 'turnkey-directories' ); ?></p>
        <?php endif; ?>

        <div class="tkd-wizard-warning tkd-leave-busy" hidden></div>

        <p class="tkd-leave-intro" hidden><?php esc_html_e( 'Some work is still going. Choose what happens to it:', 'turnkey-directories' ); ?></p>
        <div class="tkd-leave-activities"></div>

        <div class="tkd-wizard-dialog-actions">
            <button type="submit" class="tkd-btn-compact tkd-leave-stay" formmethod="dialog" value="stay"><?php esc_html_e( 'Stay here', 'turnkey-directories' ); ?></button>
            <button type="submit" class="tkd-btn-compact tkd-btn-primary tkd-leave-confirm"><?php echo $toolbar_from_listings ? esc_html__( 'Leave', 'turnkey-directories' ) : esc_html__( 'Leave setup', 'turnkey-directories' ); ?></button>
        </div>
    </form>
</dialog>
