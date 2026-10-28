<?php
/**
 * Performance Optimizer
 * 
 * Optimizes asset loading and improves PageSpeed scores
 * - Fixes font loading (1,400ms savings)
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


    // 3.1.4: removed defer_non_critical_scripts() and add_cache_headers().
    // The deferred scripts all load in the footer already, and adding
    // `defer` by string replacement ran them after scripts that depend on
    // them. add_cache_headers() marked any URL containing
    // "/turnkey-directories" and ".js" as publicly cacheable for a year —
    // including wp-admin pages reached with such a query string, which a
    // shared cache could then serve to other visitors. Static files are
    // served by the web server, which sets their cache headers.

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
