<?php

/**
 * Admin Settings Module
 * Handles all settings-related functionality
 * 
 * @since 2.0.0
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Admin_Settings {

    /**
     * Initialize settings module
     */
    public function __construct() {
        // Hook admin init for registering settings
        add_action('admin_init', array($this, 'register_plugin_settings'));
    }

    /**
     * Register plugin settings using the Settings API
     */
    public function register_plugin_settings() {
        // PR-20 (audit §6, register_settingMissing ERROR): every
        // register_setting() call must include a sanitize_callback so
        // the value cannot be poisoned by a malicious admin form post.
        register_setting( 'turnkeydir_settings', 'turnkeydir_mapillary_enable', array(
            'sanitize_callback' => array( $this, 'sanitize_boolean_string' ),
        ) );
        register_setting('turnkeydir_settings', 'turnkeydir_mapillary_client_token', array(
            'sanitize_callback' => array($this, 'sanitize_and_encrypt_secret'),
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_mapillary_view_mode', array(
            'sanitize_callback' => array($this, 'sanitize_mapillary_view_mode')
        ));
        
        // Ad banners are provided by the separate Pro add-on, which saves its
        // own configuration — nothing to register here.
        
        // Register Theme Settings with cache clearing callback
        register_setting('turnkeydir_settings', 'turnkeydir_main_background_color', array(
            'sanitize_callback' => array($this, 'sanitize_color_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_text_color', array(
            'sanitize_callback' => array($this, 'sanitize_color_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_accent_color', array(
            'sanitize_callback' => array($this, 'sanitize_color_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_font_family', array(
            'sanitize_callback' => array($this, 'sanitize_font_family_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_font_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_font_italic', array(
            'sanitize_callback' => array($this, 'sanitize_boolean')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_font_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_font_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_line_height', array(
            'sanitize_callback' => array($this, 'sanitize_line_height')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_letter_spacing', array(
            'sanitize_callback' => array($this, 'sanitize_letter_spacing')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_letter_spacing_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_text_transform', array(
            'sanitize_callback' => array($this, 'sanitize_text_transform')
        ));
        
        // Register individual header settings
        register_setting('turnkeydir_settings', 'turnkeydir_h1_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h1_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h1_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h2_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h2_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h2_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h3_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h3_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h3_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h4_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h4_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_h4_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_p_size', array(
            'sanitize_callback' => array($this, 'sanitize_font_size')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_p_size_unit', array(
            'sanitize_callback' => array($this, 'sanitize_css_unit')
        ));
        register_setting('turnkeydir_settings', 'turnkeydir_p_weight', array(
            'sanitize_callback' => array($this, 'sanitize_typography_and_clear_cache')
        ));
        
        // Register Export Settings
        register_setting('turnkeydir_settings', 'turnkeydir_export_fields', array(
            'sanitize_callback' => array($this, 'sanitize_export_fields')
        ));
        // PR-20 (audit §6, register_settingMissing ERROR): added explicit
        // sanitize_callback for both export options.
        register_setting( 'turnkeydir_settings', 'turnkeydir_csv_delimiter', array(
            'sanitize_callback' => 'sanitize_text_field',
        ) );
        register_setting( 'turnkeydir_settings', 'turnkeydir_export_include_headers', array(
            'sanitize_callback' => array( $this, 'sanitize_boolean_string' ),
        ) );

        // Danger Zone (PR-2): controls uninstall.php destructive purge.
        // The unchecked default preserves user data when the plugin is
        // deleted; checking opts in to a full DROP/DELETE on uninstall.
        register_setting('turnkeydir_settings', 'turnkeydir_purge_on_uninstall', array(
            'sanitize_callback' => array($this, 'sanitize_boolean_string'),
            'default'           => '0',
        ));

        // "Powered by" credit footer — OPT-IN only (WordPress.org Guideline 10).
        // Default off; the admin must explicitly enable it to display attribution
        // on the plugin's public pages.
        register_setting('turnkeydir_settings', 'turnkeydir_show_powered_by', array(
            'sanitize_callback' => array($this, 'sanitize_boolean_string'),
            'default'           => '0',
        ));
    }

    /**
     * Sanitize a checkbox value to the canonical '1' / '0' strings used
     * by the uninstall.php opt-in check. Anything truthy becomes '1'.
     */
    public function sanitize_boolean_string($value) {
        return (!empty($value) && $value !== '0') ? '1' : '0';
    }

    /**
     * Settings API sanitize callback for any option that holds a
     * third-party secret. Trims, sanitize_text_field, then encrypts
     * via TURNKEYDIR_Encryption so the stored value is never plaintext.
     *
     * The Settings API persists whatever this callback returns; we
     * therefore return the encrypted blob (PREFIX + base64). Subsequent
     * reads must use turnkeydir_get_secret() to round-trip.
     *
     * Note on UX: the matching admin form fields display
     * turnkeydir_get_secret(...) so admins still see the readable value while
     * editing. Submitting an unchanged value re-encrypts (different
     * nonce) but stores the same plaintext, which is fine.
     *
     * @param mixed $value Raw POSTed value.
     * @return string      Encrypted blob, or empty string.
     */
    public function sanitize_and_encrypt_secret($value) {
        if (!is_string($value)) {
            return '';
        }
        $clean = trim(sanitize_text_field($value));
        if ($clean === '') {
            return '';
        }
        if (class_exists('TURNKEYDIR_Encryption')) {
            return TURNKEYDIR_Encryption::encrypt($clean);
        }
        return $clean;
    }

    /**
     * Sanitize Mapillary view mode and clear all caches
     * This ensures the view mode change takes effect immediately
     */
    public function sanitize_mapillary_view_mode($view_mode) {
        // Validate view mode value
        $allowed_modes = array('classic', 'split', 'full-image');
        if (!in_array($view_mode, $allowed_modes)) {
            $view_mode = 'classic'; // Default fallback
        }
        
        // Clear WordPress object cache
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Clear all Mapillary-related transients to force URL regeneration
        global $wpdb;
        // SECURITY: Using esc_like() and prepare() for LIKE pattern matching
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_mapillary') . '%',
            $wpdb->esc_like('_transient_timeout_turnkeydir_mapillary') . '%'
        ));
        
        // Clear LiteSpeed Cache if available
        if (class_exists('LiteSpeed_Cache_API')) {
            if (method_exists('LiteSpeed_Cache_API', 'purge_all')) {
                LiteSpeed_Cache_API::purge_all();
            }
        }
        
        // Clear any other page caching plugins
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache(); // WP Super Cache
        }
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain(); // WP Rocket
        }
        
        // Update cache buster timestamp
        update_option('turnkeydir_mapillary_cache_buster', time());
        
        return $view_mode;
    }

    /**
     * Sanitize color field and clear cache
     */
    public function sanitize_color_and_clear_cache($color) {
        // Validate color format
        $color = sanitize_hex_color($color);
        
        // Clear WordPress cache when color settings change
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Clear object cache if available
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('turnkeydir_dynamic_colors', 'turnkeydir');
        }
        
        // Add admin notice
        add_settings_error(
            'turnkeydir_messages',
            'turnkeydir_message',
            __('Settings saved. Cache cleared to reflect color changes.', 'turnkey-directories'),
            'updated'
        );
        
        return $color;
    }

    /**
     * Sanitize font family field and clear cache
     */
    public function sanitize_font_family_and_clear_cache($font_family) {
        // Allowed font families: Inter is bundled with the plugin; the rest
        // are OS fonts. Must stay in sync with the Settings-tab select and
        // the AJAX-save whitelist in class-turnkeydir-admin.php.
        $allowed_fonts = array(
            'Inter',
            'Arial', 'Helvetica', 'Georgia', 'Verdana'
        );
        
        // Validate font family
        if (!in_array($font_family, $allowed_fonts)) {
            $font_family = 'Inter'; // Default fallback
        }
        
        // Clear WordPress cache when font settings change
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Clear object cache if available
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('turnkeydir_dynamic_fonts', 'turnkeydir');
        }
        
        // Add admin notice
        add_settings_error(
            'turnkeydir_messages',
            'turnkeydir_message',
            __('Settings saved. Cache cleared to reflect font changes.', 'turnkey-directories'),
            'updated'
        );
        
        return $font_family;
    }

    /**
     * Sanitize typography setting (font weight) and clear cache.
     *
     * Every register_setting() that uses this callback is a font-weight
     * option (turnkeydir_font_weight, turnkeydir_h1_weight .. turnkeydir_h4_weight, turnkeydir_p_weight),
     * so the value is whitelisted to a valid CSS font-weight keyword/number.
     * Anything outside the whitelist falls back to '400' (normal). The
     * cache-clear side effects are preserved exactly as before.
     */
    public function sanitize_typography_and_clear_cache($value) {
        // Whitelist valid CSS font-weight values; default to '400'.
        $allowed_weights = array(
            '100', '200', '300', '400', '500',
            '600', '700', '800', '900', 'normal', 'bold',
        );
        $value = is_scalar($value) ? (string) $value : '';
        if (!in_array($value, $allowed_weights, true)) {
            $value = '400';
        }

        // Clear cache when typography settings change
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }

        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('turnkeydir_dynamic_typography', 'turnkeydir');
        }

        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());

        return $value;
    }

    /**
     * Sanitize boolean value and clear cache
     */
    public function sanitize_boolean($value) {
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());
        return $value ? 1 : 0;
    }

    /**
     * Sanitize font size and clear cache
     */
    public function sanitize_font_size($size) {
        $original = $size;
        $original_type = gettype($size);
        $size = floatval($size);
        // Validate range: 10-72 (allows for all header sizes)
        if ($size < 10) {
            $size = 10;
        } elseif ($size > 72) {
            $size = 72;
        }
        
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());
        
        return $size;
    }

    /**
     * Sanitize line height and clear cache
     */
    public function sanitize_line_height($height) {
        $height = floatval($height);
        // Validate range: 0.8-3.0
        if ($height < 0.8) {
            $height = 0.8;
        } elseif ($height > 3.0) {
            $height = 3.0;
        }
        
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());
        
        return $height;
    }

    /**
     * Sanitize letter spacing and clear cache
     */
    public function sanitize_letter_spacing($spacing) {
        $spacing = floatval($spacing);
        // Validate range: -2 to 5
        if ($spacing < -2) {
            $spacing = -2;
        } elseif ($spacing > 5) {
            $spacing = 5;
        }
        
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());
        
        return $spacing;
    }

    /**
     * Sanitize a CSS length unit option and clear cache.
     *
     * Unit values are concatenated into generated stylesheet text, so
     * they are restricted to the fixed whitelist in turnkeydir_sanitize_css_unit().
     */
    public function sanitize_css_unit($unit) {
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());

        return turnkeydir_sanitize_css_unit(sanitize_text_field((string) $unit));
    }

    /**
     * Sanitize text transform and clear cache
     */
    public function sanitize_text_transform($transform) {
        $allowed = array('none', 'capitalize', 'uppercase', 'lowercase');
        
        // Update cache buster to force CSS reload
        update_option('turnkeydir_typography_cache_buster', time());
        if (!in_array($transform, $allowed)) {
            $transform = 'none';
        }
        return $transform;
    }

    /**
     * Sanitize export fields setting
     */
    public function sanitize_export_fields($fields) {
        if (!is_array($fields)) {
            return array();
        }

        require_once TURNKEYDIR_PLUGIN_DIR . 'includes/class-turnkeydir-activator.php';
        $valid_fields = array_column(TURNKEYDIR_Activator::get_all_possible_listing_fields(), 'name');
        $valid_fields[] = 'id';

        return array_values(array_intersect($fields, $valid_fields));
    }
}

