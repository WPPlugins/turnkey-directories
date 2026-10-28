/**
 * TURNKEYDIR Settings tab.
 * Externalized from admin/partials/tabs/settings.php for WordPress.org compliance.
 * Localized values are provided via window.turnkeydirSettingsTab (wp_add_inline_script).
 */
jQuery(document).ready(function($) {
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

    // Keep the open sub-tab in the address bar (tab=settings&subtab=<key>,
    // other arguments kept) so a refresh returns to it — settings.php reads
    // ?subtab= on load. replaceState, not pushState: the Back button is
    // unaffected.
    function rememberSubtab(key) {
        if (!key || !window.history || typeof window.history.replaceState !== 'function' || typeof window.URL !== 'function') {
            return;
        }
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', 'settings');
            url.searchParams.set('subtab', key);
            window.history.replaceState(window.history.state, '', url.toString());
        } catch (err) {
            // Old browser or an unusual URL: switching still works, the
            // sub-tab just isn't remembered on refresh.
        }
    }

    $btns.on('click', function() {
        var key = String($(this).attr('data-subtab') || '');
        activateSubtab(key);
        rememberSubtab(key);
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
                    alert(tkdT('Error: %s', (r && r.data) || tkdT('Unknown')));
                }
            },
            error: function(xhr, status, err) {
                alert(tkdT('Save failed: %s', err || status));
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

    /* ---- Street-view photos (Settings > Integrations) ----
     * Refresh Images starts a recheck; progress and Pause/Resume live in
     * this card through window.TKDMapillaryProgress.
     */
    var M = window.TKDMapillaryProgress;

    function setStats(s) {
        if (!s) return;
        $('#tkd-stat-coverage').text(s.coverage + '%');
        $('#tkd-stat-with-images').text(Number(s.with_images).toLocaleString());
        $('#tkd-stat-no-coverage').text(Number(s.no_coverage).toLocaleString());
    }

    function setRefreshBusy(on) {
        $('#tkd-refresh-mapillary').prop('disabled', on)
            .find('.dashicons').toggleClass('dashicons-update-spin', on);
    }

    var wasRunning = false;
    function follow(s) {
        if (!s) return;
        setRefreshBusy(s.status === 'running');
        if (s.stats) setStats(s.stats);
        if (wasRunning && s.status === 'done') {
            M.wantStats(true);
        }
        wasRunning = s.status === 'running' || s.status === 'paused';
    }

    if (M && $('#tkd-mapillary-stats').length) {
        $(document).on('turnkeydir:mapillary-fast', function(e, s) { follow(s); });
        follow(M.state());
        M.wantStats(true);
    }

    $('#tkd-refresh-mapillary').on('click', function() {
        if (!M) return;
        if (!confirm(tkdT('Look for street-view photos again for every listing with a map location? The photos shown now stay until a newer one is found. This runs in the background, so you can leave this page.'))) return;
        setRefreshBusy(true);
        M.start('recheck').always(function() {
            follow(M.state());
        });
    });

});
