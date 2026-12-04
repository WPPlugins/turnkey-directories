<?php
/**
 * Settings Tab - Sub-tabbed Layout
 * Horizontal sub-tabs: Appearance, Directory, Integrations, SEO
 * Each panel has its own Save button for easy access.
 */

// Exit if accessed directly (PR-19, audit Section 6 - WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from admin-tabs.php inside TURNKEYDIR_Admin::render_dashboard() — method scope, not global.

$google_oauth = new TURNKEYDIR_Google_OAuth();
$google_connected = $google_oauth->is_connected();
$mapillary_configured = !empty(turnkeydir_get_secret('turnkeydir_mapillary_client_token', ''));

global $wpdb;
$table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from $wpdb->prefix + plugin constant; admin-screen stats.
$total_listings = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
// Street-view card: the same numbers the Refresh Images progress shows
// (listings with a location, street-view photos found, and listings where
// the search found no street view).
$mapillary_stats         = TURNKEYDIR_Admin::get_mapillary_stats();
$listings_with_coords    = $mapillary_stats['total_with_coords'];
$listings_with_images    = $mapillary_stats['with_images'];
$listings_needing_images = $mapillary_stats['no_coverage'];

$sub_tabs = array(
    'appearance'   => array('label' => __('Appearance', 'turnkey-directories'),    'icon' => 'dashicons-art'),
);
$sub_tabs['integrations'] = array('label' => __('Integrations', 'turnkey-directories'), 'icon' => 'dashicons-admin-links');

/**
 * Extension point: add-ons can register additional settings sub-tabs
 * (slug => array with 'label' and 'icon'). Unknown slugs in the request
 * fall back to 'appearance' below, so this is safe with no add-on active.
 */
