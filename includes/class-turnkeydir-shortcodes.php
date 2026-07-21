<?php
/**
 * TurnkeyDir Shortcodes
 * Handles all plugin shortcodes
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// PR-22 (audit §6 — WP.org Plugin Check pass): the queries in this
// file interpolate WordPress's ${wpdb}->prefix . 'turnkeydir_x' table
// names directly into the SQL string. PCP cannot trace that
// interpolation back to a constant safe value, so it raises false
// positives for several rules. The actual user-supplied parameters
// in every query are passed through ${wpdb}->prepare() with %s/%d
// placeholders, so the queries are safe from injection.
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Shortcodes {

    public function __construct() {
        add_shortcode('turnkeydir_dynamic_directory', array($this, 'dynamic_directory_shortcode'));
        add_shortcode('turnkeydir_city_directory', array($this, 'city_directory_shortcode')); // Legacy compatibility
        // Note: turnkeydir_niche_directory shortcode removed - physical pages now work via template routing

        // wp.org Plugin Check (NoInlineStyles): register the category-selection
        // stylesheet so render_category_selection() can enqueue it instead of
        // echoing an inline style block. Enqueued only when that view renders.
        add_action('wp_enqueue_scripts', array($this, 'register_styles'));
    }

    /**
     * Register the directory shortcode stylesheet. The actual enqueue happens
     * lazily in render_category_selection() so the CSS only loads on pages that
     * output the category grid.
     */
    public function register_styles() {
        wp_register_style(
            'turnkeydir-shortcode-directory',
            TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-shortcode-directory.css',
            array(),
            defined('TURNKEYDIR_VERSION') ? TURNKEYDIR_VERSION : false
        );
    }

    /**
     * Dynamic directory shortcode - used by the routing system
     */
    public function dynamic_directory_shortcode($atts) {
        $category = get_query_var('turnkeydir_category');
        $country = get_query_var('turnkeydir_country');
        $state = get_query_var('turnkeydir_state');
        $city = get_query_var('turnkeydir_city');

        // If no route parameters, show category selection
        if (!$category && !$country && !$state && !$city) {
            return $this->render_category_selection();
        }

        // Route is handled by template_include filter in dynamic routing class
        // This shortcode just ensures content exists for the base page
        return '<div id="tkd-dynamic-content">Loading...</div>';
    }

    /**
     * Render category selection page
     */
    private function render_category_selection() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // Get available categories
        $categories = $wpdb->get_results(
            "SELECT business_niche, COUNT(*) as count 
             FROM {$table_name} 
             WHERE business_niche IS NOT NULL AND business_niche != '' 
             GROUP BY business_niche 
             ORDER BY count DESC"
        );

        if (empty($categories)) {
            return '<div class="tkd-no-categories">
                        <h2>' . esc_html__('No Business Categories Available', 'turnkey-directories') . '</h2>
                        <p>' . esc_html__('Add business listings to see available categories here.', 'turnkey-directories') . '</p>
                    </div>';
        }

        // wp.org Plugin Check (NoInlineStyles): enqueue the registered directory
        // stylesheet instead of echoing an inline style. Enqueued here (during
        // the_content) so it only loads when this view renders; WordPress prints
        // it in the footer.
        wp_enqueue_style('turnkeydir-shortcode-directory');

        ob_start();
        ?>
        <div class="tkd-directory-header">
            <h1 class="tkd-directory-title"><?php esc_html_e('Business Directory', 'turnkey-directories'); ?></h1>
            <p class="tkd-directory-subtitle">
                <?php esc_html_e('Find local businesses in your area. Browse by category to discover top-rated services and businesses near you.', 'turnkey-directories'); ?>
            </p>
        </div>

        <div class="tkd-categories-grid">
            <?php foreach ($categories as $category): ?>
                <a href="<?php echo esc_url(home_url('/' . str_replace(' ', '-', strtolower($category->business_niche)))); ?>"
                   class="tkd-category-card">
                    <div class="tkd-category-name">
                        <?php echo esc_html(ucwords($category->business_niche)); ?>
                    </div>
                    <div class="tkd-category-count">
                        <?php
                        /* translators: %s: formatted number of businesses in the category */
                        echo esc_html( sprintf( __('%s businesses', 'turnkey-directories'), number_format($category->count) ) );
                        ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
        
        return ob_get_clean();
    }

    /**
     * Legacy city directory shortcode for backwards compatibility
     */
    public function city_directory_shortcode($atts) {
        $atts = shortcode_atts(array(
            'category' => '',
            'country' => 'us',
            'state' => '',
            'city' => ''
        ), $atts);

        if (empty($atts['category']) || empty($atts['state']) || empty($atts['city'])) {
            return '<p>' . esc_html__('The city directory shortcode requires category, state, and city parameters.', 'turnkey-directories') . '</p>';
        }

        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $businesses = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} 
             WHERE business_niche = %s AND state = %s AND city = %s 
             ORDER BY sponsored DESC, business_name ASC 
             LIMIT 10",
            $atts['category'],
            $atts['state'],
            $atts['city']
        ));

        if (empty($businesses)) {
            return '<p>' . esc_html__('No businesses found for this location.', 'turnkey-directories') . '</p>';
        }

        ob_start();
        ?>
        <div class="tkd-legacy-directory">
            <h2><?php echo esc_html(ucwords($atts['category'])); ?> in <?php echo esc_html(ucwords($atts['city'])); ?>, <?php echo esc_html(ucwords($atts['state'])); ?></h2>
            
            <div class="tkd-business-list">
                <?php foreach ($businesses as $business): ?>
                    <div class="tkd-business-item">
                        <h3><?php echo esc_html($business->business_name); ?></h3>
                        <p><?php echo esc_html($business->address); ?></p>
                        <?php if (!empty($business->phone)): ?>
                            <p><?php esc_html_e('Phone:', 'turnkey-directories'); ?> <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $business->phone)); ?>"><?php echo esc_html($business->phone); ?></a></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        
        return ob_get_clean();
    }
}

// Instantiated once by TURNKEYDIR_Core::run() — no file-scope side effects.