/**
 * TURNKEYDIR Sitemap tab.
 * Externalized from admin/partials/tabs/sitemap.php for WordPress.org compliance.
 * Localized values are provided via window.turnkeydirSitemapTab (wp_add_inline_script).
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

    var L = window.turnkeydirSitemapTab || {};
    var nonce = L.nonce;

    function showMsg(text, type) {
        var cls = type === 'error' ? 'notice-error' : (type === 'success' ? 'notice-success' : 'notice-info');
        $('#tkd-sm-message').html(
            '<div class="notice ' + cls + ' is-dismissible" style="margin:12px 0;"><p>' + text + '</p>' +
            '<button type="button" class="notice-dismiss"></button></div>'
        ).show();
    }

    // Delegated dismiss handler for the notices rendered into #tkd-sm-message.
    $('#tkd-sm-message').on('click', '.notice-dismiss', function() {
        $(this).parent().remove();
    });

    // Regenerate
    $('#tkd-sm-regenerate').on('click', function() {
        var $btn = $(this);
        if (!confirm(L.confirmRegenerate)) return;
        $btn.prop('disabled', true).find('.dashicons').addClass('spin');
        showMsg(L.regenerating, 'info');

        $.post(ajaxurl, { action: 'turnkeydir_regenerate_sitemap', nonce: nonce }, function(r) {
            if (r.success) {
                showMsg(L.regenerateSuccess, 'success');
                setTimeout(function() { location.reload(); }, 1200);
            } else {
                showMsg(r.data || L.regenerateError, 'error');
                $btn.prop('disabled', false).find('.dashicons').removeClass('spin');
            }
        }).fail(function() {
            showMsg(L.requestFailedRetry, 'error');
            $btn.prop('disabled', false).find('.dashicons').removeClass('spin');
        });
    });

    // Submit to search engines
    $('#tkd-sm-submit').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).find('.dashicons').addClass('spin');
        showMsg(L.submitting, 'info');

        $.post(ajaxurl, { action: 'turnkeydir_submit_sitemap', nonce: nonce }, function(r) {
            if (r.success && r.data.engines) {
                var html = '';
                $.each(r.data.engines, function(engine, info) {
                    var icon = info.success
                        ? '<span class="dashicons dashicons-yes-alt" style="color:#10B981;"></span>'
                        : '<span class="dashicons dashicons-warning" style="color:#F59E0B;"></span>';
                    var line = '<strong>' + engine.charAt(0).toUpperCase() + engine.slice(1) + ':</strong> ' + info.message;
                    if (info.link) {
                        line += ' <a href="' + info.link + '" target="_blank" rel="noopener" style="font-weight:600;">' + (info.link_label || tkdT('Open')) + ' &rarr;</a>';
                    }
                    html += '<div style="display:flex;align-items:center;gap:8px;margin:6px 0;">' + icon + line + '</div>';
                });
                $('#tkd-sm-message').html('<div class="notice notice-success is-dismissible" style="margin:12px 0;padding:12px 16px;">' + html + '<button type="button" class="notice-dismiss"></button></div>').show();
            } else {
                showMsg(r.data || L.error, 'error');
            }
            $btn.prop('disabled', false).find('.dashicons').removeClass('spin');
        }).fail(function() {
            showMsg(L.requestFailedRetry, 'error');
            $btn.prop('disabled', false).find('.dashicons').removeClass('spin');
        });
    });

    // Copy URL
    $('#tkd-sm-copy-url').on('click', function() {
        var url = $(this).data('url');
        var $feedback = $(this).find('.tkd-sm-copy-feedback');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function() {
                $feedback.text(L.copied).addClass('tkd-sm-copied');
                setTimeout(function() { $feedback.text(L.copy).removeClass('tkd-sm-copied'); }, 2000);
            });
        } else {
            var $tmp = $('<input>').val(url).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            $feedback.text(L.copied).addClass('tkd-sm-copied');
            setTimeout(function() { $feedback.text(L.copy).removeClass('tkd-sm-copied'); }, 2000);
        }
    });

    // Save settings
    $('#tkd-sm-save-settings').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(ajaxurl, {
            action: 'turnkeydir_save_sitemap_settings',
            nonce: nonce,
            robots_txt: $('#tkd-sm-set-robots').is(':checked') ? 'true' : 'false'
        }, function(r) {
            showMsg(r.success ? r.data.message : (r.data || L.error), r.success ? 'success' : 'error');
            $btn.prop('disabled', false);
        }).fail(function() {
            showMsg(L.requestFailed, 'error');
            $btn.prop('disabled', false);
        });
    });
});
