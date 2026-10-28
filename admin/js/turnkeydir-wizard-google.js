/**
 * TURNKEYDIR Wizard — Google connect step.
 * Externalized from admin/partials/wizard-google.php for WordPress.org compliance.
 * Localized strings are provided via window.turnkeydirWizardGoogle (wp_add_inline_script).
 */
(function($) {
    'use strict';

    var L = window.turnkeydirWizardGoogle || {};

    /* The Google callback URL is fixed (it is registered at Google), so it
     * cannot carry this page's return=dashboard flag: copy the flag from this
     * (opener) page onto the redirect, so "Back to dashboard" still shows. */
    function keepReturnFlag(path) {
        try {
            var ret = new URLSearchParams(window.location.search).get('return');
            if (!ret) { return path; }
            var url = new URL(path, window.location.origin);
            url.searchParams.set('return', ret);
            return url.pathname + url.search;
        } catch (e) {
            return path;
        }
    }

    /* ── OAuth popup completion (this window IS the popup) ──
     * The OAuth callback redirects the popup to the wizard page with
     * popup=1&oauth=<result>. Notify the opener and close; the opener
     * navigates itself to show the connected state. */
    (function() {
        var params = new URLSearchParams(window.location.search);
        if (params.get('popup') !== '1' || !params.get('oauth')) { return; }
        if (!window.opener || window.opener.closed) { return; }
        try {
            params.delete('popup');
            var redirect = window.location.pathname + '?' + params.toString();
            window.opener.postMessage({ type: 'turnkeydir_oauth_complete', success: params.get('oauth') === 'success', redirect: redirect }, window.location.origin);
            window.close();
        } catch (e) {
            /* Opener unreachable: this window already shows the wizard, so just continue. */
        }
    })();

    $(document).ready(function() {

        /* ── Copy to clipboard ── */
        $('.tkd-copy-btn').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var text = $btn.data('copy');
            var orig = $btn.html();

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    copyOk($btn, orig);
                }).catch(function() {
                    fallback(text, $btn, orig);
                });
            } else {
                fallback(text, $btn, orig);
            }
        });

        function copyOk($btn, orig) {
            $btn.addClass('copied').html('<span class="dashicons dashicons-yes"></span> ' + L.copied);
            setTimeout(function() { $btn.removeClass('copied').html(orig); }, 2000);
        }

        function fallback(text, $btn, orig) {
            var $t = $('<textarea>');
            $('body').append($t);
            $t.val(text).select();
            try { document.execCommand('copy'); copyOk($btn, orig); }
            catch(e) { alert(L.manualCopy + text); }
            $t.remove();
        }

        /* ── Save credentials form ── */
        $(document).on('submit', '#tkd-google-credentials-form', function(e) {
            e.preventDefault();
            var cid = $('#turnkeydir_google_client_id').val().trim();
            var csec = $('#turnkeydir_google_client_secret').val().trim();
            var $btn = $('#tkd-save-credentials');
            var orig = $btn.html();

            if (!cid || !csec) { alert(L.enterBoth); return; }
            if (!cid.endsWith('.apps.googleusercontent.com')) { alert(L.clientIdSuffix); return; }

            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update tkd-spin"></span> ' + L.saving);

            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'turnkeydir_save_google_credentials', client_id: cid, client_secret: csec, nonce: turnkeydir_wizard_params.nonce },
                success: function(r) {
                    if (r.success) { alert(L.credSaved); window.location.reload(); }
                    else { alert(L.errorPrefix + (r.data || L.failedSave)); $btn.prop('disabled', false).html(orig); }
                },
                error: function() { alert(L.networkRetry); $btn.prop('disabled', false).html(orig); }
            });
        });

        /* ── Connect Google — popup ── */
        $(document).on('click', '#tkd-connect-google', function(e) {
            e.preventDefault();
            var authUrl = $(this).data('auth-url');
            if (!authUrl) { alert(L.oauthUrlMissing); return; }

            var w = 500, h = 650;
            var left = (screen.width - w) / 2, top = (screen.height - h) / 2;
            var popup = window.open(authUrl, 'Google OAuth', 'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top + ',scrollbars=yes,resizable=yes');
            if (!popup) { alert(L.popupBlocked); return; }

            var $wait = $('<div class="tkd-wizard-info" style="margin-top:10px;text-align:center;"><span class="dashicons dashicons-update tkd-spin"></span> <p>' + L.waitingAuth + '</p></div>');
            $('.tkd-connect-action').after($wait);

            var redirected = false;
            window.addEventListener('message', function(ev) {
                if (ev.origin !== window.location.origin) return;
                if (ev.data && ev.data.type === 'turnkeydir_oauth_complete') {
                    redirected = true;
                    $wait.remove();
                    // Navigate to the wizard URL the popup landed on (same-origin
                    // path built by our own callback) to show the connected state.
                    var target = ev.data.redirect;
                    if (typeof target === 'string' && target.charAt(0) === '/' && target.charAt(1) !== '/') {
                        window.location.href = keepReturnFlag(target);
                    } else {
                        window.location.reload();
                    }
                }
            });

            var poll = setInterval(function() {
                try {
                    if (popup.closed) {
                        clearInterval(poll);
                        $wait.remove();
                        if (!redirected) { setTimeout(function() { if (!redirected) window.location.reload(); }, 1500); }
                    }
                } catch(e) {}
            }, 500);
        });

        /* ── Disconnect Google ── */
        $(document).on('click', '#tkd-disconnect-google', function(e) {
            e.preventDefault();
            if (!confirm(L.confirmDisconnect)) return;
            var $btn = $(this), orig = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update tkd-spin"></span> ' + L.disconnecting);

            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'turnkeydir_google_disconnect', nonce: turnkeydir_wizard_params.nonce },
                success: function(r) { if (r.success) window.location.reload(); else { alert(r.data || L.failedDisconnect); $btn.prop('disabled', false).html(orig); } },
                error: function() { alert(L.networkError); $btn.prop('disabled', false).html(orig); }
            });
        });

        /* ── Clear credentials ── */
        $(document).on('click', '#tkd-clear-google-credentials', function(e) {
            e.preventDefault();
            if (!confirm(L.confirmClear)) return;
            var $btn = $(this), orig = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update tkd-spin"></span> ' + L.clearing);

            $.ajax({
                url: ajaxurl, type: 'POST',
                data: { action: 'turnkeydir_clear_google_credentials', nonce: turnkeydir_wizard_params.nonce },
                success: function(r) { if (r.success) { alert(L.credCleared); window.location.reload(); } else { alert(r.data || L.failed); $btn.prop('disabled', false).html(orig); } },
                error: function() { alert(L.networkError); $btn.prop('disabled', false).html(orig); }
            });
        });

    });
})(jQuery);
