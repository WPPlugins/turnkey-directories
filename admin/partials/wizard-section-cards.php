<?php
/**
 * The three setup section cards (Google / Mapillary / Listings), each with
 * its state and a link that opens just that section (return=dashboard).
 *
 * Shared by the wizard's welcome step (wizard-welcome.php) and the
 * dashboard's Setup tab (tabs/setup-wizard.php). Styles live in
 * admin/css/turnkeydir-admin-extracted.css, which loads on both screens.
 *
 * Optional input: $turnkeydir_section_cards — the sections from
 * TURNKEYDIR_Installation_Wizard::get_sections() (read here when unset).
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! isset( $turnkeydir_section_cards ) || ! is_array( $turnkeydir_section_cards ) ) {
    $turnkeydir_section_cards = TURNKEYDIR_Installation_Wizard::instance()->get_sections();
}

$turnkeydir_card_states = array(
    'done'      => __( 'Done', 'turnkey-directories' ),
    'partial'   => __( 'Almost done', 'turnkey-directories' ),
    'todo'      => __( 'Not set up', 'turnkey-directories' ),
    'running'   => __( 'Running', 'turnkey-directories' ),
    'attention' => __( 'Needs a look', 'turnkey-directories' ),
);

if ( empty( $turnkeydir_section_cards ) ) {
    return;
}
?>
<div class="tkd-section-cards">
    <?php foreach ( $turnkeydir_section_cards as $turnkeydir_card_key => $turnkeydir_card ) : ?>
        <div class="tkd-section-card is-<?php echo esc_attr( $turnkeydir_card['state'] ); ?>" data-section="<?php echo esc_attr( $turnkeydir_card_key ); ?>">
            <div class="tkd-section-card-head">
                <span class="tkd-section-card-icon dashicons <?php echo esc_attr( $turnkeydir_card['icon'] ); ?>" aria-hidden="true"></span>
                <h3 class="tkd-section-card-title"><?php echo esc_html( $turnkeydir_card['label'] ); ?></h3>
                <span class="tkd-section-state tkd-section-state-<?php echo esc_attr( $turnkeydir_card['state'] ); ?>">
                    <?php
                    if ( ! empty( $turnkeydir_card['state_label'] ) ) {
                        // The section's own wording for its state (Google: "Reconnect needed").
                        echo esc_html( $turnkeydir_card['state_label'] );
                    } else {
                        echo esc_html( isset( $turnkeydir_card_states[ $turnkeydir_card['state'] ] ) ? $turnkeydir_card_states[ $turnkeydir_card['state'] ] : $turnkeydir_card['state'] );
                    }
                    ?>
                </span>
            </div>
            <?php if ( '' !== $turnkeydir_card['description'] ) : ?>
                <p class="tkd-section-card-desc"><?php echo esc_html( $turnkeydir_card['description'] ); ?></p>
            <?php endif; ?>
            <?php if ( '' !== $turnkeydir_card['summary'] ) : ?>
                <p class="tkd-section-card-summary"><?php echo esc_html( $turnkeydir_card['summary'] ); ?></p>
            <?php endif; ?>
            <a class="tkd-btn-compact<?php echo in_array( $turnkeydir_card['state'], array( 'todo', 'partial', 'attention' ), true ) ? ' tkd-btn-primary' : ''; ?>" href="<?php echo esc_url( $turnkeydir_card['url'] ); ?>">
                <?php echo esc_html( $turnkeydir_card['action_label'] ); ?>
                <span class="screen-reader-text"><?php echo esc_html( $turnkeydir_card['label'] ); ?></span>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<?php
unset( $turnkeydir_section_cards, $turnkeydir_card_key, $turnkeydir_card, $turnkeydir_card_states );
