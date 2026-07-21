<?php
/**
 * Performance Optimizer
 * 
 * Optimizes asset loading and improves PageSpeed scores
 * - Fixes font loading (1,400ms savings)
 * - Defers non-critical JavaScript
 * - Conditionally loads assets
 * - Adds resource hints
 * - Reduces render-blocking resources
 * 
 * @package TurnkeyDir
 * @since 2.1.0
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Performance_Optimizer {

    /**
     * Initialize performance optimizations
     */
    public function __construct() {
        // Local styles must be queued (Plugin Check NonEnqueuedStylesheet).
        add_action('wp_enqueue_scripts', array($this, 'enqueue_vendor_inter_css'), 2);

        // Resource hints for the opt-in Mapillary imagery hosts, via the
        // core wp_resource_hints filter (no raw <link> printing).
        add_filter('wp_resource_hints', array($this, 'add_resource_hints'), 10, 2);

        // Optimize font loading — attaches a static CSS var via the styles API
        // (wp_add_inline_style), so it runs on wp_enqueue_scripts, not wp_head.
        add_action('wp_enqueue_scripts', array($this, 'optimize_font_loading'), 3);

        // Async font loader (enqueued, not inline — wp.org compliance).
        add_action('wp_enqueue_scripts', array($this, 'enqueue_font_loader'));
        
        // Defer non-critical JavaScript
        add_filter('script_loader_tag', array($this, 'defer_non_critical_scripts'), 10, 3);

        // Add cache headers for static assets
        add_action('send_headers', array($this, 'add_cache_headers'));
    }

    /**
     * Enqueue locally bundled Inter stylesheet (avoid raw HTML <link> for Plugin Check).
     */
    public function enqueue_vendor_inter_css() {
        if (!turnkeydir_is_plugin_page()) {
            return;
        }

        $font_family = get_option('turnkeydir_font_family', 'Inter');

        if ('Inter' === $font_family && defined('TURNKEYDIR_PLUGIN_URL')) {
            wp_enqueue_style(
                'turnkeydir-inter-vendor',
                TURNKEYDIR_PLUGIN_URL . 'public/vendor/inter/inter.css',
                array(),
                defined('TURNKEYDIR_VERSION') ? TURNKEYDIR_VERSION : false
            );
        }
    }

    /**
     * Resource hints for the opt-in Mapillary imagery hosts (dns-prefetch;
     * all three hosts are disclosed in the readme "External services"
     * section — Mapillary serves its imagery from these Meta-hosted URLs).
     *
     * Runs through the core wp_resource_hints filter. Google Fonts hints
     * were removed long ago: Inter is served from public/vendor/inter/.
     *
     * @param array  $urls          URLs for the current hint type.
     * @param string $relation_type Hint type (dns-prefetch, preconnect, ...).
     * @return array
     */
    public function add_resource_hints($urls, $relation_type) {
        if ('dns-prefetch' !== $relation_type || !turnkeydir_is_plugin_page()) {
            return $urls;
        }

        if (get_option('turnkeydir_mapillary_enable', false)) {
            $urls[] = '//graph.mapillary.com';
            $urls[] = '//tiles.mapillary.com';
            $urls[] = '//scontent.xx.fbcdn.net'; // Meta-hosted Mapillary imagery (see readme)
        }

        return $urls;
    }

    /**
     * Optimize font loading to prevent render-blocking
     * Fixes the 1,400ms font display issue
     * Now dynamically loads fonts based on dashboard setting
     */
    public function optimize_font_loading() {
        if (!turnkeydir_is_plugin_page()) {
            return;
        }

        // wp.org Plugin Check (NoInlineStyles): this static --tkd-system-font
        // fallback (was an inline style tag echoed on
        // wp_head) is attached via wp_add_inline_style() on a registered,
        // src-less handle so it prints in <head> through the styles API.
        // NO direct font-family assignments — typography CSS uses
        // var(--tkd-font-family) from dashboard settings; this only provides
        // the system-font fallback var.
        $handle = 'turnkeydir-font-optimization';
        wp_register_style($handle, false, array(), defined('TURNKEYDIR_VERSION') ? TURNKEYDIR_VERSION : false);
        wp_enqueue_style($handle);
        wp_add_inline_style(
            $handle,
            ":root{--tkd-system-font:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;}"
        );
    }

    /**
     * Enqueue the async font loader (front end, plugin pages only).
     *
     * wp.org review (v2.16.31): moved from an inline wp_head script to an
     * enqueued file (public/js/turnkeydir-font-loader.js). Font settings + the debug
     * flag are passed via wp_add_inline_script as window.turnkeydirFontLoader.
     */
    public function enqueue_font_loader() {
        if (!turnkeydir_is_plugin_page()) {
            return;
        }
        $font_family = get_option('turnkeydir_font_family', 'Inter');
        $font_weight = get_option('turnkeydir_p_weight', '400');
        $font_italic = get_option('turnkeydir_font_italic', 0);

        wp_enqueue_script(
            'turnkeydir-font-loader',
            TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-font-loader.js',
            array(),
            TURNKEYDIR_VERSION,
            true
        );
        wp_add_inline_script('turnkeydir-font-loader', 'window.turnkeydirFontLoader = ' . wp_json_encode(array(
            'fontFamily' => (string) $font_family,
            'fontWeight' => (string) $font_weight,
            'fontStyle'  => $font_italic ? 'italic' : 'normal',
            'debug'      => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before');
    }

    /**
     * Defer non-critical JavaScript
     * Reduces main-thread blocking time
     */
    public function defer_non_critical_scripts($tag, $handle, $src) {
        // List of scripts that should be deferred.
        // PR-23 (v2.16.3): expanded with turnkeydir-mobile-business-listing,
        // turnkeydir-shared-functions, turnkeydir-mapillary-loader. None of these are
        // above-the-fold; deferring lets the parser finish HTML before
        // running them, cutting Total Blocking Time on mobile.
        $defer_scripts = array(
            'turnkeydir-mobile-interactions',
            'turnkeydir-map-integration',
            'turnkeydir-modern-niche',
            'turnkeydir-mobile-business-listing',
            'turnkeydir-shared-functions',
            'turnkeydir-mapillary-loader',
        );

        // Don't modify admin scripts
        if (is_admin()) {
            return $tag;
        }

        // Defer non-critical scripts
        if (in_array($handle, $defer_scripts)) {
            return str_replace(' src', ' defer src', $tag);
        }
        
        return $tag;
    }

    /**
     * Add cache headers for static assets
     * Improves cache efficiency
     */
    public function add_cache_headers() {
        // Only for plugin assets
        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }
        
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        
        // Check if this is a plugin asset
        if (strpos($request_uri, '/turnkey-directories') !== false && 
            (strpos($request_uri, '.css') !== false || 
             strpos($request_uri, '.js') !== false ||
             strpos($request_uri, '.woff') !== false ||
             strpos($request_uri, '.woff2') !== false)) {
            
            // Set long cache for versioned assets (1 year)
            if (strpos($request_uri, 'ver=') !== false) {
                header('Cache-Control: public, max-age=31536000, immutable');
                header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
            } else {
                // Shorter cache for non-versioned assets (1 week)
                header('Cache-Control: public, max-age=604800');
                header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 604800) . ' GMT');
            }
        }
    }

    // v2.16.0 (CSS-interference fix): the former private is_plugin_page()
    // method and the static conditional_enqueue() dequeue pass were removed.
    // The callers above now use the global turnkeydir_is_plugin_page() helper
    // (includes/turnkeydir-page-detection.php), and the dequeue pass is dead code
    // — once the upstream enqueues in TURNKEYDIR_Public::enqueue_styles/scripts()
    // bail on non-plugin pages, there is nothing left at priority 999 to
    // dequeue. Per-route narrowing of turnkeydir-modern-niche is already handled
    // by the conditional enqueue in TURNKEYDIR_Public::enqueue_styles().
}

// Initialize the optimizer
function turnkeydir_init_performance_optimizer() {
    new TURNKEYDIR_Performance_Optimizer();
}
add_action('init', 'turnkeydir_init_performance_optimizer');
