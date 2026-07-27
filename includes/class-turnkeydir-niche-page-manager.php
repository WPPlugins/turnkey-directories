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
        
        // Check and create niche page on init if missing
        add_action('init', array(__CLASS__, 'ensure_niche_page_exists'), 20);

        // One-time removal of the legacy "/directory/" page on installs that
        // were set up under an older build (runs once, then records a flag).
        if (!get_option('turnkeydir_legacy_directory_removed')) {
            add_action('init', array(__CLASS__, 'cleanup_legacy_directory_page'), 21);
        }

        // Enqueue widget styles
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_widget_styles'));
    }
    
    /**
     * Create or update the niche homepage based on imported data
     */
    public static function create_niche_homepage() {
        // Get the most common business niche from the database
        $top_niche = self::get_top_business_niche();
        
        if (!$top_niche) {
            // If no data yet, create a generic placeholder that will be updated later
            $top_niche = 'business'; // Generic fallback
        }
        
        // Remove old directory page if it exists
        self::remove_old_directory_page();
        
        // Create or update the niche-based page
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
     * Ensure niche page exists - runs on every init
     */
    public static function ensure_niche_page_exists() {
        $current_niche_page = get_option('turnkeydir_niche_page_slug');

        // Only auto-create the directory landing page the FIRST time, when no
        // slug has ever been recorded. If a slug was recorded but the page is
        // now gone, the site owner deleted it deliberately — don't silently
        // resurrect it on every page load. Reactivating the plugin or importing
        // data recreates it (both call create_niche_homepage() directly).
        if (!$current_niche_page) {
            self::create_niche_homepage();
            return;
        }

        // SELF-HEAL the "created before any data existed" case.
        //
        // On a fresh install this page is created while the listings table is
        // still empty, so get_top_business_niche() returns nothing and
        // create_niche_homepage() falls back to the generic 'business' slug.
        // The real niche is only known after the first import — and if the
        // post-import refresh does not reach us (a completion path that does
        // not fire turnkeydir_post_import_complete, a worker that died, rows
        // inserted outside the importer), the landing page stays at /business/
        // forever while every link in the UI points at /<real-niche>/, which
        // 404s.
        //
        // Cost: for any site whose slug is NOT the generic fallback this is a
        // single already-autoloaded option read and we stop here — the
        // GROUP BY only ever runs on a site still sitting on the fallback, and
        // stops running as soon as it is corrected.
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
     * Remove the old directory page and any "Business Directory" pages
     */
    private static function remove_old_directory_page() {
        // Get the old directory page
        $old_directory_page = get_page_by_path('directory');
        
        if ($old_directory_page) {
            // Move to trash instead of permanent delete for safety
            wp_trash_post($old_directory_page->ID);
        }
        
        // PR-22 (deprecated function): get_page_by_title() removed in WP 6.2.
        // Replace with WP_Query that exact-matches the title.
        $business_directory_query = new WP_Query( array(
            'post_type'      => 'page',
            'post_status'    => 'any',
            'title'          => 'Business Directory',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );
        if ( ! empty( $business_directory_query->posts ) ) {
            // Permanently delete the non-functional Business Directory page
            wp_delete_post( $business_directory_query->posts[0], true );
        }
        
        // Also check by slug in case title is different
        $business_directory_by_slug = get_page_by_path('business-directory');
        if ($business_directory_by_slug && strpos(strtolower($business_directory_by_slug->post_title), 'business directory') !== false) {
            wp_delete_post($business_directory_by_slug->ID, true);
        }
        
        // Remove the generic "business" fallback page if a proper niche page now exists
        $business_page = get_page_by_path('business');
        if ($business_page && strpos(strtolower($business_page->post_title), 'business directory search') !== false) {
            // Only delete if this is a TurnkeyDir-generated page, not a user-created one
            wp_delete_post($business_page->ID, true);
        }
        
        // Remove the old niche page if niche has changed
        $old_niche_slug = get_option('turnkeydir_niche_page_slug');
        $new_top_niche = self::get_top_business_niche();
        if ($old_niche_slug && $new_top_niche) {
            $new_niche_slug = sanitize_title(strtolower($new_top_niche));
            if ($old_niche_slug !== $new_niche_slug) {
                $old_niche_page = get_page_by_path($old_niche_slug);
                if ($old_niche_page) {
                    wp_delete_post($old_niche_page->ID, true);
                }
            }
        }
        
        // Clean up old options
        delete_option('turnkeydir_directory_page_id');
    }
    
    /**
     * Create or update the niche-based page
     * 
     * @param string $niche Business niche
     */
    private static function create_or_update_niche_page($niche) {
        $niche_slug = sanitize_title(strtolower($niche));
        $niche_clean = ucwords(str_replace('-', ' ', $niche_slug));
        
        // Use dynamic title based on niche: "[Niche] Directory Search Page"
        $page_title = $niche_clean . " Directory Search Page";
        $meta_description = "Find top-rated " . strtolower($niche_clean) . " businesses worldwide. Browse verified businesses with reviews, ratings, and contact information.";
        
        // Check if page already exists
        $existing_page = get_page_by_path($niche_slug);
        
        // The turnkeydir/directory anchor block marks where the directory UI renders.
        // Owners add their own blocks above/below it; the page template splits
        // post_content around this block. Block delimiters survive Gutenberg
        // saves (the old bare-HTML-comment marker did not — that was the
        // "edits don't show" bug).
        $turnkeydir_anchor = '<!-- wp:turnkeydir/directory /-->';

        if ($existing_page) {
            // Update existing page metadata; preserve owner-edited content, but
            // ONE-TIME migrate the anchor into post_content if it isn't there.
            $page_data = array(
                'ID' => $existing_page->ID,
                'post_title' => $page_title,
                'post_excerpt' => $meta_description
            );

            $turnkeydir_existing = (string) $existing_page->post_content;
            if (strpos($turnkeydir_existing, 'wp:turnkeydir/directory') === false) {
                $turnkeydir_legacy = '<!-- This page mirrors the virtual directory page -->';
                if (trim($turnkeydir_existing) === '') {
                    // Empty page -> seed the anchor.
                    $page_data['post_content'] = $turnkeydir_anchor;
                } elseif (strpos($turnkeydir_existing, $turnkeydir_legacy) !== false) {
                    // Swap the legacy marker for the block, preserving the
                    // owner's above/below content exactly where it was.
                    $page_data['post_content'] = str_replace($turnkeydir_legacy, $turnkeydir_anchor, $turnkeydir_existing);
                } else {
                    // Owner content with no marker previously rendered BELOW the
                    // directory; keep it there by placing the anchor first.
                    $page_data['post_content'] = $turnkeydir_anchor . "\n\n" . $turnkeydir_existing;
                }
            }

            wp_update_post($page_data);
            $page_id = $existing_page->ID;
        } else {
            // Create the page seeded with the directory anchor block so the
            // owner immediately sees where listings render and can build around it.
            $page_data = array(
                'post_title' => $page_title,
                'post_content' => $turnkeydir_anchor,
                'post_excerpt' => $meta_description,
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_name' => $niche_slug,
                'comment_status' => 'closed',
                'ping_status' => 'closed'
            );

            $page_id = wp_insert_post($page_data);
        }
        
        if ($page_id && !is_wp_error($page_id)) {
            // Store the page info
            update_option('turnkeydir_niche_page_id', $page_id);
            update_option('turnkeydir_niche_page_slug', $niche_slug);
            update_option('turnkeydir_niche_page_category', $niche);
            
            // DO NOT set as front page - leave homepage alone
            
            // Add custom meta for SEO
            update_post_meta($page_id, '_turnkeydir_is_niche_page', true);
            update_post_meta($page_id, '_turnkeydir_niche_category', $niche);
            update_post_meta($page_id, '_yoast_wpseo_metadesc', $meta_description);
            update_post_meta($page_id, '_yoast_wpseo_title', $page_title);
            
            // Set flag to flush rewrite rules
            update_option('turnkeydir_flush_rewrite_rules', true);
        }
        
        return $page_id;
    }
    
    // Removed generate_page_content method - no longer using shortcodes
    
    /**
     * Update rewrite rules for the new niche page
     * 
     * @param string $niche Business niche
     */
    private static function update_rewrite_rules($niche) {
        // Rewrite rules are registered on every init by TURNKEYDIR_Dynamic_Routing; only
        // the FLUSH is a one-time event. create_or_update_niche_page() already set
        // the one-shot turnkeydir_flush_rewrite_rules flag, which TURNKEYDIR_Dynamic_Routing
        // consumes and clears on the next init (class-turnkeydir-dynamic-routing.php:60).
        // Flushing here would rebuild the entire rewrite table on a normal
        // front-end request, so we only make sure that one-shot flag is set.
        if (!get_option('turnkeydir_flush_rewrite_rules')) {
            update_option('turnkeydir_flush_rewrite_rules', true);
        }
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
            'TurnkeyDir Business Directory Search',
            array('description' => 'Display a search form for your business directory niche')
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
        $title = !empty($instance['title']) ? $instance['title'] : 'Find Local Services';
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
            <label for="<?php echo esc_attr( $this->get_field_id('title') ); ?>">Title:</label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id('title') ); ?>"
                   name="<?php echo esc_attr( $this->get_field_name('title') ); ?>" type="text"
                   value="<?php echo esc_attr($title); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('category') ); ?>">Category:</label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id('category') ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name('category') ); ?>">
                <option value="">Auto-detect (use main niche)</option>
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
