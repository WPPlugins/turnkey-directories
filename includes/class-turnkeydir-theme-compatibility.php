<?php
/**
 * Theme Compatibility Class
 *
 * Handles automatic detection of theme styles and provides compatibility
 * between the plugin's styles and the active theme.
 *
 * @package     TurnKey Directories
 * @subpackage  Theme Compatibility
 * @since       2.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Theme Compatibility Class
 */
class TURNKEYDIR_Theme_Compatibility {

    /**
     * Themes for which we ship dedicated compatibility CSS profiles in
     * public/css/turnkeydir-theme-compat.css. Anything not in this list still
     * works thanks to the base mobile CSS — it just doesn't get
     * theme-specific overrides. Slugs are lowercased template/stylesheet
     * directory names; some themes (Divi, Avada, Hello-Biz) use mixed
     * case which is normalized in detect().
     *
     * @since 2.15.0
     */
    const OPTIMIZED_THEMES = array(
        'kadence',
        'astra',
        'generatepress',
        'hello-elementor',
        'hello-biz',
        'blocksy',
        'neve',
        'oceanwp',
        'divi',
        'avada',
        'storefront',
        'twentytwentythree',
        'twentytwentyfour',
        'twentytwentyfive',
    );

    /**
     * Cached detection result. Populated lazily by detect().
     *
     * @since 2.15.0
     * @var array|null
     */
    private static $detected = null;

    /**
     * Theme colors and styles
     */
    private $theme_colors = array();

    /**
     * Current theme info
     */
    private $theme_info = null;

    /**
     * Singleton instance
     */
    private static $instance = null;
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Set up theme info
        $this->theme_info = wp_get_theme();

        // Initialize theme colors
        $this->detect_theme_colors();

        // Add compatibility CSS to head. Only the dynamic :root { --theme-* }
        // custom properties (built from detected theme colors) remain inline
        // here — the large static reset/layout block was extracted to
        // public/css/turnkeydir-theme-compat-extracted.css for the wp.org Plugin Check
        // NoInlineStyles requirement and is enqueued in enqueue_compat_styles().
        // The dynamic :root { --theme-* } custom properties are also attached
        // there via wp_add_inline_style() (no inline style echo on wp_head).

        // wp.org Plugin Check (NoInlineStyles): enqueue the static
        // theme-compatibility CSS (the extracted reset/layout block plus the
        // per-theme/builder overrides) onto the front-end turnkeydir-bundle handle,
        // scoped to plugin pages exactly as the old wp_head echoes were.
        add_action('wp_enqueue_scripts', array($this, 'enqueue_compat_styles'), 20);

        // Add theme-specific compatibility
        add_action('init', array($this, 'add_theme_specific_compatibility'));

        // v2.15.0: emit tkd-theme-{slug} / tkd-builder-{slug} / tkd-block-theme
        // body classes so the new public/css/turnkeydir-theme-compat.css can scope
        // per-theme overrides cleanly. Filter runs on every front-end page;
        // CSS rules combine these with the existing body.tkd-listing-page
        // class so they only fire on TurnkeyDir-rendered routes.
        add_filter('body_class', array($this, 'body_classes'));

