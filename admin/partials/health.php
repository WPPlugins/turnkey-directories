<?php
/**
 * Health page partial (PR-18, audit §14 High).
 *
 * Renders the per-integration cards + cron table + migration log +
 * security log + hooks summary, using the data array passed in by
 * `TURNKEYDIR_Health_Page::render()`.
 *
 * Render-only: every value here was already collected. Do not add
 * direct DB / option reads to this file — every new datum belongs
 * in `TURNKEYDIR_Health_Page::collect_*()` so a future REST endpoint /
 * wp-cli command can serialise the same shape.
 */

if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Health_Page::render() — method scope, not global.


// PR-21 (audit §6 — OutputNotEscaped):
// No phpcs sniff is disabled for this file; every echo below is
// individually escaped at the point of output:
//   1. literal strings via esc_html_e()/esc_html__()/esc_attr_e(),
//   2. dynamic values via esc_html()/esc_attr(),
//   3. the composed markup returned by the local closures
//      $turnkeydir_health_pill() and $turnkeydir_health_format_ts() — both
//      internally escape every user-facing token via esc_html(),
//      esc_attr(), or esc_html__() before concatenation — is
//      additionally passed through wp_kses_post() at each echo.
// This page is rendered only inside wp-admin behind a
// `manage_options` capability check (see TURNKEYDIR_Health_Page::render).

/**
 * Format a unix timestamp as a "X minutes ago" relative string for
 * recency cues, falling back to the absolute datetime when the
 * timestamp is more than 7 days old.
 *
 * @param int|null $ts
 * @return string
 */
$turnkeydir_health_format_ts = function ($ts) {
    if (empty($ts)) {
        return '<span class="tkd-health-na">' . esc_html__('Never', 'turnkey-directories') . '</span>';
    }
    $ts = (int) $ts;
    $delta = time() - $ts;
    if ($delta < 60) {
        return esc_html__('Just now', 'turnkey-directories');
    }
    if ($delta < HOUR_IN_SECONDS) {
        return sprintf(
            /* translators: %d: minutes */
            esc_html__('%d min ago', 'turnkey-directories'),
            (int) ($delta / MINUTE_IN_SECONDS)
        );
    }
    if ($delta < DAY_IN_SECONDS) {
        return sprintf(
            /* translators: %d: hours */
            esc_html__('%dh ago', 'turnkey-directories'),
            (int) ($delta / HOUR_IN_SECONDS)
        );
    }
    if ($delta < (7 * DAY_IN_SECONDS)) {
        return sprintf(
            /* translators: %d: days */
            esc_html__('%dd ago', 'turnkey-directories'),
            (int) ($delta / DAY_IN_SECONDS)
        );
    }
    return esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts));
};

/**
 * Render a colored status pill.
 */
$turnkeydir_health_pill = function ($state, $label = '') {
    $colors = array(
        'ok'      => '#16a34a',
        'warn'    => '#ea580c',
        'error'   => '#dc2626',
        'neutral' => '#6b7280',
    );
    $color  = isset($colors[$state]) ? $colors[$state] : $colors['neutral'];
    $labels = array(
        'ok'      => __('OK', 'turnkey-directories'),
        'warn'    => __('Warning', 'turnkey-directories'),
        'error'   => __('Error', 'turnkey-directories'),
        'neutral' => __('Inactive', 'turnkey-directories'),
    );
    $text = $label !== '' ? $label : (isset($labels[$state]) ? $labels[$state] : $state);
    return '<span class="tkd-health-pill" style="background:' . esc_attr($color) . ';">' . esc_html($text) . '</span>';
};
?>

