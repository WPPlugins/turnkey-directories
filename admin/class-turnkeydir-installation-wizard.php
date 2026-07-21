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
     * Current step
     * @var int
     */
    private $current_step = 0;

    /**
     * Resolved step list (lazy cache; built on first get_steps() call).
     * @var array|null
     */
    private $steps = null;

    /**
     * Step titles
     * @var array
     */
    private $step_titles = array();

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
     * Initialize the wizard
     */
    public function __construct() {
        // Step titles are built lazily in get_step_title() rather than here.
        // This class is instantiated during plugin bootstrap (TURNKEYDIR_Core::run(),
        // before the 'init' hook); calling __() that early triggers WP 6.7's
        // "_load_textdomain_just_in_time was called incorrectly" notice. The
        // titles are only needed when the wizard page renders (admin context,
        // well after init), so deferring the translation costs nothing.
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
                    $step_title = $this->get_step_title( $this->current_step ? $this->current_step : 1 );
                    $title      = '' !== $step_title ? $step_title : __( 'Setup Wizard', 'turnkey-directories' );
                }
            } );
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

        // Enqueue wizard CSS
        wp_enqueue_style(
            'turnkeydir-wizard',
            TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard.css',
            array(),
            TURNKEYDIR_VERSION
        );

        // Enqueue wizard animations
        wp_enqueue_style(
            'turnkeydir-wizard-animations',
            TURNKEYDIR_PLUGIN_URL . 'admin/css/turnkeydir-wizard-animations.css',
            array( 'turnkeydir-wizard' ),
            TURNKEYDIR_VERSION
        );

        // Enqueue wizard JS
        wp_enqueue_script(
            'turnkeydir-wizard',
            TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-wizard.js',
            array( 'jquery' ),
            TURNKEYDIR_VERSION,
            true
        );

        // Localize script with wizard parameters
        wp_localize_script( 'turnkeydir-wizard', 'turnkeydir_wizard_params', array(
            'nonce'       => wp_create_nonce( 'turnkeydir_wizard_nonce' ),
            'step_nonce'  => wp_create_nonce( 'turnkeydir_wizard_step' ),
            'ajaxurl'     => admin_url( 'admin-ajax.php' ),
            'step'        => $this->current_step,
            'total_steps' => $this->get_total_steps(),
            'strings'     => array(
                'saving'      => __( 'Saving...', 'turnkey-directories' ),
                'error'       => __( 'An error occurred.', 'turnkey-directories' ),
                'confirm_skip' => __( 'Are you sure you want to skip the setup wizard?', 'turnkey-directories' ),
            ),
        ) );
    }

    /**
     * Handle wizard actions (skip, complete, etc.)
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

            // The redirect target is a step-navigation URL, which requires
            // the step nonce below (add_query_arg keeps the header free of
            // the HTML entities wp_nonce_url() would introduce).
            wp_safe_redirect( add_query_arg( '_wpnonce', wp_create_nonce( 'turnkeydir_wizard_step' ), admin_url( 'admin.php?page=turnkeydir-wizard&step=2' ) ) );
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

        // Step navigation renders the requested step AND persists it as the
        // resume point, so the request must carry the step nonce — attached
        // by wp_nonce_url() on every step link and by the localized
        // step_nonce in turnkeydir-wizard.js.
        if ( isset( $_GET['step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified by check_admin_referer() on the next line.
            check_admin_referer( 'turnkeydir_wizard_step' );

            // Clamp to the valid step range (a stale bookmark or a stored step
            // from a layout with more steps resumes at the last step, not step 1).
            $this->current_step = min( max( 1, absint( $_GET['step'] ) ), $this->get_total_steps() );

            // Save current step
            update_option( 'turnkeydir_wizard_step', $this->current_step );
        } else {
            $this->current_step = 1;
        }
    }

    /**
     * Render wizard page
     */
    public function render_wizard_page() {
        // Get current step (access is allowed even after completion, for manual re-runs)
        $step = $this->current_step ? $this->current_step : 1;

        // Include wizard template based on step
        $steps         = $this->get_steps();
        $template_name = isset( $steps[ $step ] ) ? $steps[ $step ] : 'welcome';

        // Add-on-provided steps render through their action hook, not a
        // bundled partial (the Pro CSV importer renders its column-mapping
        // step this way).
        if ( 'column-mapping' === $template_name ) {
            do_action( 'turnkeydir_wizard_column_mapping_step' );
            return;
        }

        $template_file = TURNKEYDIR_PLUGIN_DIR . 'admin/partials/wizard-' . $template_name . '.php';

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

        wp_send_json_success( array(
            'message'   => __( 'Step saved successfully.', 'turnkey-directories' ),
            'next_step' => $step < $this->get_total_steps() ? $step + 1 : $step,
        ) );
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

        if ( strpos( $client_id, '.apps.googleusercontent.com' ) === false ) {
            return new WP_Error( 'turnkeydir_creds_format', __( 'Invalid Client ID format. It should end with .apps.googleusercontent.com', 'turnkey-directories' ) );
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
            // The wizard partials instantiate their own instance, so when the
            // admin_init handler has not populated $current_step here, the
            // live step comes straight from the (already nonce-checked and
            // clamped-below) request.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; sanitized/validated at use; no state change.
            $step = $this->current_step ? $this->current_step : ( isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1 );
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
     * Check if step is completed
     *
     * @param int $step Step number
     * @return bool
     */
    public function is_step_completed( $step ) {
        $current_step = get_option( 'turnkeydir_wizard_step', 0 );
        return $current_step > $step;
    }

    /**
     * Check if wizard is completed
     *
     * @return bool
     */
    public static function is_wizard_completed() {
        return (bool) get_option( 'turnkeydir_wizard_completed', false );
    }

    /**
     * Reset wizard to start
     * Clears ALL wizard data including credentials, connections, and progress
     */
    public static function reset_wizard() {
        // Clear wizard progress
        delete_option( 'turnkeydir_wizard_completed' );
        delete_option( 'turnkeydir_wizard_step' );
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
