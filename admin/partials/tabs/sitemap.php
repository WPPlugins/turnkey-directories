<?php
/**
 * Sitemap Tab - Card-based dashboard layout
 * XML / HTML sitemap management, search-engine submission and settings
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from admin-tabs.php inside TURNKEYDIR_Admin::render_dashboard() — method scope, not global.



$stats = class_exists('TURNKEYDIR_Sitemap') ? TURNKEYDIR_Sitemap::get_statistics() : array(
    'total_urls'      => 0,
    'total_listings'  => 0,
    'last_generated'  => 0,
    'last_submitted'  => 0,
    'sitemap_size'    => 0,
    'sitemap_url'     => home_url('/sitemap.xml'),
    'sitemap_html_url'=> home_url('/sitemap.html'),
    'robots_txt'      => true,
    'auto_regenerate' => true,
);

// The GSC property selection (turnkeydir_gsc_verified_site_url) persists after
// tokens die or credentials change — and holds the literal 'none' when the
// wizard's GSC step was skipped — so "connected" must also require live
// OAuth tokens, or this tab claims a GSC connection that no longer works.
$gsc_site_url = get_option('turnkeydir_gsc_verified_site_url', '');
if ('none' === $gsc_site_url) {
    $gsc_site_url = '';
}
$gsc_oauth_ok = false;
if (class_exists('TURNKEYDIR_Google_OAuth')) {
    // Verified check: dead tokens self-disconnect, so "Connected" here means
    // the tokens actually work — presence alone kept showing Connected after
    // the founder recreated his Google Cloud client.
    $gsc_oauth    = new TURNKEYDIR_Google_OAuth();
    $gsc_oauth_ok = $gsc_oauth->is_connected_verified();
}
$gsc_connected = $gsc_oauth_ok && '' !== $gsc_site_url;
$gsc_sitemaps_url = $gsc_connected
    ? 'https://search.google.com/search-console/sitemaps?resource_id=' . urlencode($gsc_site_url)
    : 'https://search.google.com/search-console/sitemaps';
?>
<div class="tkd-sm-wrap">

    <!-- Header -->
    <div class="tkd-sm-header">
        <div class="tkd-sm-header-text">
            <h2><?php esc_html_e('Sitemap', 'turnkey-directories'); ?></h2>
            <p>
                <?php
                if ($stats['last_generated']) {
                    /* translators: %s: dynamic value */
                    printf( esc_html__('Manage your XML and HTML sitemaps. Last generated %s ago.', 'turnkey-directories'),
                        esc_html( human_time_diff($stats['last_generated'], current_time('timestamp')) )
                    );
                } else {
                    esc_html_e('Generate and manage your XML and HTML sitemaps for search engine discovery.', 'turnkey-directories');
                }
                ?>
            </p>
        </div>
        <div class="tkd-sm-header-actions">
            <button type="button" id="tkd-sm-regenerate" class="tkd-btn-compact tkd-btn-primary">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e('Regenerate', 'turnkey-directories'); ?>
            </button>
            <button type="button" id="tkd-sm-submit" class="tkd-btn-compact">
                <span class="dashicons dashicons-share"></span>
                <?php esc_html_e('Ping Search Engines', 'turnkey-directories'); ?>
            </button>
        </div>
    </div>

    <!-- Metric Cards Row -->
    <div class="tkd-sm-metrics-row">
        <div class="tkd-sm-card tkd-sm-metric-card">
            <span class="tkd-sm-metric-num"><?php echo esc_html( number_format($stats['total_urls']) ); ?></span>
            <span class="tkd-sm-metric-lbl"><?php esc_html_e('Total URLs', 'turnkey-directories'); ?></span>
        </div>
        <div class="tkd-sm-card tkd-sm-metric-card">
            <span class="tkd-sm-metric-num"><?php echo esc_html( number_format($stats['total_listings']) ); ?></span>
            <span class="tkd-sm-metric-lbl"><?php esc_html_e('Listings', 'turnkey-directories'); ?></span>
        </div>
        <div class="tkd-sm-card tkd-sm-metric-card">
            <span class="tkd-sm-metric-num"><?php echo esc_html( size_format($stats['sitemap_size'], 2) ); ?></span>
            <span class="tkd-sm-metric-lbl"><?php esc_html_e('File Size', 'turnkey-directories'); ?></span>
        </div>
        <div class="tkd-sm-card tkd-sm-metric-card">
            <span class="tkd-sm-metric-num">
                <?php
                if ($stats['last_generated']) {
                    echo esc_html( human_time_diff($stats['last_generated'], current_time('timestamp')) );
                    echo ' ' . esc_html__('ago', 'turnkey-directories');
                } else {
                    esc_html_e('Never', 'turnkey-directories');
                }
                ?>
            </span>
            <span class="tkd-sm-metric-lbl"><?php esc_html_e('Last Generated', 'turnkey-directories'); ?></span>
        </div>
    </div>

    <!-- Two-Column: Quick Links + Status -->
    <div class="tkd-sm-two-col">

        <!-- Quick Links Card -->
        <div class="tkd-sm-card">
            <h3 class="tkd-sm-card-title"><?php esc_html_e('Quick Links', 'turnkey-directories'); ?></h3>
            <div class="tkd-sm-link-list">
                <a href="<?php echo esc_url($stats['sitemap_url']); ?>" target="_blank" rel="noopener" class="tkd-sm-link-row">
                    <div class="tkd-sm-link-info">
                        <span class="dashicons dashicons-media-code"></span>
                        <div>
                            <strong><?php esc_html_e('XML Sitemap', 'turnkey-directories'); ?></strong>
                            <span class="tkd-sm-link-note"><?php esc_html_e('The file search engines read', 'turnkey-directories'); ?></span>
                        </div>
                    </div>
                    <span class="dashicons dashicons-external"></span>
                </a>
                <a href="<?php echo esc_url($stats['sitemap_html_url']); ?>" target="_blank" rel="noopener" class="tkd-sm-link-row">
                    <div class="tkd-sm-link-info">
                        <span class="dashicons dashicons-editor-table"></span>
                        <div>
                            <strong><?php esc_html_e('HTML Sitemap', 'turnkey-directories'); ?></strong>
                            <span class="tkd-sm-link-note"><?php esc_html_e('Human-readable page listing', 'turnkey-directories'); ?></span>
                        </div>
                    </div>
                    <span class="dashicons dashicons-external"></span>
                </a>
                <button type="button" id="tkd-sm-copy-url" class="tkd-sm-link-row tkd-sm-link-btn" data-url="<?php echo esc_attr($stats['sitemap_url']); ?>">
                    <div class="tkd-sm-link-info">
                        <span class="dashicons dashicons-clipboard"></span>
                        <div>
                            <strong><?php esc_html_e('Copy Sitemap URL', 'turnkey-directories'); ?></strong>
                            <span class="tkd-sm-link-note tkd-sm-copy-url-text"><?php echo esc_html($stats['sitemap_url']); ?></span>
                        </div>
                    </div>
                    <span class="tkd-sm-copy-feedback"><?php esc_html_e('Copy', 'turnkey-directories'); ?></span>
                </button>
                <a href="<?php echo esc_url($gsc_sitemaps_url); ?>" target="_blank" rel="noopener" class="tkd-sm-link-row">
                    <div class="tkd-sm-link-info">
                        <span class="dashicons dashicons-google"></span>
                        <div>
                            <strong><?php esc_html_e('Google Search Console', 'turnkey-directories'); ?></strong>
                            <span class="tkd-sm-link-note">
                                <?php echo $gsc_connected
                                    ? esc_html__('Submit your sitemap directly in GSC', 'turnkey-directories')
                                    : esc_html__('Open GSC to submit your sitemap manually', 'turnkey-directories'); ?>
                            </span>
                        </div>
                    </div>
                    <?php if ($gsc_connected) : ?>
                        <span class="tkd-sm-badge tkd-sm-badge-ok"><?php esc_html_e('Connected', 'turnkey-directories'); ?></span>
                    <?php else : ?>
                        <span class="dashicons dashicons-external"></span>
                    <?php endif; ?>
                </a>
                <a href="<?php echo esc_url(site_url('/robots.txt')); ?>" target="_blank" rel="noopener" class="tkd-sm-link-row">
                    <div class="tkd-sm-link-info">
                        <span class="dashicons dashicons-shield"></span>
                        <div>
                            <strong><?php esc_html_e('robots.txt', 'turnkey-directories'); ?></strong>
                            <span class="tkd-sm-link-note"><?php esc_html_e('Check sitemap visibility to crawlers', 'turnkey-directories'); ?></span>
                        </div>
                    </div>
                    <span class="dashicons dashicons-external"></span>
                </a>
            </div>
        </div>

        <!-- Status Card -->
        <div class="tkd-sm-card">
            <h3 class="tkd-sm-card-title"><?php esc_html_e('Sitemap Status', 'turnkey-directories'); ?></h3>
            <div class="tkd-sm-status-rows">
                <div class="tkd-sm-status-item">
                    <span class="tkd-sm-status-key"><?php esc_html_e('Google Search Console', 'turnkey-directories'); ?></span>
                    <span class="tkd-sm-status-val">
                        <?php if ($gsc_connected) : ?>
                            <span class="tkd-sm-badge tkd-sm-badge-ok"><?php esc_html_e('Connected', 'turnkey-directories'); ?></span>
                        <?php else : ?>
                            <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=turnkeydir-wizard&step=2'), 'turnkeydir_wizard_step')); ?>" class="tkd-sm-badge tkd-sm-badge-off" style="text-decoration:none;"><?php esc_html_e('Set up', 'turnkey-directories'); ?></a>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="tkd-sm-status-item">
                    <span class="tkd-sm-status-key"><?php esc_html_e('In robots.txt', 'turnkey-directories'); ?></span>
                    <span class="tkd-sm-status-val">
                        <?php if ($stats['robots_txt']) : ?>
                            <span class="tkd-sm-badge tkd-sm-badge-ok"><?php esc_html_e('Yes', 'turnkey-directories'); ?></span>
                        <?php else : ?>
                            <span class="tkd-sm-badge tkd-sm-badge-off"><?php esc_html_e('No', 'turnkey-directories'); ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="tkd-sm-status-item">
                    <span class="tkd-sm-status-key"><?php esc_html_e('Auto-regeneration', 'turnkey-directories'); ?></span>
                    <span class="tkd-sm-status-val">
                        <?php if ($stats['auto_regenerate']) : ?>
                            <span class="tkd-sm-badge tkd-sm-badge-ok"><?php esc_html_e('Active', 'turnkey-directories'); ?></span>
                        <?php else : ?>
                            <span class="tkd-sm-badge tkd-sm-badge-off"><?php esc_html_e('Off', 'turnkey-directories'); ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="tkd-sm-status-item">
                    <span class="tkd-sm-status-key"><?php esc_html_e('Last submitted', 'turnkey-directories'); ?></span>
                    <span class="tkd-sm-status-val">
                        <?php
                        if ($stats['last_submitted']) {
                            $abs = date_i18n('M j, Y g:i A', $stats['last_submitted']);
                            $rel = human_time_diff($stats['last_submitted'], current_time('timestamp')) . ' ' . esc_html__('ago', 'turnkey-directories');
                            echo '<span title="' . esc_attr($abs) . '">' . esc_html($rel) . '</span>';
                        } else {
                            esc_html_e('Never', 'turnkey-directories');
                        }
                        ?>
                    </span>
                </div>
                <div class="tkd-sm-status-item">
                    <span class="tkd-sm-status-key"><?php esc_html_e('Cache expires', 'turnkey-directories'); ?></span>
                    <span class="tkd-sm-status-val">
                        <?php
                        if ($stats['last_generated']) {
                            $expires = $stats['last_generated'] + (7 * DAY_IN_SECONDS);
                            if ($expires > current_time('timestamp')) {
                                /* translators: %s: dynamic value */
                                printf( esc_html__('In %s', 'turnkey-directories'), esc_html( human_time_diff(current_time('timestamp'), $expires) ));
                            } else {
                                esc_html_e('Expired', 'turnkey-directories');
                            }
                        } else {
                            esc_html_e('No cache', 'turnkey-directories');
                        }
                        ?>
                    </span>
                </div>
            </div>
            <p class="tkd-sm-status-tip">
                <span class="dashicons dashicons-lightbulb"></span>
                <?php esc_html_e('The sitemap tells search engines which pages exist. Search engines discover it via robots.txt and Search Console.', 'turnkey-directories'); ?>
            </p>
        </div>
    </div>

    <!-- Sitemap Contents Card -->
    <div class="tkd-sm-card">
        <h3 class="tkd-sm-card-title"><?php esc_html_e('Sitemap Contents', 'turnkey-directories'); ?></h3>
        <div class="tkd-sm-contents-list">
            <div class="tkd-sm-contents-row">
                <div class="tkd-sm-contents-info">
                    <span class="dashicons dashicons-admin-home"></span>
                    <span><?php esc_html_e('Directory Home Page', 'turnkey-directories'); ?></span>
                </div>
                <span class="tkd-sm-contents-count">1</span>
            </div>
            <div class="tkd-sm-contents-row">
                <div class="tkd-sm-contents-info">
                    <span class="dashicons dashicons-location"></span>
                    <span><?php esc_html_e('Individual Business Listings', 'turnkey-directories'); ?></span>
                </div>
                <span class="tkd-sm-contents-count"><?php echo esc_html( number_format($stats['total_listings']) ); ?></span>
            </div>
        </div>
    </div>

    <!-- Settings Card -->
    <div class="tkd-sm-card">
        <h3 class="tkd-sm-card-title"><?php esc_html_e('Settings', 'turnkey-directories'); ?></h3>

        <div class="tkd-sm-stg-sections">
            <div class="tkd-sm-stg-section">
                <div class="tkd-sm-stg-heading">
                    <span class="dashicons dashicons-admin-site-alt3"></span>
                    <?php esc_html_e('Search Engine Discovery', 'turnkey-directories'); ?>
                </div>
                <div class="tkd-sm-stg-rows">
                    <label class="tkd-sm-stg-row">
                        <div class="tkd-sm-stg-label">
                            <span class="tkd-sm-stg-name"><?php esc_html_e('Add to robots.txt', 'turnkey-directories'); ?></span>
                            <span class="tkd-sm-stg-desc"><?php esc_html_e('Let search engines discover your sitemap automatically via robots.txt', 'turnkey-directories'); ?></span>
                        </div>
                        <div class="tkd-sm-toggle">
                            <input type="checkbox" id="tkd-sm-set-robots" <?php checked(!empty($stats['robots_txt'])); ?> />
                            <span class="tkd-sm-toggle-slider"></span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="tkd-sm-stg-section">
                <div class="tkd-sm-stg-heading">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e('Generation', 'turnkey-directories'); ?>
                </div>
                <div class="tkd-sm-stg-rows">
                    <label class="tkd-sm-stg-row">
                        <div class="tkd-sm-stg-label">
                            <span class="tkd-sm-stg-name"><?php esc_html_e('Auto-regenerate on changes', 'turnkey-directories'); ?></span>
                            <span class="tkd-sm-stg-desc"><?php esc_html_e('Automatically rebuild the sitemap when listings are created, updated or deleted', 'turnkey-directories'); ?></span>
                        </div>
                        <div class="tkd-sm-toggle">
                            <input type="checkbox" id="tkd-sm-set-autoregen" <?php checked(!empty($stats['auto_regenerate'])); ?> />
                            <span class="tkd-sm-toggle-slider"></span>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <div class="tkd-sm-settings-footer">
            <button type="button" id="tkd-sm-save-settings" class="tkd-btn-compact tkd-btn-primary">
                <?php esc_html_e('Save Settings', 'turnkey-directories'); ?>
            </button>
        </div>
    </div>

    <!-- Message Container -->
    <div id="tkd-sm-message" class="tkd-sm-msg-wrap"></div>
