<?php
/**
 * Add New Listing Page Template (Free — manual one-at-a-time creation)
 *
 * Clones the edit-listing form layout but for CREATION: no listing id, no
 * "revert to original"/override UI. The five URL-hierarchy fields
 * (business_niche, country, state, city, business_name) are required.
 *
 * @package TurnKey_Directories
 *
 * Variables passed from TURNKEYDIR_Admin::render_add_listing_page():
 *   $editable_fields - Array of field definitions (TURNKEYDIR_Listing_Editor::get_editable_fields())
 *   $wizard_context  - Wizard mode (?from=wizard): active, back_url, continue_url
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Admin::render_add_listing_page() — method scope, not global.



$field_sections = array(
    'business' => array(
        'label'  => __('Business Information', 'turnkey-directories'),
        'fields' => array('business_name', 'business_niche', 'about', 'working_hours'),
    ),
    'contact' => array(
        'label'  => __('Contact Details', 'turnkey-directories'),
        'fields' => array('phone', 'email_1', 'site', 'booking_appointment_link'),
    ),
    'location' => array(
        'label'  => __('Location', 'turnkey-directories'),
        'fields' => array('address', 'city', 'state', 'country', 'postal_code', 'latitude', 'longitude'),
    ),
    'social' => array(
        'label'  => __('Social Media', 'turnkey-directories'),
        'fields' => array('facebook', 'instagram', 'linkedin', 'twitter', 'youtube', 'whatsapp', 'medium', 'github'),
    ),
    'reviews' => array(
        'label'  => __('Reviews & Rating', 'turnkey-directories'),
        'fields' => array('rating', 'reviews', 'reviews_url'),
    ),
);

$fields_by_name = array();
foreach ($editable_fields as $f) {
    $fields_by_name[$f['name']] = $f;
}

// Opened from the setup wizard: the breadcrumb and Cancel lead back to the
// wizard's data step instead of Manage Listings.
$from_wizard = isset($wizard_context['active']) && $wizard_context['active'] && !empty($wizard_context['back_url']);
$back_url    = $from_wizard ? $wizard_context['back_url'] : admin_url('admin.php?page=turnkeydir-dashboard&tab=listings');

// ─── Inline SVG Icons (theme-proof) ─────────────────────────────

$svg_icons = array(
    'store'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1-4h16l1 4"/><path d="M3 9v11h18V9"/><path d="M9 21V13h6v8"/><path d="M3 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M7 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M11 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M15 9c0 1.1.9 2 2 2s2-.9 2-2"/></svg>',
    'phone'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>',
    'location'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    'share'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
    'star'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
    'info'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    'save'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>',
    'chevron-down' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
    'plus'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
);

$section_icons = array(
    'business' => $svg_icons['store'],
    'contact'  => $svg_icons['phone'],
    'location' => $svg_icons['location'],
    'social'   => $svg_icons['share'],
    'reviews'  => $svg_icons['star'],
);

$social_icons = array(
    'facebook'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
    'instagram' => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>',
    'linkedin'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
    'twitter'   => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
    'youtube'   => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M23.498 6.186a3.016 3.016 0 00-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 00.502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 002.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 002.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>',
    'whatsapp'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>',
    'medium'    => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.54 12a6.8 6.8 0 01-6.77 6.82A6.8 6.8 0 010 12a6.8 6.8 0 016.77-6.82A6.8 6.8 0 0113.54 12zM20.96 12c0 3.54-1.51 6.42-3.38 6.42-1.87 0-3.39-2.88-3.39-6.42s1.52-6.42 3.39-6.42 3.38 2.88 3.38 6.42M24 12c0 3.17-.53 5.75-1.19 5.75-.66 0-1.19-2.58-1.19-5.75s.53-5.75 1.19-5.75C23.47 6.25 24 8.83 24 12z"/></svg>',
    'github'    => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg>',
);

// Render a trusted inline SVG icon. The $svg_icons / $section_icons /
// $social_icons above are hardcoded in this file (never user input); esc_html()
// would print the raw <svg> markup as visible text, so emit it through wp_kses
// with an SVG allowlist.
if ( ! function_exists( 'turnkeydir_al_svg' ) ) {
    function turnkeydir_al_svg( $svg ) {
        echo wp_kses( (string) $svg, array(
            'svg'      => array( 'xmlns' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'viewBox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'class' => true, 'aria-hidden' => true ),
            'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true ),
            'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true ),
            'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true ),
            'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true ),
            'polyline' => array( 'points' => true ),
            'polygon'  => array( 'points' => true ),
        ) );
    }
}
?>

<div class="wrap tkd-edit-page tkd-admin-page">

    <!-- Breadcrumb -->
    <div class="tkd-el-breadcrumb">
        <a href="<?php echo esc_url($back_url); ?>">
            <?php echo $from_wizard ? esc_html__('Setup wizard', 'turnkey-directories') : esc_html__('Manage Listings', 'turnkey-directories'); ?>
        </a>
        <span class="tkd-el-breadcrumb-sep">/</span>
        <span class="tkd-el-breadcrumb-current"><?php esc_html_e('Add New Listing', 'turnkey-directories'); ?></span>
    </div>

    <!-- Notice Container -->
    <div id="tkd-messages"></div>

    <form id="tkd-add-listing-form" method="post">
        <?php wp_nonce_field('turnkeydir_nonce', 'nonce'); ?>

        <!-- Header Bar -->
        <div class="tkd-el-header">
            <div class="tkd-el-header-left">
                <h2><?php esc_html_e('Add New Listing', 'turnkey-directories'); ?></h2>
                <p class="tkd-el-header-desc">
                    <?php esc_html_e('Create a single business listing. Fields marked with * are required.', 'turnkey-directories'); ?>
                </p>
            </div>
        </div>

        <!-- Main Layout -->
        <div class="tkd-el-layout">

            <!-- ═══ MAIN CONTENT ═══ -->
            <div class="tkd-el-main">

                <?php foreach ($field_sections as $section_key => $section) : ?>
                <div class="tkd-el-section tkd-el-section-<?php echo esc_attr($section_key); ?>"
                     id="tkd-section-<?php echo esc_attr($section_key); ?>">
                    <div class="tkd-el-section-header" data-toggle="tkd-section-<?php echo esc_attr($section_key); ?>">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php turnkeydir_al_svg( $section_icons[$section_key] ); ?></span>
                            <?php echo esc_html($section['label']); ?>
                        </h3>
                        <span class="tkd-el-icon tkd-el-section-toggle"><?php turnkeydir_al_svg( $svg_icons['chevron-down'] ); ?></span>
                    </div>
                    <div class="tkd-el-section-body">

                        <?php if ($section_key === 'social') : ?>
                            <!-- Social media fields with icons -->
                            <div class="tkd-el-field-grid">
                                <?php foreach ($section['fields'] as $fname) :
                                    if (!isset($fields_by_name[$fname])) continue;
                                    $field = $fields_by_name[$fname];
                                    $icon_svg = isset($social_icons[$fname]) ? $social_icons[$fname] : '';
                                ?>
                                    <div class="tkd-el-field-group">
                                        <label for="<?php echo esc_attr($fname); ?>">
                                            <?php echo esc_html($field['label']); ?>
                                        </label>
                                        <div class="tkd-el-social-field">
                                            <?php if ($icon_svg) : ?>
                                                <span class="tkd-el-social-icon"><?php turnkeydir_al_svg( $icon_svg ); ?></span>
                                            <?php endif; ?>
                                            <input type="<?php echo esc_attr($field['type']); ?>"
                                                   id="<?php echo esc_attr($fname); ?>"
                                                   name="<?php echo esc_attr($fname); ?>"
                                                   value=""
                                                   placeholder="https://">
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                        <?php else : ?>
                            <!-- Standard section -->
                            <div class="tkd-el-field-grid">
                                <?php foreach ($section['fields'] as $fname) :
                                    if (!isset($fields_by_name[$fname])) continue;
                                    $field = $fields_by_name[$fname];
                                    $is_required = !empty($field['required']);
                                    $is_full_width = in_array($fname, array('about', 'working_hours', 'booking_appointment_link'));
                                ?>
                                    <div class="tkd-el-field-group <?php echo $is_full_width ? 'tkd-el-field-full' : ''; ?>">
                                        <label for="<?php echo esc_attr($fname); ?>">
                                            <?php echo esc_html($field['label']); ?>
                                            <?php if ($is_required) : ?>
                                                <span class="tkd-el-required">*</span>
                                            <?php endif; ?>
                                        </label>

                                        <?php if ($field['type'] === 'textarea') : ?>
                                            <textarea id="<?php echo esc_attr($fname); ?>"
                                                      name="<?php echo esc_attr($fname); ?>"
                                                      rows="4"
                                                      <?php echo $is_required ? 'required' : ''; ?>
                                            ></textarea>

                                        <?php else : ?>
                                            <input type="<?php echo esc_attr($field['type']); ?>"
                                                   id="<?php echo esc_attr($fname); ?>"
                                                   name="<?php echo esc_attr($fname); ?>"
                                                   value=""
                                                   <?php if (isset($field['min'])) echo 'min="' . esc_attr($field['min']) . '"'; ?>
                                                   <?php if (isset($field['max'])) echo 'max="' . esc_attr($field['max']) . '"'; ?>
                                                   <?php if (isset($field['step'])) echo 'step="' . esc_attr($field['step']) . '"'; ?>
                                                   <?php echo $is_required ? 'required' : ''; ?>>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
                <?php endforeach; ?>

            </div>

            <!-- ═══ SIDEBAR ═══ -->
            <div class="tkd-el-sidebar">
                <div class="tkd-el-section">
                    <div class="tkd-el-section-header">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php turnkeydir_al_svg( $svg_icons['info'] ); ?></span>
                            <?php esc_html_e('Required Fields', 'turnkey-directories'); ?>
                        </h3>
                    </div>
                    <div class="tkd-el-section-body">
                        <p class="tkd-el-map-hint">
                            <span class="tkd-el-icon"><?php turnkeydir_al_svg( $svg_icons['info'] ); ?></span>
                            <?php esc_html_e('Business Name, Business Category, Country, State/Province, and City are required. They form the listing URL: category / country / state / city / business.', 'turnkey-directories'); ?>
                        </p>
                    </div>
                </div>
            </div><!-- /.tkd-el-sidebar -->

        </div><!-- /.tkd-el-layout -->

        <!-- Sticky Save Bar -->
        <div class="tkd-el-sticky-bar">
            <div class="tkd-el-sticky-bar-left"></div>
            <div class="tkd-el-sticky-bar-right">
                <a href="<?php echo esc_url($back_url); ?>"
                   class="tkd-el-btn">
                    <?php esc_html_e('Cancel', 'turnkey-directories'); ?>
                </a>
                <button type="submit" class="tkd-el-btn tkd-el-btn-primary" id="tkd-create-btn">
                    <span class="tkd-el-icon"><?php turnkeydir_al_svg( $svg_icons['plus'] ); ?></span>
                    <span class="tkd-el-save-text"><?php esc_html_e('Create Listing', 'turnkey-directories'); ?></span>
                </button>
            </div>
        </div>

    </form>

</div>
