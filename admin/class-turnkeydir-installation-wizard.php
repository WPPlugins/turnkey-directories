<?php
/**
 * Installation Wizard Class
 * Handles multi-step setup wizard for plugin configuration
 *
 * @package TurnKey_Directories
 * @since 2.0.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Installation_Wizard {

    /**
     * The shared instance: the only one that registers hooks and holds the
     * step being shown. See instance().
     * @var TURNKEYDIR_Installation_Wizard|null
     */
    private static $instance = null;

    /**
     * Current step number (set by handle_wizard_actions()).
     * @var int
     */
    private $current_step = 0;

    /**
     * Current step slug (set by handle_wizard_actions()).
     * @var string
     */
    private $current_slug = '';

    /**
     * Whether the step was opened from the dashboard (return=dashboard): its
     * Next/Save then leads back to the dashboard's Setup tab.
     * @var bool
     */
    private $return_dashboard = false;

    /**
     * Resolved step list (lazy cache; built on first get_steps() call).
     * @var array|null
     */
    private $steps = null;

    /**
     * Resolved sub-step map (lazy cache; see get_substeps()).
     * @var array|null
     */
    private $substeps = null;

    /**
     * Step titles
     * @var array
     */
    private $step_titles = array();

    /**
     * The shared wizard. Created once by TURNKEYDIR_Core; it registers the
     * wizard's hooks and holds the step being shown, so partials and add-ons
     * all read the same state.
     *
     * @return TURNKEYDIR_Installation_Wizard
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
            self::$instance->register_hooks();
        }
        return self::$instance;
    }

    /**
     * The object that holds the wizard state. A copy made with `new` (the Pro
     * add-on's released versions do this) registers nothing and answers from
     * the shared instance, so it never reads step 0.
     *
     * @return TURNKEYDIR_Installation_Wizard
     */
    private function owner() {
        return ( self::$instance instanceof self ) ? self::$instance : $this;
    }

    /**
     * Return the ordered wizard steps, keyed 1..n.
     *
     * Built lazily (never in the constructor): the wizard is instantiated
     * during plugin bootstrap, before other plugins' 'plugins_loaded'
     * callbacks run, so the 'turnkeydir_wizard_steps' filter must be applied at
     * first use (admin_init / admin_menu / AJAX — all late enough).
     *
     * Add-ons insert their own steps via the 'turnkeydir_wizard_steps' filter,
     * e.g. the Pro CSV importer adds its 'column-mapping' step before
     * 'complete' and renders it through the
     * 'turnkeydir_wizard_column_mapping_step' action.
     *
     * @return array step number (1-based) => step slug
     */
    public function get_steps() {
        $owner = $this->owner();
        if ( $owner !== $this ) {
            return $owner->get_steps();
        }
        if ( null !== $this->steps ) {
            return $this->steps;
        }

        $defaults = array( 'welcome', 'google', 'mapillary', 'data-import', 'complete' );

        // Add-ons insert their own steps exclusively through this filter
        // (documented integration surface — see turnkeydir-helpers.php).
        $steps = apply_filters( 'turnkeydir_wizard_steps', $defaults );
        $steps = array_values( array_filter( array_map( 'sanitize_key', (array) $steps ) ) );
        if ( empty( $steps ) ) {
            $steps = $defaults;
        }

        $this->steps = array_combine( range( 1, count( $steps ) ), $steps );
        return $this->steps;
    }

    /**
     * Total number of wizard steps.
     *
     * @return int
     */
    public function get_total_steps() {
        return count( $this->get_steps() );
    }

    /**
     * Create a wizard object. Has no side effects: the hooks are registered
     * once, by instance(). Use instance() to get the shared wizard.
     */
    public function __construct() {
        // Step titles are built lazily in get_step_title() rather than here.
        // This class is instantiated during plugin bootstrap (TURNKEYDIR_Core::run(),
        // before the 'init' hook); calling __() that early triggers WP 6.7's
        // "_load_textdomain_just_in_time was called incorrectly" notice. The
        // titles are only needed when the wizard page renders (admin context,
        // well after init), so deferring the translation costs nothing.
    }

    /**
     * Register the wizard's hooks. Called once, by instance().
     */
    private function register_hooks() {
        add_action( 'admin_menu', array( $this, 'add_wizard_page' ) );
        add_action( 'admin_init', array( $this, 'handle_wizard_actions' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_wizard_assets' ) );

        // Register AJAX handlers. (Skipping the wizard is a nonce-checked GET
        // link handled by handle_wizard_actions(), not an AJAX call.)
        add_action( 'wp_ajax_turnkeydir_wizard_save_step', array( $this, 'ajax_save_step' ) );
        // Bulk CSV/XLSX/demo import is a Pro feature. The upload/parse/import
        // engine + its AJAX handlers live entirely in the Pro add-on
        // (TURNKEYDIR_Pro_CSV_Importer / TURNKEYDIR_Column_Mapper); Free registers nothing here.
        add_action( 'wp_ajax_turnkeydir_save_google_credentials', array( $this, 'ajax_save_google_credentials' ) );
        add_action( 'wp_ajax_turnkeydir_clear_google_credentials', array( $this, 'ajax_clear_google_credentials' ) );

        // "Exit setup": the dialog asks for fresh activities, then posts
        // (or, without JavaScript, links) to the leave endpoint.
        add_action( 'wp_ajax_turnkeydir_wizard_activities', array( $this, 'ajax_activities' ) );
        add_action( 'admin_post_turnkeydir_wizard_leave', array( $this, 'handle_leave' ) );
    }

    /* ── Step navigation API ─────────────────────────────────────────── */

    /**
     * Steps reached only by a direct link, mapped to the section they belong
     * to. A sub-step is skipped by Next/Previous/Skip, highlights its parent
     * section in the toolbar and is never saved as the resume point. The Pro
     * column-mapping step is one by default, so "Skip" on the data step can
     * never land on an empty mapping page.
     *
     * @return array sub-step slug => parent slug
     */
    public function get_substeps() {
        $owner = $this->owner();
        if ( $owner !== $this ) {
            return $owner->get_substeps();
        }
        if ( null !== $this->substeps ) {
            return $this->substeps;
        }

        /**
         * Filter: turnkeydir_wizard_substeps — wizard steps reachable only by a
         * direct link, mapped to their parent section.
         *
         * @param array $substeps sub-step slug => parent slug.
         */
        $map   = apply_filters( 'turnkeydir_wizard_substeps', array( 'column-mapping' => 'data-import' ) );
        $clean = array();
        foreach ( (array) $map as $child => $parent ) {
            $child  = sanitize_key( (string) $child );
            $parent = is_scalar( $parent ) ? sanitize_key( (string) $parent ) : '';
            if ( '' !== $child && '' !== $parent && $child !== $parent ) {
                $clean[ $child ] = $parent;
            }
        }

        $this->substeps = $clean;
        return $this->substeps;
    }

    /**
     * Whether a step is a sub-step (and its parent section exists).
     *
     * @param string $slug Step slug.
     * @return bool
     */
    public function is_substep( $slug ) {
        $map = $this->get_substeps();
        return isset( $map[ $slug ] ) && in_array( $map[ $slug ], $this->get_steps(), true );
    }

    /**
     * The section a step belongs to: its parent for a sub-step, else itself.
     *
     * @param string $slug Step slug.
     * @return string
     */
    public function get_section_of( $slug ) {
        $slug = sanitize_key( (string) $slug );
        if ( $this->is_substep( $slug ) ) {
            $map = $this->get_substeps();
            return $map[ $slug ];
        }
        return $slug;
    }

    /**
     * Position of a step in get_steps().
     *
     * @param string $slug Step slug.
     * @return int 1-based step number, or 0 when the step does not exist.
     */
    public function get_step_number( $slug ) {
        $pos = array_search( sanitize_key( (string) $slug ), $this->get_steps(), true );
        return false === $pos ? 0 : (int) $pos;
    }

    /**
     * Link to a wizard step: section=<slug> plus the step nonce, which lets
     * the visit save the resume point. Built with add_query_arg (no HTML
     * entities), so it is safe in a redirect, in JavaScript and, through
     * esc_url(), in HTML.
     *
     * @param string $slug Step slug.
     * @param array  $args Extra query arguments (e.g. 'return' => 'dashboard').
     * @return string
     */
    public function get_step_url( $slug, $args = array() ) {
        $extra = array();
        foreach ( (array) $args as $key => $value ) {
            if ( is_scalar( $value ) ) {
                $extra[ sanitize_key( (string) $key ) ] = rawurlencode( (string) $value );
            }
        }
        unset( $extra['page'], $extra['section'], $extra['step'], $extra['_wpnonce'] );

        return add_query_arg(
            array_merge(
                array(
                    'page'    => 'turnkeydir-wizard',
                    'section' => sanitize_key( (string) $slug ),
                ),
                $extra,
                array( '_wpnonce' => wp_create_nonce( 'turnkeydir_wizard_step' ) )
            ),
            admin_url( 'admin.php' )
        );
    }

    /**
     * The dashboard's Setup tab, where "return=dashboard" visits go back to.
     *
     * @return string
     */
    public function get_dashboard_url() {
        return admin_url( 'admin.php?page=turnkeydir-dashboard&tab=setup-wizard' );
    }

    /**
     * The next step a visitor walks to from $slug (sub-steps skipped).
     *
     * @param string $slug Step slug; defaults to the current step.
     * @return string Slug, or '' after the last step.
     */
    public function get_next_slug( $slug = '' ) {
        $slug  = '' !== $slug ? sanitize_key( (string) $slug ) : $this->get_current_slug();
        $steps = $this->get_steps();
        $total = count( $steps );
        for ( $n = $this->get_step_number( $slug ) + 1; $n <= $total; $n++ ) {
            if ( ! $this->is_substep( $steps[ $n ] ) ) {
                return $steps[ $n ];
            }
        }
        return '';
    }

    /**
     * The step before $slug (sub-steps skipped).
     *
     * @param string $slug Step slug; defaults to the current step.
     * @return string Slug, or '' on the first step.
     */
    public function get_prev_slug( $slug = '' ) {
        $slug  = '' !== $slug ? sanitize_key( (string) $slug ) : $this->get_current_slug();
        $steps = $this->get_steps();
        $n     = $this->get_step_number( $slug );
        if ( $n < 1 ) {
            return '';
        }
        for ( $n = $n - 1; $n >= 1; $n-- ) {
            if ( ! $this->is_substep( $steps[ $n ] ) ) {
                return $steps[ $n ];
            }
        }
        return '';
    }

    /**
     * Where Next/Skip/Save on the current step leads: the next step (sub-steps
     * skipped), or the dashboard's Setup tab when the step was opened from
     * there (return=dashboard) or is the last one.
     *
     * @param string $from Step slug; defaults to the current step.
     * @return string
     */
    public function next_url( $from = '' ) {
        if ( $this->is_return_dashboard() ) {
            return $this->get_dashboard_url();
        }
        $next = $this->get_next_slug( $from );
        return '' !== $next ? $this->get_step_url( $next ) : $this->get_dashboard_url();
    }

    /**
     * Where Previous on the current step leads (keeps return=dashboard).
     *
     * @param string $from Step slug; defaults to the current step.
     * @return string URL, or '' on the first step.
     */
    public function prev_url( $from = '' ) {
        $prev = $this->get_prev_slug( $from );
        return '' !== $prev ? $this->get_step_url( $prev, $this->get_return_args() ) : '';
    }

    /**
     * The "Exit setup" link: a GET to the leave endpoint, which applies the
     * default choice for any work still going (see handle_leave()). The
     * dialog posts the owner's choices to the same endpoint instead.
     *
     * @param string $to 'dashboard' or a step slug.
     * @return string
     */
    public function leave_url( $to = 'dashboard' ) {
        $to   = sanitize_key( (string) $to );
        $args = array(
            'action'   => 'turnkeydir_wizard_leave',
            'from'     => $this->get_current_slug(),
            'to'       => '' !== $to ? $to : 'dashboard',
            '_wpnonce' => wp_create_nonce( 'turnkeydir_wizard_leave' ),
        );
        if ( $this->is_from_listings() ) {
            $args['source'] = 'listings';
        }
        return add_query_arg( $args, admin_url( 'admin-post.php' ) );
    }

    /**
     * Where "Continue setup" resumes: the section of the last step visited
     * through a nonced link. Never 'complete', never a sub-step. Installs
     * that only have the old numeric option are migrated on first read.
     *
     * @return string Step slug.
     */
    public function get_resume_slug() {
        $steps = $this->get_steps();
        $first = reset( $steps );

        $saved = get_option( 'turnkeydir_wizard_resume', '' );
        if ( is_string( $saved ) && '' !== $saved ) {
            $slug = $this->get_section_of( $saved );
            if ( 'complete' !== $slug && in_array( $slug, $steps, true ) ) {
                return $slug;
            }
        }

        // Lazy migration from the numeric option (Free 3.1.3 and earlier).
        $number = (int) get_option( 'turnkeydir_wizard_step', 0 );
        if ( $number < 1 ) {
            return $first;
        }
        $number = min( $number, count( $steps ) );
        $slug   = $this->get_section_of( $steps[ $number ] );
        if ( 'complete' === $slug ) {
            $prev = $this->get_prev_slug( 'complete' );
            $slug = '' !== $prev ? $prev : $first;
        }
        update_option( 'turnkeydir_wizard_resume', $slug, false );
        return $slug;
    }

    /**
     * The step being shown (1-based).
     *
     * @return int
     */
    public function get_current_step() {
        $owner = $this->owner();
        return $owner->current_step ? (int) $owner->current_step : 1;
    }

    /**
     * The slug of the step being shown.
     *
     * @return string
     */
    public function get_current_slug() {
        $owner = $this->owner();
        if ( '' !== $owner->current_slug ) {
            return $owner->current_slug;
        }
        return $this->get_step_template( $this->get_current_step() );
    }

    /**
     * Whether the step was opened from the dashboard (return=dashboard).
     *
     * @return bool
     */
    public function is_return_dashboard() {
        return (bool) $this->owner()->return_dashboard;
    }

    /**
     * Query arguments that keep the return=dashboard flag on a link.
     *
     * @return array
     */
    public function get_return_args() {
        return $this->is_return_dashboard() ? array( 'return' => 'dashboard' ) : array();
    }

    /**
     * Whether the wizard was opened from the Listings tab (Pro's Bulk Upload).
     *
     * @return bool
     */
    private function is_from_listings() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing flag; no state change.
        foreach ( array( 'source', 'origin' ) as $key ) {
            if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) && 'listings' === sanitize_key( wp_unslash( $_GET[ $key ] ) ) ) {
                return true;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return false;
    }

    /**
     * Number of listings in the directory (cached for 5 minutes; any listing
     * change or import clears it).
     *
     * @return int
     */
    public function get_listing_count() {
        $count_query = static function () {
            global $wpdb;
            $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin-owned table name; cached by TURNKEYDIR_Cache.
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        };
        if ( class_exists( 'TURNKEYDIR_Cache' ) ) {
            return (int) TURNKEYDIR_Cache::remember( 'wizard_listing_count', $count_query, 300 );
        }
        return (int) call_user_func( $count_query );
    }

    /**
     * The setup sections (Google, Mapillary, Listings) with their state, for
     * the wizard toolbar, the welcome step and the dashboard Setup tab.
     *
     * Each entry: label, description, icon (dashicons class), state
     * (done|partial|todo|running|attention), summary, url (opens that
     * section with return=dashboard), action_label and state_label (the
     * section's own wording for its state, e.g. Google's "Reconnect needed";
     * '' = the standard wording for the state). Keyed by step slug; only
     * steps present in get_steps() are included.
     *
     * @return array
     */
    public function get_sections() {
        $steps    = $this->get_steps();
        $back     = array( 'return' => 'dashboard' );
        $sections = array();

        if ( in_array( 'google', $steps, true ) ) {
            $connected = false;
            $has_creds = false;
            $email     = '';
            $ended     = null;
            if ( class_exists( 'TURNKEYDIR_Google_OAuth' ) ) {
                $oauth     = new TURNKEYDIR_Google_OAuth();
                $connected = $oauth->is_connected();
                $has_creds = $oauth->has_credentials();
                $email     = $connected ? (string) $oauth->get_connected_email() : '';
                // Google ended the connection itself (e.g. the 7-day limit
                // for apps in "Testing"). Guarded: older OAuth classes lack it.
                if ( ! $connected && method_exists( $oauth, 'get_ended_connection' ) ) {
                    $ended = $oauth->get_ended_connection();
                }
            }
            $action_label = '';
            $state_label  = '';
            if ( $connected ) {
                $state   = 'done';
                $summary = '' !== $email
                    /* translators: %s: the connected Google account's email address */
                    ? sprintf( __( 'Connected as %s', 'turnkey-directories' ), $email )
                    : __( 'Connected', 'turnkey-directories' );
            } elseif ( is_array( $ended ) && ! empty( $ended ) ) {
                $state       = 'attention';
                $state_label = __( 'Reconnect needed', 'turnkey-directories' );
                $ended_time  = isset( $ended['time'] ) ? (int) $ended['time'] : 0;
                // wp_date(): the record holds a real Unix timestamp, so the
                // day matches the OAuth class's message, notice and email
                // (date_i18n() would read it as already shifted to local time).
                $summary     = $ended_time > 0
                    /* translators: %s: date Google ended the connection */
                    ? sprintf( __( 'Google ended the connection on %s.', 'turnkey-directories' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ), $ended_time ) )
                    : __( 'Google ended the connection.', 'turnkey-directories' );
                if ( ! empty( $ended['testing'] ) ) {
                    $summary .= ' ' . __( 'That is the 7-day limit Google sets for apps in "Testing" mode.', 'turnkey-directories' );
                }
                $action_label = __( 'Reconnect', 'turnkey-directories' );
            } elseif ( $has_creds ) {
                $state   = 'partial';
                $summary = __( 'Keys saved, account not connected yet', 'turnkey-directories' );
            } else {
                $state   = 'todo';
                $summary = __( 'Not connected', 'turnkey-directories' );
            }
            if ( '' === $action_label ) {
                $action_label = 'done' === $state ? __( 'Change', 'turnkey-directories' ) : __( 'Set up', 'turnkey-directories' );
            }
            // "Reconnect" opens the same Google step as the OAuth class's
            // get_reconnect_url(), keeping return=dashboard like every card.
            $sections['google'] = array(
                'label'        => __( 'Google', 'turnkey-directories' ),
                'description'  => __( 'Search Console and Analytics', 'turnkey-directories' ),
                'icon'         => 'dashicons-admin-links',
                'state'        => $state,
                'summary'      => $summary,
                'url'          => $this->get_step_url( 'google', $back ),
                'action_label' => $action_label,
                'state_label'  => $state_label,
            );
        }

        if ( in_array( 'mapillary', $steps, true ) ) {
            $has_token = function_exists( 'turnkeydir_get_secret' ) && '' !== (string) turnkeydir_get_secret( 'turnkeydir_mapillary_client_token', '' );
            $sections['mapillary'] = array(
                'label'        => __( 'Mapillary', 'turnkey-directories' ),
                'description'  => __( 'Free street-view photos for your listings', 'turnkey-directories' ),
                'icon'         => 'dashicons-camera',
                'state'        => $has_token ? 'done' : 'todo',
                'summary'      => $has_token ? __( 'Key saved', 'turnkey-directories' ) : __( 'No key yet', 'turnkey-directories' ),
                'url'          => $this->get_step_url( 'mapillary', $back ),
                'action_label' => $has_token ? __( 'Change', 'turnkey-directories' ) : __( 'Set up', 'turnkey-directories' ),
            );
        }

        if ( in_array( 'data-import', $steps, true ) ) {
            $count = $this->get_listing_count();
            $sections['data-import'] = array(
                'label'        => __( 'Listings', 'turnkey-directories' ),
                'description'  => __( 'Add the businesses in your directory', 'turnkey-directories' ),
                'icon'         => 'dashicons-database-import',
                'state'        => $count > 0 ? 'done' : 'todo',
                'summary'      => $count > 0
                    /* translators: %s: number of listings */
                    ? sprintf( _n( '%s listing', '%s listings', $count, 'turnkey-directories' ), number_format_i18n( $count ) )
                    : __( 'No listings yet', 'turnkey-directories' ),
                'url'          => $this->get_step_url( 'data-import', $back ),
                'action_label' => $count > 0 ? __( 'Add more', 'turnkey-directories' ) : __( 'Set up', 'turnkey-directories' ),
            );
        }

        /**
         * Filter: turnkeydir_wizard_sections — the setup sections and their
         * state (Pro: a running import or scrape, results ready to import).
         *
         * @param array $sections step slug => section (see get_sections()).
         */
        $sections = apply_filters( 'turnkeydir_wizard_sections', $sections );

        $states = array( 'done', 'partial', 'todo', 'running', 'attention' );
        $clean  = array();
        foreach ( (array) $sections as $slug => $section ) {
            $slug = sanitize_key( (string) $slug );
            if ( ! is_array( $section ) || ! in_array( $slug, $steps, true ) || in_array( $slug, array( 'welcome', 'complete' ), true ) || $this->is_substep( $slug ) ) {
                continue;
            }
            $section = wp_parse_args( $section, array(
                'label'        => $slug,
                'description'  => '',
                'icon'         => 'dashicons-admin-generic',
                'state'        => 'todo',
                'summary'      => '',
                'url'          => $this->get_step_url( $slug, $back ),
                'action_label' => __( 'Open', 'turnkey-directories' ),
                'state_label'  => '',
            ) );
            $clean[ $slug ] = array(
                'label'        => (string) $section['label'],
                'description'  => (string) $section['description'],
                'icon'         => sanitize_html_class( (string) $section['icon'], 'dashicons-admin-generic' ),
                'state'        => in_array( $section['state'], $states, true ) ? $section['state'] : 'todo',
                'summary'      => (string) $section['summary'],
                'url'          => (string) $section['url'],
                'action_label' => (string) $section['action_label'],
                'state_label'  => is_scalar( $section['state_label'] ) ? (string) $section['state_label'] : '',
            );
        }
        return $clean;
    }

    /**
     * Work still going that "Exit setup" asks about (Pro: a running import
     * or scrape, an uploaded file not imported yet).
     *
     * Each entry: id, label, optional detail, choices (keep and/or stop,
     * each mapped to its label), default (one of the choice keys) and
     * running (true when "keep" leaves a job running; defaults to true for
     * the ids 'import' and 'scrape'). Keyed by id.
     *
     * @param string $from The step the owner is leaving from.
     * @return array
     */
    public function get_activities( $from = '' ) {
        $from = sanitize_key( (string) $from );

        /**
         * Filter: turnkeydir_wizard_activities — work still going that the
         * "Exit setup" dialog asks about.
         *
         * @param array  $activities Activities (see get_activities()).
         * @param string $from       The step the owner is leaving from.
         */
        $raw = apply_filters( 'turnkeydir_wizard_activities', array(), $from );

        $clean = array();
        foreach ( (array) $raw as $key => $activity ) {
            if ( ! is_array( $activity ) ) {
                continue;
            }
            $id = sanitize_key( (string) ( isset( $activity['id'] ) && is_scalar( $activity['id'] ) ? $activity['id'] : $key ) );
            if ( '' === $id || isset( $clean[ $id ] ) ) {
                continue;
            }
            $choices = array();
            $given   = isset( $activity['choices'] ) && is_array( $activity['choices'] ) ? $activity['choices'] : array();
            foreach ( array( 'keep', 'stop' ) as $choice ) {
                if ( isset( $given[ $choice ] ) && is_scalar( $given[ $choice ] ) && '' !== (string) $given[ $choice ] ) {
                    $choices[ $choice ] = (string) $given[ $choice ];
                }
            }
            if ( empty( $choices ) ) {
                continue;
            }
            $default = isset( $activity['default'] ) && is_scalar( $activity['default'] ) ? sanitize_key( (string) $activity['default'] ) : '';
            if ( ! isset( $choices[ $default ] ) ) {
                $default = isset( $choices['keep'] ) ? 'keep' : 'stop';
            }
            $clean[ $id ] = array(
                'id'      => $id,
                'label'   => isset( $activity['label'] ) && is_scalar( $activity['label'] ) ? (string) $activity['label'] : $id,
                'detail'  => isset( $activity['detail'] ) && is_scalar( $activity['detail'] ) ? (string) $activity['detail'] : '',
                'choices' => $choices,
                'default' => $default,
                'running' => isset( $activity['running'] ) ? (bool) $activity['running'] : in_array( $id, array( 'import', 'scrape' ), true ),
            );
        }
        return $clean;
    }

    /**
     * Clear the setup progress only: the wizard starts again from the first
     * step. The Google connection, the Mapillary key, listings and scrape
     * results are all kept. Callable statically or on an instance.
     */
    public static function reset_progress() {
        delete_option( 'turnkeydir_wizard_completed' );
        delete_option( 'turnkeydir_wizard_step' );
        delete_option( 'turnkeydir_wizard_resume' );
        delete_option( 'turnkeydir_wizard_import_option' );
        delete_option( 'turnkeydir_current_column_mapping' );
    }

    /**
     * Add wizard page to admin menu
     */
    public function add_wizard_page() {
        $hook = add_submenu_page(
            '', // Hidden from menu (empty string; a NULL parent is deprecated)
            __( 'Setup Wizard', 'turnkey-directories' ),
            __( 'Setup Wizard', 'turnkey-directories' ),
            'manage_options',
            'turnkeydir-wizard',
            array( $this, 'render_wizard_page' )
        );
        // Hidden pages have no menu entry for core to derive the page <title>
        // from, which leaves the $title global null and triggers a PHP 8.1
        // strip_tags(null) deprecation in admin-header.php — set it ourselves.
        // load-{$hook} fires after admin_init, so handle_wizard_actions() has
        // already resolved the current step; naming the tab after the step
        // covers add-on spliced steps too (via 'turnkeydir_wizard_step_titles').
        if ( $hook ) {
            add_action( 'load-' . $hook, function () {
                global $title;
                if ( empty( $title ) ) {
                    $step_title = $this->get_step_title( $this->get_current_step() );
                    $title      = '' !== $step_title ? $step_title : __( 'Setup Wizard', 'turnkey-directories' );
                }
            } );
            // Never cached: a stale copy (or the Back button) must not show
            // an old step or a frozen "Uploading…" state.
            add_action( 'load-' . $hook, 'turnkeydir_admin_send_nocache' );
        }
    }

    /**
     * Enqueue wizard-specific assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_wizard_assets( $hook ) {
        // Only load on wizard page
        if ( 'admin_page_turnkeydir-wizard' !== $hook ) {
            return;
        }

        // Enqueue wizard CSS (versioned by plugin version + file time, so a
        // rebuilt file is never served stale).
        wp_enqueue_style(
            'turnkeydir-wizard',
            TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard.css',
            array(),
            turnkeydir_asset_version( 'admin/css/turnkeydir-wizard.css' )
        );

        // Enqueue wizard animations
        wp_enqueue_style(
            'turnkeydir-wizard-animations',
            TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard-animations.css',
            array( 'turnkeydir-wizard' ),
            turnkeydir_asset_version( 'admin/css/turnkeydir-wizard-animations.css' )
        );

        // Enqueue wizard JS
        wp_enqueue_script(
            'turnkeydir-wizard',
            TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-wizard.js',
            array( 'jquery' ),
            turnkeydir_asset_version( 'admin/js/turnkeydir-wizard.js' ),
            true
        );

        // Localize script with wizard parameters. Behaviour in the script is
        // keyed by step slug ('slug', 'steps'); the step numbers stay for
        // add-ons that read them. 'nonce' is also used by the Pro add-on.
        $slug = $this->get_current_slug();
        wp_localize_script( 'turnkeydir-wizard', 'turnkeydir_wizard_params', array(
            'nonce'            => wp_create_nonce( 'turnkeydir_wizard_nonce' ),
            'step_nonce'       => wp_create_nonce( 'turnkeydir_wizard_step' ),
            'leave_nonce'      => wp_create_nonce( 'turnkeydir_wizard_leave' ),
            'ajaxurl'          => admin_url( 'admin-ajax.php' ),
            'step'             => $this->get_current_step(),
            'total_steps'      => $this->get_total_steps(),
            'slug'             => $slug,
            'steps'            => $this->get_steps(),
            'substeps'         => $this->get_substeps(),
            'next_url'         => $this->next_url(),
            'prev_url'         => $this->prev_url(),
            'exit_url'         => $this->leave_url(),
            'activities'       => array_values( $this->get_activities( $slug ) ),
            'return_dashboard' => $this->is_return_dashboard(),
            'strings'          => array(
                'saving'       => __( 'Saving...', 'turnkey-directories' ),
                'error'        => __( 'An error occurred.', 'turnkey-directories' ),
                'confirm_skip' => __( 'Are you sure you want to skip the setup wizard?', 'turnkey-directories' ),
                'checking'     => __( 'Checking…', 'turnkey-directories' ),
                /* translators: %s: what is still running, e.g. "Uploading your file" */
                'busy_named'   => __( 'Still working: %s. If you leave now, it may still finish. You can undo it from the dashboard.', 'turnkey-directories' ),
                'busy'         => __( 'Something is still working. If you leave now, it may still finish. You can undo it from the dashboard.', 'turnkey-directories' ),
            ),
        ) );
    }

    /**
     * Handle wizard actions (skip, complete, etc.) and resolve the step to
     * show.
     *
     * The step comes from section=<slug> (preferred) or step=N (older links).
     * Viewing a step is harmless, so any link renders; only a link carrying a
     * valid step nonce saves the resume point (and marks the wizard complete
     * on the 'complete' step). Old bookmarks and emailed links therefore
     * never fail with "the link you followed has expired".
     */
    public function handle_wizard_actions() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if ( ! isset( $_GET['page'] ) || 'turnkeydir-wizard' !== $_GET['page'] ) {
            return;
        }

        // Every branch below reads or mutates wizard state; the wizard page
        // itself is registered with this same capability (add_wizard_page),
        // but admin_init fires before core's own page-capability check.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'turnkey-directories' ) );
        }

        $owner = $this->owner();

        // return=dashboard: opened from the dashboard's Setup tab (or another
        // dashboard deep link); Next/Save lead back there.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing flag; no state change.
        $owner->return_dashboard = isset( $_GET['return'] ) && is_scalar( $_GET['return'] ) && 'dashboard' === sanitize_key( wp_unslash( $_GET['return'] ) );

        // No-JS / dead-JS fallback for the Google credentials form. The
        // primary path is the inline AJAX handler on the wizard page; this
        // native POST guarantees the save still works when that script does
        // not run for any reason (instead of the browser doing a useless
        // bare reload). Result is carried in a transient and rendered by
        // wizard-google.php after the redirect.
        if ( isset( $_POST['turnkeydir_google_creds_fallback'] ) ) {
            check_admin_referer( 'turnkeydir_wizard_google_creds' );

            $client_id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
            $client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

            // The form renders the secret field empty once a value is stored
            // (the decrypted secret is never sent to the browser); a blank
            // submission with the saved-marker set means "keep the stored
            // secret", so substitute it for validation + the read-back check.
            if ( '' === $client_secret && isset( $_POST['client_secret_saved'] ) && '' !== sanitize_text_field( wp_unslash( $_POST['client_secret_saved'] ) ) ) {
                $client_secret = turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
            }

            $result = $this->save_google_credentials( $client_id, $client_secret );
            if ( is_wp_error( $result ) ) {
                set_transient( 'turnkeydir_google_creds_notice', array(
                    'type'    => 'error',
                    'message' => $result->get_error_message(),
                ), 120 );
            } else {
                set_transient( 'turnkeydir_google_creds_notice', array(
                    'type'    => 'success',
                    'message' => __( 'Credentials saved. Now click "Connect Google Account" below — the Google authorization window opens from that button.', 'turnkey-directories' ),
                ), 120 );
            }

            // Back to the Google step (nonced, keeping return=dashboard).
            wp_safe_redirect( $this->get_step_url( 'google', $this->get_return_args() ) );
            exit;
        }

        // Handle skip action
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
        if ( isset( $_GET['skip'] ) && '1' === $_GET['skip'] ) {
            check_admin_referer( 'turnkeydir_skip_wizard' );
            update_option( 'turnkeydir_wizard_completed', true );
            wp_safe_redirect( admin_url( 'admin.php?page=turnkeydir-dashboard' ) );
            exit;
        }

        // Resolve the step: section=<slug> first, then step=N.
        $steps = $this->get_steps();
        $slug  = '';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing which step to display; the nonce is checked below before anything is saved.
        $has_section = isset( $_GET['section'] ) && is_scalar( $_GET['section'] );
        $has_step    = isset( $_GET['step'] ) && is_scalar( $_GET['step'] );
        if ( $has_section ) {
            $slug = sanitize_key( wp_unslash( $_GET['section'] ) );
            if ( ! in_array( $slug, $steps, true ) ) {
                // A sub-step whose add-on is gone opens its parent section.
                $map  = $this->get_substeps();
                $slug = ( isset( $map[ $slug ] ) && in_array( $map[ $slug ], $steps, true ) ) ? $map[ $slug ] : '';
            }
        } elseif ( $has_step ) {
            // Clamp to the valid step range (a stale bookmark or a stored step
            // from a layout with more steps resumes at the last step, not step 1).
            $number = min( max( 1, absint( wp_unslash( $_GET['step'] ) ) ), $this->get_total_steps() );
            $slug   = $steps[ $number ];
        }
        $nonce = isset( $_GET['_wpnonce'] ) && is_scalar( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( '' === $slug ) {
            $slug = reset( $steps );
        }

        $owner->current_slug = $slug;
        $owner->current_step = $this->get_step_number( $slug );

        // Only a nonced step link saves anything. Without (or with an
        // expired) nonce the step simply renders. A Bulk Upload started from
        // the Listings tab (source/origin=listings) borrows the mapping step
        // and leaves the setup progress alone.
        if ( ( $has_section || $has_step ) && '' !== $nonce && ! $this->is_from_listings() && wp_verify_nonce( $nonce, 'turnkeydir_wizard_step' ) ) {
            if ( 'complete' === $slug ) {
                // Reaching the finish screen completes the setup. The resume
                // point is left as it was ('complete' is never saved).
                update_option( 'turnkeydir_wizard_completed', true );
            } elseif ( reset( $steps ) !== $slug ) {
                // (The welcome step is the hub: opening it keeps the resume
                // point, so its "Continue where you left off" still works.)
                // Save the section (a sub-step saves its parent, so "Continue
                // setup" never lands on an empty mapping page).
                $section = $this->get_section_of( $slug );
                update_option( 'turnkeydir_wizard_resume', $section, false );
                // Kept for older code that reads the step number.
                update_option( 'turnkeydir_wizard_step', $this->get_step_number( $section ) );
            }
        }
    }

    /**
     * Render wizard page
     */
    public function render_wizard_page() {
        // Variables the step partials (and the toolbar) use. Access is
        // allowed even after completion, for manual re-runs.
        $wizard       = $this->owner();
        $current_step = $wizard->get_current_step();
        $current_slug = $wizard->get_current_slug();

        // The Google sign-in popup lands on this page too (popup=1) and
        // closes itself; it gets no toolbar.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag; no state change.
        $is_popup = isset( $_GET['popup'] ) && '1' === $_GET['popup'];

        // The Google step proves the connection with is_connected_verified(),
        // which is what notices (and records) a connection Google ended. Run
        // it before the toolbar so the toolbar's Google pill shows the same
        // state as the step; wizard-google.php reuses $google_verified, so
        // there is still at most one token request.
        $google_verified = null;
        if ( 'google' === $current_slug && class_exists( 'TURNKEYDIR_Google_OAuth' ) ) {
            $google_verified = ( new TURNKEYDIR_Google_OAuth() )->is_connected_verified();
        }

        if ( ! $is_popup ) {
            include TURNKEYDIR_PLUGIN_DIR . 'admin/partials/wizard-toolbar.php';
        }

        // Add-on-provided steps render through their action hook, not a
        // bundled partial (the Pro CSV importer renders its column-mapping
        // step this way). The toolbar above is already printed.
        if ( 'column-mapping' === $current_slug ) {
            do_action( 'turnkeydir_wizard_column_mapping_step' );
            return;
        }

        $template_file = TURNKEYDIR_PLUGIN_DIR . 'admin/partials/wizard-' . $current_slug . '.php';

        if ( file_exists( $template_file ) ) {
            include $template_file;
        } else {
            echo '<div class="wrap"><h1>' . esc_html__( 'Installation Wizard', 'turnkey-directories' ) . '</h1>';
            echo '<p>' . esc_html__( 'Wizard template not found.', 'turnkey-directories' ) . '</p></div>';
        }
    }

    /**
     * Get template name for step
     *
     * @param int $step Step number
     * @return string Template name
     */
    public function get_step_template( $step ) {
        $steps = $this->get_steps();
        return isset( $steps[ $step ] ) ? $steps[ $step ] : 'welcome';
    }

    /**
     * AJAX handler for saving wizard step
     */
    public function ajax_save_step() {
        check_ajax_referer( 'turnkeydir_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $step = isset( $_POST['step'] ) ? absint( wp_unslash( $_POST['step'] ) ) : 0;
        // Unslash the whole array here; sanitize_step_data() below recursively
        // sanitizes every key (sanitize_key) and value (sanitize_text_field)
        // before anything is stored.
        $data = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- recursively sanitized in sanitize_step_data() below before use.

        if ( $step < 1 || $step > $this->get_total_steps() ) {
            wp_send_json_error( __( 'Invalid step number.', 'turnkey-directories' ) );
            return;
        }

        // Process step data
        $result = $this->process_step_data( $step, $data );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
            return;
        }

        // Update step progress
        update_option( 'turnkeydir_wizard_step', $step );

        // If last step, mark wizard as completed
        if ( $step >= $this->get_total_steps() ) {
            update_option( 'turnkeydir_wizard_completed', true );
        }

        // Where the page goes next: the next step (sub-steps skipped), or
        // the dashboard's Setup tab when the step was opened from there.
        $return = isset( $_POST['return'] ) && is_scalar( $_POST['return'] ) && 'dashboard' === sanitize_key( wp_unslash( $_POST['return'] ) );
        if ( $return ) {
            $next_url = $this->get_dashboard_url();
        } else {
            $next_slug = $this->get_next_slug( $this->get_step_template( $step ) );
            $next_url  = '' !== $next_slug ? $this->get_step_url( $next_slug ) : $this->get_dashboard_url();
        }

        wp_send_json_success( array(
            'message'   => __( 'Step saved successfully.', 'turnkey-directories' ),
            'next_step' => $step < $this->get_total_steps() ? $step + 1 : $step,
            'next_url'  => $next_url,
        ) );
    }

    /**
     * AJAX: the work still going, for the "Exit setup" dialog (it asks right
     * before opening, so the list is never stale).
     */
    public function ajax_activities() {
        check_ajax_referer( 'turnkeydir_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ), 403 );
        }

        $from = isset( $_POST['from'] ) && is_scalar( $_POST['from'] ) ? sanitize_key( wp_unslash( $_POST['from'] ) ) : '';
        if ( ! in_array( $from, $this->get_steps(), true ) ) {
            $from = '';
        }

        wp_send_json_success( array(
            'activities' => array_values( $this->get_activities( $from ) ),
        ) );
    }

    /**
     * admin-post: leave the wizard ("Exit setup").
     *
     * The dialog posts one choice per activity; the plain link (no
     * JavaScript) is a GET that applies each activity's default: a running
     * import or scrape keeps going, an uploaded file not imported yet is
     * removed. Only choices the server-side activity offers are accepted.
     */
    public function handle_leave() {
        check_admin_referer( 'turnkeydir_wizard_leave' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'turnkey-directories' ), '', array( 'response' => 403 ) );
        }

        $steps = $this->get_steps();
        $from  = $this->leave_request_key( 'from' );
        if ( ! in_array( $from, $steps, true ) ) {
            $from = '';
        }
        $to = $this->leave_request_key( 'to' );
        if ( 'dashboard' !== $to && ! in_array( $to, $steps, true ) ) {
            $to = 'dashboard';
        }

        // Unslashed here; each value is sanitize_key()'d and matched against
        // the activity's own choices below.
        $posted = isset( $_POST['activity'] ) && is_array( $_POST['activity'] ) ? wp_unslash( $_POST['activity'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitize_key()'d below.

        $decisions    = array();
        $kept_running = false;
        foreach ( $this->get_activities( $from ) as $id => $activity ) {
            $choice = isset( $posted[ $id ] ) && is_scalar( $posted[ $id ] ) ? sanitize_key( (string) $posted[ $id ] ) : '';
            if ( ! isset( $activity['choices'][ $choice ] ) ) {
                $choice = $activity['default'];
            }
            $decisions[ $id ] = $choice;
            if ( 'keep' === $choice && ! empty( $activity['running'] ) ) {
                $kept_running = true;
            }
        }

        /**
         * Action: turnkeydir_wizard_leave — the owner left the setup wizard.
         * Add-ons keep or stop their work as decided.
         *
         * @param array  $decisions activity id => 'keep' | 'stop'.
         * @param string $from      The step left from ('' if unknown).
         * @param string $to        'dashboard' or a step slug.
         */
        do_action( 'turnkeydir_wizard_leave', $decisions, $from, $to );

        if ( 'dashboard' !== $to ) {
            wp_safe_redirect( $this->get_step_url( $to ) );
            exit;
        }

        // A job left running is followed on the Listings tab; so is a Bulk
        // Upload started there. Everything else returns to the Setup tab.
        $tab = ( $kept_running || 'listings' === $this->leave_request_key( 'source' ) ) ? 'listings' : 'setup-wizard';

        /**
         * Filter: turnkeydir_wizard_exit_url — where "Exit setup" lands.
         *
         * @param string $url       Dashboard URL.
         * @param array  $decisions activity id => 'keep' | 'stop'.
         * @param string $from      The step left from.
         */
        $url = apply_filters( 'turnkeydir_wizard_exit_url', admin_url( 'admin.php?page=turnkeydir-dashboard&tab=' . $tab ), $decisions, $from );

        wp_safe_redirect( $url ? $url : admin_url( 'admin.php?page=turnkeydir-dashboard' ) );
        exit;
    }

    /**
     * A key-type field of the leave request (POST from the dialog, GET from
     * the plain link). The caller has checked the nonce.
     *
     * @param string $name Field name.
     * @return string
     */
    private function leave_request_key( $name ) {
        // phpcs:disable WordPress.Security.NonceVerification -- verified by check_admin_referer() in handle_leave().
        if ( isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ) {
            return sanitize_key( wp_unslash( $_POST[ $name ] ) );
        }
        if ( isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ) {
            return sanitize_key( wp_unslash( $_GET[ $name ] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification
        return '';
    }

    /**
     * Process step data
     *
     * @param int   $step Step number
     * @param array $data Step data
     * @return bool|WP_Error
     */
    private function process_step_data( $step, $data ) {
        // Sanitize data array
        $data = $this->sanitize_step_data( $data );

        // Steps are keyed by slug (the numbering shifts when add-ons insert
        // their own steps via the 'turnkeydir_wizard_steps' filter).
        $steps = $this->get_steps();
        $slug  = isset( $steps[ $step ] ) ? $steps[ $step ] : '';

        switch ( $slug ) {
            case 'google': // Google Integration
                // Handled by TURNKEYDIR_Google_OAuth class
                break;

            case 'mapillary': // Mapillary Setup
                if ( isset( $data['mapillary_api_key'] ) && ! empty( $data['mapillary_api_key'] ) ) {
                    $api_key = sanitize_text_field( $data['mapillary_api_key'] );

                    // Validate format
                    if ( strpos( $api_key, 'MLY|' ) !== 0 ) {
                        return new WP_Error( 'invalid_key', __( 'Invalid Mapillary API key format. Key should start with "MLY|".', 'turnkey-directories' ) );
                    }

                    turnkeydir_set_secret( 'turnkeydir_mapillary_client_token', $api_key );
                    update_option( 'turnkeydir_mapillary_enable', 1 );
                }
                break;

            case 'complete': // Complete
                // Trigger sitemap generation
                if ( class_exists( 'TURNKEYDIR_Sitemap' ) ) {
                    TURNKEYDIR_Sitemap::generate_sitemap();
                }
                break;
        }

        return true;
    }

    /**
     * Sanitize step data array
     *
     * @param array $data Raw data
     * @return array Sanitized data
     */
    private function sanitize_step_data( $data ) {
        if ( ! is_array( $data ) ) {
            return array();
        }

        $sanitized = array();
        foreach ( $data as $key => $value ) {
            $key = sanitize_key( $key );
            if ( is_array( $value ) ) {
                $sanitized[ $key ] = $this->sanitize_step_data( $value );
            } else {
                $sanitized[ $key ] = sanitize_text_field( $value );
            }
        }

        return $sanitized;
    }

    /**
     * Validate + persist the Google OAuth client credentials, with a
     * READ-BACK VERIFICATION so a silently failing write (e.g. the secrets
     * encryption layer rejecting the value) is reported as an error instead
     * of claiming success and reloading into the same empty form — the §14
     * "save just reloads the page" lockout.
     *
     * Shared by the AJAX handler and the no-JS POST fallback.
     *
     * @param string $client_id     Raw client id (sanitized here).
     * @param string $client_secret Raw client secret (sanitized here).
     * @return true|WP_Error
     */
    private function save_google_credentials( $client_id, $client_secret ) {
        // Don't allow if credentials are in wp-config.php
        if ( defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' ) || defined( 'TURNKEYDIR_GOOGLE_CLIENT_SECRET' ) ) {
            return new WP_Error( 'turnkeydir_creds_locked', __( 'Credentials are set in wp-config.php and cannot be changed here.', 'turnkey-directories' ) );
        }

        $client_id     = sanitize_text_field( $client_id );
        $client_secret = sanitize_text_field( $client_secret );

        if ( empty( $client_id ) || empty( $client_secret ) ) {
            return new WP_Error( 'turnkeydir_creds_missing', __( 'Both Client ID and Client Secret are required.', 'turnkey-directories' ) );
        }

        // Google OAuth Client IDs end with this suffix; it is a format check, nothing is loaded from the host.
        if ( strpos( $client_id, '.apps.googleusercontent.com' ) === false ) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Client ID format check.
            return new WP_Error( 'turnkeydir_creds_format', __( 'Invalid Client ID format. It should end with .apps.googleusercontent.com', 'turnkey-directories' ) ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Client ID format message.
        }

        // Detect a credential change BEFORE saving: tokens issued under the
        // old OAuth client are invalid for the new one, but they keep
        // is_connected() true, which hides the authorize button after the
        // reload (stale-connected lockout).
        $old_client_id       = get_option( 'turnkeydir_google_client_id', '' );
        $old_client_secret   = turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
        $credentials_changed = ( $old_client_id !== $client_id ) || ( $old_client_secret !== $client_secret );

        // Client ID is not a secret (visible in OAuth redirect URLs).
        update_option( 'turnkeydir_google_client_id', $client_id );
        // Client secret is encrypted at rest.
        turnkeydir_set_secret( 'turnkeydir_google_client_secret', $client_secret );

        // Read back through the SAME paths the wizard page uses, so a broken
        // write surfaces here, with a message naming the failing layer.
        $id_back  = get_option( 'turnkeydir_google_client_id', '' );
        $sec_back = turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
        if ( $id_back !== $client_id || $sec_back !== $client_secret ) {
            $failed = array();
            if ( $id_back !== $client_id ) {
                $failed[] = 'client_id (options table)';
            }
            if ( $sec_back !== $client_secret ) {
                $failed[] = 'client_secret (secrets/encryption layer)';
            }
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[TurnkeyDir wizard] credential save FAILED verification: ' . implode( ', ', $failed ) . ' — wrote id len ' . strlen( $client_id ) . '/read ' . strlen( $id_back ) . ', wrote secret len ' . strlen( $client_secret ) . '/read ' . strlen( $sec_back ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
            }
            return new WP_Error(
                'turnkeydir_creds_not_stored',
                sprintf(
                    /* translators: %s: the storage layer(s) that failed */
                    __( 'The credentials could not be stored (%s). Check wp-content/debug.log and report this — the save is NOT working on this site.', 'turnkey-directories' ),
                    implode( ', ', $failed )
                )
            );
        }

        if ( $credentials_changed ) {
            // Clear the old client's tokens plus the downstream Google state
            // (GSC site / GA4 property selections) so the wizard reloads into
            // the authorize step instead of a dead "connected" state.
            $oauth = new TURNKEYDIR_Google_OAuth();
            $oauth->disconnect();
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( '[TurnkeyDir wizard] credentials saved + verified (id len ' . strlen( $client_id ) . ', secret len ' . strlen( $client_secret ) . ', changed=' . ( $credentials_changed ? 'yes' : 'no' ) . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
        }

        return true;
    }

    /**
     * AJAX handler for saving Google OAuth credentials
     */
    public function ajax_save_google_credentials() {
        check_ajax_referer( 'turnkeydir_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        $client_id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
        $client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

        // The form renders the secret field empty once a value is stored (the
        // decrypted secret is never sent to the browser); a blank submission
        // with the saved-marker set means "keep the stored secret", so
        // substitute it for validation + the read-back check.
        if ( '' === $client_secret && isset( $_POST['client_secret_saved'] ) && '' !== sanitize_text_field( wp_unslash( $_POST['client_secret_saved'] ) ) ) {
            $client_secret = turnkeydir_get_secret( 'turnkeydir_google_client_secret', '' );
        }

        $result = $this->save_google_credentials( $client_id, $client_secret );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
            return;
        }

        wp_send_json_success( array(
            'message' => __( 'Credentials saved successfully!', 'turnkey-directories' ),
        ) );
    }

    /**
     * AJAX handler for clearing Google OAuth credentials
     */
    public function ajax_clear_google_credentials() {
        check_ajax_referer( 'turnkeydir_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'turnkey-directories' ) );
            return;
        }

        // Don't allow if credentials are in wp-config.php
        if ( defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' ) || defined( 'TURNKEYDIR_GOOGLE_CLIENT_SECRET' ) ) {
            wp_send_json_error( __( 'Credentials are set in wp-config.php and cannot be cleared here.', 'turnkey-directories' ) );
            return;
        }

        // Clear all Google-related data: credentials here, tokens + the
        // downstream GSC/GA4 selections via disconnect() (one canonical list).
        delete_option( 'turnkeydir_google_client_id' );
        delete_option( 'turnkeydir_google_client_secret' );
        $oauth = new TURNKEYDIR_Google_OAuth();
        $oauth->disconnect();

        wp_send_json_success( array(
            'message' => __( 'All Google credentials cleared successfully.', 'turnkey-directories' ),
        ) );
    }

    /**
     * Get wizard progress percentage
     *
     * @param int|null $step Step number; defaults to the live current step.
     * @return int Progress percentage
     */
    public function get_progress( $step = null ) {
        if ( null === $step ) {
            // The step resolved by handle_wizard_actions() on the shared
            // instance (copies made with `new` read it from there too).
            $step = $this->get_current_step();
        }
        $step = min( max( 1, absint( $step ) ), $this->get_total_steps() );
        return (int) round( ( $step / $this->get_total_steps() ) * 100 );
    }

    /**
     * Get step title
     *
     * @param int $step Step number
     * @return string Step title
     */
    public function get_step_title( $step ) {
        if ( empty( $this->step_titles ) ) {
            // Built here (lazily) rather than in the constructor — see the
            // constructor note: translating at bootstrap time (before 'init')
            // fires WP 6.7's _load_textdomain_just_in_time notice. This getter
            // is only ever called while rendering the wizard page (after init).
            // Keyed by step SLUG; add-ons label their own steps via the
            // 'turnkeydir_wizard_step_titles' filter. These are the page headings
            // the wizard partials render, so they read as full titles.
            $this->step_titles = apply_filters( 'turnkeydir_wizard_step_titles', array(
                'welcome'     => __( 'Welcome to TurnKey Directories', 'turnkey-directories' ),
                'google'      => __( 'Google Integration', 'turnkey-directories' ),
                'mapillary'   => __( 'Mapillary Setup', 'turnkey-directories' ),
                'data-import' => __( 'Add Your Listings', 'turnkey-directories' ),
                'complete'    => __( 'Setup Complete!', 'turnkey-directories' ),
            ) );
        }
        $slug = $this->get_step_template( $step );
        return isset( $this->step_titles[ $slug ] ) ? $this->step_titles[ $slug ] : '';
    }



    /**
     * Reset wizard to start
     * Clears ALL wizard data including credentials, connections, and progress
     *
     * @deprecated 3.1.4 Deletes the Google connection and (through
     *             turnkeydir_wizard_scrape_reset) paid scrape results. The
     *             dashboard's "Run full setup again" uses reset_progress(),
     *             which keeps them. Kept for code that still calls it.
     */
    public static function reset_wizard() {
        // Clear wizard progress
        delete_option( 'turnkeydir_wizard_completed' );
        delete_option( 'turnkeydir_wizard_step' );
        delete_option( 'turnkeydir_wizard_resume' );
        delete_option( 'turnkeydir_wizard_import_option' );
        delete_option( 'turnkeydir_current_column_mapping' );
        
        // Clear Google OAuth data (unless set in wp-config.php)
        if ( ! defined( 'TURNKEYDIR_GOOGLE_CLIENT_ID' ) && ! defined( 'TURNKEYDIR_GOOGLE_CLIENT_SECRET' ) ) {
            delete_option( 'turnkeydir_google_client_id' );
            delete_option( 'turnkeydir_google_client_secret' );
        }
        delete_option( 'turnkeydir_google_access_token' );
        delete_option( 'turnkeydir_google_refresh_token' );
        delete_option( 'turnkeydir_google_token_expires' );
        delete_option( 'turnkeydir_google_user_email' );
        delete_option( 'turnkeydir_google_connected_at' );
        delete_option( 'turnkeydir_google_last_error' );
        
        // Clear any pending scrape job (Pro owns the option; no-op in Free).
        do_action( 'turnkeydir_wizard_scrape_reset' );
        // Don't clear the scrape API key - user might want to keep it

        // Clear Mapillary data
        // Don't clear API key - user might want to keep it
    }
}

// Note: Wizard is initialized in TURNKEYDIR_Core, not here to avoid duplicate initialization
