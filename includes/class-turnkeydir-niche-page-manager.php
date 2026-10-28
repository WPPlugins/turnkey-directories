<?php
/**
 * TurnkeyDir Niche Page Manager
 * 
 * Handles creation and management of niche-based homepage that replaces 
 * the static directory page. Auto-creates pages based on imported business data.
 * 
 * @package TurnkeyDir
 * @version 2.0
 */


// PR-20 (audit §6 — WP.org Plugin Check pass): the queries in this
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

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class TURNKEYDIR_Niche_Page_Manager {
    
    /**
     * Initialize the niche page manager
     */
    public static function init() {
        // Hook into plugin activation
        add_action('turnkeydir_plugin_activated', array(__CLASS__, 'create_niche_homepage'));

        // Hook into data import completion
        add_action('turnkeydir_post_import_complete', array(__CLASS__, 'update_niche_homepage'));

        // Page housekeeping (create the landing page the first time, fix the
        // pre-data "business" fallback) runs in wp-admin only — creating or
        // renaming posts during visitor requests risks duplicate pages under
        // concurrent traffic.
        add_action('admin_init', array(__CLASS__, 'ensure_niche_page_exists'), 20);

        // One-time removal of the legacy "/directory/" page on installs that
        // were set up under an older build (runs once, then records a flag).
        if (!get_option('turnkeydir_legacy_directory_removed')) {
            add_action('admin_init', array(__CLASS__, 'cleanup_legacy_directory_page'), 21);
        }

        // Enqueue widget styles
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_widget_styles'));
    }

    /**
     * Create or update the niche homepage based on imported data
     */
    public static function create_niche_homepage() {
        if (!current_user_can('manage_options') && !(defined('WP_CLI') && WP_CLI) && !wp_doing_cron() && !doing_action('turnkeydir_plugin_activated') && !doing_action('turnkeydir_post_import_complete')) {
            return;
        }

        // Get the most common business niche from the database
        $top_niche = self::get_top_business_niche();

        if (!$top_niche) {
            // If no data yet, create a generic placeholder that will be updated later
            $top_niche = 'business'; // Generic fallback
        }

        // Trash (never delete) plugin-created pages that are no longer used.
        self::remove_old_directory_page();

        // Create the landing page, or refresh the one this plugin created.
        self::create_or_update_niche_page($top_niche);

        // Update rewrite rules
        self::update_rewrite_rules($top_niche);
    }

    /**
     * Update niche homepage when new data is imported
     */
    public static function update_niche_homepage() {
        self::create_niche_homepage();
    }

    /**
     * One-time cleanup of the legacy "/directory/" page on existing installs.
     *
     * Older builds created a WP page (slug "directory") that is no longer used
     * now that the directory is served via the niche page. Trash it (reversible)
     * and record a flag so this only runs once -- a page the user later creates
     * at /directory/ on purpose will not be re-trashed.
     */
    public static function cleanup_legacy_directory_page() {
        $stored_id      = (int) get_option('turnkeydir_directory_page_id');
        $directory_page = get_page_by_path('directory');
        // Only trash a /directory/ page THIS plugin created — identified by the
        // id an older build recorded in turnkeydir_directory_page_id, or the plugin's
        // own niche-page meta marker. A page the site owner made themselves at
        // /directory/ carries neither and is left untouched.
        if ($directory_page && 'trash' !== $directory_page->post_status
            && (
                ($stored_id && (int) $directory_page->ID === $stored_id)
                || get_post_meta($directory_page->ID, '_turnkeydir_is_niche_page', true)
            )
        ) {
            wp_trash_post($directory_page->ID);
        }
        delete_option('turnkeydir_directory_page_id');
        update_option('turnkeydir_legacy_directory_removed', true);
    }
    
    /**
     * Make sure the landing page exists (wp-admin only).
     *
     * - Creates it the first time (no page recorded yet). A page the owner
     *   deleted on purpose is not resurrected; reactivating the plugin or
     *   importing data recreates it.
     * - On a fresh install the page is created before any listings exist,
     *   under the generic "business" slug. Once real listings exist, that
     *   plugin-created page is re-pointed at the real niche (renamed in
     *   place — never deleted).
     */
    public static function ensure_niche_page_exists() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $current_niche_page = get_option('turnkeydir_niche_page_slug');

        if (!$current_niche_page) {
            self::create_niche_homepage();
            return;
        }

        // Only the generic pre-data fallback needs attention.
        if ('business' !== $current_niche_page) {
            return;
        }

        $top_niche = self::get_top_business_niche();
        if (!$top_niche) {
            return; // still no data — the fallback page is still correct
        }

        if (sanitize_title(strtolower($top_niche)) !== $current_niche_page) {
            self::create_niche_homepage();
        }
    }

    /**
     * Get the most common business niche from the database
     * 
     * @return string|null Top business niche or null if no data
     */
    public static function get_top_business_niche() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $top_niche = $wpdb->get_var(
            "SELECT business_niche 
             FROM {$table_name} 
             WHERE business_niche IS NOT NULL AND business_niche != '' 
             GROUP BY business_niche 
             ORDER BY COUNT(*) DESC 
             LIMIT 1"
        );
        
        return $top_niche;
    }
    
    /**
     * Get statistics for the top niche
     * 
     * @param string $niche Business niche
     * @return array Statistics array
     */
    public static function get_niche_statistics($niche) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_businesses,
                AVG(rating) as avg_rating,
                COUNT(DISTINCT country) as countries_count,
                COUNT(DISTINCT state) as states_count,
                COUNT(DISTINCT city) as cities_count,
                SUM(reviews) as total_reviews,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as sponsored_count
             FROM {$table_name} 
             WHERE business_niche = %s",
            $niche
        ), ARRAY_A);
        
        return $stats ?: array(
            'total_businesses' => 0,
            'avg_rating' => 0,
            'countries_count' => 0,
            'states_count' => 0,
            'cities_count' => 0,
            'total_reviews' => 0,
            'sponsored_count' => 0
        );
    }
    
    /**
     * Trash landing pages this plugin created in older versions that are no
     * longer the current landing page.
     *
     * Only pages carrying the plugin's `_turnkeydir_is_niche_page` marker (or
     * the page id an older build recorded) are touched, and they are moved to
     * the trash — never permanently deleted. Up to 3.1.3 this force-deleted
     * any page titled "Business Directory", any page at /business-directory/
     * and the owner's (possibly customised) landing page whenever the top
     * niche changed.
     */
    private static function remove_old_directory_page() {
        $current_id = (int) get_option('turnkeydir_niche_page_id');
        $legacy_id  = (int) get_option('turnkeydir_directory_page_id');

        $candidates = array();
        foreach (array('directory', 'business-directory') as $path) {
            $page = get_page_by_path($path);
            if ($page) {
                $candidates[] = $page;
            }
        }

        foreach ($candidates as $page) {
            $ours = get_post_meta($page->ID, '_turnkeydir_is_niche_page', true) || ($legacy_id && (int) $page->ID === $legacy_id);
            if ($ours && (int) $page->ID !== $current_id && 'trash' !== $page->post_status) {
                wp_trash_post($page->ID);
            }
        }

        delete_option('turnkeydir_directory_page_id');
    }

    /**
     * Create the landing page, or refresh the one this plugin created.
     *
     * - The recorded landing page (ours) is kept: the owner may have
     *   customised it. When it is still the pre-data "business" fallback it
     *   is re-pointed at the real niche (slug, title) in place.
     * - A page that already exists at the niche slug but was NOT created by
     *   this plugin is left alone; the landing page is created at
     *   "/{niche}-directory/" instead. (Up to 3.1.3 such a page was adopted:
     *   its title, excerpt and SEO fields overwritten, and it was later
     *   force-deleted on uninstall.)
     * - The title, excerpt and Yoast fields are only written while they
     *   still hold the plugin's own generated text.
     *
     * @param string $niche Business niche (stored value).
     * @return int|false Landing page id.
     */
    private static function create_or_update_niche_page($niche) {
        $niche_slug = sanitize_title(strtolower($niche));
        $niche_clean = ucwords(str_replace('-', ' ', $niche_slug));

        /* translators: %s: directory niche/category name. */
        $page_title = sprintf(__('%s Directory Search Page', 'turnkey-directories'), $niche_clean);
        /* translators: %s: directory niche/category name (lower case). */
        $meta_description = sprintf(__('Find top-rated %s businesses worldwide. Browse verified businesses with reviews, ratings, and contact information.', 'turnkey-directories'), strtolower($niche_clean));

        // The turnkeydir/directory anchor block marks where the directory UI renders.
        // Owners add their own blocks above/below it; the page template splits
        // post_content around this block.
        $turnkeydir_anchor = '<!-- wp:turnkeydir/directory /-->';

        // 1. The page we recorded earlier (ours), if it still exists.
        $page    = null;
        $page_id = (int) get_option('turnkeydir_niche_page_id');
        if ($page_id) {
            $recorded = get_post($page_id);
            if ($recorded && 'page' === $recorded->post_type && 'trash' !== $recorded->post_status && get_post_meta($recorded->ID, '_turnkeydir_is_niche_page', true)) {
                $page = $recorded;
            }
        }

        // 2. Otherwise a page of ours already sitting at the niche slug.
        if (!$page) {
            $at_slug = get_page_by_path($niche_slug);
            if ($at_slug && get_post_meta($at_slug->ID, '_turnkeydir_is_niche_page', true)) {
                $page = $at_slug;
            }
        }

        if ($page) {
            $old_title   = (string) $page->post_title;
            $old_excerpt = (string) $page->post_excerpt;
            $old_niche   = (string) get_post_meta($page->ID, '_turnkeydir_niche_category', true);
            $generated   = self::is_generated_title($old_title);

            $page_data = array('ID' => $page->ID);

            // When the top niche changed, move a page whose address is still
            // the generated one ("business" before any data, or the previous
            // niche's slug) to the new niche's address. The page itself, and
            // any content the owner added, is kept.
            $old_slug  = sanitize_title($old_niche);
            $generated_slugs = array('business', $old_slug, $old_slug . '-directory');
            if (in_array($page->post_name, $generated_slugs, true)
                && !in_array($page->post_name, array($niche_slug, $niche_slug . '-directory'), true)) {
                $taken = get_page_by_path($niche_slug);
                $page_data['post_name'] = ($taken && (int) $taken->ID !== (int) $page->ID) ? $niche_slug . '-directory' : $niche_slug;
            }
            if ($generated) {
                $page_data['post_title'] = $page_title;
            }
            if ('' === trim($old_excerpt) || ($generated && $old_niche !== $niche)) {
                $page_data['post_excerpt'] = $meta_description;
            }

            // ONE-TIME migration of the directory anchor block into post_content.
            $turnkeydir_existing = (string) $page->post_content;
            if (strpos($turnkeydir_existing, 'wp:turnkeydir/directory') === false) {
                $turnkeydir_legacy = '<!-- This page mirrors the virtual directory page -->';
                if (trim($turnkeydir_existing) === '') {
                    $page_data['post_content'] = $turnkeydir_anchor;
                } elseif (strpos($turnkeydir_existing, $turnkeydir_legacy) !== false) {
                    $page_data['post_content'] = str_replace($turnkeydir_legacy, $turnkeydir_anchor, $turnkeydir_existing);
                } else {
                    $page_data['post_content'] = $turnkeydir_anchor . "\n\n" . $turnkeydir_existing;
                }
            }

            if (count($page_data) > 1) {
                wp_update_post($page_data);
            }
            $page_id = (int) $page->ID;
        } else {
            // A page the owner made may already use the niche slug — never
            // adopt it; use a distinct slug for ours.
            $slug = get_page_by_path($niche_slug) ? $niche_slug . '-directory' : $niche_slug;

            $page_id = wp_insert_post(array(
                'post_title'     => $page_title,
                'post_content'   => $turnkeydir_anchor,
                'post_excerpt'   => $meta_description,
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'post_name'      => $slug,
                'comment_status' => 'closed',
                'ping_status'    => 'closed',
            ));
        }

        if ($page_id && !is_wp_error($page_id)) {
            $stored_slug = get_post_field('post_name', $page_id);

            update_option('turnkeydir_niche_page_id', $page_id);
            update_option('turnkeydir_niche_page_slug', $stored_slug ? $stored_slug : $niche_slug);
            update_option('turnkeydir_niche_page_category', $niche);

            update_post_meta($page_id, '_turnkeydir_is_niche_page', true);
            update_post_meta($page_id, '_turnkeydir_niche_category', $niche);

            // SEO plugin fields: only fill them when empty or still ours.
            $yoast_title = (string) get_post_meta($page_id, '_yoast_wpseo_title', true);
            if ('' === $yoast_title || self::is_generated_title($yoast_title)) {
                update_post_meta($page_id, '_yoast_wpseo_title', $page_title);
            }
            $yoast_desc = (string) get_post_meta($page_id, '_yoast_wpseo_metadesc', true);
            if ('' === $yoast_desc) {
                update_post_meta($page_id, '_yoast_wpseo_metadesc', $meta_description);
            }

            update_option('turnkeydir_flush_rewrite', '1');
        }

        return $page_id;
    }

    /**
     * Whether a title is one this plugin generated ("… Directory Search Page").
     *
     * @param string $title Title.
     * @return bool
     */
    private static function is_generated_title($title) {
        return '' === trim((string) $title)
            || (bool) preg_match('/ Directory Search Page$/', (string) $title)
            || false !== strpos((string) $title, __('Directory Search Page', 'turnkey-directories'));
    }

    /**
     * Request a one-shot rewrite flush (the landing page slug may have
     * changed). Consumed on the next init by turnkeydir_manage_rewrite_rules().
     *
     * @param string $niche Business niche (unused).
     */
    private static function update_rewrite_rules($niche) {
        update_option('turnkeydir_flush_rewrite', '1');
    }
    
    /**
     * Get the current niche page information
     * 
     * @return array Niche page info
     */
    public static function get_current_niche_info() {
        return array(
            'page_id' => get_option('turnkeydir_niche_page_id'),
            'page_slug' => get_option('turnkeydir_niche_page_slug'),
            'category' => get_option('turnkeydir_niche_page_category'),
            'page_url' => get_option('turnkeydir_niche_page_slug') ? home_url('/' . get_option('turnkeydir_niche_page_slug') . '/') : ''
        );
    }
    
    /**
     * Create a widget version of the niche page
     * 
     * @return string Widget content
     */
    public static function get_niche_widget_content($category = null) {
        if (!$category) {
            $category = get_option('turnkeydir_niche_page_category', 'business');
        }

        $category_slug  = sanitize_title(strtolower($category));
        $stats          = self::get_niche_statistics($category);
        $category_label = ucwords(str_replace('-', ' ', $category_slug));
        $niche_url      = home_url('/' . $category_slug . '/');

        // Compact widget markup. Every dynamic value is escaped here at
        // build time; the widget() call site re-enforces the same tag set
        // via wp_kses() with a form-element allowlist (wp_kses_post() alone
        // would strip the search form).
        $widget_content = '
        <div class="tkd-niche-widget">
            <h3>' . esc_html(sprintf(
                /* translators: %s: directory niche/category name. */
                __('Find %s Services', 'turnkey-directories'),
                $category_label
            )) . '</h3>
            <p>' . esc_html(sprintf(
                /* translators: 1: number of businesses, 2: number of countries. */
                __('Search %1$s businesses across %2$s countries', 'turnkey-directories'),
                number_format_i18n((int) $stats['total_businesses']),
                number_format_i18n((int) $stats['countries_count'])
            )) . '</p>
            <div class="tkd-widget-search">
                <form method="GET" action="' . esc_url($niche_url) . '">
                    <input type="text" name="search" placeholder="' . esc_attr__('Search businesses, services, or locations...', 'turnkey-directories') . '" />
                    <button type="submit">' . esc_html__('Search', 'turnkey-directories') . '</button>
                </form>
            </div>
            <a href="' . esc_url($niche_url) . '" class="tkd-widget-view-all">' . esc_html(sprintf(
                /* translators: %s: directory niche/category name. */
                __('View All %s Services', 'turnkey-directories'),
                $category_label
            )) . '</a>
        </div>';

        return $widget_content;
    }
    
    /**
     * Enqueue widget styles
     *
     * v2.16.0 (CSS-interference fix): previously this enqueued
     * turnkeydir-niche-widget.css on every WP page. Gate two ways: skip on
     * frontend pages where neither the widget is active nor we're on a
     * TurnkeyDir-owned page. The widget can be placed in any sidebar by site
     * owners, so we use is_active_widget() to detect "anywhere on this
     * install" rather than the narrower turnkeydir_is_plugin_page() — this
     * over-enqueues slightly (the ~5KB widget CSS loads on every page
     * that displays the sidebar) but never under-enqueues, which would
     * break the widget's appearance.
     */
    public static function enqueue_widget_styles() {
        $widget_active = function_exists('is_active_widget') && is_active_widget(false, false, 'turnkeydir_niche_widget');
        $on_plugin_page = function_exists('turnkeydir_is_plugin_page') && turnkeydir_is_plugin_page();

        if (!$widget_active && !$on_plugin_page) {
            return;
        }

        wp_enqueue_style(
            'turnkeydir-niche-widget',
            TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-niche-widget.css',
            array(),
            TURNKEYDIR_VERSION
        );
    }
    
    /**
     * Register widget
     */
    public static function register_widget() {
        register_widget('TURNKEYDIR_Niche_Widget');
    }
}

