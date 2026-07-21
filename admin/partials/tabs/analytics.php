<?php
/**
 * Analytics Dashboard Tab
 *
 * Combined Google Search Console + GA4 analytics dashboard.
 * Loaded inside the main admin-tabs.php tab panel.
 *
 * @package TurnKey_Directories
 * @subpackage Admin/Partials
 * @since 2.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from admin-tabs.php inside TURNKEYDIR_Admin::render_dashboard() — method scope, not global.


$google_oauth    = new TURNKEYDIR_Google_OAuth();
$is_connected    = $google_oauth->is_connected();
$ga4_property_id = get_option( 'turnkeydir_ga4_property_id', '' );
$ga4_configured  = ! empty( $ga4_property_id );
$gsc_site_url    = get_option( 'turnkeydir_gsc_verified_site_url', '' );
$gsc_configured  = ! empty( $gsc_site_url );
$has_data        = TURNKEYDIR_Analytics_Fetcher::has_data();
$last_sync       = TURNKEYDIR_Analytics_Fetcher::get_last_sync_label();
$show_dashboard  = $is_connected && $ga4_configured && $gsc_configured;
?>

<div class="turnkeydir-analytics-dashboard" id="turnkeydir-analytics-dashboard">

    <!-- Always-Visible Header Bar -->
    <div class="tkd-analytics-header-bar">
        <div class="tkd-header-left">
            <h2>
                <?php esc_html_e( 'Analytics', 'turnkey-directories' ); ?>
            </h2>
        </div>
        <div class="tkd-sync-info">
            <?php if ( $show_dashboard && $has_data ) : ?>
                <span class="tkd-last-sync">
                    <?php esc_html_e( 'Last sync:', 'turnkey-directories' ); ?>
                    <strong id="tkd-last-sync-label"><?php echo esc_html( $last_sync ); ?></strong>
                </span>
            <?php endif; ?>
            <?php if ( $show_dashboard ) : ?>
                <button type="button" id="tkd-refresh-analytics" class="tkd-btn-compact tkd-btn-secondary tkd-btn-sm">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e( 'Refresh', 'turnkey-directories' ); ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div id="tkd-analytics-real-content">

    <?php if ( ! $is_connected ) : ?>
        <!-- Not Connected State -->
        <div class="tkd-analytics-empty-state">
            <div class="tkd-empty-icon">
                <span class="dashicons dashicons-chart-area"></span>
            </div>
            <h3><?php esc_html_e( 'Connect Google to View Analytics', 'turnkey-directories' ); ?></h3>
            <p><?php esc_html_e( 'Connect your Google account in the Setup Wizard to start tracking your directory performance with Search Console and Analytics data.', 'turnkey-directories' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-dashboard&tab=setup-wizard' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                <?php esc_html_e( 'Go to Setup Wizard', 'turnkey-directories' ); ?>
            </a>
        </div>

    <?php elseif ( ! $ga4_configured ) : ?>
        <!-- GA4 Property Selection -->
        <div class="tkd-analytics-setup" id="tkd-ga4-setup">
            <div class="tkd-empty-icon">
                <span class="dashicons dashicons-admin-settings"></span>
            </div>
            <h3><?php esc_html_e( 'Select Your GA4 Property', 'turnkey-directories' ); ?></h3>
            <p><?php esc_html_e( 'Choose the Google Analytics 4 property for your directory website.', 'turnkey-directories' ); ?></p>

            <div class="tkd-ga4-property-selector" id="tkd-ga4-auto-selector">
                <select id="tkd-ga4-property-select" class="tkd-select">
                    <option value=""><?php esc_html_e( 'Loading properties...', 'turnkey-directories' ); ?></option>
                </select>
                <button type="button" id="tkd-save-ga4-property" class="tkd-btn-compact tkd-btn-primary" disabled>
                    <?php esc_html_e( 'Save & Start Sync', 'turnkey-directories' ); ?>
                </button>
            </div>

            <div id="tkd-ga4-error" style="display:none; margin: 16px auto; max-width: 600px;">
                <div class="tkd-ga4-error-box" style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:16px; text-align:left; font-size:13px; color:#991b1b;">
                    <strong><?php esc_html_e( 'Could not load properties:', 'turnkey-directories' ); ?></strong>
                    <span id="tkd-ga4-error-message"></span>
                </div>
            </div>

            <div id="tkd-ga4-manual-entry" style="margin-top: 20px;">
                <p style="font-size: 13px; color: #6b7280; margin-bottom: 10px;">
                    <?php esc_html_e( 'Or enter your GA4 Property ID manually:', 'turnkey-directories' ); ?>
                </p>
                <div class="tkd-ga4-property-selector">
                    <input type="text" id="tkd-ga4-manual-id" class="tkd-input"
                           placeholder="<?php esc_attr_e( 'e.g. 123456789', 'turnkey-directories' ); ?>"
                           style="min-width:240px; padding:8px 12px; border-radius:6px; border:1px solid #d1d5db; font-size:14px;" />
                    <button type="button" id="tkd-save-ga4-manual" class="tkd-btn-compact tkd-btn-primary">
                        <?php esc_html_e( 'Save & Start Sync', 'turnkey-directories' ); ?>
                    </button>
                </div>
                <p class="tkd-help-text" style="margin-top: 8px;">
                    <?php
                    printf(
                        /* translators: %s: dynamic value */
                        esc_html__( 'Find your Property ID in %s under Admin > Property Settings.', 'turnkey-directories' ),
                        '<a href="https://analytics.google.com/analytics/web/#/a/p" target="_blank">Google Analytics</a>'
                    );
                    ?>
                </p>
            </div>

            <p class="tkd-help-text" style="margin-top: 16px;">
                <?php esc_html_e( 'Search Console data will be fetched automatically using your verified site URL.', 'turnkey-directories' ); ?>
            </p>

            <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                <button type="button" id="tkd-skip-ga4" class="tkd-btn-compact tkd-btn-secondary" style="font-size:13px;">
                    <?php esc_html_e( 'Skip GA4 — Use Search Console Only', 'turnkey-directories' ); ?>
                </button>
                <p class="tkd-help-text" style="margin-top: 6px;">
                    <?php esc_html_e( 'You can add GA4 later from the Settings tab.', 'turnkey-directories' ); ?>
                </p>
            </div>
        </div>

    <?php elseif ( ! $gsc_configured ) : ?>
        <!-- GSC Property Selection -->
        <div class="tkd-analytics-setup" id="tkd-gsc-setup">
            <div class="tkd-empty-icon">
                <span class="dashicons dashicons-search"></span>
            </div>
            <h3><?php esc_html_e( 'Select Your Search Console Property', 'turnkey-directories' ); ?></h3>
            <p><?php esc_html_e( 'Choose the Google Search Console property that matches your directory website.', 'turnkey-directories' ); ?></p>

            <div class="tkd-ga4-property-selector" id="tkd-gsc-auto-selector">
                <select id="tkd-gsc-property-select" class="tkd-select">
                    <option value=""><?php esc_html_e( 'Loading sites...', 'turnkey-directories' ); ?></option>
                </select>
                <button type="button" id="tkd-save-gsc-property" class="tkd-btn-compact tkd-btn-primary" disabled>
                    <?php esc_html_e( 'Save & Continue', 'turnkey-directories' ); ?>
                </button>
            </div>

            <div id="tkd-gsc-error" style="display:none; margin: 16px auto; max-width: 600px;">
                <div class="tkd-ga4-error-box" style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:16px; text-align:left; font-size:13px; color:#991b1b;">
                    <strong><?php esc_html_e( 'Could not load sites:', 'turnkey-directories' ); ?></strong>
                    <span id="tkd-gsc-error-message"></span>
                </div>
            </div>

            <div style="margin: 16px auto; max-width: 600px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 14px; text-align: left; font-size: 13px; color: #1e40af;">
                <strong><span class="dashicons dashicons-info" style="font-size:14px; width:14px; height:14px; margin-right:4px;"></span>
                <?php esc_html_e( 'Why do I see different domains?', 'turnkey-directories' ); ?></strong>
                <p style="margin: 6px 0 0; color: #374151;">
                    <?php esc_html_e( 'Your Search Console may have properties for domains different from this WordPress site. Select the property that contains the analytics data you want to display. This is common when using a staging/test domain.', 'turnkey-directories' ); ?>
                </p>
            </div>

            <div id="tkd-gsc-manual-entry" style="margin-top: 20px;">
                <p style="font-size: 13px; color: #6b7280; margin-bottom: 10px;">
                    <?php esc_html_e( 'Or enter your Search Console property URL manually:', 'turnkey-directories' ); ?>
                </p>
                <div class="tkd-ga4-property-selector">
                    <input type="text" id="tkd-gsc-manual-url" class="tkd-input"
                           placeholder="<?php esc_attr_e( 'e.g. sc-domain:example.com', 'turnkey-directories' ); ?>"
                           style="min-width:280px; padding:8px 12px; border-radius:6px; border:1px solid #d1d5db; font-size:14px;" />
                    <button type="button" id="tkd-save-gsc-manual" class="tkd-btn-compact tkd-btn-primary">
                        <?php esc_html_e( 'Save & Continue', 'turnkey-directories' ); ?>
                    </button>
                </div>
                <p class="tkd-help-text" style="margin-top: 8px;">
                    <?php esc_html_e( 'For domain properties use: sc-domain:yourdomain.com', 'turnkey-directories' ); ?><br>
                    <?php esc_html_e( 'For URL prefix use: https://yourdomain.com/', 'turnkey-directories' ); ?>
                </p>
            </div>

            <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                <button type="button" id="tkd-skip-gsc" class="tkd-btn-compact tkd-btn-secondary" style="font-size:13px;">
                    <?php esc_html_e( 'Skip GSC — Use GA4 Only', 'turnkey-directories' ); ?>
                </button>
                <p class="tkd-help-text" style="margin-top: 6px;">
                    <?php esc_html_e( 'You can add Search Console later from the Settings tab.', 'turnkey-directories' ); ?>
                </p>
            </div>
        </div>

    <?php else : ?>
        <!-- Analytics Dashboard -->

        <!-- Period Selector Bar -->
        <div class="tkd-period-bar" id="tkd-period-bar" <?php echo ! $has_data ? 'style="display:none;"' : ''; ?>>
            <div class="tkd-period-selector">
                <button type="button" class="tkd-period-btn active" data-period="7d"><?php esc_html_e( '7D', 'turnkey-directories' ); ?></button>
                <button type="button" class="tkd-period-btn" data-period="28d"><?php esc_html_e( '28D', 'turnkey-directories' ); ?></button>
                <button type="button" class="tkd-period-btn" data-period="90d"><?php esc_html_e( '90D', 'turnkey-directories' ); ?></button>
                <button type="button" class="tkd-period-btn tkd-period-custom-btn" data-period="custom"><?php esc_html_e( 'Custom', 'turnkey-directories' ); ?></button>
            </div>
            <span class="tkd-date-range-display" id="tkd-date-range-display"></span>
            <div class="tkd-custom-date-popover" id="tkd-custom-date-popover" style="display:none;">
                <div class="tkd-popover-header">
                    <strong><?php esc_html_e( 'Date range', 'turnkey-directories' ); ?></strong>
                </div>
                <div class="tkd-date-inputs">
                    <div class="tkd-date-field">
                        <label for="tkd-custom-start"><?php esc_html_e( 'Start date', 'turnkey-directories' ); ?></label>
                        <input type="date" id="tkd-custom-start" />
                    </div>
                    <span class="tkd-date-separator">&ndash;</span>
                    <div class="tkd-date-field">
                        <label for="tkd-custom-end"><?php esc_html_e( 'End date', 'turnkey-directories' ); ?></label>
                        <input type="date" id="tkd-custom-end" />
                    </div>
                </div>
                <div class="tkd-date-actions">
                    <button type="button" class="tkd-btn-compact tkd-btn-secondary" id="tkd-custom-cancel"><?php esc_html_e( 'Cancel', 'turnkey-directories' ); ?></button>
                    <button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-custom-apply"><?php esc_html_e( 'Apply', 'turnkey-directories' ); ?></button>
                </div>
            </div>
        </div>

        <?php if ( ! $has_data ) : ?>
            <!-- First Sync Prompt -->
            <div class="tkd-analytics-first-sync" id="tkd-first-sync">
                <div class="tkd-empty-icon">
                    <span class="dashicons dashicons-download"></span>
                </div>
                <h3><?php esc_html_e( 'Ready to Fetch Your Data', 'turnkey-directories' ); ?></h3>
                <p><?php esc_html_e( 'Click the button below to pull your first analytics data from Google. This may take a moment.', 'turnkey-directories' ); ?></p>
                <button type="button" id="tkd-first-sync-btn" class="tkd-btn-compact tkd-btn-primary">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e( 'Fetch Analytics Data', 'turnkey-directories' ); ?>
                </button>
            </div>
        <?php endif; ?>

        <?php $turnkeydir_hide = ! $has_data; ?>

        <!-- KPI Cards -->
        <div class="tkd-kpi-grid" id="tkd-kpi-grid" <?php if ( $turnkeydir_hide ) { echo 'style="display:none;"'; } ?>>
            <div class="tkd-kpi-card tkd-kpi-ga4" data-metric="visitors">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Visitors', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-visitors">--</div>
                    <div class="tkd-kpi-change" id="kpi-visitors-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-ga4" data-metric="sessions">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Sessions', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-sessions">--</div>
                    <div class="tkd-kpi-change" id="kpi-sessions-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-ga4" data-metric="pageviews">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Pageviews', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-pageviews">--</div>
                    <div class="tkd-kpi-change" id="kpi-pageviews-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-ga4" data-metric="bounce">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Bounce Rate', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-bounce">--</div>
                    <div class="tkd-kpi-change" id="kpi-bounce-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-gsc" data-metric="clicks">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Search Clicks', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-clicks">--</div>
                    <div class="tkd-kpi-change" id="kpi-clicks-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-gsc" data-metric="impressions">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Impressions', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-impressions">--</div>
                    <div class="tkd-kpi-change" id="kpi-impressions-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-gsc" data-metric="ctr">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Avg CTR', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-ctr">--</div>
                    <div class="tkd-kpi-change" id="kpi-ctr-change"></div>
                </div>
            </div>
            <div class="tkd-kpi-card tkd-kpi-gsc" data-metric="position">
                <div class="tkd-kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>
                </div>
                <div class="tkd-kpi-body">
                    <div class="tkd-kpi-label"><?php esc_html_e( 'Avg Position', 'turnkey-directories' ); ?></div>
                    <div class="tkd-kpi-value" id="kpi-position">--</div>
                    <div class="tkd-kpi-change" id="kpi-position-change"></div>
                </div>
            </div>
        </div>

        <!-- Bento Row: Chart (full width) -->
        <div class="tkd-bento-row tkd-bento-chart-row" id="tkd-bento-chart-row" <?php if ( $turnkeydir_hide ) { echo 'style="display:none;"'; } ?>>
            <div class="tkd-chart-container" id="tkd-chart-container">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="8" y1="15" x2="8" y2="9"/><line x1="12" y1="15" x2="12" y2="6"/><line x1="16" y1="15" x2="16" y2="12"/></svg>
                        <?php esc_html_e( 'Metrics Over Time', 'turnkey-directories' ); ?>
                    </h3>
                </div>
                <canvas id="tkd-traffic-chart" height="320"></canvas>
            </div>
        </div>

        <!-- Bento Row: World Map + Top Countries + Top Queries -->
        <div class="tkd-bento-row tkd-bento-geo-row" id="tkd-bento-geo-row" <?php if ( $turnkeydir_hide ) { echo 'style="display:none;"'; } ?>>
            <div class="tkd-map-card">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        <?php esc_html_e( 'Traffic Map', 'turnkey-directories' ); ?>
                    </h3>
                </div>
                <div id="tkd-world-map" class="tkd-world-map"></div>
            </div>
            <div class="tkd-countries-card">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <?php esc_html_e( 'Top Countries', 'turnkey-directories' ); ?>
                    </h3>
                    <button type="button" class="tkd-export-btn" data-type="countries">
                        <span class="dashicons dashicons-download"></span>
                    </button>
                </div>
                <div class="tkd-country-list" id="tkd-country-list"></div>
            </div>
            <div class="tkd-data-table-card">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <?php esc_html_e( 'Top Search Queries', 'turnkey-directories' ); ?>
                    </h3>
                    <button type="button" class="tkd-export-btn" data-type="queries">
                        <span class="dashicons dashicons-download"></span>
                    </button>
                </div>
                <div class="tkd-table-scroll">
                    <table class="tkd-analytics-table" id="tkd-queries-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Query', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Clicks', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Impr.', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Pos.', 'turnkey-directories' ); ?></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Bento Row: Top Pages + Top Listing Pages -->
        <div class="tkd-bento-row tkd-bento-tables-row" id="tkd-bento-listings-row" <?php if ( $turnkeydir_hide ) { echo 'style="display:none;"'; } ?>>
            <div class="tkd-data-table-card">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <?php esc_html_e( 'Top Pages', 'turnkey-directories' ); ?>
                    </h3>
                    <button type="button" class="tkd-export-btn" data-type="pages">
                        <span class="dashicons dashicons-download"></span>
                    </button>
                </div>
                <div class="tkd-table-scroll">
                    <table class="tkd-analytics-table" id="tkd-pages-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Page', 'turnkey-directories' ); ?></th>
                                <th title="<?php esc_attr_e( 'GA4 Pageviews', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Views', 'turnkey-directories' ); ?></th>
                                <th title="<?php esc_attr_e( 'GA4 Active Users', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Users', 'turnkey-directories' ); ?></th>
                                <th title="<?php esc_attr_e( 'GSC Search Clicks', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Clicks', 'turnkey-directories' ); ?></th>
                                <th title="<?php esc_attr_e( 'GSC Average Position', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Pos.', 'turnkey-directories' ); ?></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="tkd-data-table-card">
                <div class="tkd-card-header">
                    <h3>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                        <?php esc_html_e( 'Top Listing Pages', 'turnkey-directories' ); ?>
                    </h3>
                </div>
                <div class="tkd-table-scroll">
                    <table class="tkd-analytics-table" id="tkd-listings-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Listing', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Views', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Clicks', 'turnkey-directories' ); ?></th>
                                <th><?php esc_html_e( 'Pos.', 'turnkey-directories' ); ?></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php endif; ?>

    </div><!-- /#tkd-analytics-real-content -->

</div>