$sub_tabs = apply_filters( 'turnkeydir_settings_subtabs', $sub_tabs );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
$active_subtab = ( isset($_GET['subtab']) && is_scalar($_GET['subtab']) ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'appearance';
if (!isset($sub_tabs[$active_subtab])) {
    $active_subtab = 'appearance';
}
?>
<div class="tkd-settings-content-wrapper">
    <div class="tkd-tab-header">
        <h2><?php esc_html_e('Settings', 'turnkey-directories'); ?></h2>
        <p class="tkd-tab-description"><?php esc_html_e('Configure your directory appearance, connections, and other settings.', 'turnkey-directories'); ?></p>
    </div>

    <!-- Sub-tab navigation -->
    <nav class="tkd-subtab-nav" role="tablist">
        <?php foreach ($sub_tabs as $key => $st): ?>
        <button type="button"
                class="tkd-subtab-btn<?php echo ($key === $active_subtab) ? ' active' : ''; ?>"
                data-subtab="<?php echo esc_attr($key); ?>"
                role="tab"
                aria-selected="<?php echo ($key === $active_subtab) ? 'true' : 'false'; ?>">
            <span class="dashicons <?php echo esc_attr($st['icon']); ?>"></span>
            <?php echo esc_html($st['label']); ?>
        </button>
        <?php endforeach; ?>
    </nav>

    <form method="post" id="tkd-settings-form">
        <?php wp_nonce_field('turnkeydir_save_settings', 'nonce', false); ?>

        <!-- ==================== APPEARANCE ==================== -->
        <div class="tkd-subtab-panel<?php echo $active_subtab === 'appearance' ? ' active' : ''; ?>" data-subtab="appearance" role="tabpanel">
            <div class="tkd-subtab-grid">

                <!-- Colors -->
                <div class="tkd-settings-card">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-art"></span>
                        <h3><?php esc_html_e('Colors', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <?php
                        $color_fields = array(
                            array('id' => 'turnkeydir_main_background_color', 'label' => __('Background Color', 'turnkey-directories'), 'desc' => __('Background behind glass cards', 'turnkey-directories'), 'default' => '#f8f9fa'),
                            array('id' => 'turnkeydir_accent_color',         'label' => __('Accent / Brand Color', 'turnkey-directories'), 'desc' => __('Buttons, borders, highlights', 'turnkey-directories'), 'default' => '#1A5BFA'),
                            array('id' => 'turnkeydir_text_color',           'label' => __('Text Color', 'turnkey-directories'), 'desc' => __('Main text color', 'turnkey-directories'), 'default' => '#1a1a1a'),
                        );
                        foreach ($color_fields as $cf):
                            $val = get_option($cf['id'], $cf['default']) ?: $cf['default'];
                        ?>
                        <div class="tkd-settings-field-compact">
                            <label for="<?php echo esc_attr($cf['id']); ?>"><?php echo esc_html($cf['label']); ?></label>
                            <div class="tkd-color-picker-group">
                                <div class="tkd-color-swatch" style="background-color: <?php echo esc_attr($val); ?>;" data-target="<?php echo esc_attr($cf['id']); ?>"></div>
                                <input type="color" class="tkd-color-native" value="<?php echo esc_attr($val); ?>" data-target="<?php echo esc_attr($cf['id']); ?>" />
                                <input type="text" id="<?php echo esc_attr($cf['id']); ?>" name="<?php echo esc_attr($cf['id']); ?>" value="<?php echo esc_attr($val); ?>" class="tkd-color-hex" maxlength="7" pattern="#[0-9a-fA-F]{6}" placeholder="#000000" />
                            </div>
                            <p class="description"><?php echo esc_html($cf['desc']); ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Typography -->
                <div class="tkd-settings-card">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-editor-textcolor"></span>
                        <h3><?php esc_html_e('Typography', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <div class="tkd-settings-field-compact">
                            <label for="turnkeydir_font_family"><?php esc_html_e('Font Family', 'turnkey-directories'); ?></label>
                            <?php // Only fonts that actually render are offered: Inter ships
                                  // with the plugin (public/vendor/inter); the rest are OS fonts.
                                  // No remote font service is ever contacted. ?>
                            <select id="turnkeydir_font_family" name="turnkeydir_font_family" class="tkd-select-compact">
                                <optgroup label="<?php esc_attr_e('Bundled Font', 'turnkey-directories'); ?>">
                                    <option value="Inter" <?php selected(get_option('turnkeydir_font_family', 'Inter'), 'Inter'); ?>>Inter</option>
                                </optgroup>
                                <optgroup label="<?php esc_attr_e('System Fonts', 'turnkey-directories'); ?>">
                                    <option value="Arial" <?php selected(get_option('turnkeydir_font_family', 'Inter'), 'Arial'); ?>>Arial</option>
                                    <option value="Helvetica" <?php selected(get_option('turnkeydir_font_family', 'Inter'), 'Helvetica'); ?>>Helvetica</option>
                                    <option value="Georgia" <?php selected(get_option('turnkeydir_font_family', 'Inter'), 'Georgia'); ?>>Georgia</option>
                                    <option value="Verdana" <?php selected(get_option('turnkeydir_font_family', 'Inter'), 'Verdana'); ?>>Verdana</option>
                                </optgroup>
                            </select>
                        </div>

                        <div class="tkd-typography-separator"></div>

                        <div class="tkd-typography-columns">
                            <div class="tkd-typography-section">
                                <h4 class="tkd-typography-heading"><?php esc_html_e('Sizes & Weights', 'turnkey-directories'); ?></h4>
                                <?php
                                $elements = array(
                                    'h1' => array('label' => 'H1', 'default_size' => '32', 'default_weight' => '700', 'max_size' => '72'),
                                    'h2' => array('label' => 'H2', 'default_size' => '24', 'default_weight' => '600', 'max_size' => '60'),
                                    'h3' => array('label' => 'H3', 'default_size' => '20', 'default_weight' => '600', 'max_size' => '48'),
                                    'h4' => array('label' => 'H4', 'default_size' => '18', 'default_weight' => '600', 'max_size' => '36'),
                                    'p'  => array('label' => 'P',  'default_size' => '16', 'default_weight' => '400', 'max_size' => '24'),
                                );
                                foreach ($elements as $tag => $config):
                                ?>
                                <div class="tkd-typography-row">
                                    <label class="tkd-typography-label"><?php echo esc_html($config['label']); ?></label>
                                    <div class="tkd-typography-controls">
                                        <input type="number" id="turnkeydir_<?php echo esc_attr($tag); ?>_size" name="turnkeydir_<?php echo esc_attr($tag); ?>_size"
                                               value="<?php echo esc_attr(get_option("turnkeydir_{$tag}_size", $config['default_size'])); ?>"
                                               min="10" max="<?php echo esc_attr($config['max_size']); ?>" step="0.5" class="tkd-typography-size" />
                                        <select id="turnkeydir_<?php echo esc_attr($tag); ?>_size_unit" name="turnkeydir_<?php echo esc_attr($tag); ?>_size_unit" class="tkd-typography-unit">
                                            <option value="px" <?php selected(get_option("turnkeydir_{$tag}_size_unit", 'px'), 'px'); ?>>px</option>
                                            <option value="em" <?php selected(get_option("turnkeydir_{$tag}_size_unit", 'px'), 'em'); ?>>em</option>
                                            <option value="rem" <?php selected(get_option("turnkeydir_{$tag}_size_unit", 'px'), 'rem'); ?>>rem</option>
                                        </select>
                                        <select id="turnkeydir_<?php echo esc_attr($tag); ?>_weight" name="turnkeydir_<?php echo esc_attr($tag); ?>_weight" class="tkd-typography-weight">
                                            <option value="400" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '400'); ?>>400</option>
                                            <option value="500" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '500'); ?>>500</option>
                                            <option value="600" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '600'); ?>>600</option>
                                            <option value="700" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '700'); ?>>700</option>
                                            <option value="800" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '800'); ?>>800</option>
                                            <option value="900" <?php selected(get_option("turnkeydir_{$tag}_weight", $config['default_weight']), '900'); ?>>900</option>
                                        </select>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="tkd-typography-section">
                                <h4 class="tkd-typography-heading"><?php esc_html_e('Global', 'turnkey-directories'); ?></h4>
                                <div class="tkd-typography-row">
                                    <label class="tkd-typography-label"><?php esc_html_e('Line Height', 'turnkey-directories'); ?></label>
                                    <input type="number" id="turnkeydir_line_height" name="turnkeydir_line_height"
                                           value="<?php echo esc_attr(get_option('turnkeydir_line_height', '1.5')); ?>"
                                           min="0.8" max="3.0" step="0.1" class="tkd-typography-size" />
                                </div>
                                <div class="tkd-typography-row">
                                    <label class="tkd-typography-label"><?php esc_html_e('Letter Spacing', 'turnkey-directories'); ?></label>
                                    <div class="tkd-typography-controls">
                                        <input type="number" id="turnkeydir_letter_spacing" name="turnkeydir_letter_spacing"
                                               value="<?php echo esc_attr(get_option('turnkeydir_letter_spacing', '0')); ?>"
                                               min="-2" max="5" step="0.1" class="tkd-typography-size" />
                                        <select id="turnkeydir_letter_spacing_unit" name="turnkeydir_letter_spacing_unit" class="tkd-typography-unit">
                                            <option value="px" <?php selected(get_option('turnkeydir_letter_spacing_unit', 'px'), 'px'); ?>>px</option>
                                            <option value="em" <?php selected(get_option('turnkeydir_letter_spacing_unit', 'px'), 'em'); ?>>em</option>
                                            <option value="rem" <?php selected(get_option('turnkeydir_letter_spacing_unit', 'px'), 'rem'); ?>>rem</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="tkd-typography-row">
                                    <label class="tkd-typography-label"><?php esc_html_e('Transform', 'turnkey-directories'); ?></label>
                                    <select id="turnkeydir_text_transform" name="turnkeydir_text_transform" class="tkd-typography-weight">
                                        <option value="none" <?php selected(get_option('turnkeydir_text_transform', 'none'), 'none'); ?>><?php esc_html_e('None', 'turnkey-directories'); ?></option>
                                        <option value="capitalize" <?php selected(get_option('turnkeydir_text_transform', 'none'), 'capitalize'); ?>><?php esc_html_e('Capitalize', 'turnkey-directories'); ?></option>
                                        <option value="uppercase" <?php selected(get_option('turnkeydir_text_transform', 'none'), 'uppercase'); ?>><?php esc_html_e('Uppercase', 'turnkey-directories'); ?></option>
                                        <option value="lowercase" <?php selected(get_option('turnkeydir_text_transform', 'none'), 'lowercase'); ?>><?php esc_html_e('Lowercase', 'turnkey-directories'); ?></option>
                                    </select>
                                </div>
                                <div class="tkd-typography-row">
                                    <label class="tkd-typography-label"><?php esc_html_e('Italic', 'turnkey-directories'); ?></label>
                                    <input type="hidden" name="turnkeydir_font_italic" value="0" />
                                    <input type="checkbox" id="turnkeydir_font_italic" name="turnkeydir_font_italic" value="1" <?php checked(get_option('turnkeydir_font_italic', 0), 1); ?> />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            <div class="tkd-subtab-save tkd-savebar-proxied">
                <button type="button" class="tkd-btn-compact tkd-btn-primary tkd-save-settings-btn"><?php esc_html_e('Save Settings', 'turnkey-directories'); ?></button>
            </div>
        </div>

        <!-- ==================== INTEGRATIONS ==================== -->
        <div class="tkd-subtab-panel<?php echo $active_subtab === 'integrations' ? ' active' : ''; ?>" data-subtab="integrations" role="tabpanel">
            <div class="tkd-subtab-grid">

                <!-- Mapillary Settings — spans both grid rows so the shorter Credit
                     and API Connections cards stack in the right column. -->
                <div class="tkd-settings-card tkd-card-tall">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-camera"></span>
                        <h3><?php esc_html_e('Mapillary', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <div class="tkd-settings-field-compact">
                            <label>
                                <input type="hidden" name="turnkeydir_mapillary_enable" value="0" />
                                <input type="checkbox" name="turnkeydir_mapillary_enable" value="1" <?php checked(get_option('turnkeydir_mapillary_enable'), 1); ?> />
                                <?php esc_html_e('Enable Mapillary Images', 'turnkey-directories'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Fetch street view images during import', 'turnkey-directories'); ?></p>
                        </div>
                        <div class="tkd-settings-field-compact">
                            <label for="turnkeydir_mapillary_client_token"><?php esc_html_e('Client Token', 'turnkey-directories'); ?></label>
                            <?php
                            // The stored token is never echoed back into the
                            // page (secrets stay encrypted at rest); an empty
                            // submission keeps the saved value.
                            ?>
                            <input type="password" id="turnkeydir_mapillary_client_token" name="turnkeydir_mapillary_client_token"
                                   value="" autocomplete="off"
                                   class="tkd-input-compact"
                                   placeholder="<?php echo $mapillary_configured ? esc_attr__('Saved — enter a new token to replace', 'turnkey-directories') : 'MLY|...'; ?>" />
                            <p class="description">
                                <a href="https://www.mapillary.com/developer/api-documentation" target="_blank"><?php esc_html_e('Get token', 'turnkey-directories'); ?></a>
                                <?php if ($mapillary_configured) : ?>
                                    · <?php esc_html_e('Leave blank to keep the saved token.', 'turnkey-directories'); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="tkd-settings-field-compact">
                            <label for="turnkeydir_mapillary_view_mode"><?php esc_html_e('View Mode', 'turnkey-directories'); ?></label>
                            <select id="turnkeydir_mapillary_view_mode" name="turnkeydir_mapillary_view_mode" class="tkd-select-compact">
                                <option value="classic" <?php selected(get_option('turnkeydir_mapillary_view_mode', 'classic'), 'classic'); ?>><?php esc_html_e('Classic', 'turnkey-directories'); ?></option>
                                <option value="split" <?php selected(get_option('turnkeydir_mapillary_view_mode', 'classic'), 'split'); ?>><?php esc_html_e('Split', 'turnkey-directories'); ?></option>
                                <option value="full-image" <?php selected(get_option('turnkeydir_mapillary_view_mode', 'classic'), 'full-image'); ?>><?php esc_html_e('Full Image', 'turnkey-directories'); ?></option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Credit / Attribution (opt-in, default off — WP.org Guideline 10) -->
                <div class="tkd-settings-card">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-heart"></span>
                        <h3><?php esc_html_e('Credit', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <div class="tkd-settings-field-compact">
                            <label>
                                <input type="hidden" name="turnkeydir_show_powered_by" value="0" />
                                <input type="checkbox" name="turnkeydir_show_powered_by" value="1" <?php checked(get_option('turnkeydir_show_powered_by', '0'), '1'); ?> />
                                <?php esc_html_e('Show a small "Pwrd by turnkey.directories" credit on your niche search pages', 'turnkey-directories'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Off by default. When enabled, one small nofollow credit link appears at the foot of the first page of each niche search page, including the directory landing page, and nowhere else.', 'turnkey-directories'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Structured data -->
                <div class="tkd-settings-card">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-star-filled"></span>
                        <h3><?php esc_html_e('Search Results (Structured Data)', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <div class="tkd-settings-field-compact">
                            <label>
                                <input type="hidden" name="turnkeydir_schema_imported_ratings" value="0" />
                                <input type="checkbox" name="turnkeydir_schema_imported_ratings" value="1" <?php checked(get_option('turnkeydir_schema_imported_ratings', '1'), '1'); ?> />
                                <?php esc_html_e('Include imported ratings in structured data', 'turnkey-directories'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Adds the star rating and review count imported with a listing (for example from Google) to the listing\'s schema.org data. Google\'s guidelines ask for ratings collected on your own site; turn this off to only publish those. Reviews collected on your site always take priority.', 'turnkey-directories'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- API Connections -->
                <div class="tkd-settings-card">
                    <div class="tkd-settings-card-header">
                        <span class="dashicons dashicons-admin-links"></span>
                        <h3><?php esc_html_e('API Connections', 'turnkey-directories'); ?></h3>
                    </div>
                    <div class="tkd-settings-card-content">
                        <div class="tkd-connection-item-compact">
                            <div class="tkd-connection-info-compact">
                                <span class="dashicons dashicons-admin-links"></span>
                                <div>
                                    <strong><?php esc_html_e('Google Services', 'turnkey-directories'); ?></strong>
                                    <span class="tkd-status-badge-compact <?php echo $google_connected ? 'connected' : 'disconnected'; ?>">
                                        <?php echo $google_connected ? esc_html__('Connected', 'turnkey-directories') : esc_html__('Disabled', 'turnkey-directories'); ?>
                                    </span>
                                    <?php
                                    $google_connected_at = (int) get_option('turnkeydir_google_connected_at', 0);
                                    $google_last_error   = (string) get_option('turnkeydir_google_last_error', '');
                                    // Why Google ended the connection, else the last failed
                                    // token refresh. Guarded: older OAuth classes lack these.
                                    $google_ended_message  = '';
                                    $google_refresh_error  = '';
                                    $google_reconnect_url  = method_exists($google_oauth, 'get_reconnect_url') ? (string) $google_oauth->get_reconnect_url() : admin_url('admin.php?page=turnkeydir-wizard&section=google');
                                    if (!$google_connected && method_exists($google_oauth, 'get_ended_connection') && method_exists($google_oauth, 'get_ended_message')) {
                                        $google_ended = $google_oauth->get_ended_connection();
                                        if (!empty($google_ended)) {
                                            $google_ended_message = (string) $google_oauth->get_ended_message($google_ended);
                                        }
                                    }
                                    if ('' === $google_ended_message && method_exists($google_oauth, 'get_last_refresh_error')) {
                                        $google_refresh_error = (string) $google_oauth->get_last_refresh_error();
                                    }
                                    if ($google_connected && $google_connected_at) : ?>
                                        <p class="description"><?php
                                        // wp_date(): connected_at is a real Unix timestamp (date_i18n() would read it as local time).
                                        /* translators: %s: human-readable date */
                                        echo esc_html( sprintf( __('Connected since %s', 'turnkey-directories'), wp_date( (string) get_option('date_format', 'F j, Y'), $google_connected_at ) ) );
                                        ?></p>
                                    <?php endif; ?>
                                    <?php if ($google_ended_message !== '') : ?>
                                        <p class="description">
                                            <?php echo esc_html($google_ended_message); ?>
                                            <a href="<?php echo esc_url($google_reconnect_url); ?>"><?php esc_html_e('Reconnect Google', 'turnkey-directories'); ?></a>
                                        </p>
                                    <?php elseif ($google_refresh_error !== '') : ?>
                                        <p class="description"><?php
                                        /* translators: %s: error message from the last Google API call */
                                        echo esc_html( sprintf( __('Last error: %s', 'turnkey-directories'), $google_refresh_error ) );
                                        ?></p>
                                    <?php elseif (!$google_connected && $google_last_error !== '') : ?>
                                        <p class="description"><?php
                                        /* translators: %s: error message from the last Google API call */
                                        echo esc_html( sprintf( __('Last error: %s', 'turnkey-directories'), $google_last_error ) );
                                        ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="tkd-connection-item-compact">
                            <div class="tkd-connection-info-compact">
                                <span class="dashicons dashicons-camera"></span>
                                <div>
                                    <strong><?php esc_html_e('Mapillary API', 'turnkey-directories'); ?></strong>
                                    <span class="tkd-status-badge-compact <?php echo $mapillary_configured ? 'connected' : 'disconnected'; ?>">
                                        <?php echo $mapillary_configured ? esc_html__('Configured', 'turnkey-directories') : esc_html__('Not Configured', 'turnkey-directories'); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Image Coverage — full-width card below the two-column grid -->
            <?php if ($listings_with_coords > 0): ?>
            <div class="tkd-coverage-card">
                <div class="tkd-coverage-inner">
                    <div class="tkd-coverage-stats" id="tkd-mapillary-stats">
                        <div class="tkd-coverage-stat">
                            <span class="tkd-coverage-stat-value" id="tkd-stat-coverage"><?php echo esc_html( round(($listings_with_images / $listings_with_coords) * 100, 1) ); ?>%</span>
                            <span class="tkd-coverage-stat-label"><?php esc_html_e('Street-view coverage', 'turnkey-directories'); ?></span>
                        </div>
                        <div class="tkd-coverage-stat">
                            <span class="tkd-coverage-stat-value" id="tkd-stat-with-images"><?php echo esc_html( number_format($listings_with_images) ); ?></span>
                            <span class="tkd-coverage-stat-label"><?php esc_html_e('Street-view photos', 'turnkey-directories'); ?></span>
                        </div>
                        <div class="tkd-coverage-stat">
                            <span class="tkd-coverage-stat-value" id="tkd-stat-no-coverage"><?php echo esc_html( number_format($listings_needing_images) ); ?></span>
                            <span class="tkd-coverage-stat-label"><?php esc_html_e('No street view nearby', 'turnkey-directories'); ?></span>
                        </div>
                    </div>
                    <div class="tkd-coverage-actions">
                        <?php
                        // Refresh Images: every listing with a location is
                        // searched again in the background (the fast
                        // street-view search, mode recheck); photos shown now
                        // stay until a newer one is found. Progress shows in
                        // this card (turnkeydir-mapillary-progress.js).
                        ?>
                        <button type="button" id="tkd-refresh-mapillary" class="tkd-btn-compact">
                            <span class="dashicons dashicons-update"></span>
                            <?php esc_html_e('Refresh Images', 'turnkey-directories'); ?>
                        </button>
                    </div>
                </div>
                <?php TURNKEYDIR_Mapillary_API::render_fast_panel(); ?>
                <?php $turnkeydir_renewal_status = TURNKEYDIR_Mapillary_API::refresh_status_text(); ?>
                <?php if ('' !== $turnkeydir_renewal_status) : ?>
                <p class="tkd-mapillary-renewal" style="margin:8px 0 0; font-size:12px; line-height:1.4; opacity:0.8;"><?php echo esc_html($turnkeydir_renewal_status); ?></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="tkd-subtab-save tkd-savebar-proxied">
                <button type="button" class="tkd-btn-compact tkd-btn-primary tkd-save-settings-btn"><?php esc_html_e('Save Settings', 'turnkey-directories'); ?></button>
            </div>
        </div>

    </form>

    <?php if ( has_action( 'turnkeydir_render_ad_banner_settings' ) ) : ?>
    <!-- ==================== AD BANNERS (rendered by an add-on; outside the settings form — uses its own AJAX save) ==================== -->
    <div class="tkd-subtab-panel<?php echo $active_subtab === 'ad-banners' ? ' active' : ''; ?>" data-subtab="ad-banners" role="tabpanel">
        <?php do_action( 'turnkeydir_render_ad_banner_settings' ); ?>
    </div>
    <?php endif; ?>
</div>

<?php
// The street-view card runs through the progress script of the fast
// street-view search (registered on the plugin's screens); WordPress drops a
// script whose dependency isn't registered, hence the check.
$turnkeydir_settings_deps = wp_script_is( 'turnkeydir-mapillary-progress', 'registered' ) ? array( 'jquery', 'turnkeydir-mapillary-progress' ) : array( 'jquery' );
wp_enqueue_script( 'turnkeydir-settings-tab', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-settings-tab.js', $turnkeydir_settings_deps, turnkeydir_asset_version( 'admin/js/turnkeydir-settings-tab.js' ), true );
wp_add_inline_script( 'turnkeydir-settings-tab', 'window.turnkeydirSettingsTab = ' . wp_json_encode( array(
    'saving'        => esc_html__( 'Saving...', 'turnkey-directories' ),
    'settingsSaved' => esc_html__( 'Settings saved.', 'turnkey-directories' ),
    'nonce'         => wp_create_nonce( 'turnkeydir_nonce' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>