/**
 * TurnkeyDir Niche Widget Class
 */
class TURNKEYDIR_Niche_Widget extends WP_Widget {
    
    public function __construct() {
        parent::__construct(
            'turnkeydir_niche_widget',
            __('TurnkeyDir Business Directory Search', 'turnkey-directories'),
            array('description' => __('Display a search form for your business directory niche', 'turnkey-directories'))
        );
    }
    
    public function widget($args, $instance) {
        // PR-21 (audit §6 OutputNotEscaped): WordPress widget API contract —
        // $args['before_widget']/'after_widget'/'before_title'/'after_title'
        // are HTML wrappers supplied by the active theme (or core) and are
        // documented as pre-escaped. apply_filters('widget_title') is the
        // WP-recommended title filter used by every core widget.
        echo wp_kses_post( $args['before_widget'] );

        if (!empty($instance['title'])) {
            echo wp_kses_post( $args['before_title'] ) . esc_html( apply_filters('widget_title', $instance['title']) ) . wp_kses_post( $args['after_title'] );
        }

        // The helper escapes every dynamic value at build time (esc_url /
        // esc_html / esc_attr); wp_kses() here re-enforces the tag set,
        // extending the post allowlist with the search-form elements that
        // wp_kses_post() would otherwise strip from the widget.
        $category = !empty($instance['category']) ? $instance['category'] : null;
        $turnkeydir_widget_allowed = array_merge(
            wp_kses_allowed_html('post'),
            array(
                'form'   => array('method' => true, 'action' => true, 'class' => true),
                'input'  => array('type' => true, 'name' => true, 'placeholder' => true, 'value' => true, 'class' => true),
                'button' => array('type' => true, 'class' => true),
            )
        );
        echo wp_kses( TURNKEYDIR_Niche_Page_Manager::get_niche_widget_content($category), $turnkeydir_widget_allowed );

        echo wp_kses_post( $args['after_widget'] );
    }

    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : __('Find Local Services', 'turnkey-directories');
        $category = !empty($instance['category']) ? $instance['category'] : '';

