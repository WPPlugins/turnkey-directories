/**
 * TURNKEYDIR Settings tab.
 * Externalized from admin/partials/tabs/settings.php for WordPress.org compliance.
 * Localized values are provided via window.turnkeydirSettingsTab (wp_add_inline_script).
 */
jQuery(document).ready(function($) {
    var L = window.turnkeydirSettingsTab || {};

    /* ---- Sub-tab switching ---- */
    var $btns = $('.tkd-subtab-btn');
    var $panels = $('.tkd-subtab-panel');

    function activateSubtab(key) {
        $btns.removeClass('active').attr('aria-selected', 'false');
        $panels.removeClass('active');
        $btns.filter('[data-subtab="' + key + '"]').addClass('active').attr('aria-selected', 'true');
        $panels.filter('[data-subtab="' + key + '"]').addClass('active');
    }

    $btns.on('click', function() {
        activateSubtab($(this).data('subtab'));
    });

    /* Prevent native form submission — we handle save via AJAX */
    $('#tkd-settings-form').on('submit', function(e) { e.preventDefault(); });

    /* ---- AJAX Settings Save ---- */
    function turnkeydirSaveSettings($btn) {
        if ($btn.data('saving')) return;
        $btn.data('saving', true);
        var origText = $btn.text();
        $btn.prop('disabled', true).text(L.saving);

        var data = $('#tkd-settings-form').serialize();
        data += '&action=turnkeydir_save_settings';

        jQuery.ajax({
            url: window.ajaxurl,
            method: 'POST',
            data: data,
            dataType: 'json',
            success: function(r) {
                if (r && r.success) {
                    var $n = $('.tkd-settings-saved-notice');
                    if (!$n.length) {
                        $n = $('<div class="tkd-settings-saved-notice" style="background:#f0fdf4;border:1px solid #bbf7d0;border-left:4px solid #22c55e;color:#15803d;padding:10px 14px;border-radius:6px;margin-bottom:16px;font-size:13px;display:flex;align-items:center;gap:8px;"></div>');
                        $n.append('<span class="dashicons dashicons-yes-alt" style="font-size:18px;width:18px;height:18px;"></span>');
                        $n.append('<span class="tkd-notice-msg"></span>');
                        $('.tkd-tab-header').after($n);
                    }
                    $n.find('.tkd-notice-msg').text(r.data.message || L.settingsSaved);
                    $n.hide().slideDown(200);
                    setTimeout(function() { $n.slideUp(300); }, 4000);
                    // PR-19a (audit §11 follow-up): notify the
                    // floating "unsaved changes" bar so it can
                    // dismiss itself and re-snapshot baseline values.
                    $(document).trigger('turnkeydir:settings-saved');
                } else {
                    alert('Error: ' + ((r && r.data) || 'Unknown'));
                }
            },
            error: function(xhr, status, err) {
                alert('Save failed: ' + (err || status));
            },
            complete: function() {
                $btn.prop('disabled', false).text(origText).data('saving', false);
            }
        });
    }

    /* Delegated save-button handler (v3.0.5: the inline-onclick fallback was removed) */
    $(document).on('click', '.tkd-save-settings-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        turnkeydirSaveSettings($(this));
        return false;
    });

    /* ---- Color picker sync ---- */
    var hexRegex = /^#[0-9a-fA-F]{6}$/;

    function syncFromNative(e) {
        var $native = $(e.target);
        var color = $native.val();
        var $group = $native.closest('.tkd-color-picker-group');
        $group.find('.tkd-color-hex').val(color);
        $group.find('.tkd-color-swatch').css('background-color', color);
    }

    function syncFromHex(e) {
        var $hex = $(e.target);
        var val = $hex.val().trim();
        if (val.length && val.charAt(0) !== '#') { val = '#' + val; }
        if (!hexRegex.test(val)) return;
        $hex.val(val);
        var $group = $hex.closest('.tkd-color-picker-group');
        $group.find('.tkd-color-native').val(val);
        $group.find('.tkd-color-swatch').css('background-color', val);
    }

    $(document).on('input change', '.tkd-color-native', syncFromNative);
    $(document).on('change blur', '.tkd-color-hex', syncFromHex);
    $(document).on('keydown', '.tkd-color-hex', function(e) { if (e.key === 'Enter') { e.preventDefault(); syncFromHex(e); } });
    $(document).on('click', '.tkd-color-swatch', function(e) {
        $(e.target).closest('.tkd-color-picker-group').find('.tkd-color-native').trigger('click');
    });

    /* ---- Mapillary processing ---- */
    var turnkeydirNonce = L.nonce;
    var active = false;
    var statsTimer = null;
    var processXhr = null;

    function setStats(s) {
        if (!s) return;
        $('#tkd-stat-coverage').text(s.coverage + '%');
        $('#tkd-stat-with-images').text(Number(s.with_images).toLocaleString());
        $('#tkd-stat-no-coverage').text(Number(s.no_coverage).toLocaleString());
    }

    function notice(msg, type) {
        var $n = $('#tkd-mapillary-notice');
        if (!msg) { $n.slideUp(150); return; }
        var colors = {
            info:    { bg: '#EFF7FB', border: '#3a82e4', text: '#1d4ed8' },
            success: { bg: '#f0fdf4', border: '#22c55e', text: '#15803d' },
            warning: { bg: '#fffbeb', border: '#f59e0b', text: '#b45309' },
            error:   { bg: '#fef2f2', border: '#ef4444', text: '#b91c1c' }
        };
        var c = colors[type] || colors.info;
        $n.html(msg)
          .css({ background: c.bg, borderLeft: '3px solid ' + c.border, color: c.text })
          .slideDown(150);
    }

    function setRunningUI(on) {
        var $btn = $('#tkd-refresh-mapillary');
        var $stop = $('#tkd-stop-mapillary');
        if (on) {
            $btn.prop('disabled', true).find('.dashicons').addClass('dashicons-update-spin');
            $stop.show();
        } else {
            $btn.prop('disabled', false).find('.dashicons').removeClass('dashicons-update-spin');
            $stop.hide();
        }
    }

    function startStatsPoller() { stopStatsPoller(); refreshStats(); statsTimer = setInterval(refreshStats, 2000); }
    function stopStatsPoller() { if (statsTimer) { clearInterval(statsTimer); statsTimer = null; } }

    function refreshStats() {
        $.ajax({
            url: ajaxurl, type: 'POST', timeout: 5000,
            data: { action: 'turnkeydir_mapillary_status', nonce: turnkeydirNonce },
            success: function(r) {
                if (!r.success) return;
                setStats(r.data.stats);
                var s = r.data.stats;
                var checked = s.with_images + s.no_coverage + s.errors;
                var total = s.total_with_coords;
                var pct = total > 0 ? Math.round((checked / total) * 100) : 0;
                if (active) { notice('Processing images&hellip; ' + pct + '%', 'info'); }
                if (!r.data.running && active) {
                    stop();
                    notice('Complete &mdash; ' + s.with_images + ' images found across ' + total + ' listings.', 'success');
                }
            }
        });
    }

    function startProcessing() { active = true; processNext(); }

    function processNext() {
        if (!active) return;
        if (processXhr) { processXhr.abort(); processXhr = null; }
        processXhr = $.ajax({
            url: ajaxurl, type: 'POST', timeout: 15000,
            data: { action: 'turnkeydir_process_mapillary_one', nonce: turnkeydirNonce },
            success: function(r) {
                processXhr = null;
                if (!active) return;
                setTimeout(processNext, (r.data && r.data.retrying) ? 1500 : 300);
            },
            error: function() {
                processXhr = null;
                if (!active) return;
                setTimeout(processNext, 1000);
            }
        });
    }

    function stop() {
        active = false;
        stopStatsPoller();
        if (processXhr) { processXhr.abort(); processXhr = null; }
        setRunningUI(false);
    }

    $.ajax({
        url: ajaxurl, type: 'POST', timeout: 5000,
        data: { action: 'turnkeydir_mapillary_status', nonce: turnkeydirNonce },
        success: function(r) {
            if (r.success && r.data.running) {
                setStats(r.data.stats);
                setRunningUI(true);
                startStatsPoller();
                startProcessing();
            }
        }
    });

    $('#tkd-refresh-mapillary').on('click', function() {
        if (active) return;
        if (!confirm('This will reset all Mapillary images and re-fetch them.\nKeep this tab open while processing.\nContinue?')) return;
        setRunningUI(true);
        notice('Resetting&hellip;', 'info');
        $.ajax({
            url: ajaxurl, type: 'POST', timeout: 30000,
            data: { action: 'turnkeydir_refresh_mapillary', nonce: turnkeydirNonce, mode: 'reset' },
            success: function(r) {
                if (!r.success) { setRunningUI(false); notice('Error: ' + (r.data || 'Unknown'), 'error'); return; }
                setStats(r.data.stats);
                if (!r.data.total) { setRunningUI(false); notice('No listings with coordinates.', 'warning'); return; }
                startStatsPoller();
                startProcessing();
            },
            error: function(x, s, e) { setRunningUI(false); notice('Network error: ' + e, 'error'); }
        });
    });

    $('#tkd-stop-mapillary').on('click', function() {
        stop();
        $.ajax({
            url: ajaxurl, type: 'POST', timeout: 5000,
            data: { action: 'turnkeydir_stop_mapillary', nonce: turnkeydirNonce },
            success: function(r) { if (r.data) setStats(r.data.stats); notice('Processing paused.', 'warning'); }
        });
    });

});