        // v2.15.0: register the admin Compatibility tab's writable option.
        add_action('admin_init', array($this, 'register_settings'));
    }

    /**
     * Register settings exposed by the admin Compatibility tab.
     * Currently a single boolean-string toggle that forces the
     * per-theme compatibility stylesheet to enqueue even on Kadence
     * (for debugging theme-mismatch issues).
     *
     * @since 2.15.0
     */
    public function register_settings() {
        register_setting(
            'turnkeydir_compat_settings',
            'turnkeydir_compat_force_stylesheet',
            array(
                'type'              => 'string',
                'sanitize_callback' => array($this, 'sanitize_boolean_option'),
                'default'           => '0',
                'show_in_rest'      => false,
            )
        );
    }

    /**
     * Sanitize a "0"/"1" boolean string setting. Anything other than
     * exactly "1" becomes "0".
     *
     * @since 2.15.0
     * @param mixed $value
     * @return string
     */
    public function sanitize_boolean_option($value) {
        return $value === '1' ? '1' : '0';
    }

    /**
     * Detect the active theme + page builder + block-theme status.
     * Cached per request. Returns:
     *
     *   array(
     *     'parent'         => 'astra',          // lowercased template slug
     *     'child'          => 'astra-child',    // lowercased stylesheet slug
     *     'name'           => 'Astra',          // human-readable theme name
     *     'builder'        => 'elementor'|'',   // active page builder, '' if none
     *     'is_block_theme' => bool,             // FSE / wp_is_block_theme()
     *     'is_kadence'     => bool,             // parent === 'kadence'
     *     'is_optimized'   => bool,             // in OPTIMIZED_THEMES OR has builder
     *   )
     *
     * Builder detection order mirrors ReadKit's class-theme-compat.php
     * because builder constants/classes are mutually exclusive on a real
     * site and the order matches what's most likely to be active.
     *
     * @since 2.15.0
     * @return array
     */
    public static function detect() {
        if (self::$detected !== null) {
            return self::$detected;
        }

        $theme  = function_exists('wp_get_theme') ? wp_get_theme() : null;
        // Lowercase the slug — Divi/Avada/Hello-Biz directories use
        // mixed case which would otherwise leak into body classes verbatim.
        $parent = $theme ? strtolower(sanitize_html_class($theme->get_template())) : '';
        $child  = $theme ? strtolower(sanitize_html_class($theme->get_stylesheet())) : '';
        $name   = $theme ? (string) $theme->get('Name') : '';

        $is_block_theme = function_exists('wp_is_block_theme') ? wp_is_block_theme() : false;

        $builder = '';
        if (defined('ELEMENTOR_VERSION')) {
            $builder = 'elementor';
        } elseif (defined('ET_BUILDER_VERSION') || class_exists('ET_Builder_Plugin')) {
            // Divi Builder ships with the Divi theme and as a standalone plugin.
            $builder = 'divi';
        } elseif (defined('AVADA_VERSION') || class_exists('FusionBuilder')) {
            $builder = 'fusion';
        } elseif (class_exists('FLBuilder')) {
            $builder = 'beaver';
        } elseif (defined('BREAKDANCE_VERSION')) {
            $builder = 'breakdance';
        } elseif (defined('BRICKS_VERSION')) {
            $builder = 'bricks';
        } elseif (defined('WPB_VC_VERSION')) {
            $builder = 'wpbakery';
        } elseif (class_exists('Brizy_Editor')) {
            $builder = 'brizy';
        }

        $is_optimized = in_array($parent, self::OPTIMIZED_THEMES, true) || $builder !== '';

        self::$detected = array(
            'parent'         => $parent,
            'child'          => $child,
            'name'           => $name,
            'builder'        => $builder,
            'is_block_theme' => (bool) $is_block_theme,
            'is_kadence'     => $parent === 'kadence',
            'is_optimized'   => (bool) $is_optimized,
        );

        return self::$detected;
    }

    /**
     * Append TurnkeyDir body classes for the new turnkeydir-theme-compat.css to hook
     * into. Always emits — non-listing pages won't trigger any CSS
     * because every rule in turnkeydir-theme-compat.css is also scoped to
     * body.tkd-listing-page / body.tkd-directory-page (added separately
     * by class-turnkeydir-public.php on TurnkeyDir-owned routes).
     *
     * Classes added (when applicable):
     *   - tkd-active                (always)
     *   - tkd-theme-{parent_slug}   (e.g. tkd-theme-astra; even on Kadence
     *                                for symmetry and to let future
     *                                Kadence-specific CSS hook in)
     *   - tkd-builder-{builder}     (when a page builder is active)
     *   - tkd-block-theme           (when wp_is_block_theme())
     *
     * @since 2.15.0
     * @param array $classes Existing body classes.
     * @return array
     */
    public function body_classes($classes) {
        // v2.16.0 (CSS-interference fix): only emit the tkd-active and
        // theme/builder body classes on TurnkeyDir-owned pages. Previously these
        // were added on every WP page, which let plugin CSS rules scoped
        // to `.tkd-active` apply to the host theme's headlines and chrome.
        // See TurnkeyDir-PLUGIN-CSS-INTERFERENCE-REPORT.md.
        if (!function_exists('turnkeydir_is_plugin_page') || !turnkeydir_is_plugin_page()) {
            return $classes;
        }

        $info = self::detect();

        $classes[] = 'tkd-active';

        if ($info['parent'] !== '') {
            $classes[] = 'tkd-theme-' . $info['parent'];
        }

        if ($info['builder'] !== '') {
            $classes[] = 'tkd-builder-' . $info['builder'];
        }

        if ($info['is_block_theme']) {
            $classes[] = 'tkd-block-theme';
        }

        return $classes;
    }

    /**
     * Whether to enqueue public/css/turnkeydir-theme-compat.css. Returns false
     * on Kadence (existing TurnkeyDir mobile CSS is tuned for Kadence; zero
     * compat rules apply, so we save the bytes). Returns true everywhere
     * else, unless the user has explicitly toggled
     * `turnkeydir_compat_force_stylesheet` in the admin Compatibility tab.
     *
     * @since 2.15.0
     * @return bool
     */
    public static function needs_compat_stylesheet() {
        if (get_option('turnkeydir_compat_force_stylesheet', '0') === '1') {
            return true;
        }
        $info = self::detect();
        return ! $info['is_kadence'];
    }
    
    /**
     * Detect theme colors and styles
     */
    private function detect_theme_colors() {
        $this->theme_colors = array(
            'primary' => $this->detect_primary_color(),
            'text' => $this->detect_text_color(),
            'background' => $this->detect_background_color(),
            'border' => $this->detect_border_color(),
            'radius' => $this->detect_border_radius(),
        );
    }
    
    /**
     * Get body background color
     */
    private function detect_background_color() {
        // Default fallback
        $background = '#ffffff';
        
        // Try to get from custom background theme support
        if (current_theme_supports('custom-background')) {
            $background_settings = get_theme_mod('background_color');
            if (!empty($background_settings)) {
                $background = '#' . $background_settings;
            }
        }

        return $this->sanitize_detected_color($background, '#ffffff');
    }
    
    /**
     * Detect primary/accent color
     */
    private function detect_primary_color() {
        // Default fallback
        $primary = '#1a73e8';
        
        // Try to get from theme customizer
        $header_text_color = get_theme_mod('header_textcolor');
        if (!empty($header_text_color) && $header_text_color !== 'blank') {
            $primary = '#' . $header_text_color;
        }
        
        // Popular theme framework colors
        if (function_exists('et_get_option')) {
            // Divi
            $divi_color = et_get_option('accent_color', '#2ea3f2');
            if (!empty($divi_color)) {
                $primary = $divi_color;
            }
        } elseif (function_exists('generate_get_option')) {
            // GeneratePress
            $gp_color = generate_get_option('link_color');
            if (!empty($gp_color)) {
                $primary = $gp_color;
            }
        } elseif (function_exists('astra_get_option')) {
            // Astra
            $astra_color = astra_get_option('theme-color');
            if (!empty($astra_color)) {
                $primary = $astra_color;
            }
        } elseif (class_exists('OceanWP_Theme_Panel')) {
            // OceanWP
            $oceanwp_color = get_theme_mod('ocean_primary_color', '#13aff0');
            if (!empty($oceanwp_color)) {
                $primary = $oceanwp_color;
            }
        }

        return $this->sanitize_detected_color($primary, '#1a73e8');
    }

    /**
     * Whitelist a detected theme color before it can reach generated CSS.
     *
     * Theme mods and builder options are stored outside this plugin's own
     * sanitize callbacks, so every detected value is re-validated here —
     * the single choke point ahead of build_theme_variables_css(). Only
     * hex colors pass; anything else (rgba(), CSS keywords, malformed
     * values) falls back to the plugin default. 3-digit hex is expanded
     * so adjust_brightness() always receives the #rrggbb form it parses.
     *
     * @param mixed  $color   Raw detected value.
     * @param string $default Fallback color (safe literal).
     * @return string Safe #rrggbb color.
     */
    private function sanitize_detected_color($color, $default) {
        $hex = sanitize_hex_color(is_string($color) ? trim($color) : '');
        if (empty($hex)) {
            return $default;
        }
        if (strlen($hex) === 4) { // #abc -> #aabbcc
            $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
        }
        return $hex;
    }
    
    /**
     * Detect text color
     */
    private function detect_text_color() {
        // Default fallback
        $text_color = '#333333';
        
        return $text_color;
    }
    
    /**
     * Detect border color
     */
    private function detect_border_color() {
        // Default fallback
        $border_color = '#dddddd';
        
        return $border_color;
    }
    
    /**
     * Detect border radius
     */
    private function detect_border_radius() {
        // Default fallback
        $radius = '4px';
        
        // Popular theme detection
        // Untranslated template slug (reading the translated Name header can
        // JIT-load the theme textdomain too early on WP 6.7+).
        $turnkeydir_template = strtolower($this->theme_info->get_template());
        if (strpos($turnkeydir_template, 'divi') !== false) {
            $radius = '3px';
        } elseif (strpos($turnkeydir_template, 'astra') !== false) {
            $radius = '2px';
        } elseif (strpos($turnkeydir_template, 'avada') !== false) {
            $radius = '4px';
        }
        
        return $radius;
    }
    
    /**
     * Output dynamic theme-compatibility CSS variables.
     *
     * Only the :root { --theme-* } custom properties live here — they are built
     * at runtime from the detected theme colors, so they legitimately remain
     * inline (the wp.org NoInlineStyles check exempts dynamic, per-request CSS).
     * The large static reset/layout block that used to accompany them was
     * extracted to public/css/turnkeydir-theme-compat-extracted.css and is enqueued in
     * enqueue_compat_styles().
     */
    public function build_theme_variables_css() {
        // Called only from enqueue_compat_styles(), which already gates to
        // TurnkeyDir-owned pages, so the variables never leak onto the host site.

        // Get primary color
        $primary_color = $this->theme_colors['primary'];

        // Calculate darker shade for primary color
        $primary_dark = $this->adjust_brightness($primary_color, -20);

        $radius_num = (float) str_replace('px', '', $this->theme_colors['radius']);

        // Build the dynamic custom-property block. Every color has already
        // passed the sanitize_detected_color() hex whitelist at detection
        // (text/border/radius are hardcoded literals), and esc_attr() is kept
        // as belt-and-braces; the payload is emitted through the styles API
        // (wp_add_inline_style) rather than an inline style tag.
        $css_variables = sprintf(
            ':root {' .
            '--theme-primary-color: %1$s;' .
            '--theme-primary-dark: %2$s;' .
            '--theme-text-color: %3$s;' .
            '--theme-bg-color: %4$s;' .
            '--theme-border-color: %5$s;' .
            '--theme-radius-sm: %6$s;' .
            '--theme-radius-md: %7$dpx;' .
            '--theme-radius-lg: %8$dpx;' .
            '}',
            esc_attr($this->theme_colors['primary']),
            esc_attr($primary_dark),
            esc_attr($this->theme_colors['text']),
            esc_attr($this->theme_colors['background']),
            esc_attr($this->theme_colors['border']),
            esc_attr($this->theme_colors['radius']),
            (int) ($radius_num * 2),
            (int) ($radius_num * 3)
        );

        // Returned to enqueue_compat_styles() and attached via wp_add_inline_style()
        // on a registered handle; every interpolated value is esc_attr()'d above.
        return $css_variables;
    }

    /**
     * Enqueue the static theme-compatibility CSS.
     *
     * wp.org Plugin Check (NoInlineStyles): the reset/layout block that used to
     * be echoed inside output_compatibility_css() (now build_theme_variables_css()),
     * and the per-theme/builder override blocks that used to be echoed on wp_head,
     * are now served as enqueued styles. The dynamic :root { --theme-* } custom
     * properties are attached here via wp_add_inline_style() on the enqueued
     * handle. Scoped to TurnkeyDir-owned pages exactly as the old echoes were.
     */
    public function enqueue_compat_styles() {
        if (!function_exists('turnkeydir_is_plugin_page') || !turnkeydir_is_plugin_page()) {
            return;
        }

        // The front-end bundle is the always-present TurnkeyDir style handle on plugin
        // pages; if it isn't registered (edge cases / future refactors) fall
        // back to a standalone enqueue so the styles still load.
        $version = defined('TURNKEYDIR_VERSION') ? TURNKEYDIR_VERSION : false;
        $handle  = 'turnkeydir-theme-compat-extracted';
        wp_enqueue_style(
            $handle,
            TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-theme-compat-extracted.css',
            wp_style_is('turnkeydir-bundle', 'registered') || wp_style_is('turnkeydir-bundle', 'enqueued') ? array('turnkeydir-bundle') : array(),
            $version
        );

        // Dynamic :root { --theme-* } custom properties, built from the detected
        // theme colors and attached inline on the head-printed handle (was an
        // inline style tag echoed on wp_head).
        wp_add_inline_style($handle, $this->build_theme_variables_css());

        // Per-theme / per-builder overrides — appended as inline styles on the
        // extracted handle only when the matching theme or builder is active,
        // preserving the original conditional wp_head behavior.
        $theme_name = strtolower($this->theme_info->get_template());

        if (strpos($theme_name, 'twenty') === 0) {
            wp_add_inline_style($handle, $this->twentyxx_compat_css());
        }
        if (strpos($theme_name, 'divi') !== false) {
            wp_add_inline_style($handle, $this->divi_compat_css());
        }
        if (did_action('elementor/loaded')) {
            wp_add_inline_style($handle, $this->elementor_compat_css());
        }

        // Elementor block-rendering fix stylesheet (moved here from the removed
        // content-filter class; same trigger and plugin-page scope as before).
        if (strpos($theme_name, 'elementor') !== false || did_action('elementor/loaded')) {
            wp_enqueue_style(
                'turnkeydir-elementor-fix',
                TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-elementor-fix.css',
                (wp_style_is('turnkeydir-bundle', 'registered') || wp_style_is('turnkeydir-bundle', 'enqueued')) ? array('turnkeydir-bundle') : array(),
                $version
            );
        }
    }

    /**
     * Add theme-specific compatibility
     */
    public function add_theme_specific_compatibility() {
        // v2.x (NoInlineStyles): the per-theme / per-builder override CSS that
        // used to be echoed on wp_head from here is now enqueued as inline
        // styles on the turnkeydir-theme-compat-extracted handle in
        // enqueue_compat_styles(), using the same theme/builder conditions.
        // This method is retained as a no-op for backward compatibility with
        // the 'init' hook registered in the constructor.
    }

    /**
     * WordPress Twenty* themes compatibility CSS (static).
     *
     * @return string
     */
    private function twentyxx_compat_css() {
        return '.tkd-listing-wrapper {'
            . 'width: 100%;'
            . 'margin: 0 auto;'
            . '}'
            . '.tkd-listing-main {'
            . 'background: #fff;'
            . '}'
            . '.tkd-business-name {'
            . 'margin-top: 0 !important;'
            . '}';
    }

    /**
     * Divi theme compatibility CSS (static).
     *
     * @return string
     */
    private function divi_compat_css() {
        return '.tkd-listing-wrapper {'
            . 'padding-top: 30px;'
            . 'padding-bottom: 30px;'
            . '}'
            . '.tkd-listing-main .tkd-business-name {'
            . 'padding-bottom: 10px;'
            . 'margin-bottom: 10px;'
            . '}'
            . '#left-area .tkd-listing-main h2.tkd-section-title {'
            . 'padding-bottom: 10px;'
            . 'margin-bottom: 15px;'
            . '}';
    }

    /**
     * Elementor compatibility CSS (static).
     *
     * @return string
     */
    private function elementor_compat_css() {
        return '.elementor-column-gap-default > .elementor-row > .elementor-column > .elementor-element-populated .tkd-listing-wrapper {'
            . 'padding: 20px;'
            . '}'
            . '.elementor-page .tkd-listing-main {'
            . 'box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);'
            . '}';
    }

    /**
     * Helper: Adjust brightness of color
     *
     * @param string $hex Color in hex format
     * @param int $steps Brightness adjustment steps (-255 to 255)
     * @return string Adjusted color in hex format
     */
    private function adjust_brightness($hex, $steps) {
        // Remove # if present
        $hex = ltrim($hex, '#');
        
        // Convert to RGB
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        
        // Adjust brightness
        $r = max(0, min(255, $r + $steps));
        $g = max(0, min(255, $g + $steps));
        $b = max(0, min(255, $b + $steps));
        
        // Convert back to hex
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}

// Initialize compatibility
$turnkeydir_theme_compatibility = TURNKEYDIR_Theme_Compatibility::get_instance(); 