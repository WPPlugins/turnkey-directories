<?php

/**
 * The public-facing functionality of the plugin
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class TURNKEYDIR_Public {

    /**
     * Initialize the class and set hooks
     */
    public function __construct() {
        // Add body class to help with theme compatibility
        add_filter('body_class', array($this, 'add_body_classes'), 99999);
        
        // enqueue_styles()/enqueue_scripts() are hooked once, by
        // TURNKEYDIR_Core::define_public_hooks(). (They used to be hooked here
        // a second time, which printed every inline style/script twice.)

        // Optional "Pwrd by turnkey.directories" credit. Attribution is OPT-IN
        // only (default off) per WordPress.org Guideline 10 — the site admin
        // enables it in Settings; it is never shown without explicit consent.
        add_action('wp_footer', array($this, 'render_powered_by_footer'), 100);
    }

    /**
     * Whether the optional credit belongs on this page.
     *
     * Only the first page of a niche search page: a niche root such as
     * /chimney-services/ or the configured directory landing page (also when
     * it is the site's front page). Country, state, city and listing pages,
     * later result pages, shortcode pages and 404s never carry it, so a
     * directory links once per niche instead of from every page.
     *
     * @since 3.1.7
     * @return bool
     */
    private function is_credit_page() {
        // Explicit opt-in required: only render when the admin enabled the credit.
        if ( '1' !== (string) get_option('turnkeydir_show_powered_by', '0') ) {
            return false;
        }
        if ( is_404() || is_feed() || is_embed() || ! class_exists('TURNKEYDIR_Router') ) {
            return false;
        }
        if ( ! in_array( TURNKEYDIR_Router::route_type(), array( 'niche', 'niche_page' ), true ) ) {
            return false;
        }
        // First page only: ?tkd_page=N / ?page=N, and /page/N/ on the landing page.
        return 1 === turnkeydir_current_page() && ! is_paged();
    }

    /**
     * Render the "Pwrd by turnkey.directories" credit at the foot of the
     * first page of each niche search page (see is_credit_page()). OPT-IN only
     * (turnkeydir_show_powered_by, default off) per WordPress.org Guideline 10.
     * The link is nofollow. Markup is filterable
     * (turnkeydir_powered_by_footer_html) so site owners can restyle it.
     */
    public function render_powered_by_footer() {
        // The plugin-page check also guarantees the credit's CSS is loaded.
        if ( ! function_exists('turnkeydir_is_plugin_page') || ! turnkeydir_is_plugin_page() ) {
            return;
        }
        if ( ! $this->is_credit_page() ) {
            return;
        }

        $url      = 'https://turnkeydirectories.com/';
        // turnkey.directories wordmark: "turnkey" bold, ".directories" faded.
        $wordmark = '<span class="tkd-wordmark"><strong class="tkd-wm-bold">turnkey</strong><span class="tkd-wm-dim">.directories</span></span>';
        $html = '<div class="tkd-powered-by" role="contentinfo">'
              . '<a href="' . esc_url($url) . '" target="_blank" rel="noopener nofollow" class="tkd-powered-by-link">'
              . esc_html__('Pwrd by', 'turnkey-directories') . ' ' . $wordmark
              . '</a></div>';

        echo wp_kses_post( apply_filters('turnkeydir_powered_by_footer_html', $html) );
    }

    /**
     * Register the stylesheets for the public-facing side of the site
     */
    public function enqueue_styles() {
        // v2.16.0 (CSS-interference fix): bail on non-plugin pages so the
        // ~15 plugin stylesheets do NOT load on the host site's homepage,
        // blog posts, or any other WP page the plugin doesn't own. Prior
        // to this gate the plugin cost ~40 mobile PageSpeed points and
        // overrode theme typography on every page. See
        // TurnkeyDir-PLUGIN-CSS-INTERFERENCE-REPORT.md and includes/turnkeydir-page-detection.php.
        if (!function_exists('turnkeydir_is_plugin_page') || !turnkeydir_is_plugin_page()) {
            return;
        }

        // Version-based cache busting - only update when plugin version changes
        $version = TURNKEYDIR_VERSION;

        // PR-4 (audit Section 3 Medium): use the .min bundle in
        // production. SCRIPT_DEBUG=true (typical for local dev) forces
        // the unminified copy so source-mapping works while debugging.
        $debug   = (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) || (defined('WP_DEBUG') && WP_DEBUG);
        $min     = $debug ? '' : '.min';

        // CRITICAL: Load mobile critical CSS FIRST (highest priority)
        wp_enqueue_style('turnkeydir-mobile-critical', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-mobile-critical.css', array(), $version, 'all');

        // Use bundled CSS. turnkeydir-bundle.css is the readable source of the
        // minified bundle (the pre-merge component files no longer ship).
        // PR-23 (v2.16.3): respects $min suffix so production loads the
        // minified bundle (~85 KB instead of ~120 KB). SCRIPT_DEBUG=true forces
        // the unminified copy so the source map maps cleanly during dev.
        wp_enqueue_style('turnkeydir-bundle', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-bundle' . $min . '.css', array('turnkeydir-mobile-critical'), $version);

        // Styling for the optional credit (render_powered_by_footer), printed
        // only on the pages that show it. Colours follow the theme's text
        // colour (readable on light and dark themes) instead of fixed greys.
        if ($this->is_credit_page()) {
            wp_add_inline_style('turnkeydir-bundle', '.tkd-powered-by{text-align:center;padding:14px 12px;margin-top:8px;font-size:12px;line-height:1.4;letter-spacing:.01em;color:inherit}.tkd-powered-by-link{color:inherit;opacity:.8;text-decoration:none}.tkd-powered-by-link:hover,.tkd-powered-by-link:focus{opacity:1;text-decoration:underline}.tkd-powered-by .tkd-wm-bold{font-weight:700}.tkd-powered-by .tkd-wm-dim{font-weight:400}');
        }

        // PR-23: layout-fixes is NOT in the current bundle build (verified via
        // grep against turnkeydir-bundle.css). Keep the standalone enqueue until the
        // build process is updated to roll it in. The 3 KB cost is negligible.
        wp_enqueue_style('turnkeydir-layout-fixes', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-layout-fixes.css', array('turnkeydir-bundle'), $version);

        // Enqueue mobile enhancements CSS - niche page features (quick-view modal,
        // swipe gestures, infinite scroll). Kept GLOBAL: contains rules outside
        // @media wrappers that apply at all viewports (e.g. .tkd-quick-view-modal
        // base styles). The mobile filter FAB this file used to style was removed
        // for good in Phase 7 R2 — browse pages keep their in-page search & filter.
        wp_enqueue_style('turnkeydir-mobile-enhancements', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-mobile-enhancements.css', array('turnkeydir-bundle'), $version);

        // PR-24 (v2.16.5, Phase 2): route detection — read query vars once so the
        // page-type-specific CSS files below can be scoped to only the matching
        // route. Previously the 5 mobile/inline CSS files (~270 KB total) loaded
        // unconditionally on every plugin page even where they were never used
        // (e.g. city CSS on country pages, business-listing CSS on niche pages).
        // The route-specific files also wear a media="(max-width: 768px)" tag so
        // desktop browsers download them at low priority and skip render-blocking.
        // dynamic-city-inline is the exception: it contains both @media-wrapped
        // and unwrapped rules, so we gate it by route but leave media="all".
        $turnkeydir_country = get_query_var('turnkeydir_country');
        $turnkeydir_state   = get_query_var('turnkeydir_state');
        $turnkeydir_city    = get_query_var('turnkeydir_city');
        $turnkeydir_biz     = get_query_var('turnkeydir_business_name');

        if ($turnkeydir_country && !$turnkeydir_state) {
            wp_enqueue_style('turnkeydir-country-mobile', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-country-mobile.css', array('turnkeydir-bundle'), $version, '(max-width: 768px)');
        }
        if ($turnkeydir_state && !$turnkeydir_city) {
            wp_enqueue_style('turnkeydir-state-mobile', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-state-mobile.css', array('turnkeydir-bundle'), $version, '(max-width: 768px)');
        }
        if ($turnkeydir_city && !$turnkeydir_biz) {
            wp_enqueue_style('turnkeydir-city-mobile', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-city-mobile.css', array('turnkeydir-bundle'), $version, '(max-width: 768px)');
            // dynamic-city-inline depends on turnkeydir-bundle directly (was turnkeydir-city-mobile;
            // both load together on city pages so the chain dep is no longer needed).
            wp_enqueue_style('turnkeydir-dynamic-city-inline', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-dynamic-city-inline.css', array('turnkeydir-bundle'), $version);
        }
        if ($turnkeydir_biz) {
            wp_enqueue_style('turnkeydir-mobile-business-listing', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-mobile-business-listing.css', array('turnkeydir-bundle'), $version, '(max-width: 768px)');
        }

        // v2.15.0: per-theme compatibility overrides. Skipped on Kadence
        // (TurnkeyDir's base CSS is already tuned for Kadence; the file has no
        // Kadence rules so loading it would waste bytes). Loaded on every
        // other theme so per-theme body-class blocks can apply.
        // PR-24: dep changed from turnkeydir-mobile-business-listing (now conditional)
        // to turnkeydir-bundle.
        if (class_exists('TURNKEYDIR_Theme_Compatibility') && TURNKEYDIR_Theme_Compatibility::needs_compat_stylesheet()) {
            wp_enqueue_style('turnkeydir-theme-compat', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-theme-compat.css', array('turnkeydir-bundle'), $version);
        }

        // Unified typography CSS - MUST load last to override all other styles.
        // The file is static (the configured values are printed inline), so it
        // is versioned with the plugin. Up to 3.1.3 its URL carried a
        // timestamp that, on sites that never saved typography settings,
        // changed on every request — browsers and CDNs could never cache it.
        wp_enqueue_style('turnkeydir-typography-unified', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-typography-unified.css', array('turnkeydir-bundle'), $version);

        wp_enqueue_style('turnkeydir-card-unified', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-card-unified.css', array('turnkeydir-typography-unified'), $version);

        // Enqueue modern-niche page styles ONLY on the actual niche / search
        // page. Pre-PR-26 the condition was `$category || is_page($slug)`
        // which is true on country / state / city / listing pages too
        // (turnkeydir_category is set whenever a directory-niche slug is in the URL),
        // so the four modern-niche CSS files (modern-niche, modern-niche-static,
        // category-pages, modern-niche-extracted) were loading wherever they
        // weren't visually used. PR-26 (v2.16.10) tightens to: the page-level
        // route vars must all be empty AND we must have either turnkeydir_category or
        // be on the configured niche page. Saves ~300 KB transfer per
        // country/state/city/listing pageview.
        $category = get_query_var('turnkeydir_category');
        $is_niche_page = ($category || is_page(get_option('turnkeydir_niche_page_slug')))
            && !$turnkeydir_country && !$turnkeydir_state && !$turnkeydir_city && !$turnkeydir_biz;
        if ($is_niche_page) {
            wp_enqueue_style('turnkeydir-modern-niche', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-modern-niche.css', array('turnkeydir-typography-unified'), $version);
            // Phase 2-6: Enqueue extracted static CSS (V17 scrollbar + V25 base styles)
            wp_enqueue_style('turnkeydir-modern-niche-static', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-modern-niche-static.css', array('turnkeydir-modern-niche'), $version);
            // Enqueue category pages CSS for search results styling
            wp_enqueue_style('turnkeydir-category-pages', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-category-pages.css', array('turnkeydir-modern-niche-static'), $version);
            // PR-26 (v2.16.9, Phase 4): extracted ~7,700 lines of inline style
            // blocks from public/templates/modern-niche.php into this static
            // file. Saves ~125 KB of inline HTML per niche/search pageview, and
            // crucially is browser-cacheable across the funnel-entry pages
            // (niche pages are the top of every visitor's funnel). The 186 PHP
            // echo replacements that lived in the inline blocks are now
            // var(--tkd-...) refs to the central CSS-variable block in
            // generate_dynamic_color_css(). Depends on turnkeydir-category-pages so
            // the extracted overrides win the cascade where rule specificity
            // ties.
            wp_enqueue_style('turnkeydir-modern-niche-extracted', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-modern-niche-extracted.css', array('turnkeydir-category-pages'), $version);
        }

        // v2.14.20: page-template CSS files extracted from giant inline style
        // blocks in the templates. Before this, each city/listing/state/country
        // page response embedded ~100-150 KB of inline CSS in the HTML on every
        // request, which can't be browser-cached and blocked first-load on slow
        // connections. The extracted files reference CSS variables defined in
        // generate_dynamic_color_css() above, so they're 100% static and
        // cacheable. Conditional enqueue keeps each route's payload minimal.
        // ($turnkeydir_country / $turnkeydir_state / $turnkeydir_city / $turnkeydir_biz already resolved above for PR-24.)
        if ($turnkeydir_biz) {
            wp_enqueue_style('turnkeydir-listing-template', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-listing-template.css', array('turnkeydir-typography-unified'), $version);
            // PR-25 (v2.16.7, Phase 3): extracted ~860 lines of inline style
            // blocks from public/templates/single-listing.php into this static
            // file. Saves ~28-34 KB of inline HTML per listing pageview, and
            // crucially is browser-cacheable across the directory's 50k-target
            // listings. PHP-emitted colour values were replaced with
            // var(--tkd-...) refs to the central CSS-variable block in
            // generate_dynamic_color_css(). Depends on turnkeydir-listing-template so
            // the extracted overrides win the cascade where rule specificity
            // is equal.
            wp_enqueue_style('turnkeydir-single-listing-inline', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-single-listing-inline.css', array('turnkeydir-listing-template'), $version);
        } elseif ($turnkeydir_city) {
            wp_enqueue_style('turnkeydir-city-template', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-city-template.css', array('turnkeydir-typography-unified'), $version);
        } elseif ($turnkeydir_state) {
            wp_enqueue_style('turnkeydir-state-template', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-state-template.css', array('turnkeydir-typography-unified'), $version);
        } elseif ($turnkeydir_country) {
            wp_enqueue_style('turnkeydir-country-template-1', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-country-template-1.css', array('turnkeydir-typography-unified'), $version);
            wp_enqueue_style('turnkeydir-country-template-2', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-country-template-2.css', array('turnkeydir-country-template-1'), $version);
        }

        // PR-17 (audit §11 Medium): accessibility overrides MUST load
        // last so the global :focus-visible focus ring outranks the
        // 36+ `outline: none` declarations scattered across the
        // bundled stylesheets. Skip-link, modal-close button styling,
        // disabled action-button styling, and the muted-text contrast
        // bump all live in the same file.
        wp_enqueue_style(
            'turnkeydir-a11y',
            TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-a11y.css',
            array('turnkeydir-bundle', 'turnkeydir-typography-unified', 'turnkeydir-card-unified'),
            $version
        );

        // Bundled Font Awesome 6 (upstream layout: css/all.min.css next to
        // webfonts/, so its relative font URLs resolve; all.min.css already
        // contains the brand icons). The inline rules repeat the three
        // families the plugin uses with font-display:swap, so icons don't
        // hold up text rendering while the font downloads.
        wp_enqueue_style(
            'turnkeydir-public-fontawesome',
            TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/css/all.min.css',
            array(),
            '6.7.2'
        );
        $fa_solid_url   = esc_url(TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/webfonts/fa-solid-900.woff2');
        $fa_regular_url = esc_url(TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/webfonts/fa-regular-400.woff2');
        $fa_brands_url  = esc_url(TURNKEYDIR_PLUGIN_URL . 'public/vendor/fontawesome/webfonts/fa-brands-400.woff2');
        $fa_fontface_fix = '@font-face{font-family:"Font Awesome 6 Free";font-style:normal;font-weight:900;font-display:swap;src:url(' . $fa_solid_url . ') format("woff2")}';
        $fa_fontface_fix .= '@font-face{font-family:"Font Awesome 6 Free";font-style:normal;font-weight:400;font-display:swap;src:url(' . $fa_regular_url . ') format("woff2")}';
        $fa_fontface_fix .= '@font-face{font-family:"Font Awesome 6 Brands";font-style:normal;font-weight:400;font-display:swap;src:url(' . $fa_brands_url . ') format("woff2")}';
        wp_add_inline_style('turnkeydir-public-fontawesome', $fa_fontface_fix);

        // Add dynamic color CSS (needs to be inline since it's generated from database settings)
        $dynamic_css = $this->generate_dynamic_color_css();
        $inline_result = wp_add_inline_style('turnkeydir-typography-unified', $dynamic_css);
        
        // Add typography CSS variables as inline style to ensure they load with the CSS file
        // This ensures variables are available when the CSS loads
        $typography_variables = $this->generate_typography_css_variables();
        $inline_result = wp_add_inline_style('turnkeydir-bundle', $typography_variables);
    }
    
    /**
     * Generate dynamic CSS based on color settings
     */
    private function generate_dynamic_color_css() {
        // Get the dynamic colors (re-validated at read; they feed generated CSS)
        $main_background_color = sanitize_hex_color(get_option('turnkeydir_main_background_color', '#f8f9fa')) ?: '#f8f9fa';
        $text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a')) ?: '#1a1a1a';
        $accent_color = sanitize_hex_color(get_option('turnkeydir_accent_color', '#1A5BFA')) ?: '#1A5BFA';

        // Convert accent color to RGB for rgba() usage
        $accent_hex = ltrim($accent_color, '#');
        $accent_r = hexdec(substr($accent_hex, 0, 2));
        $accent_g = hexdec(substr($accent_hex, 2, 2));
        $accent_b = hexdec(substr($accent_hex, 4, 2));

        // v2.14.20: also resolve text + main-bg RGB components so we can expose
        // them as CSS variables and stop emitting ~130 KB of inline PHP-echo
        // CSS in dynamic-city / single-listing / dynamic-state / dynamic-country
        // on every page render. The extracted CSS files reference these vars.
        $text_hex = ltrim($text_color, '#');
        $text_r   = strlen($text_hex) >= 6 ? hexdec(substr($text_hex, 0, 2)) : 0;
        $text_g   = strlen($text_hex) >= 6 ? hexdec(substr($text_hex, 2, 2)) : 0;
        $text_b   = strlen($text_hex) >= 6 ? hexdec(substr($text_hex, 4, 2)) : 0;
        $main_bg_hex = ltrim($main_background_color, '#');
        $main_bg_r   = strlen($main_bg_hex) >= 6 ? hexdec(substr($main_bg_hex, 0, 2)) : 26;
        $main_bg_g   = strlen($main_bg_hex) >= 6 ? hexdec(substr($main_bg_hex, 2, 2)) : 26;
        $main_bg_b   = strlen($main_bg_hex) >= 6 ? hexdec(substr($main_bg_hex, 4, 2)) : 26;

        $css_output = "
            /* CSS Custom Properties for Dynamic Colors */
            :root {
                --tkd-accent-color: " . esc_attr($accent_color) . ";
                --tkd-accent-rgb: {$accent_r}, {$accent_g}, {$accent_b};
                --tkd-accent-r: {$accent_r};
                --tkd-accent-g: {$accent_g};
                --tkd-accent-b: {$accent_b};
                --tkd-border-accent: " . esc_attr($accent_color) . ";
                /* v2.14.20: exposed for the turnkeydir-{city,listing,state,country}-template stylesheets */
                --tkd-text-r: {$text_r};
                --tkd-text-g: {$text_g};
                --tkd-text-b: {$text_b};
                --tkd-text-rgb: {$text_r}, {$text_g}, {$text_b};
                --tkd-main-bg-color: " . esc_attr($main_background_color) . ";
                --tkd-main-bg-r: {$main_bg_r};
                --tkd-main-bg-g: {$main_bg_g};
                --tkd-main-bg-b: {$main_bg_b};
                /* PR-25 (v2.16.7, Phase 3): aliases previously emitted inline in
                   single-listing.php's :root block (~28 PHP echo replacements per
                   page response). Hoisting them here lets us extract the rest of
                   the template's inline CSS into a static cacheable file. The
                   tkd-text-color / tkd-text-dark pair, the tkd-primary pair, the
                   tkd-bg-white / tkd-bg-glass pair, and tkd-font-family-stack are
                   all just renames over values already resolved above — no new
                   PHP work happens, only var() indirection. */
                --tkd-text-color: " . esc_attr($text_color) . ";
                --tkd-text-dark: " . esc_attr($text_color) . ";
                --tkd-primary: " . esc_attr($accent_color) . ";
                --tkd-primary-dark: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.8);
                --tkd-bg-white: " . esc_attr($main_background_color) . ";
                --tkd-bg-glass: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.1);
                /* PR-26 (v2.16.9, Phase 4): aliases previously emitted inline in
                   modern-niche.php's :root block (~125 KB of inline CSS total).
                   Hoisting them here lets us extract the rest of the template's
                   style blocks. Same indirection-not-new-PHP-work pattern as
                   PR-25; the original modern-niche :root used these for text
                   shading, accent-tinted borders, and accent-tinted backgrounds. */
                --tkd-text-gray: rgba({$text_r}, {$text_g}, {$text_b}, 0.7);
                --tkd-text-light: rgba({$text_r}, {$text_g}, {$text_b}, 0.5);
                --tkd-border: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.2);
                --tkd-border-light: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.1);
                --tkd-bg-light: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.05);
                /* Contrast color for text-on-accent (e.g. buttons painted with
                   accent background). When the user picks a near-white accent
                   the normal white-on-accent text becomes invisible, so we
                   flip to black-on-accent in that single case. Matches the
                   pre-PR-26 inline conditional in modern-niche.php Block 3. */
                --tkd-accent-contrast: " . esc_attr(
                    (strtolower($accent_color) === '#ffffff' || strtolower($accent_color) === '#fff')
                        ? '#000000'
                        : '#ffffff'
                ) . ";
            }
            
            /* Dynamic Color Override Styles */
            .glass-main-card {
                background: " . esc_attr($main_background_color) . " !important;
            }
            
            /* Glass card borders with accent color */
            .glass-card-top {
                border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.8) !important;
            }
            
            .glass-card-top:hover {
                border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
            }
            
            /* Dynamic Text Color - High contrast for readability */
            .glass-card-content,
            .glass-business-name,
            .glass-business-subtitle,
            .glass-rating-number,
            .glass-review-wrapper,
            .glass-reviews-link,
            .glass-reviews-count,
            .glass-day-name,
            .glass-hours-time,
            .glass-contact-item a,
            .glass-contact-item span,
            .glass-section-header h3,
            .glass-about-text p,
            .glass-read-more-btn,
            .glass-hours-row,
            .glass-day,
            .glass-hours,
            .glass-action-btn span,
            .glass-social-item-refined span,
            .glass-related-business-name,
            .glass-related-category,
            .glass-related-address,
            .glass-business-link,
            .glass-reviews-text,
            .glass-reviewer-name,
            .glass-review-text,
            .glass-fallback-title,
            .glass-fallback-subtitle,
            .glass-claim-text,
            .glass-help-text,
            .glass-overlay-title,
            .glass-overlay-location {
                color: " . esc_attr($text_color) . " !important;
            }

            /* Ensure links maintain proper hover states */
            .glass-reviews-link:hover,
            .glass-business-link:hover,
            .glass-contact-item a:hover {
                color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
            }
            
            /* v2.15.12: action-button outline style is desktop-only.
               On mobile (<= 768px), turnkeydir-mobile-business-listing.css's
               v2.15.4 block paints these buttons with filled colored
               backgrounds + white icons/text (per-action accent: green
               Call, blue Website, accent Directions/Book). The two
               styles fight each other when both apply at once —
               background wins on specificity but icon color was
               sometimes losing — leading to invisible icons/text on
               mobile. Wrapping the outline rules in min-width: 769px
               leaves the mobile cascade unopposed. */
            @media (min-width: 769px) {
                /* Accent color for action buttons - outline style */
                .glass-action-btn {
                    background: rgba(255, 255, 255, 0.9) !important;
                    border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.8) !important;
                    color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                }

                .glass-action-btn i {
                    color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                }

                .glass-action-btn:hover {
                    background: rgba(255, 255, 255, 0.95) !important;
                    border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                    color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                }

                .glass-action-btn.active {
                    background: rgba(255, 255, 255, 0.95) !important;
                    border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                    color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                }
            }
            
            /* Accent color for status badges */
            .glass-status-badge.status-open,
            .glass-status-badge.status-claimed,
            .glass-status-badge.status-sponsored {
                background: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
                border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
            }
            
            /* Accent color for today's hours */
            .glass-hours-item.today {
                background: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.1) !important;
                border-color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.5) !important;
            }

            .glass-hours-item.today .glass-day,
            .glass-hours-item.today .glass-hours {
                color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 1) !important;
            }
            
            /* Accent color for section header icons */
            .glass-section-header h3 i {
                color: rgba({$accent_r}, {$accent_g}, {$accent_b}, 0.8) !important;
            }
            
            /* Keep star ratings golden */
            .glass-star.filled,
            .glass-star.half {
                color: #ffd700 !important;
            }
            
            .glass-star.empty {
                color: rgba(0, 0, 0, 0.2) !important;
            }
            
            /* City Directory Page Dynamic Colors */
            .tkd-city-header {
                background: linear-gradient(135deg, " . esc_attr($accent_color) . " 0%, " . esc_attr($main_background_color) . " 100%) !important;
            }
            
            .tkd-business-card {
                background: rgba(255, 255, 255, 0.95) !important;
            }
            
            .tkd-business-name a {
                color: " . esc_attr($main_background_color) . " !important;
            }
            
            .tkd-business-name a:hover {
                color: " . esc_attr($accent_color) . " !important;
            }
            
            .tkd-btn-primary {
                background: " . esc_attr($accent_color) . " !important;
            }
            
            .tkd-search-bar button {
                background: " . esc_attr($accent_color) . " !important;
            }
        ";
        
        return $css_output;
    }

    /**
     * Register the JavaScript for the public-facing side of the site
     */
    public function enqueue_scripts() {
        // v2.16.0 (CSS-interference fix): bail on non-plugin pages. Same
        // rationale as enqueue_styles() above — see the gate there and
        // TurnkeyDir-PLUGIN-CSS-INTERFERENCE-REPORT.md at the repo root.
        if (!function_exists('turnkeydir_is_plugin_page') || !turnkeydir_is_plugin_page()) {
            return;
        }

        // Version-based cache busting
        $version = TURNKEYDIR_VERSION;

        // PR-4 (audit Section 3 Medium): see enqueue_styles for the
        // SCRIPT_DEBUG / .min logic. Comment in the original code
        // claimed "minified JS" but the loaded path was non-minified.
        $debug = (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) || (defined('WP_DEBUG') && WP_DEBUG);
        $min   = $debug ? '' : '.min';

        // Use bundled and minified JS for better performance. turnkeydir-bundle.js
        // is the readable source of the minified bundle (the pre-merge
        // component files no longer ship).
        // PR-23 (v2.16.3): respects $min suffix so production loads the minified
        // bundle (~44 KB instead of ~76 KB). SCRIPT_DEBUG=true forces unminified.
        wp_enqueue_script('turnkeydir-bundle', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-bundle' . $min . '.js', array('jquery'), $version, true);
        
        // Stat-number count-up animation shared by the directory pages.
        wp_enqueue_script('turnkeydir-shared-functions', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-shared-functions.js', array('jquery'), $version, true);

        // 3.1.9: live Open / Closed badges (recomputed in the browser in the
        // business's time zone, so cached pages stay right). No dependencies;
        // nothing depends on it either.
        if (function_exists('turnkeydir_enqueue_live_hours')) {
            turnkeydir_enqueue_live_hours();
        }

        // Enqueue Mapillary image loader for optimized street view loading
        if (get_option('turnkeydir_mapillary_enable', false)) {
            wp_enqueue_script('turnkeydir-mapillary-loader', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-mapillary-loader.js', array(), $version, true);
        }
        
        // Enqueue mobile interactions script - mobile enhancements (filters, modals, swipe gestures)
        wp_enqueue_script('turnkeydir-mobile-interactions', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-mobile-interactions.js', array('turnkeydir-bundle'), $version, true);
        
        // Enqueue business listing mobile interactions - mobile-specific features for single business pages
        wp_enqueue_script('turnkeydir-mobile-business-listing', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-mobile-business-listing.js', array('jquery'), $version, true);
        
        // Enqueue map integration script
        wp_enqueue_script('turnkeydir-map-integration', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-map-integration.js', array('turnkeydir-mobile-interactions'), $version, true);
        // Leaflet is bundled locally under public/vendor/leaflet/ so the WP.org
        // build never contacts any external host (Plugin Check OffloadedContent). Pass
        // the local URLs to the script's lazy loader.
        wp_localize_script('turnkeydir-map-integration', 'turnkeydirMapAssets', array(
            'leafletCss' => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.css',
            'leafletJs'  => TURNKEYDIR_PLUGIN_URL . 'public/vendor/leaflet/leaflet.js',
        ));
        
        // Enqueue modern niche page script if on category page
        $category = get_query_var('turnkeydir_category');
        if ($category || is_page(get_option('turnkeydir_niche_page_slug'))) {
            wp_enqueue_script('turnkeydir-modern-niche', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-modern-niche.js', array('jquery'), $version, true);
        }
        
        // Enqueue dynamic city page script if on city page (Phase 8)
        $turnkeydir_city = get_query_var('turnkeydir_city');
        if ($turnkeydir_city && $category) {
            wp_enqueue_script(
                'turnkeydir-dynamic-city-inline',
                TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-dynamic-city-inline.js',
                array('jquery'),
                $version,
                true // Load in footer
            );
            
            // Prepare data for JavaScript - pass PHP variables to JS
            $category_clean = turnkeydir_route_label('niche');
            $state = get_query_var('turnkeydir_state');
            $state_clean = turnkeydir_route_label('state');
            $city_clean = turnkeydir_route_label('city');
            
            // Get business specialties for autocomplete
            $business_specialties = array();
            if (function_exists('turnkeydir_get_business_specialties')) {
                $business_specialties = turnkeydir_get_business_specialties($category_clean);
            }
            
            wp_localize_script('turnkeydir-dynamic-city-inline', 'turnkeydirCityData', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'category' => sanitize_text_field($category),
                'categoryClean' => sanitize_text_field($category_clean),
                'city' => sanitize_text_field($turnkeydir_city),
                'cityClean' => sanitize_text_field($city_clean),
                'state' => sanitize_text_field($state),
                'stateClean' => sanitize_text_field($state_clean),
                'businessSpecialties' => $business_specialties,
                'totalCount' => 0, // Will be set by template if needed
                'avgRating' => 0,  // Will be set by template if needed
                'sponsoredCount' => 0 // Will be set by template if needed
            ));
        }
        
        // Localize scripts with AJAX data.
        // PR-28 (v2.16.12, Phase 6): dropped the 'is_mobile' key. It was a
        // wp_is_mobile() value baked into the HTML payload, which makes the
        // page response vary by user-agent — that breaks full-page caching
        // for LiteSpeed Cache, WP Rocket, Cloudflare APO etc. (they have to
        // either keep two cached copies per URL or skip caching for mobile).
        // No JS in the plugin reads turnkeydir_ajax.is_mobile (verified by grep),
        // and any future caller can use the standard
        // `window.matchMedia('(max-width: 768px)').matches` instead.
        wp_localize_script('turnkeydir-bundle', 'turnkeydir_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('turnkeydir_ajax_nonce'),
        ));
    }

    /**
     * Phone layout rules for the listing page (sidebars hidden, full-width
     * container and card), printed last in <head>.
     *
     * Up to 3.1.3 a render-blocking head script added helper classes and
     * this same <style> block at DOMContentLoaded on screens up to 768px
     * wide, so the layout jumped after the first paint and never adapted
     * when the window was resized. A media query does the same without
     * JavaScript. It stays at the end of <head> so its !important rules
     * keep the precedence they had.
     */
    public function print_mobile_layout_css() {
        if (!function_exists('turnkeydir_is_plugin_page') || !turnkeydir_is_plugin_page()) {
            return;
        }
        echo '<style id="turnkeydir-mobile-layout">@media (max-width:768px){'
            . '.glass-ad-sidebar-left,.glass-ad-sidebar-right{display:none!important;visibility:hidden!important}'
            . 'body.tkd-active{width:100vw!important;max-width:100vw!important;overflow-x:hidden!important}'
            . '.glass-business-container{display:block!important;width:100%!important;max-width:100%!important;padding:0!important;margin:0!important;grid-template-columns:none!important}'
            . '.glass-main-card{width:100%!important;max-width:100%!important;padding:0 8px!important;margin:0!important;box-sizing:border-box!important}'
            . "}</style>\n";
    }

    /**
     * Add body classes to help with theme compatibility
     */
    public function add_body_classes($classes) {
        global $wp_query;
        
        // Add class for business listing page
        if (
            isset($wp_query->query_vars['turnkeydir_business_niche']) && 
            isset($wp_query->query_vars['turnkeydir_country']) && 
            isset($wp_query->query_vars['turnkeydir_state']) && 
            isset($wp_query->query_vars['turnkeydir_city']) && 
            isset($wp_query->query_vars['turnkeydir_business_name'])
        ) {
            $classes[] = 'tkd-listing-page';
            $classes[] = 'turnkeydir-listing-template';
            $classes[] = 'tkd-override-theme';
        }
        
        // Add class for directory page
        if (isset($wp_query->query_vars['turnkeydir_directory'])) {
            $classes[] = 'tkd-directory-page';
            $classes[] = 'tkd-directory-template';
            $classes[] = 'tkd-override-theme';
        }
        
        return $classes;
    }


    /**
     * Kept for backward compatibility; TURNKEYDIR_Router registers the
     * directory query vars.
     *
     * @param array $vars Query vars.
     * @return array
     */
    public function register_query_vars($vars) {
        return $vars;
    }


    /**
     * Generate CSS variables for typography (used for inline style)
     */
    private function generate_typography_css_variables() {
        // Every value below ends up inside stylesheet text that WordPress
        // prints verbatim, so each one is re-validated here at emission
        // time (in addition to the whitelists applied when saving):
        // colors through sanitize_hex_color(), units and the font family
        // through fixed whitelists, and everything numeric through
        // floatval()/absint().

        // Get the text color from dashboard settings
        // FIXED: Default must be dark (#1a1a1a) not white (#ffffff) for visibility on light backgrounds
        $text_color = sanitize_hex_color(get_option('turnkeydir_text_color', '#1a1a1a'));
        if (!$text_color) {
            $text_color = '#1a1a1a';
        }

        // Get the font family from dashboard settings
        $font_family = turnkeydir_sanitize_css_font_family(get_option('turnkeydir_font_family', 'Inter'));

        // Weights are saved from a fixed whitelist; enforce it again here.
        $sanitize_weight = static function ($weight) {
            $allowed = array('100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold');
            $weight = (string) $weight;
            return in_array($weight, $allowed, true) ? $weight : '400';
        };

        // Get individual header settings first (these have UI controls in dashboard)
        $h1_size = get_option('turnkeydir_h1_size', '32');
        $h1_size_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_h1_size_unit', 'px'));
        $h1_weight = $sanitize_weight(get_option('turnkeydir_h1_weight', '700'));
        $h2_size = get_option('turnkeydir_h2_size', '24');
        $h2_size_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_h2_size_unit', 'px'));
        $h2_weight = $sanitize_weight(get_option('turnkeydir_h2_weight', '600'));
        $h3_size = get_option('turnkeydir_h3_size', '20');
        $h3_size_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_h3_size_unit', 'px'));
        $h3_weight = $sanitize_weight(get_option('turnkeydir_h3_weight', '600'));
        $h4_size = get_option('turnkeydir_h4_size', '18');
        $h4_size_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_h4_size_unit', 'px'));
        $h4_weight = $sanitize_weight(get_option('turnkeydir_h4_weight', '600'));
        $p_size = get_option('turnkeydir_p_size', '16');
        $p_size_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_p_size_unit', 'px'));
        $p_weight = $sanitize_weight(get_option('turnkeydir_p_weight', '400'));

        // Global typography settings - derive base font from paragraph settings
        // since there's no separate UI for global font_size/font_weight
        $font_weight = $p_weight;
        $font_italic = get_option('turnkeydir_font_italic', 0);
        $font_size = $p_size;
        $font_size_unit = $p_size_unit;
        $line_height = floatval(get_option('turnkeydir_line_height', '1.5'));
        if ($line_height <= 0) {
            $line_height = 1.5;
        }
        $letter_spacing = get_option('turnkeydir_letter_spacing', '0');
        $letter_spacing_unit = turnkeydir_sanitize_css_unit(get_option('turnkeydir_letter_spacing_unit', 'px'));
        $text_transform = get_option('turnkeydir_text_transform', 'none');
        if (!in_array($text_transform, array('none', 'capitalize', 'uppercase', 'lowercase'), true)) {
            $text_transform = 'none';
        }

        // Convert hex to RGB for secondary colors (expand #abc to #aabbcc first)
        $text_hex = ltrim($text_color, '#');
        if (strlen($text_hex) === 3) {
            $text_hex = $text_hex[0] . $text_hex[0] . $text_hex[1] . $text_hex[1] . $text_hex[2] . $text_hex[2];
        }
        $r = hexdec(substr($text_hex, 0, 2));
        $g = hexdec(substr($text_hex, 2, 2));
        $b = hexdec(substr($text_hex, 4, 2));
        
        // Calculate secondary colors
        $secondary_color = "rgba({$r}, {$g}, {$b}, 0.7)";
        $tertiary_color = "rgba({$r}, {$g}, {$b}, 0.5)";
        $muted_color = "rgba({$r}, {$g}, {$b}, 0.4)";
        
        // Build font family string with fallbacks. $font_family passed the
        // charset whitelist above, so quoting it here cannot be broken out of.
        $font_family_css = "'{$font_family}', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";
        
        // Build font style
        $font_style = $font_italic ? 'italic' : 'normal';
        
        // Build font size with unit
        $font_size_css = floatval($font_size) . $font_size_unit;
        
        // Build letter spacing with unit (handle zero values)
        if (floatval($letter_spacing) == 0) {
            $letter_spacing_css = '0';
        } else {
            $letter_spacing_css = floatval($letter_spacing) . $letter_spacing_unit;
        }
        
        // Build individual header sizes
        $h1_size_css = floatval($h1_size) . $h1_size_unit;
        $h2_size_css = floatval($h2_size) . $h2_size_unit;
        $h3_size_css = floatval($h3_size) . $h3_size_unit;
        $h4_size_css = floatval($h4_size) . $h4_size_unit;
        $p_size_css = floatval($p_size) . $p_size_unit;
        
        // Build CSS variables string
        $css = ':root {';
        $css .= '--tkd-text-color: ' . esc_attr($text_color) . ';';
        $css .= '--tkd-text-color-secondary: ' . esc_attr($secondary_color) . ';';
        $css .= '--tkd-text-color-tertiary: ' . esc_attr($tertiary_color) . ';';
        $css .= '--tkd-text-color-muted: ' . esc_attr($muted_color) . ';';
        $css .= '--tkd-font-family: ' . $font_family_css . ';';
        $css .= '--tkd-font-weight: ' . esc_attr($font_weight) . ';';
        $css .= '--tkd-font-style: ' . esc_attr($font_style) . ';';
        $css .= '--tkd-font-size: ' . esc_attr($font_size_css) . ';';
        $css .= '--tkd-line-height: ' . esc_attr($line_height) . ';';
        $css .= '--tkd-letter-spacing: ' . esc_attr($letter_spacing_css) . ';';
        $css .= '--tkd-text-transform: ' . esc_attr($text_transform) . ';';
        $css .= '--tkd-h1-size: ' . esc_attr($h1_size_css) . ';';
        $css .= '--tkd-h1-weight: ' . esc_attr($h1_weight) . ';';
        $css .= '--tkd-h2-size: ' . esc_attr($h2_size_css) . ';';
        $css .= '--tkd-h2-weight: ' . esc_attr($h2_weight) . ';';
        $css .= '--tkd-h3-size: ' . esc_attr($h3_size_css) . ';';
        $css .= '--tkd-h3-weight: ' . esc_attr($h3_weight) . ';';
        $css .= '--tkd-h4-size: ' . esc_attr($h4_size_css) . ';';
        $css .= '--tkd-h4-weight: ' . esc_attr($h4_weight) . ';';
        $css .= '--tkd-p-size: ' . esc_attr($p_size_css) . ';';
        $css .= '--tkd-p-weight: ' . esc_attr($p_weight) . ';';
        $css .= '}';
        
        return $css;
    }

} 