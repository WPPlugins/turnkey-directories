<?php

/**
 * Fired during plugin activation
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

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
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange

class TURNKEYDIR_Activator {

    /**
     * Current database schema version — the single source of truth.
     *
     * The fresh-install CREATE in get_all_possible_listing_fields() /
     * create_database_tables() produces exactly this schema version, and
     * check_database_upgrades() fast-paths when turnkeydir_db_version reaches it.
     * Bump this alongside any new upgrade-ladder step.
     */
    const DB_VERSION = '3.1';

    /**
     * Activation hook.
     *
     * On a network activation every site of the network is set up (up to
     * 3.1.3 only the main site got tables, so the plugin failed on every
     * other site); sites added later are set up by setup_new_site().
     *
     * @param bool $network_wide Whether the plugin is network-activated.
     */
    public static function activate($network_wide = false) {
        if (is_multisite() && $network_wide) {
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                switch_to_blog((int) $site_id);
                self::activate_site();
                restore_current_blog();
            }
            return;
        }
        self::activate_site();
    }

    /**
     * Set up a site created after a network activation (wp_initialize_site).
     *
     * @param WP_Site $site New site.
     */
    public static function setup_new_site($site) {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (!is_plugin_active_for_network(plugin_basename(TURNKEYDIR_PLUGIN_DIR . 'turnkey-directories.php'))) {
            return;
        }
        switch_to_blog((int) $site->blog_id);
        self::activate_site();
        restore_current_blog();
    }

    /**
     * Create the plugin's tables, folders, options and scheduled tasks for
     * the current site.
     */
    private static function activate_site() {
        global $wpdb;

        // Get current plugin version stored in database
        $stored_version = get_option('turnkeydir_plugin_version', '0.0.0');

        // Create necessary directories
        self::create_directories();


        // Clean up any existing "Business Directory" page that doesn't work
        self::cleanup_business_directory_page();

        // Detect a fresh install BEFORE creating tables: no listings table
        // means the CREATE below builds the full current schema, so the
        // 1.0→2.7 upgrade ladder has nothing to do (walking it anyway used
        // to spam debug.log with "Adding missing photo column" churn and
        // run needless ALTERs on every new site).
        $turnkeydir_listings_table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $turnkeydir_fresh_install  = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $turnkeydir_listings_table)) !== $turnkeydir_listings_table);

        // Create database tables
        self::create_database_tables();
        self::create_overrides_table();
        self::create_migration_log_table();

        // On a fresh install, mark the schema current — but only after
        // verifying the CREATE actually produced the table (if it failed,
        // leaving turnkeydir_db_version unset lets the ladder retry column-adds
        // later instead of declaring a broken schema "current").
        if ($turnkeydir_fresh_install
            && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $turnkeydir_listings_table)) === $turnkeydir_listings_table
        ) {
            update_option('turnkeydir_db_version', self::DB_VERSION);
            turnkeydir_debug_log('Fresh install: full current schema created; turnkeydir_db_version set to ' . self::DB_VERSION);
            // No listings yet, so every stored image tier is current: the
            // one-time update of 3.1.4 has nothing to do.
            if (class_exists('TURNKEYDIR_Listing_Image') && TURNKEYDIR_Listing_Image::has_tier_column()) {
                update_option(TURNKEYDIR_Listing_Image::READY_OPTION, '1', true);
            }
        }

        // Check for database upgrades (including new claiming/sponsorship columns).
        // Fresh installs fast-path out via the turnkeydir_db_version set above.
        self::check_database_upgrades();
        
        // Clean up transients on plugin upgrade (version change)
        if ($stored_version !== TURNKEYDIR_VERSION) {
            self::cleanup_transients();
            update_option('turnkeydir_plugin_version', TURNKEYDIR_VERSION);
            // Activation stores the new version, so the admin_init upgrade
            // routine (which also purges) skips this version: purge here too.
            if (class_exists('TURNKEYDIR_Cache')) {
                TURNKEYDIR_Cache::queue_purge();
            }
        }
        
        // Set default settings. turnkeydir_flush_rewrite is the single one-shot
        // flush flag, consumed on the next init by turnkeydir_manage_rewrite_rules().
        update_option('turnkeydir_flush_rewrite', '1');
        self::add_default_options();
        
        // Set default color options if not already set
        // CRITICAL: Text color must default to dark (#1a1a1a) for visibility on light backgrounds
        if (get_option('turnkeydir_text_color') === false) {
            update_option('turnkeydir_text_color', '#1a1a1a');
        }
        if (get_option('turnkeydir_accent_color') === false) {
            update_option('turnkeydir_accent_color', '#1A5BFA');
        }
        if (get_option('turnkeydir_main_background_color') === false) {
            update_option('turnkeydir_main_background_color', '#f8f9fa');
        }
        
        // Directory URLs are claimed at request time by TURNKEYDIR_Router (no
        // directory rewrite rules exist); the turnkeydir_flush_rewrite flag set
        // above refreshes the stored rules once (sitemap rules, and removal
        // of the catch-all rules older versions stored).

        // Create analytics tables for GSC + GA4 data
        self::create_analytics_tables();
        
        // Create performance indexes for 50k+ records
        self::create_performance_indexes();

        // Set up performance monitoring
        self::setup_performance_monitoring();

        // The external-integrations REST API (and its provisioned API key)
        // was removed from Free in 3.0.7, so no key is created on activation.

        // Everything is created — let listeners (niche-page creation,
        // uploads-dir hardening in TURNKEYDIR_Core::verify_plugin_security, ...)
        // run against a fully-provisioned install.
        do_action('turnkeydir_plugin_activated');
    }

    /**
     * Clean up all TurnkeyDir transients
     * 
     * Clears cached data on plugin activation/update to prevent stale data issues.
     * Can also be called manually from admin for cache clearing.
     * 
     * @since 2.0.3
     * @return int Number of transient entries deleted
     */
    public static function cleanup_transients() {
        global $wpdb;
        
        // Define TurnkeyDir transient prefixes based on actual usage in codebase
        $prefixes = array(
            // Core caching (turnkeydir_c<generation>_ is the 3.1.4+ cache)
            'turnkeydir_c',
            'turnkeydir_cache_',
            'turnkeydir_listings_',
            'turnkeydir_featured_',
            'turnkeydir_alpha_',
            
            // Location caching
            'turnkeydir_countries_',
            'turnkeydir_states_',
            'turnkeydir_cities_',
            'turnkeydir_city_center_',
            'turnkeydir_state_center_',
            'turnkeydir_coords_',
            'turnkeydir_stats_',
            
            // Business/listing caching
            'turnkeydir_business_',
            'turnkeydir_listing_',
            'turnkeydir_related_',
            'turnkeydir_suggestions_',
            'turnkeydir_categories_',
            
            // Mapillary caching
            'turnkeydir_mapillary_',
            'turnkeydir_mapillary_batch_',
            
            // Performance caching
            'turnkeydir_performance_',

            // Admin caching
            'turnkeydir_admin_',
            
            // Security/rate limiting (short-lived but clean anyway)
            'turnkeydir_rate_limit_',
            'turnkeydir_security_',
        );
        
        // Delete matching transients (and their timeout twins). One query
        // per prefix keeps the %s placeholders literal inside prepare() —
        // activation-time cleanup, so a handful of small indexed deletes
        // is fine.
        $deleted = 0;
        foreach ($prefixes as $prefix) {
            $deleted += (int) $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like('_transient_' . $prefix) . '%',
                $wpdb->esc_like('_transient_timeout_' . $prefix) . '%'
            ));
        }
        
        turnkeydir_debug_log("Transient cleanup: Deleted {$deleted} transient entries");
        
        return $deleted;
    }

    /**
     * Create necessary directories
     */
    private static function create_directories() {
        if (!file_exists(TURNKEYDIR_IMPORTS_DIR)) {
            wp_mkdir_p(TURNKEYDIR_IMPORTS_DIR);
        }
    }

    /**
     * Clean up a stale "Business Directory" page from an earlier install
     * of THIS plugin.
     *
     * Only pages the plugin itself created are touched — identified by the
     * `_turnkeydir_is_niche_page` meta the niche-page manager stamps on every page
     * it creates. A page the site owner authored (even one titled
     * "Business Directory") is never deleted, and plugin-created pages go
     * to the trash (recoverable) rather than being force-deleted.
     */
    private static function cleanup_business_directory_page() {
        // PR-22 (deprecated function): get_page_by_title() removed in WP 6.2.
        $business_directory_query = new WP_Query( array(
            'post_type'      => 'page',
            'post_status'    => 'any',
            'title'          => 'Business Directory',
            'posts_per_page' => 5,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );
        $current_landing = (int) get_option( 'turnkeydir_niche_page_id' );
        foreach ( (array) $business_directory_query->posts as $page_id ) {
            if ( (int) $page_id !== $current_landing && get_post_meta( $page_id, '_turnkeydir_is_niche_page', true ) ) {
                wp_trash_post( $page_id );
            }
        }

        // Also check by slug in case the title was edited
        $business_directory_by_slug = get_page_by_path('business-directory');
        if ( $business_directory_by_slug && (int) $business_directory_by_slug->ID !== $current_landing && get_post_meta( $business_directory_by_slug->ID, '_turnkeydir_is_niche_page', true ) ) {
            wp_trash_post( $business_directory_by_slug->ID );
        }
    }

    /**
     * Create the database tables needed by the plugin
     */
    public static function create_database_tables() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $charset_collate = $wpdb->get_charset_collate();

        // Get all field definitions
        $all_fields = self::get_all_possible_listing_fields();

        // Start SQL statement
        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,";

        // Group fields by their logical sections
        $field_groups = [];
        foreach ($all_fields as $field) {
            if (!isset($field_groups[$field['group']])) {
                $field_groups[$field['group']] = [];
            }
            $field_groups[$field['group']][] = $field;
        }
        
        // Add field definitions, grouped logically. IMPORTANT: do NOT inject
        // "/* ... */" comment lines or blank lines into this SQL -- dbDelta()
        // parses a CREATE TABLE one line at a time and treats a comment or a
        // whitespace-only line as a phantom empty column, which is what emitted
        // the malformed "ALTER TABLE wp_turnkeydir_listings ADD ..." errors and the
        // "Undefined array key" notices from wp-admin/includes/upgrade.php on
        // every plugin activation. Removing them changes neither column order
        // nor the resulting schema.
        foreach ($field_groups as $fields) {
            foreach ($fields as $field) {
                // Emit a SINGLE DEFAULT clause per column. The previous
                // `$nullable . ' ' . $default` concatenation produced a
                // redundant double-DEFAULT (a NULL marker immediately followed
                // by a value default) for any nullable column that also had a
                // configured default (§9 item 5) — MySQL tolerated it, but it
                // was malformed. NOT NULL columns now get NOT NULL plus an
                // optional value default; nullable columns get a single value
                // default, or a NULL default when none is configured. The
                // effective schema (column nullability + default value) is
                // unchanged.
                if (empty($field['null'])) {
                    $constraint = 'NOT NULL';
                    if (isset($field['default'])) {
                        $constraint .= " DEFAULT '{$field['default']}'";
                    }
                } else {
                    $constraint = isset($field['default'])
                        ? "DEFAULT '{$field['default']}'"
                        : 'DEFAULT NULL';
                }

                $sql .= "\n            {$field['name']} {$field['type']} $constraint,";
            }
        }

        // Internal column (not an importable field): the Mapillary image ID
        // behind the stored street-view photo, used to renew its link.
        $sql .= "\n            mapillary_image_key varchar(32) DEFAULT NULL,";
        // Internal column: the listing's image tier, the sort key of
        // directory pages (0 own image, 1 street view, 2 imported photo,
        // 3 none, 9 not worked out yet; see TURNKEYDIR_Listing_Image).
        $sql .= "\n            image_tier tinyint(3) unsigned NOT NULL DEFAULT 9,";

        // Add primary key and indexes (dbDelta requires two spaces after PRIMARY KEY)
        $sql .= "\n            PRIMARY KEY  (id),
            KEY business_niche (business_niche),
            KEY country (country),
            KEY state (state),
            KEY city (city),
            KEY slug (slug),
            KEY is_edited (is_edited),
            KEY sponsored (sponsored),
            KEY claimed (claimed)
        ) $charset_collate;";

        // Required for dbDelta
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // Create/update the table
        dbDelta($sql);

        if (class_exists('TURNKEYDIR_Mapillary_API')) {
            TURNKEYDIR_Mapillary_API::detect_key_column();
        }
        if (class_exists('TURNKEYDIR_Listing_Image')) {
            TURNKEYDIR_Listing_Image::detect_tier_column();
        }
        if (class_exists('TURNKEYDIR_Timezone')) {
            TURNKEYDIR_Timezone::detect_column();
        }
    }

    /**
     * Create the overrides table for storing custom edits to listings
     */
    public static function create_overrides_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'turnkeydir_listing_overrides';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            listing_id bigint(20) NOT NULL,
            field_name varchar(100) NOT NULL,
            field_value longtext DEFAULT NULL,
            modified_at datetime DEFAULT CURRENT_TIMESTAMP,
            modified_by bigint(20) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY listing_id (listing_id),
            KEY field_name (field_name)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Create the durable migration audit log (PR-12).
     *
     * Every successful or failed entry into a `version_compare` block
     * inside check_database_upgrades writes a row here via
     * `TURNKEYDIR_Migrator::log()`. Support + the future health page can
     * answer "what migration ran when on this install?" by reading
     * this table.
     */
    public static function create_migration_log_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'turnkeydir_migration_log';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            logged_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            from_version varchar(32) NOT NULL DEFAULT '',
            to_version varchar(32) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'success',
            message varchar(500) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY logged_at (logged_at),
            KEY status (status)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Create a FULLTEXT index on wp_turnkeydir_listings.business_name.
     *
     * Backs the 4th-priority fuzzy-match fallback in TURNKEYDIR_Listing::display_listing()
     * — `WHERE business_name LIKE '%X%'` was a full table scan at 50k rows
     * (~120 ms tail latency); MATCH(business_name) AGAINST(... IN NATURAL
     * LANGUAGE MODE) against this index drops the query to single-digit ms.
     *
     * Idempotent. Safe to call on every plugin update — if the index already
     * exists this returns immediately without touching the table. Engine
     * support is detected at runtime:
     *   - MyISAM supports FULLTEXT since forever.
     *   - InnoDB supports it from MySQL 5.6 onward.
     * If neither, the method logs and returns; the LIKE fallback continues
     * to work, just slowly.
     *
     * @return bool True if the index exists after this call, false if not.
     *
     * @since 2.16.11 (PR-27, Phase 5)
     */
    public static function create_business_name_fulltext_index() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // Rationale: this method only runs during the 2.5 -> 2.6 upgrade
        // hook. The table name is built from $wpdb->prefix + TURNKEYDIR_TABLE_NAME
        // (both internal constants, no user input), so DDL interpolation is
        // safe. Same suppression pattern used by
        // TURNKEYDIR_Performance_Cache::create_performance_indexes().

        // Existing-index check — idempotent.
        $existing = $wpdb->get_results("SHOW INDEX FROM {$table_name} WHERE Key_name = 'idx_business_name_ft'");
        if (!empty($existing)) {
            turnkeydir_debug_log('Performance: idx_business_name_ft already exists, skipping.');
            return true;
        }

        // Engine + MySQL version sniff. FULLTEXT on InnoDB requires 5.6+;
        // on MyISAM it works since forever. Fail closed (log + return) if
        // we can't determine support, so the LIKE fallback keeps working.
        $engine = $wpdb->get_var($wpdb->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s LIMIT 1",
            $table_name
        ));
        $engine = strtoupper((string) $engine);

        if ($engine === 'INNODB') {
            $mysql_version = $wpdb->get_var('SELECT VERSION()');
            if (version_compare((string) $mysql_version, '5.6.0', '<')) {
                turnkeydir_debug_log(
                    'Performance: skipped FULLTEXT — InnoDB requires MySQL 5.6+, found ' . $mysql_version
                );
                if (class_exists('TURNKEYDIR_Migrator')) {
                    TURNKEYDIR_Migrator::log(
                        '2.5',
                        '2.6',
                        'warning',
                        'FULLTEXT(business_name) skipped: InnoDB requires MySQL 5.6+, found ' . $mysql_version
                    );
                }
                return false;
            }
        } elseif ($engine !== 'MYISAM' && $engine !== '') {
            // Unknown engine — try anyway and let the ALTER fail loudly
            // if it can't handle FULLTEXT.
            turnkeydir_debug_log('Performance: attempting FULLTEXT on unknown engine ' . $engine);
        }

        // Suppress the WP error display for this single DDL — failure here
        // is non-fatal (LIKE fallback still works) and we don't want it to
        // surface in a notice on the admin page.
        $previous_show = $wpdb->hide_errors();
        $created = $wpdb->query("ALTER TABLE {$table_name} ADD FULLTEXT idx_business_name_ft (business_name)");
        if ($previous_show) {
            $wpdb->show_errors();
        }

        if ($created === false) {
            turnkeydir_debug_log(
                'Performance: ALTER TABLE ADD FULLTEXT failed: ' . $wpdb->last_error
            );
            if (class_exists('TURNKEYDIR_Migrator')) {
                TURNKEYDIR_Migrator::log(
                    '2.5',
                    '2.6',
                    'warning',
                    'FULLTEXT(business_name) ALTER failed: ' . substr($wpdb->last_error, 0, 200)
                );
            }
            return false;
        }

        turnkeydir_debug_log('Performance: created idx_business_name_ft FULLTEXT index.');
        return true;
    }

    /**
     * Get all possible listing fields with their properties
     * Used for database schema and field mapping
     * 
     * @return array Array of field definitions
     */
    public static function get_all_possible_listing_fields() {
        return [
            // Mandatory fields for URL structure
            [
                'name' => 'business_name',
                'label' => __('Business Name', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => false,
                'description' => __('Name of the business', 'turnkey-directories'),
                'group' => 'mandatory',
                'synonyms' => ['name', 'company', 'company_name', 'business', 'title']
            ],
            [
                'name' => 'business_niche',
                'label' => __('Business Category/Niche', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => false,
                'description' => __('Category or niche of the business', 'turnkey-directories'),
                'group' => 'mandatory',
                'synonyms' => ['category', 'niche', 'industry', 'type', 'business_type', 'business_category']
            ],
            [
                'name' => 'country',
                'label' => __('Country', 'turnkey-directories'),
                'type' => 'VARCHAR(100)',
                'null' => false,
                'description' => __('Country location', 'turnkey-directories'),
                'group' => 'mandatory',
                'synonyms' => ['nation', 'country_name']
            ],
            [
                'name' => 'state',
                'label' => __('State/Province', 'turnkey-directories'),
                'type' => 'VARCHAR(100)',
                'null' => false,
                'description' => __('State/province/region', 'turnkey-directories'),
                'group' => 'mandatory',
                'synonyms' => ['province', 'region', 'state_name', 'administrative_area']
            ],
            [
                'name' => 'city',
                'label' => __('City', 'turnkey-directories'),
                'type' => 'VARCHAR(100)',
                'null' => false,
                'description' => __('City/town', 'turnkey-directories'),
                'group' => 'mandatory',
                'synonyms' => ['town', 'locality', 'municipality', 'city_name']
            ],
            
            // Address components
            [
                'name' => 'address',
                'label' => __('Street Address', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Street address', 'turnkey-directories'),
                'group' => 'address',
                'synonyms' => ['street', 'street_address', 'address_line_1', 'address1']
            ],
            [
                'name' => 'postal_code',
                'label' => __('Postal/ZIP Code', 'turnkey-directories'),
                'type' => 'VARCHAR(50)',
                'null' => true,
                'description' => __('Postal/ZIP code', 'turnkey-directories'),
                'group' => 'address',
                'synonyms' => ['zip', 'zip_code', 'postcode', 'post_code']
            ],
            
            // Contact information
            [
                'name' => 'phone',
                'label' => __('Phone Number', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Primary phone number', 'turnkey-directories'),
                'group' => 'contact',
                'synonyms' => ['telephone', 'contact_number', 'phone_number', 'primary_phone']
            ],
            [
                'name' => 'email_1',
                'label' => __('Email Address', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Primary email address', 'turnkey-directories'),
                'group' => 'contact',
                'synonyms' => ['email', 'contact_email', 'primary_email']
            ],
            [
                'name' => 'site',
                'label' => __('Website', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Website URL', 'turnkey-directories'),
                'group' => 'contact',
                'synonyms' => ['website', 'url', 'web', 'website_url', 'homepage']
            ],
            
            // Coordinates
            [
                'name' => 'latitude',
                'label' => __('Latitude', 'turnkey-directories'),
                'type' => 'DECIMAL(10,7)',
                'null' => true,
                'description' => __('Geographic latitude', 'turnkey-directories'),
                'group' => 'coordinates',
                'synonyms' => ['lat', 'y_coordinate']
            ],
            [
                'name' => 'longitude',
                'label' => __('Longitude', 'turnkey-directories'),
                'type' => 'DECIMAL(10,7)',
                'null' => true,
                'description' => __('Geographic longitude', 'turnkey-directories'),
                'group' => 'coordinates',
                'synonyms' => ['long', 'lng', 'x_coordinate']
            ],
            // The business's own IANA time zone (Outscraper's time_zone),
            // for "open now" and the live Open/Closed badges. Stored only
            // through TURNKEYDIR_Timezone::normalize(); existing sites get
            // the column from the 3.1 step of the upgrade ladder.
            [
                'name' => 'time_zone',
                'label' => __('Time Zone', 'turnkey-directories'),
                'type' => 'VARCHAR(64)',
                'null' => true,
                'description' => __('The business\'s own time zone (for example America/Chicago), used for "open now"', 'turnkey-directories'),
                'group' => 'coordinates',
                'synonyms' => ['timezone', 'tz', 'time_zone_name', 'timezone_name', 'iana_timezone']
            ],

            // Description & content
            [
                'name' => 'about',
                'label' => __('Description', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Business description', 'turnkey-directories'),
                'group' => 'content',
                'synonyms' => ['description', 'bio', 'about_business', 'business_description', 'overview']
            ],
            [
                'name' => 'mapillary_image_url',
                'label' => __('Featured Image URL', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Street-view photo (Mapillary, found automatically)', 'turnkey-directories'),
                'group' => 'content',
                // Mapillary-SPECIFIC names only. The generic image synonyms
                // (photo/image/image_url/…) moved to the `photo` column below:
                // this column is guarded by TURNKEYDIR_Listing_Core::is_mapillary_url()
                // and silently discards anything that isn't a Mapillary URL, so a
                // source file's ordinary image column landed here and vanished.
                'synonyms' => ['mapillary_url', 'mapillary_image', 'street_view_url', 'streetview_url']
            ],
            // The next two columns were historically added by the upgrade
            // ladder (photo in 1.1, custom_featured_image in 2.1) but were
            // missing from this fresh-install list, so brand-new sites only
            // got them by walking the whole ladder. Types match the ladder
            // ALTER statements exactly.
            [
                'name' => 'photo',
                'label' => __('Photo URL', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Photo from imported data (used when there is no owner image and no street-view photo)', 'turnkey-directories'),
                'group' => 'content',
                // Owns every GENERIC image column name (moved off
                // mapillary_image_url, which only accepts Mapillary URLs).
                'synonyms' => ['image', 'image_url', 'photo_url', 'picture', 'featured_image', 'main_photo', 'thumbnail']
            ],
            [
                'name' => 'custom_featured_image',
                'label' => __('Custom Featured Image', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Featured image chosen by the directory owner or business owner (always first)', 'turnkey-directories'),
                'group' => 'content',
                'synonyms' => []
            ],
            [
                'name' => 'working_hours',
                'label' => __('Working Hours', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Business operating hours', 'turnkey-directories'),
                'group' => 'content',
                'synonyms' => ['hours', 'business_hours', 'opening_hours', 'hours_of_operation', 'open_hours']
            ],
            
            // Ratings & reviews
            [
                'name' => 'rating',
                'label' => __('Rating', 'turnkey-directories'),
                'type' => 'DECIMAL(3,1)',
                'null' => true,
                'description' => __('Average rating (0-5)', 'turnkey-directories'),
                'group' => 'ratings',
                'synonyms' => ['average_rating', 'stars', 'review_rating', 'ratings']
            ],
            [
                'name' => 'reviews',
                'label' => __('Reviews Count', 'turnkey-directories'),
                // INT(11), not INT: MariaDB reports int(11), and dbDelta()
                // re-ALTERed (rebuilt) the table on every run over that.
                'type' => 'INT(11)',
                'null' => true,
                'description' => __('Number of reviews', 'turnkey-directories'),
                'group' => 'ratings',
                // `reviews_count` is the Pro column mapper's canonical name for
                // this field — without it every import wrote NULL here.
                'synonyms' => ['reviews_count', 'review_count', 'num_reviews', 'total_reviews', 'number_of_reviews']
            ],
            [
                'name' => 'reviews_url',
                'label' => __('Reviews URL', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Link to reviews page', 'turnkey-directories'),
                'group' => 'ratings',
                'synonyms' => ['review_url', 'reviews_link', 'google_reviews']
            ],
            // Historically added by the 2.2 upgrade step; missing from this
            // fresh-install list (see the photo column note above). Type and
            // default match the 2.2 ALTER statement exactly.
            [
                'name' => 'reviews_display',
                'label' => __('Reviews Display', 'turnkey-directories'),
                'type' => 'VARCHAR(20)',
                'null' => true,
                'default' => 'all',
                'description' => __('Which reviews to show on the listing page', 'turnkey-directories'),
                'group' => 'ratings',
                'synonyms' => []
            ],
            
            // Social media
            [
                'name' => 'facebook',
                'label' => __('Facebook', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Facebook profile URL', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['facebook_url', 'fb', 'fb_url']
            ],
            [
                'name' => 'instagram',
                'label' => __('Instagram', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Instagram profile URL', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['instagram_url', 'ig', 'ig_url', 'insta']
            ],
            [
                'name' => 'linkedin',
                'label' => __('LinkedIn', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('LinkedIn profile URL', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['linkedin_url', 'li', 'li_url']
            ],
            [
                'name' => 'twitter',
                'label' => __('Twitter', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Twitter profile URL', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['twitter_url', 'x', 'x_url', 'tweet']
            ],
            [
                'name' => 'youtube',
                'label' => __('YouTube', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('YouTube channel URL', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['youtube_url', 'yt', 'yt_url', 'youtube_channel']
            ],
            [
                'name' => 'whatsapp',
                'label' => __('WhatsApp', 'turnkey-directories'),
                'type' => 'VARCHAR(30)',
                'null' => true,
                'description' => __('WhatsApp contact', 'turnkey-directories'),
                'group' => 'social',
                'synonyms' => ['whatsapp_number', 'wa', 'wa_number']
            ],
            
            // Status fields - Clean claiming/sponsorship model
            [
                'name' => 'claimed',
                'label' => __('Claimed', 'turnkey-directories'),
                'type' => 'TINYINT(1)',
                'null' => true,
                'default' => 0,
                'description' => __('Business claimed by owner (0=unclaimed, 1=claimed)', 'turnkey-directories'),
                'group' => 'status',
                'synonyms' => ['is_claimed', 'claimed_status', 'verified']
            ],
            [
                'name' => 'sponsored',
                'label' => __('Sponsored', 'turnkey-directories'),
                'type' => 'TINYINT(1)',
                'null' => true,
                'default' => 0,
                'description' => __('Business sponsored for extra features (0=not sponsored, 1=sponsored)', 'turnkey-directories'),
                'group' => 'status',
                'synonyms' => ['is_sponsored', 'sponsored_status', 'premium']
            ],
            [
                'name' => 'verified',
                'label' => __('Verified', 'turnkey-directories'),
                'type' => 'TINYINT(1)',
                'null' => true,
                'default' => 0,
                'description' => __('Business verified as legitimate (shows a Verified badge)', 'turnkey-directories'),
                'group' => 'status',
                'synonyms' => ['is_verified', 'verified_status']
            ],
            [
                'name' => 'priority_boost',
                'label' => __('Priority Boost', 'turnkey-directories'),
                'type' => 'TINYINT(1)',
                'null' => true,
                'default' => 0,
                'description' => __('Boosted ranking in search results (0=normal, 1=boosted)', 'turnkey-directories'),
                'group' => 'status',
                'synonyms' => ['priority', 'boosted']
            ],
            
            // Feature fields
            [
                'name' => 'video_url',
                'label' => __('Video URL', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('YouTube/Vimeo embed URL or uploaded video URL', 'turnkey-directories'),
                'group' => 'content',
                'synonyms' => ['video', 'video_link', 'business_video']
            ],
            [
                'name' => 'cta_text',
                'label' => __('CTA Button Text', 'turnkey-directories'),
                'type' => 'VARCHAR(100)',
                'null' => true,
                'description' => __('Call-to-action button label', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_label', 'button_text']
            ],
            [
                'name' => 'cta_url',
                'label' => __('CTA Button URL', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Call-to-action button destination URL', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_link', 'button_url']
            ],
            [
                'name' => 'cta_color',
                'label' => __('CTA Button Color', 'turnkey-directories'),
                'type' => 'VARCHAR(7)',
                'null' => true,
                'description' => __('Hex color for CTA button', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['button_color']
            ],
            [
                'name' => 'cta_type',
                'label' => __('CTA Content Type', 'turnkey-directories'),
                'type' => 'VARCHAR(10)',
                'null' => true,
                'default' => 'text',
                'description' => __('CTA banner content type: text or image', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_content_type']
            ],
            [
                'name' => 'cta_description',
                'label' => __('CTA Description', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('CTA banner description text', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_body', 'cta_desc']
            ],
            [
                'name' => 'cta_button_text',
                'label' => __('CTA Button Label', 'turnkey-directories'),
                'type' => 'VARCHAR(100)',
                'null' => true,
                'description' => __('CTA button label text', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_btn_text', 'cta_btn_label']
            ],
            [
                'name' => 'cta_image_url',
                'label' => __('CTA Banner Image', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('Image URL for CTA image banner type', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['cta_image', 'cta_banner_image']
            ],
            [
                'name' => 'business_highlights',
                'label' => __('Business Highlights', 'turnkey-directories'),
                'type' => 'TEXT',
                'null' => true,
                'description' => __('JSON array of highlight slugs', 'turnkey-directories'),
                'group' => 'content',
                'synonyms' => ['highlights', 'badges']
            ],
            
            // Action links
            [
                'name' => 'booking_appointment_link',
                'label' => __('Booking Link', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => true,
                'description' => __('Booking or appointment link', 'turnkey-directories'),
                'group' => 'actions',
                'synonyms' => ['booking_link', 'booking_url', 'appointment_url', 'appointment_link', 'schedule_link', 'reservation_link']
            ],
            
            // System fields (handled automatically)
            [
                'name' => 'slug',
                'label' => __('URL Slug', 'turnkey-directories'),
                'type' => 'VARCHAR(255)',
                'null' => false,
                'description' => __('URL slug for the listing', 'turnkey-directories'),
                'group' => 'system',
                'synonyms' => ['permalink', 'url_slug']
            ],
            [
                'name' => 'is_edited',
                'label' => __('Edited', 'turnkey-directories'),
                'type' => 'TINYINT(1)',
                'null' => false,
                'default' => 0,
                'description' => __('Whether the listing has been edited', 'turnkey-directories'),
                'group' => 'system',
                'synonyms' => ['edited', 'modified']
            ],
            [
                'name' => 'created_at',
                'label' => __('Created Date', 'turnkey-directories'),
                'type' => 'DATETIME',
                'null' => false,
                'description' => __('Creation date', 'turnkey-directories'),
                'group' => 'system',
                'synonyms' => ['created_date', 'date_created', 'creation_date']
            ],
            [
                'name' => 'updated_at',
                'label' => __('Updated Date', 'turnkey-directories'),
                'type' => 'DATETIME',
                'null' => false,
                'description' => __('Last update date', 'turnkey-directories'),
                'group' => 'system',
                'synonyms' => ['updated_date', 'date_updated', 'modification_date', 'last_modified']
            ]
        ];
    }

    /**
     * Run pending schema upgrades — only from wp-admin (not AJAX), cron or
     * WP-CLI, and only in one process at a time.
     *
     * Hooked on plugins_loaded. Some steps are heavy (table snapshot, index
     * builds); up to 3.1.3 they ran on whichever request came first after an
     * update — typically a visitor — with no lock, so concurrent requests
     * repeated them and a timeout restarted the snapshot on the next request.
     * Once the schema is current this is a single option read.
     */
    public static function check_database_upgrades() {
        $current = get_option('turnkeydir_db_version', '1.0');
        if (version_compare((string) $current, self::DB_VERSION, '>=')) {
            return;
        }

        $allowed = (is_admin() && !wp_doing_ajax())
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI)
            || doing_action('activate_' . plugin_basename(TURNKEYDIR_PLUGIN_DIR . 'turnkey-directories.php'));
        if (!$allowed) {
            return;
        }

        // Atomic lock (add_option fails if it exists); stale after 10 minutes.
        $lock = 'turnkeydir_db_upgrade_lock';
        if (!add_option($lock, time(), '', false)) {
            if ((int) get_option($lock) > time() - 10 * MINUTE_IN_SECONDS) {
                return;
            }
            update_option($lock, time(), false);
        }

        try {
            self::run_database_upgrades();
        } finally {
            delete_option($lock);
        }
    }

    /**
     * Bring an in-place update up to date (admin_init).
     *
     * WordPress does not fire the activation hook when a plugin is updated,
     * so tables, upload directories and cron events added in newer versions
     * were only created on a manual deactivate/activate. Runs once per
     * version for an administrator.
     */
    public static function maybe_upgrade_install() {
        if (get_option('turnkeydir_plugin_version') === TURNKEYDIR_VERSION || !current_user_can('manage_options')) {
            return;
        }

        $lock = 'turnkeydir_install_upgrade_lock';
        if (!add_option($lock, time(), '', false)) {
            if ((int) get_option($lock) > time() - 10 * MINUTE_IN_SECONDS) {
                return;
            }
            update_option($lock, time(), false);
        }

        self::create_directories();
        self::create_overrides_table();
        self::create_migration_log_table();
        self::create_analytics_tables();
        self::setup_performance_monitoring();
        self::cleanup_transients();

        // Options older versions wrote but nothing reads any more.
        // 3.1.3 stored the whole XML sitemap in one (autoloaded) option.
        $sitemap_generated = (int) get_option('turnkeydir_sitemap_last_generated', 0);
        if ($sitemap_generated && !get_option('turnkeydir_sitemap_modified')) {
            add_option('turnkeydir_sitemap_modified', $sitemap_generated, '', false);
        }
        foreach (array(
            'turnkeydir_mapillary_api_stats', 'turnkeydir_typography_cache_buster', 'turnkeydir_mapillary_cache_buster',
            'turnkeydir_flush_rewrite_rules', 'turnkeydir_sitemap_cache', 'turnkeydir_sitemap_total_urls',
            'turnkeydir_sitemap_last_generated', 'turnkeydir_sitemap_flush_rules', 'turnkeydir_sitemap_auto_regenerate',
            'turnkeydir_mapillary_batch_status', 'turnkeydir_mapillary_last_batch_run',
        ) as $obsolete_option) {
            delete_option($obsolete_option);
        }
        self::add_default_options();

        if (class_exists('TURNKEYDIR_Cache')) {
            TURNKEYDIR_Cache::flush();
            // Page caches (LiteSpeed, WP Rocket, W3TC, WP Super Cache) still
            // hold pages rendered by the previous version, e.g. the old credit
            // footer; purge them once per update.
            TURNKEYDIR_Cache::queue_purge();
        }
        update_option('turnkeydir_flush_rewrite', '1');
        update_option('turnkeydir_plugin_version', TURNKEYDIR_VERSION);

        delete_option($lock);
    }

    /**
     * Options read on every directory page: store them (autoloaded) so a
     * missing option doesn't cost a database query per request.
     */
    private static function add_default_options() {
        add_option('turnkeydir_blocked_ips', array());
    }

    /**
     * The versioned upgrade ladder (see check_database_upgrades()).
     */
    private static function run_database_upgrades() {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        // Get current database version. Captured BEFORE any of the
        // version_compare blocks below run so the end-of-method log
        // can report the from→to range as a single audit row.
        $current_db_version = get_option('turnkeydir_db_version', '1.0');
        $starting_version   = $current_db_version;

        // Fast path: schema already current. One autoloaded-option compare
        // replaces the SHOW COLUMNS probe that used to run on every request.
        // Fresh installs land here immediately: activate() stamps
        // turnkeydir_db_version with DB_VERSION once the full CREATE succeeds.
        if (version_compare($current_db_version, self::DB_VERSION, '>=')) {
            return;
        }

        // Nothing to upgrade before activation has created the table — the
        // plugins_loaded hook fires before the activation hook on the
        // activation request itself, and probing a missing table would emit
        // a wpdb error notice ("unexpected output during activation").
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        if ($table_exists !== $table_name) {
            return;
        }

        // Get current columns
        // SECURITY NOTE: SHOW COLUMNS uses table name from constant, no user input
        $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
        $existing_columns = array();
        foreach ($columns as $column) {
            $existing_columns[] = $column->Field;
        }
        
        // Version 1.1: Add photo column (existing functionality).
        // Guarded by a failure counter so a host where ALTER TABLE keeps
        // failing (missing privilege, broken table, ...) does not re-run the
        // failing statement on every single page load forever.
        if (!in_array('photo', $existing_columns) && (int) get_option('turnkeydir_photo_column_failures', 0) < 3) {
            turnkeydir_debug_log('Adding missing photo column to the database');
            $altered = $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN photo TEXT AFTER mapillary_image_url");
            if (false === $altered) {
                turnkeydir_debug_log('photo column ALTER (AFTER mapillary_image_url) failed', $wpdb->last_error);
                // Retry without the AFTER clause — the anchor column may not
                // exist on very old tables; position is cosmetic anyway.
                $altered = $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN photo TEXT");
                if (false === $altered) {
                    turnkeydir_debug_log('photo column ALTER (no AFTER clause) failed', $wpdb->last_error);
                }
            }

            // PR-12 (audit §10 Medium): the previous version called
            // `sleep(1)` here to "wait for the column to be added".
            // ALTER TABLE is synchronous on every supported MySQL /
            // MariaDB version, so the sleep was unnecessary AND
            // pessimized every page load that triggered this branch
            // by a full second. Removed; SHOW COLUMNS below directly
            // verifies the result of the ALTER.
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $column_added = false;
            foreach ($columns as $column) {
                if ($column->Field === 'photo') {
                    $column_added = true;
                    break;
                }
            }

            if ($column_added) {
                turnkeydir_debug_log('Successfully added photo column to the database');
                delete_option('turnkeydir_photo_column_failures');

                // Clean non-Mapillary URLs from mapillary_image_url field
                if (class_exists('TURNKEYDIR_Admin')) {
                    $admin = new TURNKEYDIR_Admin();
                    $cleaned = $admin->fix_mapillary_urls();
                    turnkeydir_debug_log("Cleaned {$cleaned} non-Mapillary URLs from mapillary_image_url field");
                }

                // Clear all caches
                if (class_exists('TURNKEYDIR_Directory')) {
                    TURNKEYDIR_Directory::clear_cache();
                }
            } else {
                $turnkeydir_photo_failures = (int) get_option('turnkeydir_photo_column_failures', 0) + 1;
                update_option('turnkeydir_photo_column_failures', $turnkeydir_photo_failures, false);
                turnkeydir_debug_log("Failed to add photo column to the database (attempt {$turnkeydir_photo_failures}/3)", $wpdb->last_error);
            }
        }
        
        // Version 1.2: Add new claiming/sponsorship columns
        if (version_compare($current_db_version, '1.2', '<')) {
            turnkeydir_debug_log('Upgrading database to version 1.2 - Adding claiming/sponsorship columns');
            
            // Add 'claimed' column if it doesn't exist
            if (!in_array('claimed', $existing_columns)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN claimed TINYINT(1) DEFAULT 0 COMMENT 'Business claimed by owner (0=unclaimed, 1=claimed)'");
                turnkeydir_debug_log('Added claimed column');
            }
            
            // Migrate data from old 'verified' column to 'claimed' if verified exists
            if (in_array('verified', $existing_columns)) {
                $migrated_claimed = $wpdb->query("UPDATE {$table_name} SET claimed = verified WHERE verified = 1");
                turnkeydir_debug_log("Migrated {$migrated_claimed} verified businesses to claimed status");
            }
            
            // Ensure 'sponsored' column exists (it should already exist)
            if (!in_array('sponsored', $existing_columns)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN sponsored TINYINT(1) DEFAULT 0 COMMENT 'Business sponsored for extra features (0=not sponsored, 1=sponsored)'");
                turnkeydir_debug_log('Added sponsored column');
            }
            
            // Remove duplicate 'is_sponsored' column if it exists
            if (in_array('is_sponsored', $existing_columns)) {
                // First migrate any data from is_sponsored to sponsored
                $wpdb->query("UPDATE {$table_name} SET sponsored = is_sponsored WHERE is_sponsored = 1");
                // Then drop the duplicate column
                $wpdb->query("ALTER TABLE {$table_name} DROP COLUMN is_sponsored");
                turnkeydir_debug_log('Removed duplicate is_sponsored column');
            }
            
            // Update database version
            update_option('turnkeydir_db_version', '1.2');
            turnkeydir_debug_log('Successfully upgraded database to version 1.2');
            
            // Clear all caches after migration
            if (class_exists('TURNKEYDIR_Directory')) {
                TURNKEYDIR_Directory::clear_cache();
            }
        }
        
        // Version 1.3: Clean up legacy 'verified' column (optional - can be done later)
        if (version_compare($current_db_version, '1.3', '<')) {
            turnkeydir_debug_log('Upgrading database to version 1.3 - Cleaning up legacy columns');
            
            // Remove 'verified' column if it exists (since we migrated to 'claimed')
            if (in_array('verified', $existing_columns)) {
                $wpdb->query("ALTER TABLE {$table_name} DROP COLUMN verified");
                turnkeydir_debug_log('Removed legacy verified column');
            }
            
            // Update database version
            update_option('turnkeydir_db_version', '1.3');
            turnkeydir_debug_log('Successfully upgraded database to version 1.3');
        }
        
        // Version 1.4: Remove unused columns
        if (version_compare($current_db_version, '1.4', '<')) {
            turnkeydir_debug_log('Upgrading database to version 1.4 - Removing unused columns');
            
            // Refresh columns list after previous migrations
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $existing_columns = array();
            foreach ($columns as $column) {
                $existing_columns[] = $column->Field;
            }
            
            // Remove 'is_sponsored' column if it still exists (should have been removed in 1.2, but ensuring cleanup)
            if (in_array('is_sponsored', $existing_columns)) {
                // First migrate any remaining data from is_sponsored to sponsored
                $migrated_sponsored = $wpdb->query("UPDATE {$table_name} SET sponsored = is_sponsored WHERE is_sponsored = 1 AND (sponsored IS NULL OR sponsored = 0)");
                if ($migrated_sponsored > 0) {
                    turnkeydir_debug_log("Migrated {$migrated_sponsored} remaining is_sponsored values to sponsored column");
                }
                // Then drop the column
                $wpdb->query("ALTER TABLE {$table_name} DROP COLUMN is_sponsored");
                turnkeydir_debug_log('Removed is_sponsored column');
            }
            
            // Remove 'order_link' column if it exists (unused column)
            if (in_array('order_link', $existing_columns)) {
                $wpdb->query("ALTER TABLE {$table_name} DROP COLUMN order_link");
                turnkeydir_debug_log('Removed unused order_link column');
            }
            
            // Update database version
            update_option('turnkeydir_db_version', '1.4');
            turnkeydir_debug_log('Successfully upgraded database to version 1.4');
            
            // Clear all caches after migration
            if (class_exists('TURNKEYDIR_Directory')) {
                TURNKEYDIR_Directory::clear_cache();
            }
        }
        
        // Version 1.5: Widen mapillary_image_url column to TEXT
        // Mapillary CDN thumbnail URLs can exceed 255 characters due to tokens and signatures
        if (version_compare($current_db_version, '1.5', '<')) {
            turnkeydir_debug_log('Upgrading database to version 1.5 - Widening mapillary_image_url column');
            
            // Refresh columns list after previous migrations
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $col_types = array();
            foreach ($columns as $column) {
                $col_types[$column->Field] = $column->Type;
            }
            
            // Only alter if the column is still varchar(255)
            if (isset($col_types['mapillary_image_url']) && stripos($col_types['mapillary_image_url'], 'varchar') !== false) {
                $wpdb->query("ALTER TABLE {$table_name} MODIFY COLUMN mapillary_image_url TEXT DEFAULT NULL");
                turnkeydir_debug_log('Widened mapillary_image_url column from varchar(255) to TEXT');
            }
            
            // Clear any truncated URLs so they can be re-fetched.
            // image-tier: runs before step 3.0, which works out every tier.
            $truncated = $wpdb->query("
                UPDATE $table_name 
                SET mapillary_image_url = '' 
                WHERE mapillary_image_url IS NOT NULL 
                  AND mapillary_image_url != '' 
                  AND LENGTH(mapillary_image_url) >= 250
                  AND mapillary_image_url NOT LIKE '%mapillary.com%'
            ");
            if ($truncated > 0) {
                turnkeydir_debug_log("Cleared $truncated potentially truncated CDN URLs for re-fetch");
            }
            
            update_option('turnkeydir_db_version', '1.5');
            turnkeydir_debug_log('Successfully upgraded database to version 1.5');
        }
        
        
        // Version 1.7: Migrate reviews_count data into reviews column
        // Legacy create_table() used 'reviews_count'; newer schema uses 'reviews'.
        // dbDelta added the new column but left it NULL while actual data lives in reviews_count.
        if (version_compare($current_db_version, '1.7', '<')) {
            turnkeydir_debug_log('Upgrading database to version 1.7 - Migrating reviews_count to reviews');
            
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $existing_columns = array();
            foreach ($columns as $column) {
                $existing_columns[] = $column->Field;
            }
            
            if (in_array('reviews_count', $existing_columns) && in_array('reviews', $existing_columns)) {
                $migrated = $wpdb->query(
                    "UPDATE {$table_name} SET reviews = reviews_count WHERE (reviews IS NULL OR reviews = 0) AND reviews_count IS NOT NULL AND reviews_count > 0"
                );
                turnkeydir_debug_log("Migrated {$migrated} rows from reviews_count to reviews");
            }
            
            update_option('turnkeydir_db_version', '1.7');
            turnkeydir_debug_log('Successfully upgraded database to version 1.7');
        }
        

        // Version 2.0: Feature registry columns + listing photos table
        if (version_compare($current_db_version, '2.0', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.0 - Adding feature registry columns and photos table');

            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $col_names = array_column($columns, 'Field');

            if (!in_array('video_url', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN video_url text DEFAULT NULL");
                turnkeydir_debug_log('Added video_url column');
            }
            if (!in_array('cta_text', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_text varchar(100) DEFAULT NULL");
                turnkeydir_debug_log('Added cta_text column');
            }
            if (!in_array('cta_url', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_url text DEFAULT NULL");
                turnkeydir_debug_log('Added cta_url column');
            }
            if (!in_array('cta_color', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_color varchar(7) DEFAULT NULL");
                turnkeydir_debug_log('Added cta_color column');
            }
            if (!in_array('cta_type', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_type varchar(10) DEFAULT 'text'");
                turnkeydir_debug_log('Added cta_type column');
            }
            if (!in_array('cta_description', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_description text DEFAULT NULL");
                turnkeydir_debug_log('Added cta_description column');
            }
            if (!in_array('cta_button_text', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_button_text varchar(100) DEFAULT NULL");
                turnkeydir_debug_log('Added cta_button_text column');
            }
            if (!in_array('cta_image_url', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN cta_image_url text DEFAULT NULL");
                turnkeydir_debug_log('Added cta_image_url column');
            }
            if (!in_array('business_highlights', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN business_highlights text DEFAULT NULL");
                turnkeydir_debug_log('Added business_highlights column');
            }
            if (!in_array('verified', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN verified tinyint(1) DEFAULT 0");
                turnkeydir_debug_log('Added verified column');
            }
            if (!in_array('priority_boost', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN priority_boost tinyint(1) DEFAULT 0");
                turnkeydir_debug_log('Added priority_boost column');
            }

            update_option('turnkeydir_db_version', '2.0');
            turnkeydir_debug_log('Successfully upgraded database to version 2.0');
        }

        // Version 2.1: Add custom_featured_image column for portal override
        if (version_compare($current_db_version, '2.1', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.1 - Adding custom_featured_image column');

            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $col_names = array_column($columns, 'Field');

            if (!in_array('custom_featured_image', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN custom_featured_image TEXT DEFAULT NULL AFTER mapillary_image_url");
                turnkeydir_debug_log('Added custom_featured_image column');
            }

            update_option('turnkeydir_db_version', '2.1');
            turnkeydir_debug_log('Successfully upgraded database to version 2.1');
        }

        if (version_compare($current_db_version, '2.2', '<')) {
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $col_names = array_column($columns, 'Field');

            if (!in_array('reviews_display', $col_names)) {
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN reviews_display VARCHAR(20) DEFAULT 'all'");
                turnkeydir_debug_log('Added reviews_display column');
            }

            update_option('turnkeydir_db_version', '2.2');
            turnkeydir_debug_log('Successfully upgraded database to version 2.2');
        }


        // Version 2.5: Migration audit log table (PR-12).
        // Note: this is the "log the log table" migration; we create
        // the table first, then append a self-referential row so the
        // very first entry in the migration log is the one that
        // created the migration log.
        if (version_compare($current_db_version, '2.5', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.5 - Adding migration audit log table');
            self::create_migration_log_table();
            update_option('turnkeydir_db_version', '2.5');
            turnkeydir_debug_log('Successfully upgraded database to version 2.5');
            if (class_exists('TURNKEYDIR_Migrator')) {
                TURNKEYDIR_Migrator::log('2.4', '2.5', 'success', 'Added wp_turnkeydir_migration_log table (PR-12).');
            }
        }

        // Version 2.6: performance indexes backfill + FULLTEXT(business_name)
        // (PR-27, v2.16.11, Phase 5).
        //
        // Two things happen here:
        //   1. Re-run TURNKEYDIR_Performance_Cache::create_performance_indexes() so
        //      sites upgrading from pre-2.0.x (which never had it) get the
        //      six composite indexes. The helper is already idempotent — it
        //      SHOW INDEX-checks each one — so this is safe on sites that
        //      already have them.
        //   2. Add a FULLTEXT index on business_name to back the 4th-priority
        //      fuzzy slug fallback in TURNKEYDIR_Listing::display_listing(). On a
        //      50k-row table the old `WHERE business_name LIKE '%X%'` is a
        //      full table scan (~120 ms tail latency); MATCH AGAINST against
        //      the FULLTEXT index drops it to ~5 ms.
        //
        // Snapshot the table first so a botched ALTER can be rolled back
        // from the migration log + snapshot pair. TURNKEYDIR_Migrator handles a
        // 30-day retention sweep for snapshots automatically.
        if (version_compare($current_db_version, '2.6', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.6 - Performance indexes + FULLTEXT(business_name)');
            if (class_exists('TURNKEYDIR_Migrator')) {
                TURNKEYDIR_Migrator::snapshot_table($wpdb->prefix . TURNKEYDIR_TABLE_NAME, 'pre_v2_6_indexes');
            }
            if (class_exists('TURNKEYDIR_Performance_Cache')) {
                TURNKEYDIR_Performance_Cache::create_performance_indexes();
            }
            self::create_business_name_fulltext_index();
            // Invalidate the TURNKEYDIR_Listing feature-detection transient so the
            // slug-fallback path picks up the new index immediately rather
            // than waiting up to DAY_IN_SECONDS for the transient to expire.
            delete_transient('turnkeydir_has_business_name_ft');
            update_option('turnkeydir_db_version', '2.6');
            turnkeydir_debug_log('Successfully upgraded database to version 2.6');
            if (class_exists('TURNKEYDIR_Migrator')) {
                TURNKEYDIR_Migrator::log(
                    '2.5',
                    '2.6',
                    'success',
                    'Backfilled performance indexes + FULLTEXT(business_name) for slug fallback (PR-27).'
                );
            }
        }

        // Version 2.7: migrate stored analytics period keys from '30d' to
        // '28d'. Runs here — after the analytics tables are guaranteed to
        // exist — instead of at plugin-include time, which produced wpdb
        // error output during first activation.
        // Pinned to the literal '2.7' (it was self::DB_VERSION when written).
        // Leaving it keyed to the constant would silently re-run this block on
        // every future DB_VERSION bump.
        if (version_compare($current_db_version, '2.7', '<')) {
            if (class_exists('TURNKEYDIR_Analytics_Fetcher')) {
                TURNKEYDIR_Analytics_Fetcher::maybe_migrate_28d();
            }
            update_option('turnkeydir_db_version', '2.7');
            turnkeydir_debug_log('Successfully upgraded database to version 2.7');
        }

        // Version 2.8: fallout from the importer field-alias bug (fixed in
        // 3.1.2). Until that fix, TURNKEYDIR_Column_Mapper's canonical field names
        // (reviews_count / website / email / description / hours / image_url /
        // booking_link) did not match the schema column names, so
        // sanitize_listing_data() dropped them and eight mapped columns were
        // never written on ANY bulk import.
        //
        // Those values never reached SQL, so there is nothing here to recover
        // them from — only a re-import can. What this step CAN do is (a) re-run
        // the legacy reviews_count backfill for any site that still carries
        // that column, and (b) detect the symptom and tell the operator, instead
        // of leaving them to wonder why every listing says "0 reviews".
        // Pinned to the literal '2.8' (it was self::DB_VERSION when written).
        if (version_compare($current_db_version, '2.8', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.8 - reviews backfill + import-loss detection');

            $columns          = $wpdb->get_results("SHOW COLUMNS FROM {$table_name}");
            $existing_columns = array();
            foreach ($columns as $column) {
                $existing_columns[] = $column->Field;
            }

            if (in_array('reviews_count', $existing_columns, true) && in_array('reviews', $existing_columns, true)) {
                $migrated = $wpdb->query(
                    "UPDATE {$table_name} SET reviews = reviews_count
                      WHERE (reviews IS NULL OR reviews = 0)
                        AND reviews_count IS NOT NULL AND reviews_count > 0"
                );
                if ($migrated > 0) {
                    turnkeydir_debug_log("Backfilled {$migrated} rows from reviews_count to reviews");
                }
            }

            // Symptom probe: a healthy imported directory has SOME listings
            // carrying a description, a website or opening hours. If a site has
            // a meaningful number of listings and essentially none of them do,
            // it was imported through the broken path.
            $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
            if ($total >= 25) {
                $with_data = (int) $wpdb->get_var(
                    "SELECT COUNT(*) FROM {$table_name}
                      WHERE (about IS NOT NULL AND about != '')
                         OR (site IS NOT NULL AND site != '')
                         OR (working_hours IS NOT NULL AND working_hours != '')
                         OR (reviews IS NOT NULL AND reviews > 0)"
                );

                if ($with_data < max(1, (int) ($total * 0.02)) && class_exists('TURNKEYDIR_Admin_Notice')) {
                    // Translate after `init` (upgrades run on plugins_loaded; WP 6.7+
                    // warns when translations load that early).
                    $turnkeydir_queue_notice = static function () use ($total) {
                    TURNKEYDIR_Admin_Notice::queue(
                        'import_field_loss_3_1_2',
                        sprintf(
                            /* translators: %s: number of listings */
                            __( '<p><strong>Turnkey Directories 3.1.2 fixed a bulk-import bug.</strong> Until this release the importer silently discarded review counts, websites, emails, descriptions, opening hours and booking links — your %s listings look like they were imported that way. The values were never saved, so they can only be restored by importing your data file again (Setup Wizard &rarr; Import listings). Your existing listings and their URLs are unaffected if you don\'t.</p>', 'turnkey-directories' ),
                            number_format_i18n( $total )
                        ),
                        'warning',
                        true
                    );
                    };
                    if (did_action('init')) {
                        $turnkeydir_queue_notice();
                    } else {
                        add_action('init', $turnkeydir_queue_notice);
                    }
                    turnkeydir_debug_log("Import-loss symptom detected: {$with_data}/{$total} listings carry any enrichment field");
                }
            }

            update_option('turnkeydir_db_version', '2.8');
            turnkeydir_debug_log('Successfully upgraded database to version 2.8');
            $current_db_version = '2.8';
        }

        // Version 2.9: street-view photo links stored up to 3.1.3 are signed
        // Facebook-CDN URLs that stop working ~30 days after they were
        // fetched, and nothing renewed them. Add the image-ID column the
        // renewal job uses, take the IDs already present in stored embed
        // URLs, drop editor overrides that pinned a signed link, and start
        // the renewal job. Pages cached by 3.1.3 can hold dead links, so
        // page caches are purged once.
        if (version_compare($current_db_version, '2.9', '<')) {
            turnkeydir_debug_log('Upgrading database to version 2.9 - Mapillary image IDs and link renewal');

            $has_key = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'mapillary_image_key'));
            if (!$has_key && (int) get_option('turnkeydir_mapillary_key_column_failures', 0) < 3) {
                // No AFTER clause: lets MySQL 8.0.12+ / MariaDB 10.3+ add it instantly.
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN mapillary_image_key varchar(32) DEFAULT NULL");
                $alter_error = $wpdb->last_error;
                $has_key     = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'mapillary_image_key'));
                if (!$has_key) {
                    update_option('turnkeydir_mapillary_key_column_failures', (int) get_option('turnkeydir_mapillary_key_column_failures', 0) + 1, false);
                    turnkeydir_debug_log('mapillary_image_key column ALTER failed', $alter_error);
                }
            }
            if (class_exists('TURNKEYDIR_Mapillary_API')) {
                TURNKEYDIR_Mapillary_API::detect_key_column();
            }

            if ($has_key) {
                $wpdb->query(
                    "UPDATE {$table_name}
                        SET mapillary_image_key = SUBSTRING_INDEX(SUBSTRING_INDEX(mapillary_image_url, 'image_key=', -1), '&', 1)
                      WHERE mapillary_image_key IS NULL
                        AND mapillary_image_url LIKE '%mapillary.com%image\\_key=%'
                        AND SUBSTRING_INDEX(SUBSTRING_INDEX(mapillary_image_url, 'image_key=', -1), '&', 1) REGEXP '^[0-9]+$'"
                );
            }

            // Editor overrides holding an already-expired photo link.
            $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $overrides_table)) === $overrides_table) {
                $wpdb->query(
                    "DELETE FROM {$overrides_table}
                      WHERE field_name IN ('mapillary_image_url', 'photo')
                        AND field_value LIKE '%fbcdn.net%oe=%'
                        AND CAST(CONV(SUBSTRING_INDEX(SUBSTRING_INDEX(field_value, 'oe=', -1), '&', 1), 16, 10) AS UNSIGNED) < " . (int) time()
                );
            }

            // The renewal job works without the ID column too (it searches
            // by location each time), so only retry a failing ALTER a few times.
            if ($has_key || (int) get_option('turnkeydir_mapillary_key_column_failures', 0) >= 3) {
                if (class_exists('TURNKEYDIR_Mapillary_API')) {
                    // Scheduling reads cron schedules, which other plugins
                    // translate: wait for init (upgrades run on plugins_loaded).
                    if (did_action('init')) {
                        TURNKEYDIR_Mapillary_API::schedule_refresh(true);
                    } else {
                        add_action('init', static function () {
                            TURNKEYDIR_Mapillary_API::schedule_refresh(true);
                        }, 20);
                    }
                }
                if (class_exists('TURNKEYDIR_Cache')) {
                    TURNKEYDIR_Cache::flush();
                    TURNKEYDIR_Cache::queue_purge();
                }
                update_option('turnkeydir_db_version', '2.9');
                turnkeydir_debug_log('Successfully upgraded database to version 2.9');
            }
        }

        // Version 3.0: the listing's image tier as a stored sort key.
        // Directory pages list listings with an own image first, then street
        // view, then the imported photo, then the placeholder
        // (TURNKEYDIR_Listing_Image tiers 0-3); at 50k listings they can only
        // sort on a stored value. New column image_tier (9 = not worked out
        // yet), then a one-time background update moves images that older
        // versions kept in the street-view column or in editor overrides to
        // their own columns and works out every listing's tier
        // (TURNKEYDIR_Image_Migration: 5 s at init in this request, then
        // WP-Cron every minute). Until it has finished
        // (turnkeydir_image_tier_ready = 1) nothing reads the stored tier.
        // Runs only after step 2.9 has completed.
        // Pinned to the literal '3.0' (it was self::DB_VERSION when written).
        if (version_compare($current_db_version, '3.0', '<')
            && version_compare((string) get_option('turnkeydir_db_version', '1.0'), '2.9', '>=')) {
            turnkeydir_debug_log('Upgrading database to version 3.0 - listing image tier');

            $has_tier   = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'image_tier'));
            $tier_added = false;
            if (!$has_tier && (int) get_option('turnkeydir_image_tier_column_failures', 0) < 3) {
                // No AFTER clause: lets MySQL 8.0.12+ / MariaDB 10.3+ add it instantly.
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN image_tier TINYINT UNSIGNED NOT NULL DEFAULT 9");
                $alter_error = $wpdb->last_error;
                $has_tier    = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'image_tier'));
                $tier_added  = $has_tier;
                if (!$has_tier) {
                    $turnkeydir_tier_failures = (int) get_option('turnkeydir_image_tier_column_failures', 0) + 1;
                    update_option('turnkeydir_image_tier_column_failures', $turnkeydir_tier_failures, false);
                    turnkeydir_debug_log("image_tier column ALTER failed (attempt {$turnkeydir_tier_failures}/3)", $alter_error);
                    if (class_exists('TURNKEYDIR_Migrator')) {
                        TURNKEYDIR_Migrator::log('2.9', '3.0', 'failure', "image_tier column ALTER failed (attempt {$turnkeydir_tier_failures}/3): " . substr((string) $alter_error, 0, 200));
                    }
                }
            }
            if (class_exists('TURNKEYDIR_Listing_Image')) {
                TURNKEYDIR_Listing_Image::detect_tier_column();
            }

            // Without the column (the ALTER failed three times) directory
            // pages keep sorting by an expression over the image columns;
            // the images are still moved to their own columns.
            if ($has_tier || (int) get_option('turnkeydir_image_tier_column_failures', 0) >= 3) {
                update_option('turnkeydir_db_version', '3.0');
                turnkeydir_debug_log('Successfully upgraded database to version 3.0');
                // A run already under way (an earlier 3.0 step was cut short)
                // continues; otherwise a new one starts (logged first: the
                // update can finish within this request and log its counts).
                $update_runs = class_exists('TURNKEYDIR_Image_Migration') && TURNKEYDIR_Image_Migration::pending();
                if (class_exists('TURNKEYDIR_Migrator')) {
                    if ($tier_added) {
                        $column_note = 'Added the image_tier column';
                    } elseif ($has_tier) {
                        $column_note = 'The image_tier column was already there';
                    } else {
                        $column_note = 'The image_tier column could not be added';
                    }
                    TURNKEYDIR_Migrator::log('2.9', '3.0', 'success', $column_note . '; the one-time listing image update '
                        . ($update_runs ? 'continues' : 'started') . ($has_tier ? '.' : ' without it.'));
                }
                if (class_exists('TURNKEYDIR_Image_Migration')) {
                    TURNKEYDIR_Image_Migration::start();
                }
            }
        }

        // Version 3.1: the business's own time zone. New column time_zone
        // (an IANA name such as America/Chicago, NULL = worked out from the
        // state / country, see TURNKEYDIR_Timezone::for_listing()), read by
        // "open now" and the live Open/Closed badges. Until it exists
        // TURNKEYDIR_Timezone::has_column() is false and nothing reads or
        // writes it. No cache purge here: adding the column changes no
        // output, and maybe_upgrade_install() purges once per version.
        // The ALTER waits at most 10 s for the table's metadata lock (the
        // MySQL default is a year, and every later query on the table queues
        // behind a waiting ALTER); a lock-wait timeout (error 1205) is not
        // counted as a failure, so a busy site simply tries again later.
        // Runs only after step 3.0 has completed.
        // Pinned to the literal '3.1' (it was self::DB_VERSION when written).
        if (version_compare($current_db_version, '3.1', '<')
            && version_compare((string) get_option('turnkeydir_db_version', '1.0'), '3.0', '>=')) {
            turnkeydir_debug_log('Upgrading database to version 3.1 - listing time zone');

            $has_zone   = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'time_zone'));
            $zone_added = false;
            if (!$has_zone && (int) get_option('turnkeydir_time_zone_column_failures', 0) < 3) {
                $lock_wait = $wpdb->get_var('SELECT @@SESSION.lock_wait_timeout');
                $wpdb->query('SET SESSION lock_wait_timeout = 10');
                // No AFTER clause: lets MySQL 8.0.12+ / MariaDB 10.3+ add it instantly.
                $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN time_zone VARCHAR(64) DEFAULT NULL");
                $alter_error = $wpdb->last_error;
                if (is_numeric($lock_wait) && (int) $lock_wait > 0) {
                    $wpdb->query($wpdb->prepare('SET SESSION lock_wait_timeout = %d', (int) $lock_wait));
                }
                $has_zone   = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_name} LIKE %s", 'time_zone'));
                $zone_added = $has_zone;
                if (!$has_zone) {
                    if (false !== stripos((string) $alter_error, 'lock wait timeout')) {
                        // Error 1205: another query held the table. Not a
                        // failure of the ALTER itself; retried later.
                        turnkeydir_debug_log('time_zone column ALTER timed out waiting for a table lock; will retry', $alter_error);
                    } else {
                        $turnkeydir_zone_failures = (int) get_option('turnkeydir_time_zone_column_failures', 0) + 1;
                        update_option('turnkeydir_time_zone_column_failures', $turnkeydir_zone_failures, false);
                        turnkeydir_debug_log("time_zone column ALTER failed (attempt {$turnkeydir_zone_failures}/3)", $alter_error);
                        if (class_exists('TURNKEYDIR_Migrator')) {
                            TURNKEYDIR_Migrator::log('3.0', '3.1', 'failure', "time_zone column ALTER failed (attempt {$turnkeydir_zone_failures}/3): " . substr((string) $alter_error, 0, 200));
                        }
                    }
                }
            }
            if (class_exists('TURNKEYDIR_Timezone')) {
                TURNKEYDIR_Timezone::detect_column();
            }

            // Without the column (the ALTER failed three times) listings
            // keep using the time zone worked out from their state/country.
            if ($has_zone || (int) get_option('turnkeydir_time_zone_column_failures', 0) >= 3) {
                update_option('turnkeydir_db_version', '3.1');
                turnkeydir_debug_log('Successfully upgraded database to version 3.1');
                if (class_exists('TURNKEYDIR_Migrator')) {
                    if ($zone_added) {
                        $column_note = 'Added the time_zone column.';
                    } elseif ($has_zone) {
                        $column_note = 'The time_zone column was already there.';
                    } else {
                        $column_note = 'The time_zone column could not be added; listings use the time zone of their state or country.';
                    }
                    TURNKEYDIR_Migrator::log('3.0', '3.1', 'success', $column_note);
                }
            }
        }

        // PR-12 (audit §10 Medium): log a single summary audit row
        // when this method ran any of the version blocks above. The
        // individual version blocks pre-PR-12 don't each call ::log()
        // because that would require touching 11 sites; this catch-all
        // captures the from→to range for support / health-page use.
        // No-op if turnkeydir_db_version didn't change.
        $final_db_version = get_option('turnkeydir_db_version', $starting_version);
        if (class_exists('TURNKEYDIR_Migrator')
            && $final_db_version !== $starting_version
            && version_compare($final_db_version, '2.5', '<')
        ) {
            // Skip when we already logged 2.5 above (and any per-step
            // logs added in 2.4+); this catches legacy 1.x → 2.x
            // upgrades that pre-date the per-step logs.
            TURNKEYDIR_Migrator::log(
                (string) $starting_version,
                (string) $final_db_version,
                'success',
                'Bulk database upgrade through check_database_upgrades().'
            );
        }
    }

    /**
     * Create analytics tables for storing GSC and GA4 data
     *
     * Tables: turnkeydir_analytics_daily, turnkeydir_analytics_queries,
     *         turnkeydir_analytics_pages, turnkeydir_analytics_countries
     */
    public static function create_analytics_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

        // Daily aggregated KPIs (one row per date)
        $table_daily = $wpdb->prefix . 'turnkeydir_analytics_daily';
        $sql_daily = "CREATE TABLE $table_daily (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            date date NOT NULL,
            gsc_clicks int(11) DEFAULT 0,
            gsc_impressions int(11) DEFAULT 0,
            gsc_ctr decimal(6,4) DEFAULT 0,
            gsc_position decimal(6,2) DEFAULT 0,
            ga4_users int(11) DEFAULT 0,
            ga4_new_users int(11) DEFAULT 0,
            ga4_sessions int(11) DEFAULT 0,
            ga4_pageviews int(11) DEFAULT 0,
            ga4_bounce_rate decimal(6,4) DEFAULT 0,
            ga4_avg_session_duration decimal(10,2) DEFAULT 0,
            ga4_engaged_sessions int(11) DEFAULT 0,
            synced_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY date_unique (date),
            KEY synced_at (synced_at)
        ) $charset_collate;";
        dbDelta( $sql_daily );

        // Search query performance (per period snapshot)
        $table_queries = $wpdb->prefix . 'turnkeydir_analytics_queries';
        $sql_queries = "CREATE TABLE $table_queries (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            query varchar(500) NOT NULL,
            period varchar(10) NOT NULL DEFAULT '30d',
            clicks int(11) DEFAULT 0,
            impressions int(11) DEFAULT 0,
            ctr decimal(6,4) DEFAULT 0,
            position decimal(6,2) DEFAULT 0,
            synced_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY period (period),
            KEY clicks (clicks),
            KEY synced_at (synced_at)
        ) $charset_collate;";
        dbDelta( $sql_queries );

        // Per-page performance (per period snapshot)
        $table_pages = $wpdb->prefix . 'turnkeydir_analytics_pages';
        $sql_pages = "CREATE TABLE $table_pages (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            page_url varchar(500) NOT NULL,
            period varchar(10) NOT NULL DEFAULT '30d',
            gsc_clicks int(11) DEFAULT 0,
            gsc_impressions int(11) DEFAULT 0,
            gsc_ctr decimal(6,4) DEFAULT 0,
            gsc_position decimal(6,2) DEFAULT 0,
            ga4_pageviews int(11) DEFAULT 0,
            ga4_users int(11) DEFAULT 0,
            ga4_avg_time_on_page decimal(10,2) DEFAULT 0,
            listing_id bigint(20) DEFAULT NULL,
            synced_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY period (period),
            KEY listing_id (listing_id),
            KEY gsc_clicks (gsc_clicks),
            KEY synced_at (synced_at),
            KEY page_url_period (page_url(191),period)
        ) $charset_collate;";
        dbDelta( $sql_pages );

        // Geographic breakdown (per period snapshot)
        $table_countries = $wpdb->prefix . 'turnkeydir_analytics_countries';
        $sql_countries = "CREATE TABLE $table_countries (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            country varchar(100) NOT NULL,
            period varchar(10) NOT NULL DEFAULT '30d',
            gsc_clicks int(11) DEFAULT 0,
            gsc_impressions int(11) DEFAULT 0,
            ga4_users int(11) DEFAULT 0,
            ga4_sessions int(11) DEFAULT 0,
            synced_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY period (period),
            KEY gsc_clicks (gsc_clicks),
            KEY synced_at (synced_at)
        ) $charset_collate;";
        dbDelta( $sql_countries );
    }

    /**
     * Create performance indexes for handling 50k+ business records efficiently
     */
    public static function create_performance_indexes() {
        // Only create indexes if performance cache class exists
        if (class_exists('TURNKEYDIR_Performance_Cache')) {
            TURNKEYDIR_Performance_Cache::create_performance_indexes();
        } else {
            // Fallback: Create basic indexes manually
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            
            try {
                // Check existing indexes
                $existing_indexes = $wpdb->get_results("SHOW INDEX FROM {$table_name}");
                $index_names = array_column($existing_indexes, 'Key_name');
                
                // Create essential performance indexes if they don't exist
                if (!in_array('idx_niche_location', $index_names)) {
                    $wpdb->query("CREATE INDEX idx_niche_location ON {$table_name} (business_niche, country, state, city)");
                }
                
                if (!in_array('idx_rating_sponsored', $index_names)) {
                    $wpdb->query("CREATE INDEX idx_rating_sponsored ON {$table_name} (sponsored, rating, reviews)");
                }
                
                turnkeydir_debug_log('Created basic performance indexes');
            } catch (Exception $e) {
                turnkeydir_debug_log('Failed to create performance indexes', $e->getMessage());
            }
        }
    }
    
    /**
     * Set up performance monitoring and optimization settings
     */
    public static function setup_performance_monitoring() {
        // Schedule cache preloading for low-traffic periods (daily at 3 AM)
        if (!wp_next_scheduled('turnkeydir_preload_caches')) {
            wp_schedule_event(self::next_local_time('03:00'), 'daily', 'turnkeydir_preload_caches');
        }
        
        // Schedule cache cleanup for old transients (weekly)
        if (!wp_next_scheduled('turnkeydir_cleanup_old_caches')) {
            wp_schedule_event(time(), 'weekly', 'turnkeydir_cleanup_old_caches');
        }
        
        // Schedule daily analytics sync at 4:00 AM (offset from 3 AM cache preload)
        if (!wp_next_scheduled('turnkeydir_sync_analytics')) {
            wp_schedule_event(self::next_local_time('04:00'), 'daily', 'turnkeydir_sync_analytics');
        }

        // Hourly renewal of street-view photo links (they expire ~30 days
        // after Mapillary hands them out).
        if (class_exists('TURNKEYDIR_Mapillary_API')) {
            TURNKEYDIR_Mapillary_API::schedule_refresh();
        }

        // Work left for the listing image worker (a delayed page-cache
        // purge, the one-time update of 3.1.4) whose event was removed when
        // the plugin was deactivated.
        if (class_exists('TURNKEYDIR_Listing_Image')) {
            TURNKEYDIR_Listing_Image::resume_worker();
        }

        turnkeydir_debug_log('Performance monitoring and optimization settings configured');
    }


    /**
     * Timestamp of the next occurrence of a wall-clock time in the site's
     * timezone (strtotime('tomorrow 3:00 AM') is UTC on WordPress).
     *
     * @param string $time H:i.
     * @return int
     */
    private static function next_local_time($time) {
        try {
            $when = new DateTime('tomorrow ' . $time, wp_timezone());
            return $when->getTimestamp();
        } catch (Exception $e) {
            return time() + DAY_IN_SECONDS;
        }
    }
}
