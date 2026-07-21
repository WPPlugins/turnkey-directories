<?php

/**
 * Lightweight queued admin-notice helper.
 *
 * Why this exists (audit Section 10, PR-12):
 *   The audit asked for a "backup recommendation shown before
 *   running migrations" plus dismissible post-migration confirmation.
 *   WordPress's native `add_settings_error` / `admin_notices` hook
 *   only carries notices for the current request; we need notices
 *   that survive the page-load on which the migration completes
 *   (since the user typically lands on the wp-admin/plugins.php page
 *   after activating an updated plugin). Storing notices in a
 *   transient with a per-user dismiss flag bridges that gap.
 *
 * Public surface:
 *   - `TURNKEYDIR_Admin_Notice::queue($id, $message, $type = 'warning', $dismissible = true)`
 *     queues a notice that fires until dismissed.
 *   - `TURNKEYDIR_Admin_Notice::dismiss($id, $user_id = null)` — dismisses
 *     a notice for the given user (defaults to current).
 *   - `TURNKEYDIR_Admin_Notice::clear($id)` — drops a queued notice for
 *     everyone (e.g. once the migration completes successfully and
 *     the warning is no longer applicable).
 *
 * Used by:
 *   - PR-12: pre-migration backup banner before any destructive
 *     `TURNKEYDIR_Migrator::has_destructive_pending()` operation.
 *
 * @since 2.4.0
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Admin_Notice {

    /** Wp_options key holding the queued-notice array. */
    const QUEUE_OPTION = 'turnkeydir_admin_notice_queue';

    /** Per-user-meta key prefix for "I've dismissed this notice id". */
    const DISMISS_META_KEY_PREFIX = 'turnkeydir_admin_notice_dismissed_';

    /** AJAX action used by the inline JS dismiss button. */
    const DISMISS_AJAX_ACTION = 'turnkeydir_admin_notice_dismiss';

    public static function init() {
        add_action('admin_notices', array(__CLASS__, 'render_queued'));
        add_action('wp_ajax_' . self::DISMISS_AJAX_ACTION, array(__CLASS__, 'ajax_dismiss'));
    }

    // ─── Queue mutators ────────────────────────────────────────────────

    /**
     * Queue a notice. Idempotent — re-queueing an existing id replaces
     * its message but does NOT reset users' dismiss state, so a
     * notice that says "click here to back up" doesn't re-pop after
     * each page navigation.
     *
     * @param string $id          Stable identifier (`turnkeydir_pre_migrate_v2_5`).
     * @param string $message     HTML, will be wp_kses_post-filtered.
     * @param string $type        'warning' | 'error' | 'info' | 'success'
     * @param bool   $dismissible Whether to render a dismiss button.
     * @return void
     */
    public static function queue($id, $message, $type = 'warning', $dismissible = true) {
        $queue = self::get_queue();
        $queue[(string) $id] = array(
            'message'     => (string) $message,
            'type'        => in_array($type, array('warning', 'error', 'info', 'success'), true) ? $type : 'info',
            'dismissible' => (bool) $dismissible,
            'queued_at'   => time(),
        );
        update_option(self::QUEUE_OPTION, $queue, false);
    }

    /**
     * Per-user dismiss. Stored as user-meta so each admin's dismissal
     * sticks across browsers / sessions.
     *
     * @param string   $id
     * @param int|null $user_id Defaults to current user.
     * @return bool
     */
    public static function dismiss($id, $user_id = null) {
        $user_id = $user_id !== null ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        return (bool) update_user_meta(
            $user_id,
            self::DISMISS_META_KEY_PREFIX . sanitize_key($id),
            time()
        );
    }

    /**
     * Drop a queued notice entirely. Use when the underlying state
     * has changed and the notice no longer applies (e.g. the
     * migration the warning was about has now completed).
     *
     * @param string $id
     * @return void
     */
    public static function clear($id) {
        $queue = self::get_queue();
        unset($queue[(string) $id]);
        update_option(self::QUEUE_OPTION, $queue, false);
    }

    // ─── Render ────────────────────────────────────────────────────────

    /**
     * `admin_notices` hook callback. Renders every queued notice the
     * current user hasn't dismissed.
     */
    public static function render_queued() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $queue = self::get_queue();
        if (empty($queue)) {
            return;
        }

        $user_id = get_current_user_id();
        foreach ($queue as $id => $notice) {
            // Skip notices this user has already dismissed.
            $dismiss_meta = get_user_meta(
                $user_id,
                self::DISMISS_META_KEY_PREFIX . sanitize_key($id),
                true
            );
            if (!empty($dismiss_meta)) {
                continue;
            }

            $type        = $notice['type'];
            $dismissible = !empty($notice['dismissible']);
            $classes     = 'notice notice-' . esc_attr($type) . ($dismissible ? ' is-dismissible' : '');

            // wp_kses_post lets us use safe HTML (links, strong, etc.)
            // but blocks scripts/iframes.
            printf(
                '<div class="%1$s" data-tkd-notice-id="%2$s">%3$s</div>',
                esc_attr($classes),
                esc_attr($id),
                wp_kses_post($notice['message'])
            );
        }

        // Dismiss handler — enqueued (wp.org compliance: no inline script),
        // attaches to every TurnkeyDir notice rendered above. Data (nonce/url/action)
        // passed via wp_add_inline_script. Prints at admin_footer, by which time
        // the notice markup above is in the DOM. No-ops when no notices exist.
        wp_enqueue_script(
            'turnkeydir-admin-notice',
            TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-admin-notice.js',
            array(),
            TURNKEYDIR_VERSION,
            true
        );
        wp_add_inline_script('turnkeydir-admin-notice', 'window.turnkeydirAdminNotice = ' . wp_json_encode(array(
            'nonce'  => wp_create_nonce(self::DISMISS_AJAX_ACTION),
            'url'    => admin_url('admin-ajax.php'),
            'action' => self::DISMISS_AJAX_ACTION,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before');
    }

    /**
     * AJAX handler: persist this user's dismissal.
     */
    public static function ajax_dismiss() {
        check_ajax_referer(self::DISMISS_AJAX_ACTION, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'turnkey-directories')));
        }
        $id = isset($_POST['notice_id']) ? sanitize_key(wp_unslash($_POST['notice_id'])) : '';
        if ($id === '') {
            wp_send_json_error(array('message' => __('Missing notice id.', 'turnkey-directories')));
        }
        self::dismiss($id);
        wp_send_json_success();
    }

    // ─── Internals ─────────────────────────────────────────────────────

    private static function get_queue() {
        $queue = get_option(self::QUEUE_OPTION, array());
        return is_array($queue) ? $queue : array();
    }
}