        // Get available categories
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $categories = $wpdb->get_results(
            "SELECT DISTINCT business_niche
             FROM {$table_name}
             WHERE business_niche IS NOT NULL AND business_niche != ''
             ORDER BY business_niche"
        );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('title') ); ?>"><?php esc_html_e('Title:', 'turnkey-directories'); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id('title') ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name('title') ); ?>" type="text"
                   value="<?php echo esc_attr($title); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('category') ); ?>"><?php esc_html_e('Category:', 'turnkey-directories'); ?></label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id('category') ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name('category') ); ?>">
                <option value=""><?php esc_html_e('Auto-detect (use main niche)', 'turnkey-directories'); ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo esc_attr($cat->business_niche); ?>"
                            <?php selected($category, $cat->business_niche); ?>>
                        <?php echo esc_html(ucwords($cat->business_niche)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }
    
    public function update($new_instance, $old_instance) {
        $instance = array();
        // PR-20 (audit §6, strip_tags ERROR): wp_strip_all_tags() also
        // strips script/style blocks and is the canonical WP helper for
        // sanitising widget input strings.
        $instance['title']    = ( ! empty( $new_instance['title'] ) ) ? wp_strip_all_tags( $new_instance['title'] ) : '';
        $instance['category'] = ( ! empty( $new_instance['category'] ) ) ? wp_strip_all_tags( $new_instance['category'] ) : '';
        return $instance;
    }
}
