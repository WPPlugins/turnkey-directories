/**
 * Analytics Dashboard JavaScript
 *
 * Handles Chart.js bar chart with all 8 KPI metrics as toggleable
 * datasets, AJAX data loading, period switching, manual sync,
 * GA4/GSC property setup, animated KPI counters, country flag
 * list, and CSV export.
 *
 * @package TurnKey_Directories
 * @since 2.0.5
 */

(function ($) {
    'use strict';

    // Translated UI text (keys are the English strings; see turnkeydir_admin_js_i18n_strings() in PHP).
    var tkdT = function (text) {
        var dict = window.turnkeydirAdminI18n;
        var out = (dict && typeof dict[text] === 'string') ? dict[text] : text;
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return args.length ? out.replace(/%(?:(\d+)\$)?s/g, function (m, n) {
            var v = n ? args[n - 1] : args[i++];
            return v === undefined ? m : String(v);
        }) : out;
    };

    // Chart labels that turnkeydir_analytics_params.i18n already provides.
    var analyticsI18n = (window.turnkeydir_analytics_params && window.turnkeydir_analytics_params.i18n) || {};

    var trafficChart = null;
    var currentPeriod = '7d';
    var customStartDate = null;
    var customEndDate = null;
    var lastChartData = null;

    var activeMetrics = {
        visitors: true,
        sessions: false,
        pageviews: false,
        bounce: false,
        clicks: true,
        impressions: false,
        ctr: false,
        position: false
    };

    var METRIC_CONFIG = {
        visitors:    { label: analyticsI18n.visitors || 'Visitors',             field: 'ga4_users',       color: '#1A5BFA',  type: 'bar',  yAxis: 'y' },
        sessions:    { label: tkdT('Sessions'),                                 field: 'ga4_sessions',    color: '#0ea5e9',  type: 'bar',  yAxis: 'y' },
        pageviews:   { label: tkdT('Pageviews'),                                field: 'ga4_pageviews',   color: '#6366f1',  type: 'bar',  yAxis: 'y' },
        bounce:      { label: tkdT('Bounce Rate %'),                            field: 'ga4_bounce_rate', color: '#f43f5e',  type: 'line', yAxis: 'y1', isPercent: true },
        clicks:      { label: tkdT('Search Clicks'),                            field: 'gsc_clicks',      color: '#10b981',  type: 'bar',  yAxis: 'y' },
        impressions: { label: analyticsI18n.impressions_label || 'Impressions', field: 'gsc_impressions', color: '#8b5cf6',  type: 'line', yAxis: 'y1' },
        ctr:         { label: tkdT('CTR %'),                                    field: '_ctr',            color: '#f59e0b',  type: 'line', yAxis: 'y1', isPercent: true },
        position:    { label: tkdT('Avg Position'),                             field: 'gsc_position',    color: '#64748b',  type: 'line', yAxis: 'y1', invertY: true }
    };

    $(document).ready(function () {
        if ($('#tkd-ga4-setup').length) { loadGA4Properties(); }
        if ($('#tkd-gsc-setup').length) { loadGSCSites(); }

        if ($('#tkd-kpi-grid').length && $('#tkd-kpi-grid').is(':visible')) {
            updateDateRangeLabel(currentPeriod);
            loadDashboardData(currentPeriod);
        }

        // Period selector bar (preset buttons)
        $('#tkd-period-bar').on('click', '.tkd-period-btn:not(.tkd-period-custom-btn)', function () {
            var period = $(this).data('period');
            if (period === currentPeriod) return;
            currentPeriod = period;
            customStartDate = null;
            customEndDate = null;
            $('#tkd-period-bar .tkd-period-btn').removeClass('active');
            $(this).addClass('active');
            $('#tkd-custom-date-popover').hide();
            updateDateRangeLabel(period);
            loadDashboardData(period);
        });

        // Custom period button
        $('#tkd-period-bar').on('click', '.tkd-period-custom-btn', function () {
            var $popover = $('#tkd-custom-date-popover');
            if ($popover.is(':visible')) {
                $popover.hide();
                return;
            }
            prefillCustomDates();
            $popover.show();
        });

        // Custom date popover: Cancel
        $('#tkd-custom-cancel').on('click', function () {
            $('#tkd-custom-date-popover').hide();
        });

        // Custom date popover: Apply
        $('#tkd-custom-apply').on('click', function () {
            var start = $('#tkd-custom-start').val();
            var end = $('#tkd-custom-end').val();
            if (!start || !end) return;

            var diff = (new Date(end) - new Date(start)) / 86400000;
            if (diff < 0) { alert(tkdT('End date must be after start date.')); return; }
            if (diff > 90) { alert(tkdT('Maximum range is 90 days.')); return; }

            customStartDate = start;
            customEndDate = end;
            currentPeriod = 'custom';
            $('#tkd-period-bar .tkd-period-btn').removeClass('active');
            $('#tkd-period-bar .tkd-period-custom-btn').addClass('active');
            $('#tkd-custom-date-popover').hide();
            updateDateRangeLabel('custom', start, end);
            loadDashboardData('custom', start, end);
        });

        // Close popovers on outside click
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#tkd-custom-date-popover, .tkd-period-custom-btn').length) {
                $('#tkd-custom-date-popover').hide();
            }
        });

        $(document).on('click', '#tkd-analytics-real-content .tkd-kpi-card', function () {
            var metric = $(this).data('metric');
            if (!metric || !METRIC_CONFIG[metric]) return;

            activeMetrics[metric] = !activeMetrics[metric];
            $(this).toggleClass('tkd-kpi-active', activeMetrics[metric]);

            if (lastChartData) renderChart(lastChartData);
        });

        $('#tkd-refresh-analytics').on('click', triggerSync);
        $('#tkd-first-sync-btn').on('click', triggerFirstSync);
        $('#tkd-save-ga4-property').on('click', saveGA4Property);
        $('#tkd-save-ga4-manual').on('click', saveGA4ManualProperty);
        $('#tkd-skip-ga4').on('click', function () { doSaveProperty('skip', $(this)); });
        $('#tkd-save-gsc-property').on('click', saveGSCProperty);
        $('#tkd-save-gsc-manual').on('click', saveGSCManualProperty);
        $('#tkd-skip-gsc').on('click', function () { doSaveGSCProperty('skip', $(this)); });
        $('.tkd-export-btn').on('click', function () {
            exportCSV($(this).data('type'), currentPeriod);
        });
    });

    // ═══════════════════════════════════════════════════════════════
    // DATE RANGE HELPERS
    // ═══════════════════════════════════════════════════════════════

    var PERIOD_DAYS = { '7d': 7, '28d': 28, '90d': 90 };

    function formatDateLabel(dateStr) {
        var d = new Date(dateStr + 'T00:00:00');
        var months = [
            tkdT('Jan'), tkdT('Feb'), tkdT('Mar'), tkdT('Apr'), tkdT('May'), tkdT('Jun'),
            tkdT('Jul'), tkdT('Aug'), tkdT('Sep'), tkdT('Oct'), tkdT('Nov'), tkdT('Dec')
        ];
        return months[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear();
    }

    function updateDateRangeLabel(period, start, end) {
        var $label = $('#tkd-date-range-display');
        if (period === 'custom' && start && end) {
            $label.text(formatDateLabel(start) + ' \u2013 ' + formatDateLabel(end));
        } else {
            var days = PERIOD_DAYS[period] || 7;
            var endD = new Date();
            endD.setDate(endD.getDate() - 1);
            var startD = new Date(endD);
            startD.setDate(startD.getDate() - days + 1);
            var s = startD.toISOString().split('T')[0];
            var e = endD.toISOString().split('T')[0];
            $label.text(formatDateLabel(s) + ' \u2013 ' + formatDateLabel(e));
        }
    }

    function prefillCustomDates() {
        var endD = new Date();
        endD.setDate(endD.getDate() - 1);
        var startD = new Date(endD);
        startD.setDate(startD.getDate() - 27);

        var maxDate = endD.toISOString().split('T')[0];
        var minDate = new Date(endD);
        minDate.setDate(minDate.getDate() - 89);
        var minStr = minDate.toISOString().split('T')[0];

        var $start = $('#tkd-custom-start');
        var $end = $('#tkd-custom-end');
        $start.attr('min', minStr).attr('max', maxDate);
        $end.attr('min', minStr).attr('max', maxDate);

        if (customStartDate && customEndDate) {
            $start.val(customStartDate);
            $end.val(customEndDate);
        } else {
            $start.val(startD.toISOString().split('T')[0]);
            $end.val(maxDate);
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // REAL DATA — GA4 Property Selection
    // ═══════════════════════════════════════════════════════════════

    function loadGA4Properties() {
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_get_ga4_properties', nonce: turnkeydir_analytics_params.nonce },
            success: function (response) {
                var $select = $('#tkd-ga4-property-select');
                $select.empty();
                if (response.success && response.data.length > 0) {
                    $select.append('<option value="">' + turnkeydir_analytics_params.i18n.select_property + '</option>');
                    $.each(response.data, function (i, prop) {
                        var label = prop.display_name + ' (' + prop.property_id + ')';
                        if (prop.account_name) label = prop.account_name + ' / ' + label;
                        $select.append('<option value="' + prop.property_id + '">' + label + '</option>');
                    });
                    $select.on('change', function () { $('#tkd-save-ga4-property').prop('disabled', !$(this).val()); });
                } else if (!response.success && response.data) {
                    showGA4Error(typeof response.data === 'object' ? response.data.message : response.data);
                    $select.append('<option value="">' + turnkeydir_analytics_params.i18n.no_properties + '</option>');
                } else {
                    $select.append('<option value="">' + turnkeydir_analytics_params.i18n.no_properties + '</option>');
                }
            },
            error: function () {
                $('#tkd-ga4-property-select').empty()
                    .append('<option value="">' + turnkeydir_analytics_params.i18n.load_error + '</option>');
                showGA4Error(turnkeydir_analytics_params.i18n.load_error);
            }
        });
    }

    function showGA4Error(message) {
        $('#tkd-ga4-error-message').text(message);
        $('#tkd-ga4-error').show();
        $('#tkd-ga4-manual-entry').css({
            'background': '#f0f7ff', 'border': '2px solid #1A5BFA',
            'border-radius': '10px', 'padding': '20px', 'margin-top': '20px'
        });
    }

    function saveGA4Property() {
        var id = $('#tkd-ga4-property-select').val();
        if (!id) return;
        doSaveProperty(id, $(this));
    }

    function saveGA4ManualProperty() {
        var id = $('#tkd-ga4-manual-id').val().trim();
        if (!id) { alert(turnkeydir_analytics_params.i18n.enter_property_id || 'Please enter a GA4 Property ID.'); return; }
        doSaveProperty(id, $(this));
    }

    function doSaveProperty(propertyId, $btn) {
        $btn.prop('disabled', true).html('<span class="tkd-spinner"></span> ' + turnkeydir_analytics_params.i18n.saving);
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_save_ga4_property', nonce: turnkeydir_analytics_params.nonce, property_id: propertyId },
            success: function (r) {
                if (r.success) { location.reload(); }
                else { alert(typeof r.data === 'object' ? r.data.message || r.data : r.data); $btn.prop('disabled', false).text(turnkeydir_analytics_params.i18n.save_start); }
            },
            error: function () { alert(turnkeydir_analytics_params.i18n.save_error); $btn.prop('disabled', false).text(turnkeydir_analytics_params.i18n.save_start); }
        });
    }

    // ─── GSC Property Selection ─────────────────────────────────

    function loadGSCSites() {
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_get_gsc_sites', nonce: turnkeydir_analytics_params.nonce },
            success: function (response) {
                var $select = $('#tkd-gsc-property-select');
                $select.empty();
                if (response.success && response.data.sites && response.data.sites.length > 0) {
                    $select.append('<option value="">' + escHtml(tkdT('Select a site...')) + '</option>');
                    $.each(response.data.sites, function (i, site) {
                        var label = (site.siteUrl || '') + ' (' + (site.permissionLevel || '') + ')';
                        $select.append('<option value="' + escAttr(site.siteUrl || '') + '">' + escHtml(label) + '</option>');
                    });
                    $select.on('change', function () { $('#tkd-save-gsc-property').prop('disabled', !$(this).val()); });
                } else if (!response.success && response.data) {
                    $('#tkd-gsc-error-message').text(typeof response.data === 'object' ? response.data.message : response.data);
                    $('#tkd-gsc-error').show();
                    $select.append('<option value="">' + escHtml(tkdT('No sites found')) + '</option>');
                } else {
                    $select.append('<option value="">' + escHtml(tkdT('No sites found')) + '</option>');
                }
            },
            error: function () { $('#tkd-gsc-property-select').empty().append('<option value="">' + escHtml(tkdT('Failed to load sites')) + '</option>'); }
        });
    }

    function saveGSCProperty() { var u = $('#tkd-gsc-property-select').val(); if (!u) return; doSaveGSCProperty(u, $(this)); }

    function saveGSCManualProperty() {
        var u = $('#tkd-gsc-manual-url').val().trim();
        if (!u) { alert(tkdT('Please enter a Search Console property URL.')); return; }
        doSaveGSCProperty(u, $(this));
    }

    function doSaveGSCProperty(siteUrl, $btn) {
        $btn.prop('disabled', true).html('<span class="tkd-spinner"></span> ' + turnkeydir_analytics_params.i18n.saving);
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_save_gsc_property', nonce: turnkeydir_analytics_params.nonce, site_url: siteUrl },
            success: function (r) {
                if (r.success) { location.reload(); }
                else { alert(typeof r.data === 'object' ? r.data.message || r.data : r.data); $btn.prop('disabled', false).text(tkdT('Save & Continue')); }
            },
            error: function () { alert(tkdT('Failed to save. Please try again.')); $btn.prop('disabled', false).text(tkdT('Save & Continue')); }
        });
    }

    // ─── Data Loading ────────────────────────────────────────────

    function loadDashboardData(period, startDate, endDate) {
        var postData = {
            action: 'turnkeydir_analytics_get_data',
            nonce: turnkeydir_analytics_params.nonce,
            period: period
        };
        if (period === 'custom' && startDate && endDate) {
            postData.start_date = startDate;
            postData.end_date = endDate;
        }
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: postData,
            success: function (response) {
                if (!response.success) return;
                var d = response.data;
                renderKPIs(d.kpi);

                lastChartData = d.chart;
                renderChart(d.chart);

                $('#tkd-analytics-real-content .tkd-kpi-card').each(function () {
                    var m = $(this).data('metric');
                    if (m && activeMetrics[m]) $(this).addClass('tkd-kpi-active');
                    else $(this).removeClass('tkd-kpi-active');
                });

                renderTable('#tkd-queries-table', d.queries, renderQueryRow);
                renderTable('#tkd-pages-table', d.pages, renderPageRow);
                renderCountryList(d.countries);
                renderTable('#tkd-listings-table', d.listing_pages, renderListingRow);
                $('#tkd-last-sync-label').text(d.last_sync);

                if (typeof window.turnkeydirRenderMap === 'function') {
                    window.turnkeydirRenderMap(d.countries);
                }
            }
        });
    }

    // ─── KPI Rendering with Animated Counters ────────────────────

    function renderKPIs(kpi) {
        if (!kpi || !kpi.current) return;
        var c = kpi.current, p = kpi.previous;

        animateKPI('visitors', parseInt(c.visitors) || 0, calcChange(c.visitors, p.visitors));
        animateKPI('sessions', parseInt(c.sessions) || 0, calcChange(c.sessions, p.sessions));
        animateKPI('pageviews', parseInt(c.pageviews) || 0, calcChange(c.pageviews, p.pageviews));

        var bounceVal = (parseFloat(c.bounce_rate) * 100).toFixed(1);
        setKPI('bounce', bounceVal + '%', calcChange(p.bounce_rate, c.bounce_rate));

        animateKPI('clicks', parseInt(c.clicks) || 0, calcChange(c.clicks, p.clicks));
        animateKPI('impressions', parseInt(c.impressions) || 0, calcChange(c.impressions, p.impressions));

        var ctrVal = (parseFloat(c.avg_ctr) * 100).toFixed(2);
        setKPI('ctr', ctrVal + '%', calcChange(c.avg_ctr, p.avg_ctr));
        setKPI('position', parseFloat(c.avg_position).toFixed(1), calcChange(p.avg_position, c.avg_position));
    }

    function animateKPI(metric, target, change) {
        var $el = $('#kpi-' + metric);
        var duration = 600;
        var startTime = null;

        function step(ts) {
            if (!startTime) startTime = ts;
            var progress = Math.min((ts - startTime) / duration, 1);
            var eased = 1 - Math.pow(1 - progress, 3);
            $el.text(formatNumber(Math.floor(eased * target)));
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
        setChangeIndicator(metric, change);
    }

    function setKPI(metric, value, change) {
        $('#kpi-' + metric).text(value);
        setChangeIndicator(metric, change);
    }

    function setChangeIndicator(metric, change) {
        var $change = $('#kpi-' + metric + '-change');
        if (change === null || isNaN(change)) {
            $change.text('').removeClass('positive negative neutral');
            return;
        }
        var arrow = change > 0 ? '\u2191' : (change < 0 ? '\u2193' : '');
        var cls = change > 0 ? 'positive' : (change < 0 ? 'negative' : 'neutral');
        $change.text(arrow + ' ' + Math.abs(change).toFixed(1) + '%')
            .removeClass('positive negative neutral').addClass(cls);
    }

    function calcChange(current, previous) {
        current = parseFloat(current) || 0;
        previous = parseFloat(previous) || 0;
        if (previous === 0) return current > 0 ? 100 : null;
        return ((current - previous) / previous) * 100;
    }

    // ─── Chart Rendering (All 8 Metrics, Toggleable) ────────────

    function renderChart(data) {
        if (!data || data.length === 0) return;

        var labels = data.map(function (d) { return d.date; });
        var datasets = [];
        var needsRightAxis = false;

        var metricOrder = ['visitors', 'sessions', 'pageviews', 'clicks', 'impressions', 'bounce', 'ctr', 'position'];

        metricOrder.forEach(function (key) {
            if (!activeMetrics[key]) return;
            var cfg = METRIC_CONFIG[key];

            var values = data.map(function (d) {
                if (cfg.field === '_ctr') {
                    var imp = parseInt(d.gsc_impressions) || 0;
                    var clk = parseInt(d.gsc_clicks) || 0;
                    return imp > 0 ? parseFloat(((clk / imp) * 100).toFixed(2)) : 0;
                }
                if (cfg.isPercent) return parseFloat((parseFloat(d[cfg.field]) * 100).toFixed(2)) || 0;
                return parseInt(d[cfg.field]) || 0;
            });

            if (cfg.yAxis === 'y1') needsRightAxis = true;

            var ds = {
                label: cfg.label,
                data: values,
                yAxisID: cfg.yAxis
            };

            if (cfg.type === 'bar') {
                ds.type = 'bar';
                ds.backgroundColor = hexToRgba(cfg.color, 0.75);
                ds.hoverBackgroundColor = hexToRgba(cfg.color, 0.95);
                ds.borderRadius = 4;
                ds.borderSkipped = false;
                ds.order = 2;
            } else {
                ds.type = 'line';
                ds.borderColor = cfg.color;
                ds.backgroundColor = hexToRgba(cfg.color, 0.08);
                ds.fill = true;
                ds.tension = 0.35;
                ds.pointRadius = 0;
                ds.pointHoverRadius = 5;
                ds.borderWidth = 2;
                ds.order = 1;
            }

            datasets.push(ds);
        });

        var ctx = document.getElementById('tkd-traffic-chart');
        if (!ctx) return;
        if (trafficChart) trafficChart.destroy();

        trafficChart = new Chart(ctx.getContext('2d'), {
            type: 'bar',
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 14,
                            boxWidth: 8,
                            boxHeight: 8,
                            font: { size: 11 }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#1f2937',
                        titleFont: { size: 13 },
                        bodyFont: { size: 12 },
                        padding: 12,
                        cornerRadius: 8,
                        callbacks: {
                            title: function (items) {
                                if (!items.length) return '';
                                var parts = items[0].label.split('-');
                                return parts[1] + '/' + parts[2] + '/' + parts[0];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { size: 11 }, maxTicksLimit: 15,
                            callback: function (val) {
                                var label = this.getLabelForValue(val);
                                var parts = label.split('-');
                                return parts[1] + '/' + parts[2];
                            }
                        }
                    },
                    y: {
                        position: 'left', beginAtZero: true,
                        grid: { color: '#f3f4f6' },
                        ticks: { font: { size: 11 } }
                    },
                    y1: {
                        display: needsRightAxis,
                        position: 'right', beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        ticks: { font: { size: 11 }, color: '#8b5cf6' }
                    }
                }
            }
        });
    }

    function hexToRgba(hex, alpha) {
        var r = parseInt(hex.slice(1, 3), 16);
        var g = parseInt(hex.slice(3, 5), 16);
        var b = parseInt(hex.slice(5, 7), 16);
        return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
    }

    // ─── Country List Rendering (Visual with Flags) ──────────────

    var COUNTRY_FLAGS = {
        'afghanistan':'AF','albania':'AL','algeria':'DZ','andorra':'AD','angola':'AO','argentina':'AR',
        'armenia':'AM','australia':'AU','austria':'AT','azerbaijan':'AZ','bahamas':'BS','bahrain':'BH',
        'bangladesh':'BD','belarus':'BY','belgium':'BE','belize':'BZ','benin':'BJ','bhutan':'BT',
        'bolivia':'BO','bosnia and herzegovina':'BA','botswana':'BW','brazil':'BR','brunei':'BN',
        'bulgaria':'BG','burkina faso':'BF','burundi':'BI','cambodia':'KH','cameroon':'CM','canada':'CA',
        'chad':'TD','chile':'CL','china':'CN','colombia':'CO','congo':'CG','costa rica':'CR',
        'croatia':'HR','cuba':'CU','cyprus':'CY','czechia':'CZ','czech republic':'CZ',
        'denmark':'DK','dominican republic':'DO','ecuador':'EC','egypt':'EG','el salvador':'SV',
        'estonia':'EE','ethiopia':'ET','fiji':'FJ','finland':'FI','france':'FR','gabon':'GA',
        'georgia':'GE','germany':'DE','ghana':'GH','greece':'GR','guatemala':'GT','guinea':'GN',
        'haiti':'HT','honduras':'HN','hong kong':'HK','hungary':'HU','iceland':'IS','india':'IN',
        'indonesia':'ID','iran':'IR','iraq':'IQ','ireland':'IE','israel':'IL','italy':'IT',
        'ivory coast':'CI','jamaica':'JM','japan':'JP','jordan':'JO','kazakhstan':'KZ','kenya':'KE',
        'kuwait':'KW','laos':'LA','latvia':'LV','lebanon':'LB','libya':'LY','liechtenstein':'LI',
        'lithuania':'LT','luxembourg':'LU','madagascar':'MG','malaysia':'MY','mali':'ML','malta':'MT',
        'mauritius':'MU','mexico':'MX','moldova':'MD','monaco':'MC','mongolia':'MN','montenegro':'ME',
        'morocco':'MA','mozambique':'MZ','myanmar':'MM','namibia':'NA','nepal':'NP','netherlands':'NL',
        'new zealand':'NZ','nicaragua':'NI','niger':'NE','nigeria':'NG','north korea':'KP',
        'north macedonia':'MK','norway':'NO','oman':'OM','pakistan':'PK','panama':'PA','paraguay':'PY',
        'peru':'PE','philippines':'PH','poland':'PL','portugal':'PT','qatar':'QA','romania':'RO',
        'russia':'RU','rwanda':'RW','saudi arabia':'SA','senegal':'SN','serbia':'RS','singapore':'SG',
        'slovakia':'SK','slovenia':'SI','somalia':'SO','south africa':'ZA','south korea':'KR',
        'spain':'ES','sri lanka':'LK','sudan':'SD','sweden':'SE','switzerland':'CH','syria':'SY',
        'taiwan':'TW','tajikistan':'TJ','tanzania':'TZ','thailand':'TH','togo':'TG',
        'trinidad and tobago':'TT','tunisia':'TN','turkey':'TR','turkmenistan':'TM','uganda':'UG',
        'ukraine':'UA','united arab emirates':'AE','united kingdom':'GB','united states':'US',
        'uruguay':'UY','uzbekistan':'UZ','venezuela':'VE','vietnam':'VN','yemen':'YE',
        'zambia':'ZM','zimbabwe':'ZW','usa':'US','uk':'GB','uae':'AE',
        '(not set)':'XX','not set':'XX'
    };

    function countryToISO2(name) {
        if (!name) return 'XX';
        var lower = name.toLowerCase().trim();
        if (COUNTRY_FLAGS[lower]) return COUNTRY_FLAGS[lower];
        if (lower.length === 3) {
            var iso3map = {'usa':'US','gbr':'GB','deu':'DE','fra':'FR','jpn':'JP','chn':'CN','ind':'IN',
                'bra':'BR','can':'CA','aus':'AU','ita':'IT','esp':'ES','mex':'MX','kor':'KR','rus':'RU',
                'nld':'NL','tur':'TR','idn':'ID','che':'CH','arg':'AR','pol':'PL','swe':'SE','bel':'BE',
                'nor':'NO','aut':'AT','tha':'TH','sgp':'SG','mys':'MY','phl':'PH','col':'CO','zaf':'ZA',
                'egy':'EG','pak':'PK','bgd':'BD','vnm':'VN','ukr':'UA','rou':'RO','cze':'CZ','prt':'PT',
                'hun':'HU','isr':'IL','irl':'IE','fin':'FI','dnk':'DK','nzl':'NZ','chl':'CL','per':'PE',
                'nga':'NG','ken':'KE','gha':'GH','are':'AE','sau':'SA','qat':'QA','kwt':'KW','hrv':'HR',
                'bgr':'BG','srb':'RS','svk':'SK','ltu':'LT','lva':'LV','est':'EE','svn':'SI'};
            if (iso3map[lower]) return iso3map[lower];
        }
        return 'XX';
    }

    function isoToFlagEmoji(iso) {
        if (!iso || iso === 'XX' || iso.length !== 2) return '\uD83C\uDF10';
        var a = iso.toUpperCase().charCodeAt(0) - 65 + 0x1F1E6;
        var b = iso.toUpperCase().charCodeAt(1) - 65 + 0x1F1E6;
        return String.fromCodePoint(a) + String.fromCodePoint(b);
    }

    function renderCountryList(data) {
        var $list = $('#tkd-country-list');
        $list.empty();

        if (!data || data.length === 0) {
            $list.html('<div class="tkd-country-empty">' + turnkeydir_analytics_params.i18n.no_data + '</div>');
            return;
        }

        var limit = Math.min(data.length, 10);
        for (var i = 0; i < limit; i++) {
            var row = data[i];
            var name = row.country || '';
            if (name.length <= 3) { name = name.toUpperCase(); }
            else { name = name.charAt(0).toUpperCase() + name.slice(1); }

            var iso = countryToISO2(row.country);
            var flag = isoToFlagEmoji(iso);
            var users = parseInt(row.ga4_users) || 0;
            var sessions = parseInt(row.ga4_sessions) || 0;

            $list.append(
                '<div class="tkd-country-item">' +
                    '<span class="tkd-country-flag">' + flag + '</span>' +
                    '<div class="tkd-country-info">' +
                        '<div class="tkd-country-name">' + escHtml(name) + '</div>' +
                        '<div class="tkd-country-sessions">' + escHtml(tkdT('%s sessions', formatNumber(sessions))) + '</div>' +
                    '</div>' +
                    '<span class="tkd-country-badge">' + formatNumber(users) + '</span>' +
                '</div>'
            );
        }
    }

    window.turnkeydirCountryToISO2 = countryToISO2;

    // ─── Table Rendering ─────────────────────────────────────────

    function renderTable(selector, data, rowRenderer) {
        var $tbody = $(selector).find('tbody');
        $tbody.empty();
        if (!data || data.length === 0) {
            $tbody.append('<tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:20px;">' +
                turnkeydir_analytics_params.i18n.no_data + '</td></tr>');
            return;
        }
        $.each(data, function (i, row) { $tbody.append(rowRenderer(row)); });
    }

    function renderQueryRow(row) {
        return '<tr>' +
            '<td><span class="tkd-query-text">' + escHtml(row.query) + '</span></td>' +
            '<td>' + formatNumber(row.clicks) + '</td>' +
            '<td>' + formatNumber(row.impressions) + '</td>' +
            '<td>' + parseFloat(row.position).toFixed(1) + '</td>' +
            '</tr>';
    }

    function renderPageRow(row) {
        var path = row.page_url || '';
        try { path = new URL(path, window.location.origin).pathname; } catch (e) {}
        return '<tr>' +
            '<td><span class="tkd-page-text" title="' + escAttr(row.page_url) + '">' + escHtml(path) + '</span></td>' +
            '<td>' + formatNumber(parseInt(row.ga4_pageviews) || 0) + '</td>' +
            '<td>' + formatNumber(parseInt(row.ga4_users) || 0) + '</td>' +
            '<td>' + formatNumber(parseInt(row.gsc_clicks) || 0) + '</td>' +
            '<td>' + (parseFloat(row.gsc_position) > 0 ? parseFloat(row.gsc_position).toFixed(1) : '-') + '</td>' +
            '</tr>';
    }

    function renderListingRow(row) {
        var name = row.business_name || '-';
        var meta = [row.business_niche, row.city, row.state].filter(Boolean).join(', ');
        var views = parseInt(row.ga4_pageviews) || 0;
        var clicks = parseInt(row.gsc_clicks) || 0;
        var pos = parseFloat(row.gsc_position) || 0;
        return '<tr>' +
            '<td><div class="tkd-listing-name">' + escHtml(name) + '</div>' +
            (meta ? '<div class="tkd-listing-meta">' + escHtml(meta) + '</div>' : '') + '</td>' +
            '<td>' + formatNumber(views) + '</td>' +
            '<td>' + formatNumber(clicks) + '</td>' +
            '<td>' + (pos > 0 ? pos.toFixed(1) : '-') + '</td>' +
            '</tr>';
    }

    // ─── Sync Actions ────────────────────────────────────────────

    function triggerSync() {
        var $btn = $('#tkd-refresh-analytics');
        $btn.prop('disabled', true).html('<span class="tkd-spinner"></span> ' + turnkeydir_analytics_params.i18n.syncing);
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_analytics_sync', nonce: turnkeydir_analytics_params.nonce },
            success: function (r) {
                if (r.success) { $('#tkd-last-sync-label').text(r.data.last_sync); loadDashboardData(currentPeriod); }
                else { alert(r.data); }
            },
            error: function () { alert(turnkeydir_analytics_params.i18n.sync_error); },
            complete: function () {
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> ' + turnkeydir_analytics_params.i18n.refresh);
            }
        });
    }

    function triggerFirstSync() {
        var $btn = $('#tkd-first-sync-btn');
        $btn.prop('disabled', true).html('<span class="tkd-spinner"></span> ' + turnkeydir_analytics_params.i18n.fetching);
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: { action: 'turnkeydir_analytics_sync', nonce: turnkeydir_analytics_params.nonce },
            success: function (r) {
                if (r.success) {
                    $('#tkd-first-sync').hide();
                    $('#tkd-period-bar, #tkd-kpi-grid, #tkd-bento-chart-row, #tkd-bento-geo-row, #tkd-bento-listings-row').show();
                    updateDateRangeLabel(currentPeriod);
                    loadDashboardData(currentPeriod);
                } else {
                    alert(r.data);
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> ' + turnkeydir_analytics_params.i18n.fetch_data);
                }
            },
            error: function () {
                alert(turnkeydir_analytics_params.i18n.sync_error);
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> ' + turnkeydir_analytics_params.i18n.fetch_data);
            }
        });
    }

    // ─── CSV Export ──────────────────────────────────────────────

    function exportCSV(type, period) {
        var postData = {
            action: 'turnkeydir_analytics_export_csv',
            nonce: turnkeydir_analytics_params.nonce,
            type: type,
            period: period
        };
        if (period === 'custom' && customStartDate && customEndDate) {
            postData.start_date = customStartDate;
            postData.end_date = customEndDate;
        }
        $.ajax({
            url: turnkeydir_analytics_params.ajax_url, type: 'POST',
            data: postData,
            success: function (r) {
                if (r.success) {
                    var blob = new Blob([r.data.csv], { type: 'text/csv;charset=utf-8;' });
                    var link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = r.data.filename;
                    link.click();
                    URL.revokeObjectURL(link.href);
                }
            }
        });
    }

    // ─── Utilities ───────────────────────────────────────────────

    function formatNumber(num) {
        num = parseInt(num) || 0;
        if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
        if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
        return num.toLocaleString();
    }

    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        // Also escape quotes: the result is used inside attribute values too.
        return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function escAttr(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

})(jQuery);
