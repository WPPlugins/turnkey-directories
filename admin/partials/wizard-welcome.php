<?php
/**
 * Wizard Step 1: Welcome — compact above-fold layout
 *
 * Shows the three setup sections as cards: any of them can be opened on its
 * own, or the guided setup walks through them in order.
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
$current_step = $wizard->get_current_step();
$progress     = $wizard->get_progress();

$wizard_completed = (bool) get_option( 'turnkeydir_wizard_completed', false );
$resume_slug      = $wizard->get_resume_slug();
$steps            = $wizard->get_steps();
$show_resume      = ! $wizard_completed && $resume_slug !== reset( $steps ) && in_array( $resume_slug, $steps, true );
// The guided setup always walks on to the next step (never back to the
// dashboard, even when this page was opened from there).
$first_slug       = $wizard->get_next_slug( $wizard->get_current_slug() );
$guided_url       = '' !== $first_slug ? $wizard->get_step_url( $first_slug ) : $wizard->next_url();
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
            <p><?php esc_html_e( 'Setup has three parts. Do them in order, or open just the one you want:', 'turnkey-directories' ); ?></p>

            <?php
            // The toolbar (included just before this partial) already read
            // the sections for this request.
            $turnkeydir_section_cards = isset( $toolbar_sections ) && is_array( $toolbar_sections ) ? $toolbar_sections : $wizard->get_sections();
            include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/wizard-section-cards.php';
            ?>

            <p class="tkd-wizard-welcome-note"><?php esc_html_e( 'When you finish, a sitemap is made for search engines automatically.', 'turnkey-directories' ); ?></p>

            <div class="tkd-wizard-actions">
                <a href="<?php echo esc_url( $guided_url ); ?>" class="tkd-btn-compact tkd-btn-primary tkd-wizard-next">
                    <?php esc_html_e( 'Start guided setup', 'turnkey-directories' ); ?>
                </a>
                <?php if ( $show_resume ) : ?>
                    <a href="<?php echo esc_url( $wizard->get_step_url( $resume_slug ) ); ?>" class="tkd-btn-compact tkd-wizard-resume">
                        <?php esc_html_e( 'Continue where you left off', 'turnkey-directories' ); ?>
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=turnkeydir-wizard&skip=1' ), 'turnkeydir_skip_wizard' ) ); ?>" class="tkd-btn-compact tkd-btn-secondary">
                    <?php esc_html_e( 'Skip Setup', 'turnkey-directories' ); ?>
                </a>
            </div>
        </div>
    </div>
</div>
