<?php
/**
 * Edit Listing Page Template
 *
 * Sectioned layout with sidebar, matching the dashboard design system.
 * All icons use inline SVGs to avoid conflicts with themes/plugins.
 *
 * @package TurnKey_Directories
 * @since 2.0.7
 *
 * Variables passed from TURNKEYDIR_Admin_Listings::render_edit_listing_page():
 *   $listing          - Listing object with overrides applied
 *   $editable_fields  - Array of field definitions
 *   $original_listing - Raw listing data without overrides
 *   $overrides        - Associative array of overridden field_name => info
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from a TURNKEYDIR_Admin_Listings render method — method scope, not global.



$listing_id   = $listing->id;
$is_edited    = !empty($listing->is_edited);
$business_name = esc_html($listing->business_name);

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

// ─── Inline SVG Icons (theme-proof) ─────────────────────────────

$svg_icons = array(
    'store'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1-4h16l1 4"/><path d="M3 9v11h18V9"/><path d="M9 21V13h6v8"/><path d="M3 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M7 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M11 9c0 1.1.9 2 2 2s2-.9 2-2"/><path d="M15 9c0 1.1.9 2 2 2s2-.9 2-2"/></svg>',
    'phone'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>',
    'location'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    'share'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
    'star'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
    'eye'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    'image'        => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
    'info'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    'external'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
    'search'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    'upload'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0018 9h-1.26A8 8 0 103 16.3"/></svg>',
    'save'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>',
    'undo'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 102.13-9.36L1 10"/></svg>',
    'x'            => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    'chevron-down' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
    'pin'          => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    'no-image'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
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
// would print the raw <svg> markup as visible text (the Save-button "code"
// bug the founder reported), so emit it through wp_kses with an SVG allowlist.
if ( ! function_exists( 'turnkeydir_el_svg' ) ) {
    // Echoes (does not return) so the call sites are a bare `turnkeydir_el_svg(...)`
    // with no `echo`, keeping the wp_kses() escaper as the outermost output
    // call (Plugin Check / WPCS only recognises escaping on the echo itself).
    function turnkeydir_el_svg( $svg ) {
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
        <a href="<?php echo esc_url(admin_url('admin.php?page=turnkeydir-dashboard&tab=listings')); ?>">
            <?php esc_html_e('Manage Listings', 'turnkey-directories'); ?>
        </a>
        <span class="tkd-el-breadcrumb-sep">/</span>
        <span class="tkd-el-breadcrumb-current"><?php echo esc_html( $business_name ); ?></span>
    </div>

    <!-- Notice Container -->
    <div id="tkd-messages"></div>

    <form id="tkd-edit-listing-form" method="post">
        <input type="hidden" name="listing_id" value="<?php echo esc_attr($listing_id); ?>">
        <?php wp_nonce_field('turnkeydir_nonce', 'nonce'); ?>

        <!-- Header Bar -->
        <div class="tkd-el-header">
            <div class="tkd-el-header-left">
                <h2><?php esc_html_e('Edit Listing', 'turnkey-directories'); ?></h2>
                <p class="tkd-el-header-desc">
                    <?php
                    /* translators: %s: dynamic value */
                    $turnkeydir_editing_label = esc_html__('Editing: %s', 'turnkey-directories');
                    echo wp_kses_post( sprintf(
                        $turnkeydir_editing_label,
                        '<strong>' . esc_html( $business_name ) . '</strong>'
                    ) ); ?>
                </p>
            </div>
            <div class="tkd-el-header-actions">
                <span class="tkd-el-shortcut-tip">
                    <?php esc_html_e('Tip:', 'turnkey-directories'); ?> <kbd>Ctrl</kbd>+<kbd>S</kbd> <?php esc_html_e('to save', 'turnkey-directories'); ?>
                </span>
                <a href="<?php echo esc_url(TURNKEYDIR_Listing::get_listing_permalink($listing)); ?>"
                   class="tkd-el-btn" target="_blank">
                    <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['external'] ); ?></span>
                    <?php esc_html_e('View Listing', 'turnkey-directories'); ?>
                </a>
            </div>
        </div>

        <!-- Main Layout: Content + Sidebar -->
        <div class="tkd-el-layout">

            <!-- ═══ MAIN CONTENT ═══ -->
            <div class="tkd-el-main">

                <?php foreach ($field_sections as $section_key => $section) : ?>
                <div class="tkd-el-section tkd-el-section-<?php echo esc_attr($section_key); ?>"
                     id="tkd-section-<?php echo esc_attr($section_key); ?>">
                    <div class="tkd-el-section-header" data-toggle="tkd-section-<?php echo esc_attr($section_key); ?>">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php echo wp_kses( $section_icons[$section_key], array( 'svg' => array( 'xmlns' => true, 'width' => true, 'height' => true, 'viewBox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'class' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true, 'fill' => true, 'stroke' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true ), 'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true ), 'line' => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true ), 'polyline' => array( 'points' => true ), 'polygon' => array( 'points' => true ) ) ); ?></span>
                            <?php echo esc_html($section['label']); ?>
                        </h3>
                        <span class="tkd-el-icon tkd-el-section-toggle"><?php turnkeydir_el_svg( $svg_icons['chevron-down'] ); ?></span>
                    </div>
                    <div class="tkd-el-section-body">

                        <?php if ($section_key === 'location') : ?>
                            <!-- Location section: address fields + map -->
                            <div class="tkd-el-field-grid" style="margin-bottom: 20px;">
                                <?php
                                $address_fields = array('address', 'city', 'state', 'country', 'postal_code');
                                foreach ($address_fields as $fname) :
                                    if (!isset($fields_by_name[$fname])) continue;
                                    $field = $fields_by_name[$fname];
                                    $has_override = isset($overrides[$fname]);
                                    $original_val = isset($original_listing->$fname) ? $original_listing->$fname : '';
                                ?>
                                    <div class="tkd-el-field-group <?php echo $has_override ? 'has-override' : ''; ?>">
                                        <label for="<?php echo esc_attr($fname); ?>">
                                            <?php echo esc_html($field['label']); ?>
                                            <?php if (!empty($field['required'])) : ?>
                                                <span class="tkd-el-required">*</span>
                                            <?php endif; ?>
                                        </label>
                                        <?php if ($has_override) : ?>
                                            <button type="button" class="tkd-el-revert-btn" data-field="<?php echo esc_attr($fname); ?>"
                                                    data-original="<?php echo esc_attr($original_val); ?>">
                                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['undo'] ); ?></span>
                                                <?php esc_html_e('Revert', 'turnkey-directories'); ?>
                                            </button>
                                        <?php endif; ?>
                                        <input type="text"
                                               id="<?php echo esc_attr($fname); ?>"
                                               name="<?php echo esc_attr($fname); ?>"
                                               value="<?php echo esc_attr($listing->$fname ?? ''); ?>"
                                               class="tkd-live-update"
                                               data-preview-target="preview-<?php echo esc_attr($fname); ?>"
                                               <?php echo !empty($field['required']) ? 'required' : ''; ?>>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Map search -->
                            <div class="tkd-el-location-search">
                                <input type="text" id="tkd-location-search"
                                       placeholder="<?php esc_attr_e('Search for a location...', 'turnkey-directories'); ?>">
                                <button type="button" id="tkd-location-search-button" class="tkd-el-btn">
                                    <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['search'] ); ?></span>
                                    <?php esc_html_e('Search', 'turnkey-directories'); ?>
                                </button>
                            </div>
                            <div id="tkd-location-search-status" class="tkd-el-search-status" style="display:none;"></div>

                            <!-- Map container -->
                            <div id="tkd-location-map"></div>

                            <p class="tkd-el-map-hint">
                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['info'] ); ?></span>
                                <?php esc_html_e('Click on the map to set the location or drag the marker. Coordinates update automatically.', 'turnkey-directories'); ?>
                            </p>

                            <!-- Lat/Lng -->
                            <div class="tkd-el-field-grid" style="margin-top: 12px;">
                                <?php foreach (array('latitude', 'longitude') as $coord_name) :
                                    if (!isset($fields_by_name[$coord_name])) continue;
                                    $cf = $fields_by_name[$coord_name];
                                ?>
                                    <div class="tkd-el-field-group">
                                        <label for="<?php echo esc_attr($coord_name); ?>">
                                            <?php echo esc_html($cf['label']); ?>
                                        </label>
                                        <input type="number"
                                               id="<?php echo esc_attr($coord_name); ?>"
                                               name="<?php echo esc_attr($coord_name); ?>"
                                               value="<?php echo esc_attr($listing->$coord_name ?? ''); ?>"
                                               step="any">
                                    </div>
                                <?php endforeach; ?>
                            </div>

                        <?php elseif ($section_key === 'social') : ?>
                            <!-- Social media fields with icons -->
                            <div class="tkd-el-field-grid">
                                <?php foreach ($section['fields'] as $fname) :
                                    if (!isset($fields_by_name[$fname])) continue;
                                    $field = $fields_by_name[$fname];
                                    $has_override = isset($overrides[$fname]);
                                    $original_val = isset($original_listing->$fname) ? $original_listing->$fname : '';
                                    $icon_svg = isset($social_icons[$fname]) ? $social_icons[$fname] : '';
                                ?>
                                    <div class="tkd-el-field-group <?php echo $has_override ? 'has-override' : ''; ?>">
                                        <label for="<?php echo esc_attr($fname); ?>">
                                            <?php echo esc_html($field['label']); ?>
                                        </label>
                                        <?php if ($has_override) : ?>
                                            <button type="button" class="tkd-el-revert-btn" data-field="<?php echo esc_attr($fname); ?>"
                                                    data-original="<?php echo esc_attr($original_val); ?>">
                                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['undo'] ); ?></span>
                                                <?php esc_html_e('Revert', 'turnkey-directories'); ?>
                                            </button>
                                        <?php endif; ?>
                                        <div class="tkd-el-social-field">
                                            <?php if ($icon_svg) : ?>
                                                <span class="tkd-el-social-icon"><?php echo wp_kses( $icon_svg, array( 'svg' => array( 'xmlns' => true, 'width' => true, 'height' => true, 'viewBox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'class' => true, 'aria-hidden' => true ), 'path' => array( 'd' => true, 'fill' => true, 'stroke' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true ), 'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true ), 'line' => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true ), 'polyline' => array( 'points' => true ), 'polygon' => array( 'points' => true ) ) ); ?></span>
                                            <?php endif; ?>
                                            <input type="<?php echo esc_attr($field['type']); ?>"
                                                   id="<?php echo esc_attr($fname); ?>"
                                                   name="<?php echo esc_attr($fname); ?>"
                                                   value="<?php echo esc_attr($listing->$fname ?? ''); ?>"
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

                                    if (in_array($fname, array('verified', 'sponsored', 'priority_boost', 'latitude', 'longitude'))) continue;

                                    $has_override = isset($overrides[$fname]);
                                    $original_val = isset($original_listing->$fname) ? $original_listing->$fname : '';
                                    $current_val  = $listing->$fname ?? '';
                                    $is_full_width = in_array($fname, array('about', 'working_hours', 'booking_appointment_link'));
                                ?>
                                    <div class="tkd-el-field-group <?php echo $has_override ? 'has-override' : ''; ?> <?php echo $is_full_width ? 'tkd-el-field-full' : ''; ?>">
                                        <label for="<?php echo esc_attr($fname); ?>">
                                            <?php echo esc_html($field['label']); ?>
                                            <?php if (!empty($field['required'])) : ?>
                                                <span class="tkd-el-required">*</span>
                                            <?php endif; ?>
                                        </label>
                                        <?php if ($has_override) : ?>
                                            <button type="button" class="tkd-el-revert-btn" data-field="<?php echo esc_attr($fname); ?>"
                                                    data-original="<?php echo esc_attr($original_val); ?>">
                                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['undo'] ); ?></span>
                                                <?php esc_html_e('Revert', 'turnkey-directories'); ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($fname === 'working_hours') : ?>
                                            <?php
                                            // What the hours editor shows: the stored hours as the
                                            // listing page reads them (JSON, "Monday: 8AM - 7PM"
                                            // lines, "Mon-Fri: 9-5", …), one time range per day.
                                            $turnkeydir_week      = array();
                                            $turnkeydir_week_days = array(1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday');
                                            $turnkeydir_hhmm      = function ($minutes) {
                                                $minutes = ((int) $minutes) % 1440;
                                                return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                                            };
                                            foreach (TURNKEYDIR_Hours::parse((string) $current_val) as $turnkeydir_day_number => $turnkeydir_day_spec) {
                                                if (!isset($turnkeydir_week_days[$turnkeydir_day_number])) {
                                                    continue;
                                                }
                                                $turnkeydir_day_name = $turnkeydir_week_days[$turnkeydir_day_number];
                                                if ('closed' === $turnkeydir_day_spec) {
                                                    $turnkeydir_week[$turnkeydir_day_name] = 'Closed';
                                                } elseif ('open24' === $turnkeydir_day_spec) {
                                                    $turnkeydir_week[$turnkeydir_day_name] = array('open' => '00:00', 'close' => '23:59');
                                                } elseif (is_array($turnkeydir_day_spec) && $turnkeydir_day_spec) {
                                                    $turnkeydir_first = reset($turnkeydir_day_spec);
                                                    $turnkeydir_last  = end($turnkeydir_day_spec);
                                                    $turnkeydir_week[$turnkeydir_day_name] = array('open' => $turnkeydir_hhmm($turnkeydir_first[0]), 'close' => $turnkeydir_hhmm($turnkeydir_last[1]));
                                                }
                                            }
                                            // Days the stored hours leave out ("Mon-Fri: 9AM-6PM,
                                            // Sun: Closed" has no Saturday) are closed, as on the
                                            // listing page.
                                            if ($turnkeydir_week) {
                                                foreach ($turnkeydir_week_days as $turnkeydir_day_name) {
                                                    if (!isset($turnkeydir_week[$turnkeydir_day_name])) {
                                                        $turnkeydir_week[$turnkeydir_day_name] = 'Closed';
                                                    }
                                                }
                                            }
                                            ?>
                                            <div id="tkd-hours-editor" class="tkd-el-hours-grid"></div>
                                            <input type="hidden" id="working_hours" name="working_hours"
                                                   value="<?php echo esc_attr($current_val); ?>"
                                                   data-week="<?php echo esc_attr(wp_json_encode((object) $turnkeydir_week)); ?>">

                                        <?php elseif ($field['type'] === 'textarea') : ?>
                                            <textarea id="<?php echo esc_attr($fname); ?>"
                                                      name="<?php echo esc_attr($fname); ?>"
                                                      rows="4"
                                                      class="tkd-live-update"
                                                      data-preview-target="preview-<?php echo esc_attr($fname); ?>"
                                                      <?php echo !empty($field['required']) ? 'required' : ''; ?>
                                            ><?php echo esc_textarea($current_val); ?></textarea>

                                        <?php else : ?>
                                            <input type="<?php echo esc_attr($field['type']); ?>"
                                                   id="<?php echo esc_attr($fname); ?>"
                                                   name="<?php echo esc_attr($fname); ?>"
                                                   value="<?php echo esc_attr($current_val); ?>"
                                                   class="tkd-live-update"
                                                   data-preview-target="preview-<?php echo esc_attr($fname); ?>"
                                                   <?php if (isset($field['min'])) echo 'min="' . esc_attr($field['min']) . '"'; ?>
                                                   <?php if (isset($field['max'])) echo 'max="' . esc_attr($field['max']) . '"'; ?>
                                                   <?php if (isset($field['step'])) echo 'step="' . esc_attr($field['step']) . '"'; ?>
                                                   <?php echo !empty($field['required']) ? 'required' : ''; ?>>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
                <?php endforeach; ?>

                <?php
                /**
                 * Action: turnkeydir_edit_listing_sections — extra admin-only
                 * sections after the field sections (Pro: private "Contacts &
                 * details"). Print them with the .tkd-el-section markup above.
                 * This is inside the edit form: Save posts any input here too
                 * and stores it if its name is a listing field (phone,
                 * email_1, site, ...), so never reuse those names; use links
                 * or your own AJAX for actions. Keep wide content (tables,
                 * long e-mails or links) scrolling inside the panel, e.g. a
                 * wrapper with
                 * "width: 0; min-width: 100%; overflow-x: auto" (a plain
                 * overflow-x wrapper is not enough): otherwise the whole
                 * layout grows to fit it and scrolls sideways.
                 *
                 * @since 3.1.4
                 * @param int    $listing_id Listing id.
                 * @param object $listing    Listing row (stdClass) with the admin's edits applied.
                 */
                do_action( 'turnkeydir_edit_listing_sections', (int) $listing_id, $listing );
                ?>

            </div>

            <!-- ═══ SIDEBAR ═══ -->
            <div class="tkd-el-sidebar">

                <!-- Preview Card -->
                <div class="tkd-el-section">
                    <div class="tkd-el-section-header">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php turnkeydir_el_svg( $svg_icons['eye'] ); ?></span>
                            <?php esc_html_e('Preview', 'turnkey-directories'); ?>
                        </h3>
                    </div>
                    <div class="tkd-el-preview-card">
                        <?php
                        // The image the listing shows on the site (never a viewer
                        // page, a marker or an expired photo link).
                        $preview_img = turnkeydir_listing_image($listing, 'admin')['url'];
                        ?>
                        <?php if (!empty($preview_img)) : ?>
                            <img id="tkd-preview-img" class="tkd-el-preview-img"
                                 src="<?php echo esc_url($preview_img); ?>"
                                 alt="<?php echo esc_attr($listing->business_name); ?>">
                        <?php else : ?>
                            <div id="tkd-preview-img" class="tkd-el-no-image">
                                <span class="tkd-el-icon tkd-el-icon-placeholder"><?php turnkeydir_el_svg( $svg_icons['no-image'] ); ?></span>
                            </div>
                        <?php endif; ?>

                        <h4 class="tkd-el-preview-name" id="preview-business_name"><?php echo esc_html( $listing->business_name ); ?></h4>
                        <span class="tkd-el-preview-category" id="preview-business_niche">
                            <?php echo esc_html($listing->business_niche); ?>
                        </span>
                        <div class="tkd-el-preview-location">
                            <span class="tkd-el-icon tkd-el-icon-xs"><?php turnkeydir_el_svg( $svg_icons['pin'] ); ?></span>
                            <span id="preview-city"><?php echo esc_html($listing->city ?? ''); ?></span><?php
                            if (!empty($listing->state)) echo ', <span id="preview-state">' . esc_html($listing->state) . '</span>';
                            ?>
                        </div>
                    </div>
                </div>

                <?php
                // The listing's image: which one the site shows now, the
                // directory owner's own image (upload, paste, remove), the
                // street-view photo (found automatically; "Look up now"
                // searches at once) and the imported photo (read-only).
                $turnkeydir_image_labels = array(
                    'owner'     => __('Owner image', 'turnkey-directories'),
                    'mapillary' => __('Street view', 'turnkey-directories'),
                    'photo'     => __('Imported photo', 'turnkey-directories'),
                    'none'      => __('Placeholder', 'turnkey-directories'),
                );
                $turnkeydir_image_now = turnkeydir_listing_image($listing, 'admin');
                // The label follows the tier (what the site shows). A street
                // view stored as a viewer link whose picture isn't cached yet
                // has no picture here (the admin preview would show the next
                // image in line): the placeholder shows instead.
                $turnkeydir_tier_keys    = array('owner', 'mapillary', 'photo', 'none');
                $turnkeydir_image_key    = $turnkeydir_tier_keys[(int) $turnkeydir_image_now['tier']] ?? $turnkeydir_image_now['source'];
                $turnkeydir_image_label  = $turnkeydir_image_labels[$turnkeydir_image_key] ?? $turnkeydir_image_labels['none'];
                if ('mapillary' === $turnkeydir_image_key && ('mapillary' !== $turnkeydir_image_now['source'] || '' === $turnkeydir_image_now['url'])) {
                    $turnkeydir_image_now['url'] = '';
                    // Its picture is fetched with the Mapillary token: without
                    // one (or with Mapillary off) it never arrives.
                    $turnkeydir_image_label      = TURNKEYDIR_Mapillary_API::has_token()
                        ? __('Street view (picture not ready yet)', 'turnkey-directories')
                        : __('Street view (no picture until Mapillary is set up)', 'turnkey-directories');
                }
                $turnkeydir_own_image = trim((string) ($listing->custom_featured_image ?? ''));
                $turnkeydir_street    = TURNKEYDIR_Mapillary_API::listing_street_status($listing);
                $turnkeydir_imported  = TURNKEYDIR_Listing_Image::imported_photo_url($listing);
                ?>
                <!-- Image -->
                <div class="tkd-el-section tkd-el-image-panel" id="tkd-image-panel">
                    <div class="tkd-el-section-header">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php turnkeydir_el_svg( $svg_icons['image'] ); ?></span>
                            <?php esc_html_e('Featured Image', 'turnkey-directories'); ?>
                        </h3>
                    </div>
                    <div class="tkd-el-section-body">
                        <div class="tkd-el-image-now">
                            <div class="tkd-el-image-now-thumb" id="tkd-image-now-thumb">
                                <?php if ('' !== $turnkeydir_image_now['url']) : ?>
                                    <img id="tkd-image-now-img" src="<?php echo esc_url($turnkeydir_image_now['url']); ?>" alt="">
                                <?php else : ?>
                                    <img id="tkd-image-now-img" alt="" hidden>
                                <?php endif; ?>
                                <span class="tkd-el-image-now-empty" id="tkd-image-now-empty"<?php echo '' !== $turnkeydir_image_now['url'] ? ' hidden' : ''; ?>><span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['no-image'] ); ?></span></span>
                            </div>
                            <div class="tkd-el-image-now-text">
                                <span class="tkd-el-image-now-caption"><?php esc_html_e('Shown now', 'turnkey-directories'); ?></span>
                                <span class="tkd-el-image-source" id="tkd-image-source" data-source="<?php echo esc_attr($turnkeydir_image_key); ?>"><?php echo esc_html($turnkeydir_image_label); ?></span>
                            </div>
                        </div>
                        <p class="tkd-el-dropzone-hint tkd-el-image-order"><?php esc_html_e('Your own image is shown first, then the street-view photo, then the imported photo.', 'turnkey-directories'); ?></p>

                        <h4 class="tkd-el-image-subhead"><?php esc_html_e('Your image', 'turnkey-directories'); ?></h4>
                        <div class="tkd-el-dropzone" id="tkd-dropzone">
                            <span class="tkd-el-icon tkd-el-dropzone-icon"><?php turnkeydir_el_svg( $svg_icons['upload'] ); ?></span>
                            <p class="tkd-el-dropzone-text">
                                <?php echo wp_kses(
                                    sprintf(
                                        /* translators: %s: "click to browse" wrapped in <strong> tags */
                                        __('Drag & drop or %s', 'turnkey-directories'),
                                        '<strong>' . esc_html__('click to browse', 'turnkey-directories') . '</strong>'
                                    ),
                                    array('strong' => array())
                                ); ?>
                            </p>
                            <p class="tkd-el-dropzone-hint">
                                <?php esc_html_e('JPEG, PNG, GIF, WebP, HEIC, AVIF, BMP, TIFF - Max 50MB', 'turnkey-directories'); ?>
                            </p>
                            <input type="file" id="tkd-image-upload" accept="image/jpeg,image/png,image/gif,image/webp,image/heic,image/heif,image/avif,image/bmp,image/tiff,.heic,.heif,.avif">
                        </div>

                        <div id="tkd-upload-preview" class="tkd-el-upload-preview" style="display:none;">
                            <?php
                            // PR-17 (audit §11 Medium): preview thumbnail of
                            // the file the admin just selected. Empty alt
                            // would be wrong here because the image IS the
                            // confirmation that the right file was picked;
                            // the filename / size below the thumb give the
                            // textual confirmation but keyboard / screen-
                            // reader users should still be told the
                            // thumbnail is the upload preview.
                            ?>
                            <img id="tkd-upload-thumb" src="" alt="<?php esc_attr_e('Selected image preview', 'turnkey-directories'); ?>">
                            <div class="tkd-el-upload-preview-info">
                                <div class="tkd-el-upload-preview-name" id="tkd-upload-name"></div>
                                <div class="tkd-el-upload-preview-size" id="tkd-upload-size"></div>
                            </div>
                            <button type="button" class="tkd-el-upload-remove" id="tkd-upload-remove" title="<?php esc_attr_e('Remove', 'turnkey-directories'); ?>">
                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['x'] ); ?></span>
                            </button>
                        </div>

                        <div id="tkd-upload-progress" style="display:none;">
                            <div class="tkd-el-progress-bar">
                                <div class="tkd-el-progress-bar-fill indeterminate" id="tkd-progress-fill"></div>
                            </div>
                        </div>

                        <?php
                        // The listing's own image (uploaded above, pasted here, or
                        // chosen by the business owner). Saved to the listing
                        // itself; an emptied field removes it. The street-view
                        // photo is found automatically and isn't edited here.
                        ?>
                        <div class="tkd-el-field-group tkd-el-paste-url">
                            <label for="custom_featured_image"><?php esc_html_e('Or paste image URL', 'turnkey-directories'); ?></label>
                            <input type="url" id="custom_featured_image" name="custom_featured_image"
                                   value="<?php echo esc_attr((string) ($listing->custom_featured_image ?? '')); ?>"
                                   placeholder="https://">
                            <?php // The value shown: Save changes the image only when the field above was changed here. ?>
                            <input type="hidden" id="custom_featured_image_shown" name="custom_featured_image_shown"
                                   value="<?php echo esc_attr((string) ($listing->custom_featured_image ?? '')); ?>">
                            <p class="tkd-el-dropzone-hint">
                                <?php esc_html_e('A pasted link is used after you save.', 'turnkey-directories'); ?>
                            </p>
                        </div>
                        <div class="tkd-el-image-actions">
                            <button type="button" class="tkd-el-btn tkd-el-btn-danger" id="tkd-remove-custom-image"<?php echo '' === $turnkeydir_own_image ? ' hidden' : ''; ?>>
                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['x'] ); ?></span>
                                <?php esc_html_e('Remove custom image', 'turnkey-directories'); ?>
                            </button>
                        </div>

                        <h4 class="tkd-el-image-subhead"><?php esc_html_e('Street view', 'turnkey-directories'); ?></h4>
                        <p class="tkd-el-street-status" id="tkd-street-status" data-state="<?php echo esc_attr($turnkeydir_street['state']); ?>">
                            <span class="tkd-el-street-dot" aria-hidden="true"></span>
                            <span id="tkd-street-text"><?php echo esc_html($turnkeydir_street['text']); ?></span>
                        </p>
                        <div class="tkd-el-image-actions">
                            <button type="button" class="tkd-el-btn" id="tkd-street-lookup"<?php echo $turnkeydir_street['can_lookup'] ? '' : ' hidden'; ?>>
                                <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['search'] ); ?></span>
                                <span class="tkd-el-street-lookup-label"><?php esc_html_e('Look up now', 'turnkey-directories'); ?></span>
                            </button>
                            <?php if ('' !== $turnkeydir_street['link']) : ?>
                                <a class="tkd-el-btn" id="tkd-street-settings" href="<?php echo esc_url($turnkeydir_street['link']); ?>"><?php esc_html_e('Open Mapillary settings', 'turnkey-directories'); ?></a>
                            <?php endif; ?>
                        </div>
                        <p class="tkd-el-dropzone-hint" id="tkd-street-hint"<?php echo $turnkeydir_street['can_lookup'] ? '' : ' hidden'; ?>>
                            <?php esc_html_e('Uses the saved map location. Found photos are shown when the listing has no image of its own.', 'turnkey-directories'); ?>
                        </p>

                        <h4 class="tkd-el-image-subhead"><?php esc_html_e('Imported photo', 'turnkey-directories'); ?></h4>
                        <?php if ('' !== $turnkeydir_imported) : ?>
                            <div class="tkd-el-image-now">
                                <a class="tkd-el-image-now-thumb" href="<?php echo esc_url($turnkeydir_imported); ?>" target="_blank" rel="noopener noreferrer">
                                    <img src="<?php echo esc_url($turnkeydir_imported); ?>" alt="<?php esc_attr_e('Imported photo', 'turnkey-directories'); ?>" loading="lazy">
                                </a>
                                <p class="tkd-el-dropzone-hint"><?php esc_html_e('From your imported data. It can\'t be changed here; it is shown when there is no other image.', 'turnkey-directories'); ?></p>
                            </div>
                        <?php else : ?>
                            <p class="tkd-el-dropzone-hint"><?php esc_html_e('No imported photo.', 'turnkey-directories'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Info -->
                <div class="tkd-el-section">
                    <div class="tkd-el-section-header">
                        <h3 class="tkd-el-section-title">
                            <span class="tkd-el-icon tkd-el-icon-section"><?php turnkeydir_el_svg( $svg_icons['info'] ); ?></span>
                            <?php esc_html_e('Listing Info', 'turnkey-directories'); ?>
                        </h3>
                    </div>
                    <div class="tkd-el-info-grid">
                        <div class="tkd-el-info-row">
                            <span class="tkd-el-info-label"><?php esc_html_e('Listing ID', 'turnkey-directories'); ?></span>
                            <span class="tkd-el-info-value">#<?php echo esc_html($listing_id); ?></span>
                        </div>
                        <div class="tkd-el-info-row">
                            <span class="tkd-el-info-label"><?php esc_html_e('Status', 'turnkey-directories'); ?></span>
                            <?php if ($is_edited) : ?>
                                <span class="tkd-el-status-badge tkd-el-status-edited"><?php esc_html_e('Edited', 'turnkey-directories'); ?></span>
                            <?php else : ?>
                                <span class="tkd-el-status-badge tkd-el-status-default"><?php esc_html_e('Default', 'turnkey-directories'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="tkd-el-info-row">
                            <span class="tkd-el-info-label"><?php esc_html_e('Overrides', 'turnkey-directories'); ?></span>
                            <span class="tkd-el-info-value"><?php echo esc_html( count($overrides) ); ?> <?php esc_html_e('fields', 'turnkey-directories'); ?></span>
                        </div>

                        <!-- Claimed / Sponsored toggles -->
                        <div class="tkd-el-toggle-row">
                            <span class="tkd-el-toggle-label"><?php esc_html_e('Claimed', 'turnkey-directories'); ?></span>
                            <label class="tkd-el-switch">
                                <input type="checkbox" name="claimed" value="1"
                                       <?php checked(!empty($listing->claimed)); ?>>
                                <span class="tkd-el-switch-slider"></span>
                            </label>
                        </div>
                        <div class="tkd-el-toggle-row">
                            <span class="tkd-el-toggle-label"><?php esc_html_e('Sponsored', 'turnkey-directories'); ?></span>
                            <label class="tkd-el-switch">
                                <input type="checkbox" name="sponsored" value="1"
                                       <?php checked(!empty($listing->sponsored)); ?>>
                                <span class="tkd-el-switch-slider"></span>
                            </label>
                        </div>
                        <div class="tkd-el-toggle-row">
                            <span class="tkd-el-toggle-label"><?php esc_html_e('Verified', 'turnkey-directories'); ?></span>
                            <label class="tkd-el-switch">
                                <input type="checkbox" name="verified" value="1"
                                       <?php checked(!empty($listing->verified)); ?>>
                                <span class="tkd-el-switch-slider"></span>
                            </label>
                        </div>
                        <div class="tkd-el-toggle-row">
                            <span class="tkd-el-toggle-label"><?php esc_html_e('Priority Boost', 'turnkey-directories'); ?></span>
                            <label class="tkd-el-switch">
                                <input type="checkbox" name="priority_boost" value="1"
                                       <?php checked(!empty($listing->priority_boost)); ?>>
                                <span class="tkd-el-switch-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

            </div><!-- /.tkd-el-sidebar -->

        </div><!-- /.tkd-el-layout -->

        <!-- Sticky Save Bar -->
        <div class="tkd-el-sticky-bar">
            <div class="tkd-el-sticky-bar-left">
                <div class="tkd-el-unsaved-indicator">
                    <span class="tkd-el-unsaved-dot"></span>
                    <?php esc_html_e('Unsaved changes', 'turnkey-directories'); ?>
                </div>
            </div>
            <div class="tkd-el-sticky-bar-right">
                <a href="<?php echo esc_url(admin_url('admin.php?page=turnkeydir-dashboard&tab=listings')); ?>"
                   class="tkd-el-btn">
                    <?php esc_html_e('Cancel', 'turnkey-directories'); ?>
                </a>
                <button type="submit" class="tkd-el-btn tkd-el-btn-primary" id="tkd-save-btn">
                    <span class="tkd-el-icon"><?php turnkeydir_el_svg( $svg_icons['save'] ); ?></span>
                    <span class="tkd-el-save-text"><?php esc_html_e('Save Changes', 'turnkey-directories'); ?></span>
                </button>
            </div>
        </div>

    </form>

</div>