<div class="wrap tkd-health-wrap">

    <h1>
        <span class="dashicons dashicons-heart" aria-hidden="true"></span>
        <?php esc_html_e('Plugin Health', 'turnkey-directories'); ?>
    </h1>

    <p class="description tkd-health-intro">
        <?php esc_html_e(
            'A quick status overview of your TurnKey Directories setup. Each card shows whether an integration is connected and when it last did its job. Nothing here contacts outside services — it reads the data already stored on your site.',
            'turnkey-directories'
        ); ?>
    </p>

    <?php
    // Google connection problems (collected by TURNKEYDIR_Health_Page::collect_google()).
    $gg = wp_parse_args(isset($data['google']) && is_array($data['google']) ? $data['google'] : array(), array(
        'ended'              => false,
        'ended_message'      => '',
        'show_audience'      => false,
        'last_refresh_error' => '',
        'reconnect_url'      => '',
        'audience_url'       => '',
        'decrypt_failed'     => 0,
    ));
    ?>
    <?php if (!empty($gg['decrypt_failed'])): ?>
        <div class="notice notice-warning inline">
            <p>
                <strong><?php esc_html_e('Saved keys or tokens can\'t be read.', 'turnkey-directories'); ?></strong>
                <?php esc_html_e('Were the WordPress security keys (AUTH_KEY/AUTH_SALT) changed? Re-enter the Google keys and reconnect.', 'turnkey-directories'); ?>
                <?php if ($gg['reconnect_url'] !== ''): ?>
                    <a href="<?php echo esc_url($gg['reconnect_url']); ?>"><?php esc_html_e('Open Google setup', 'turnkey-directories'); ?></a>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="tkd-health-grid">

        <?php
        // Pro integration cards are rendered here by the Pro add-on (it has the
        // integration classes + their data); the free build ships none of it.
        do_action( 'turnkeydir_health_report_cards', $turnkeydir_health_pill, $turnkeydir_health_format_ts );
        ?>

        <?php // Google Search Console. ?>
        <?php $gd = $data['gsc']; ?>
        <section class="tkd-health-card" aria-labelledby="tkd-health-gsc">
            <header class="tkd-health-card-head">
                <h2 id="tkd-health-gsc">
                    <?php esc_html_e('Google Search Console', 'turnkey-directories'); ?>
                    <?php
                    if ($gd['configured']) {
                        echo wp_kses_post( $turnkeydir_health_pill('ok', __('Connected', 'turnkey-directories')) );
                    } elseif ($gg['ended']) {
                        echo wp_kses_post( $turnkeydir_health_pill('warn', __('Reconnect needed', 'turnkey-directories')) );
                    } else {
                        echo wp_kses_post( $turnkeydir_health_pill('neutral', __('Not connected', 'turnkey-directories')) );
                    }
                    ?>
                </h2>
            </header>
            <dl class="tkd-health-kv">
                <?php if (!$gd['configured'] && $gg['ended']): ?>
                    <dt><?php esc_html_e('Disconnected by Google', 'turnkey-directories'); ?></dt>
                    <dd>
                        <?php echo esc_html($gg['ended_message']); ?>
                        <br />
                        <?php if ($gg['reconnect_url'] !== ''): ?>
                            <a href="<?php echo esc_url($gg['reconnect_url']); ?>"><?php esc_html_e('Reconnect Google', 'turnkey-directories'); ?></a>
                        <?php endif; ?>
                        <?php if ($gg['show_audience'] && $gg['audience_url'] !== ''): ?>
                            &middot;
                            <a href="<?php echo esc_url($gg['audience_url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open Google Cloud Audience', 'turnkey-directories'); ?></a>
                        <?php endif; ?>
                    </dd>
                <?php elseif (!$gd['configured']): ?>
                    <dt><?php esc_html_e('How to connect', 'turnkey-directories'); ?></dt>
                    <dd><?php esc_html_e('Run the Setup Wizard\'s Google Integration step to connect your Google account.', 'turnkey-directories'); ?></dd>
                <?php endif; ?>

                <?php if ($gg['last_refresh_error'] !== ''): ?>
                    <dt><?php esc_html_e('Last error', 'turnkey-directories'); ?></dt>
                    <dd><span class="tkd-health-error"><?php echo esc_html($gg['last_refresh_error']); ?></span></dd>
                <?php endif; ?>

                <dt><?php esc_html_e('Verified site URL', 'turnkey-directories'); ?></dt>
                <dd><?php echo $gd['verified_site'] !== '' ? '<code>' . esc_html($gd['verified_site']) . '</code>' : '<span class="tkd-health-na">' . esc_html__('Not yet verified', 'turnkey-directories') . '</span>'; ?></dd>
            </dl>
            <?php if (!empty($gd['recent_sync_log'])): ?>
                <details class="tkd-health-details">
                    <summary><?php esc_html_e('Recent sync events', 'turnkey-directories'); ?></summary>
                    <ul class="tkd-health-event-list">
                        <?php foreach ($gd['recent_sync_log'] as $entry): ?>
                            <li>
                                <code><?php echo esc_html(isset($entry['status']) ? $entry['status'] : 'info'); ?></code>
                                <?php echo esc_html(isset($entry['message']) ? $entry['message'] : ''); ?>
                                <span class="tkd-health-event-time"><?php echo esc_html(isset($entry['timestamp']) ? $entry['timestamp'] : ''); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        </section>

        <?php // GA4. ?>
        <?php $gd4 = $data['ga4']; ?>
        <section class="tkd-health-card" aria-labelledby="tkd-health-ga4">
            <header class="tkd-health-card-head">
                <h2 id="tkd-health-ga4">
                    <?php esc_html_e('Google Analytics 4', 'turnkey-directories'); ?>
                    <?php
                    if (!$gd4['configured'] && $gg['ended']) {
                        echo wp_kses_post( $turnkeydir_health_pill('warn', __('Reconnect needed', 'turnkey-directories')) );
                    } elseif (!$gd4['configured']) {
                        echo wp_kses_post( $turnkeydir_health_pill('neutral', __('Not connected', 'turnkey-directories')) );
                    } elseif ($gd4['property_id'] === '') {
                        echo wp_kses_post( $turnkeydir_health_pill('warn', __('Property not chosen', 'turnkey-directories')) );
                    } else {
                        echo wp_kses_post( $turnkeydir_health_pill('ok', __('Connected', 'turnkey-directories')) );
                    }
                    ?>
                </h2>
            </header>
            <dl class="tkd-health-kv">
                <dt><?php esc_html_e('Property ID', 'turnkey-directories'); ?></dt>
                <dd><?php echo $gd4['property_id'] !== '' ? '<code>' . esc_html($gd4['property_id']) . '</code>' : '<span class="tkd-health-na">' . esc_html__('Not configured', 'turnkey-directories') . '</span>'; ?></dd>

                <dt><?php esc_html_e('Last sync', 'turnkey-directories'); ?></dt>
                <dd><?php echo $gd4['last_sync'] !== '' ? esc_html($gd4['last_sync']) : '<span class="tkd-health-na">' . esc_html__('Never', 'turnkey-directories') . '</span>'; ?></dd>
            </dl>
        </section>

        <?php // Mapillary. ?>
        <?php $md = $data['mapillary']; ?>
        <section class="tkd-health-card" aria-labelledby="tkd-health-mapillary">
            <header class="tkd-health-card-head">
                <h2 id="tkd-health-mapillary">
                    <?php esc_html_e('Mapillary street view', 'turnkey-directories'); ?>
                    <?php echo wp_kses_post( $turnkeydir_health_pill($md['configured'] ? 'ok' : 'neutral', $md['configured'] ? __('Connected', 'turnkey-directories') : __('Not connected', 'turnkey-directories')) ); ?>
                </h2>
            </header>
            <dl class="tkd-health-kv">
                <?php if (!$md['configured']): ?>
                    <dt><?php esc_html_e('How to connect', 'turnkey-directories'); ?></dt>
                    <dd><?php esc_html_e('Enter your Mapillary client token under Settings → Integrations.', 'turnkey-directories'); ?></dd>
                <?php endif; ?>

                <dt><?php esc_html_e('Last image fetch run', 'turnkey-directories'); ?></dt>
                <dd><?php echo $md['last_batch_run'] !== '' ? esc_html($md['last_batch_run']) : '<span class="tkd-health-na">' . esc_html__('Never', 'turnkey-directories') . '</span>'; ?></dd>

                <dt><?php esc_html_e('Pending fetch jobs', 'turnkey-directories'); ?></dt>
                <dd>
                    <strong><?php echo esc_html(number_format_i18n($md['pending_jobs'])); ?></strong>
                    <?php if ($md['pending_jobs'] > 1000): ?>
                        <?php echo wp_kses_post( $turnkeydir_health_pill('warn', __('Backlog', 'turnkey-directories')) ); ?>
                    <?php endif; ?>
                </dd>
            </dl>
        </section>


        <?php // Crons. ?>
        <section class="tkd-health-card tkd-health-card-wide" aria-labelledby="tkd-health-crons">
            <header class="tkd-health-card-head">
                <h2 id="tkd-health-crons">
                    <?php esc_html_e('Scheduled tasks', 'turnkey-directories'); ?>
                </h2>
            </header>
            <table class="widefat striped tkd-health-cron-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Hook', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Schedule', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Next run', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Pending', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Description', 'turnkey-directories'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($data['crons'] as $hook => $info): ?>
                    <tr>
                        <td><code><?php echo esc_html($hook); ?></code></td>
                        <td>
                            <?php
                            if (!empty($info['recurring']) && !empty($info['schedule'])) {
                                echo esc_html($info['schedule']);
                            } elseif (empty($info['recurring'])) {
                                echo '<span class="tkd-health-na">' . esc_html__('one-shot', 'turnkey-directories') . '</span>';
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                        <td>
                            <?php
                            if (!empty($info['next_run'])) {
                                echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $info['next_run']));
                            } else {
                                echo '<span class="tkd-health-na">' . esc_html__('Not scheduled', 'turnkey-directories') . '</span>';
                            }
                            ?>
                        </td>
                        <td>
                            <?php
                            $count = isset($info['pending_count']) ? (int) $info['pending_count'] : 0;
                            echo esc_html(number_format_i18n($count));
                            if (empty($info['recurring']) && $count > 1000) {
                                echo ' ' . wp_kses_post( $turnkeydir_health_pill('warn', __('Backlog', 'turnkey-directories')) );
                            }
                            ?>
                        </td>
                        <td><?php echo esc_html($info['label']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <?php // Migrations. ?>
        <?php
        // Internal version-migration audit trail — developer material.
        // Site owners only need to see it when something actually needs
        // attention (a destructive migration awaiting confirmation);
        // otherwise it renders on debug-enabled sites only. §14 round-5 A4.
        ?>
        <?php if (!empty($data['migrations']['loaded']) && ((defined('WP_DEBUG') && WP_DEBUG) || !empty($data['migrations']['destructive_pending']))): ?>
            <?php $mg = $data['migrations']; ?>
            <section class="tkd-health-card tkd-health-card-wide" aria-labelledby="tkd-health-migrations">
                <header class="tkd-health-card-head">
                    <h2 id="tkd-health-migrations">
                        <?php esc_html_e('Recent migrations', 'turnkey-directories'); ?>
                        <?php if (!empty($mg['destructive_pending'])) {
                            echo wp_kses_post( $turnkeydir_health_pill('warn', __('Destructive pending', 'turnkey-directories')) );
                        } ?>
                    </h2>
                </header>
                <?php if (empty($mg['recent'])): ?>
                    <p><span class="tkd-health-na"><?php esc_html_e('No migrations recorded.', 'turnkey-directories'); ?></span></p>
                <?php else: ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('When', 'turnkey-directories'); ?></th>
                                <th><?php esc_html_e('From', 'turnkey-directories'); ?></th>
                                <th><?php esc_html_e('To', 'turnkey-directories'); ?></th>
                                <th><?php esc_html_e('Status', 'turnkey-directories'); ?></th>
                                <th><?php esc_html_e('Message', 'turnkey-directories'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mg['recent'] as $row): ?>
                                <tr>
                                    <td><?php echo esc_html($row->logged_at); ?></td>
                                    <td><code><?php echo esc_html($row->from_version); ?></code></td>
                                    <td><code><?php echo esc_html($row->to_version); ?></code></td>
                                    <td>
                                        <?php
                                        echo wp_kses_post( $turnkeydir_health_pill(
                                            $row->status === 'success' ? 'ok' : ($row->status === 'failed' ? 'error' : 'warn'),
                                            strtoupper($row->status)
                                        ) );
                                        ?>
                                    </td>
                                    <td><?php echo esc_html($row->message); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if (!empty($mg['snapshots'])): ?>
                    <h3 style="margin-top: 16px;"><?php esc_html_e('Active snapshot tables', 'turnkey-directories'); ?></h3>
                    <p class="description">
                        <?php esc_html_e('Created by destructive migrations. Pruned automatically after 30 days by turnkeydir_migration_snapshots_prune.', 'turnkey-directories'); ?>
                    </p>
                    <ul class="tkd-health-event-list">
                        <?php foreach ($mg['snapshots'] as $snap): ?>
                            <li>
                                <code><?php echo esc_html($snap['table']); ?></code>
                                <span class="tkd-health-event-time">
                                    <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $snap['timestamp'])); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php // Security log. ?>
        <section class="tkd-health-card tkd-health-card-wide" aria-labelledby="tkd-health-security">
            <header class="tkd-health-card-head">
                <h2 id="tkd-health-security">
                    <?php esc_html_e('Security activity', 'turnkey-directories'); ?>
                    <?php
                    // Lead with a verdict so a non-technical owner knows at a
                    // glance whether anything needs attention (§14 round-5 A4:
                    // "Recent suspicious requests" read as developer jargon).
                    echo wp_kses_post( $turnkeydir_health_pill(
                        empty($data['security']) ? 'ok' : 'warn',
                        empty($data['security'])
                            ? __('All clear', 'turnkey-directories')
                            /* translators: %d: number of blocked/suspicious events */
                            : sprintf(__('%d events', 'turnkey-directories'), count($data['security']))
                    ) );
                    ?>
                </h2>
            </header>
            <p class="description">
                <?php esc_html_e('Failed logins and unusual requests that the plugin blocked automatically. Nothing here needs action from you — an empty list simply means nothing has been blocked recently.', 'turnkey-directories'); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-security-logs' ) ); ?>">
                    <?php esc_html_e('View the full security log', 'turnkey-directories'); ?> &rarr;
                </a>
            </p>
            <?php if (empty($data['security'])): ?>
                <p><span class="tkd-health-na"><?php esc_html_e('Nothing has been blocked recently.', 'turnkey-directories'); ?></span></p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('When', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('Type', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('IP', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('Details', 'turnkey-directories'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($data['security'] as $entry): ?>
                        <tr>
                            <td>
                                <?php
                                $ts = isset($entry['timestamp']) ? $entry['timestamp'] : (isset($entry['time']) ? $entry['time'] : '');
                                echo esc_html($ts);
                                ?>
                            </td>
                            <td><code><?php echo esc_html(isset($entry['type']) ? $entry['type'] : ''); ?></code></td>
                            <td><?php echo esc_html(isset($entry['ip']) ? $entry['ip'] : ''); ?></td>
                            <td>
                                <?php
                                $details = isset($entry['data']) ? $entry['data'] : (isset($entry['details']) ? $entry['details'] : null);
                                if (is_array($details)) {
                                    echo '<code>' . esc_html(wp_json_encode($details)) . '</code>';
                                } elseif (is_string($details)) {
                                    echo esc_html($details);
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <?php // Hooks summary. ?>
        <?php
        // Developer-audience card (hook counts, registry/doc file paths,
        // drift-checker CLI). Meaningless to a site owner — only render
        // on debug-enabled (development) sites. §14 round-5 A4.
        ?>
        <?php if (defined('WP_DEBUG') && WP_DEBUG && !empty($data['hooks']['loaded'])): ?>
            <?php $hk = $data['hooks']; ?>
            <section class="tkd-health-card tkd-health-card-wide" aria-labelledby="tkd-health-hooks">
                <header class="tkd-health-card-head">
                    <h2 id="tkd-health-hooks">
                        <?php esc_html_e('Hooks registry', 'turnkey-directories'); ?>
                    </h2>
                </header>
                <p class="description">
                    <?php
                    printf(
                        /* translators: 1: action count, 2: filter count */
                        esc_html__('TURNKEYDIR_Hooks documents %1$d actions and %2$d filters that developers can use to extend the directory.', 'turnkey-directories'),
                        (int) $hk['action_count'],
                        (int) $hk['filter_count']
                    );
                    ?>
                </p>
                <ul class="tkd-health-event-list">
                    <li>
                        <strong><?php esc_html_e('Registry source:', 'turnkey-directories'); ?></strong>
                        <code><?php echo esc_html($hk['registry_class']); ?></code>
                    </li>
                </ul>
            </section>
        <?php endif; ?>

    </div>

</div>