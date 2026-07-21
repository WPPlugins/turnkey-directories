<?php
/**
 * Compatibility Tab
 *
 * Read-only detection panel + a single writable toggle. Surfaces the
 * live theme/builder detection from TURNKEYDIR_Theme_Compatibility::detect()
 * so admins can verify the plugin is recognising their setup. The
 * toggle forces the per-theme compatibility stylesheet to enqueue on
 * Kadence (normally skipped to save bytes).
 *
 * Added in v2.15.0 — mirrors the model used by the ReadKit plugin
 * (templates/admin/compatibility-page.php).
 *
 * @package TurnKey Directories
 * @since   2.15.0
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from admin-tabs.php inside TURNKEYDIR_Admin::render_dashboard() — method scope, not global.



if ( ! current_user_can( 'manage_options' ) ) {
    return;
}

$info = class_exists( 'TURNKEYDIR_Theme_Compatibility' )
    ? TURNKEYDIR_Theme_Compatibility::detect()
    : array(
        'parent'         => '',
        'child'          => '',
        'name'           => '',
        'builder'        => '',
        'is_block_theme' => false,
        'is_kadence'     => false,
        'is_optimized'   => false,
    );

$force_stylesheet = get_option( 'turnkeydir_compat_force_stylesheet', '0' );
$needs_stylesheet = class_exists( 'TURNKEYDIR_Theme_Compatibility' )
    ? TURNKEYDIR_Theme_Compatibility::needs_compat_stylesheet()
    : true;

// Human-readable labels for each detected page builder.
$builder_labels = array(
    'elementor'  => __( 'Elementor', 'turnkey-directories' ),
    'divi'       => __( 'Divi Builder', 'turnkey-directories' ),
    'fusion'     => __( 'Avada / Fusion Builder', 'turnkey-directories' ),
    'beaver'     => __( 'Beaver Builder', 'turnkey-directories' ),
    'breakdance' => __( 'Breakdance', 'turnkey-directories' ),
    'bricks'     => __( 'Bricks', 'turnkey-directories' ),
    'wpbakery'   => __( 'WPBakery Page Builder', 'turnkey-directories' ),
    'brizy'      => __( 'Brizy', 'turnkey-directories' ),
);

// Compute the status badge — green when this theme is in the supported
// profile list (or has a recognized page builder active), gray otherwise.
if ( $info['is_optimized'] ) {
    $badge_label = __( 'Optimized', 'turnkey-directories' );
    $badge_class = 'tkd-compat-badge--good';
} else {
    $badge_label = __( 'Generic compatibility', 'turnkey-directories' );
    $badge_class = 'tkd-compat-badge--neutral';
}

// Show success notice after Settings API save.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$saved = isset( $_GET['settings-updated'] ) && $_GET['settings-updated'] === 'true';
?>
<div class="tkd-settings-content-wrapper tkd-compat-tab">
    <div class="tkd-tab-header">
        <h2><?php esc_html_e( 'Theme Compatibility', 'turnkey-directories' ); ?></h2>
        <p class="tkd-tab-description">
            <?php esc_html_e( 'TurnKey Directories auto-detects your theme and page builder so it can apply the right compatibility rules. The card below shows what was detected on this site.', 'turnkey-directories' ); ?>
        </p>
    </div>

    <?php if ( $saved ) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e( 'Compatibility settings saved.', 'turnkey-directories' ); ?></p>
        </div>
    <?php endif; ?>

    <h3 class="tkd-compat-section-title"><?php esc_html_e( 'Detected environment', 'turnkey-directories' ); ?></h3>
    <div class="tkd-compat-grid">

        <div class="tkd-compat-card">
            <span class="tkd-compat-label"><?php esc_html_e( 'Active theme', 'turnkey-directories' ); ?></span>
            <strong class="tkd-compat-value">
                <?php
                if ( $info['name'] !== '' ) {
                    echo esc_html( $info['name'] );
                } elseif ( $info['parent'] !== '' ) {
                    echo esc_html( $info['parent'] );
                } else {
                    esc_html_e( 'Unknown', 'turnkey-directories' );
                }
                ?>
            </strong>
            <code class="tkd-compat-slug"><?php echo esc_html( $info['parent'] !== '' ? $info['parent'] : '—' ); ?></code>
        </div>

        <div class="tkd-compat-card">
            <span class="tkd-compat-label"><?php esc_html_e( 'Child theme', 'turnkey-directories' ); ?></span>
            <strong class="tkd-compat-value">
                <?php
                if ( $info['child'] !== '' && $info['child'] !== $info['parent'] ) {
                    echo esc_html( $info['child'] );
                } else {
                    esc_html_e( 'None', 'turnkey-directories' );
                }
                ?>
            </strong>
        </div>

        <div class="tkd-compat-card">
            <span class="tkd-compat-label"><?php esc_html_e( 'Page builder', 'turnkey-directories' ); ?></span>
            <strong class="tkd-compat-value">
                <?php
                if ( $info['builder'] === '' ) {
                    esc_html_e( 'None detected', 'turnkey-directories' );
                } elseif ( isset( $builder_labels[ $info['builder'] ] ) ) {
                    echo esc_html( $builder_labels[ $info['builder'] ] );
                } else {
                    echo esc_html( ucfirst( $info['builder'] ) );
                }
                ?>
            </strong>
        </div>

        <div class="tkd-compat-card">
            <span class="tkd-compat-label"><?php esc_html_e( 'Block theme (FSE)', 'turnkey-directories' ); ?></span>
            <strong class="tkd-compat-value">
                <?php echo $info['is_block_theme'] ? esc_html__( 'Yes', 'turnkey-directories' ) : esc_html__( 'No', 'turnkey-directories' ); ?>
            </strong>
        </div>

        <div class="tkd-compat-card tkd-compat-card--badge">
            <span class="tkd-compat-label"><?php esc_html_e( 'Compatibility status', 'turnkey-directories' ); ?></span>
            <span class="tkd-compat-badge <?php echo esc_attr( $badge_class ); ?>">
                <?php echo esc_html( $badge_label ); ?>
            </span>
            <p class="tkd-compat-help">
                <?php
                if ( $info['is_optimized'] ) {
                    esc_html_e( 'TurnKey Directories ships a dedicated compatibility profile for this theme/builder. Theme-specific CSS rules are being applied automatically.', 'turnkey-directories' );
                } else {
                    esc_html_e( 'TurnKey Directories does not ship a dedicated profile for this theme yet. The plugin still works on the base CSS — if you spot a rendering issue, let us know which theme so a profile can be added.', 'turnkey-directories' );
                }
                ?>
            </p>
        </div>

        <div class="tkd-compat-card">
            <span class="tkd-compat-label"><?php esc_html_e( 'Compat stylesheet', 'turnkey-directories' ); ?></span>
            <strong class="tkd-compat-value">
                <?php echo $needs_stylesheet ? esc_html__( 'Loaded', 'turnkey-directories' ) : esc_html__( 'Skipped (not needed)', 'turnkey-directories' ); ?>
            </strong>
            <p class="tkd-compat-help">
                <?php esc_html_e( 'TurnKey Directories ships per-theme overrides in a small stylesheet. On themes where the base CSS already handles everything, the stylesheet is skipped to keep page weight low. Use the toggle below to force-load it regardless (useful when debugging a layout issue).', 'turnkey-directories' ); ?>
            </p>
        </div>

    </div>

    <h3 class="tkd-compat-section-title"><?php esc_html_e( 'Settings', 'turnkey-directories' ); ?></h3>
    <form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="tkd-compat-form">
        <?php settings_fields( 'turnkeydir_compat_settings' ); ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="turnkeydir_compat_force_stylesheet">
                        <?php esc_html_e( 'Always load the compatibility stylesheet', 'turnkey-directories' ); ?>
                    </label>
                </th>
                <td>
                    <?php
                    // An unchecked checkbox sends no value at all, so this
                    // hidden fallback is what allows the option to be turned
                    // back off. It must be rendered BEFORE the checkbox: PHP
                    // keeps the LAST instance of a repeated form name, so the
                    // checkbox's value="1" overrides the hidden "0" when the
                    // box is checked.
                    ?>
                    <input type="hidden" name="turnkeydir_compat_force_stylesheet" value="0" />
                    <label class="tkd-compat-toggle">
                        <input type="checkbox"
                               id="turnkeydir_compat_force_stylesheet"
                               name="turnkeydir_compat_force_stylesheet"
                               value="1"
                               <?php checked( $force_stylesheet, '1' ); ?> />
                        <?php esc_html_e( 'Enable (debugging only)', 'turnkey-directories' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When unchecked (default), TurnKey Directories only loads the per-theme compatibility stylesheet on themes that need it. Check this to force-load it on every theme — useful when troubleshooting a layout issue.', 'turnkey-directories' ); ?>
                    </p>
                </td>
            </tr>
        </table>

        <div class="tkd-savebar-proxied">
            <?php submit_button( __( 'Save Compatibility Settings', 'turnkey-directories' ) ); ?>
        </div>
    </form>
</div>
<?php
// wp.org Plugin Check (NoInlineStyles): the .tkd-compat-* CSS that used to live
// in an inline style here now ships in admin/css/turnkeydir-admin-extracted.css,
// enqueued on all TurnkeyDir admin pages by TURNKEYDIR_Admin::enqueue_styles().
?>