</div>

<?php
wp_enqueue_script( 'turnkeydir-sitemap-tab', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-sitemap-tab.js', array( 'jquery' ), TURNKEYDIR_VERSION, true );
wp_add_inline_script( 'turnkeydir-sitemap-tab', 'window.turnkeydirSitemapTab = ' . wp_json_encode( array(
    'nonce'              => wp_create_nonce( 'turnkeydir_nonce' ),
    'confirmRegenerate'  => esc_html__( 'Regenerate the sitemap? This may take a moment for large directories.', 'turnkey-directories' ),
    'regenerating'       => esc_html__( 'Regenerating sitemap...', 'turnkey-directories' ),
    'regenerateSuccess'  => esc_html__( 'Sitemap regenerated successfully! Refreshing...', 'turnkey-directories' ),
    'regenerateError'    => esc_html__( 'Error regenerating sitemap.', 'turnkey-directories' ),
    'requestFailedRetry' => esc_html__( 'Request failed. Please try again.', 'turnkey-directories' ),
    'submitting'         => esc_html__( 'Submitting sitemap to search engines...', 'turnkey-directories' ),
    'error'              => esc_html__( 'Error', 'turnkey-directories' ),
    'copied'             => esc_html__( 'Copied!', 'turnkey-directories' ),
    'copy'               => esc_html__( 'Copy', 'turnkey-directories' ),
    'requestFailed'      => esc_html__( 'Request failed.', 'turnkey-directories' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
?>
