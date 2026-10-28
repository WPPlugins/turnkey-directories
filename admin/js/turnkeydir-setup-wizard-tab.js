/* TURNKEYDIR Setup Wizard tab script. Externalized from admin/partials/tabs/setup-wizard.php for WordPress.org compliance.
 * "Run full setup again" clears the setup progress only (TURNKEYDIR_Installation_Wizard::reset_progress()):
 * the Google connection, Mapillary key, listings and scrape results are kept.
 * The spinner styles live in admin/css/turnkeydir-admin-extracted.css. */
(function($) {
    'use strict';

    var L = window.turnkeydirSetupWizardTab || {};

    $(document).ready(function() {
        // #tkd-restart-wizard ("Run full setup again"); #tkd-reset-wizard is
        // the id older versions of the tab used.
        $('#tkd-restart-wizard, #tkd-reset-wizard').on('click', function(e) {
            e.preventDefault();

            if (!window.confirm(L.confirmRestart)) {
                return;
            }

            var $button = $(this);
            var original = $button.contents().clone();
            $button.prop('disabled', true).empty().append(
                $('<span class="dashicons dashicons-update tkd-spin" aria-hidden="true"></span>'),
                document.createTextNode(' ' + (L.resetting || ''))
            );

            function restore() {
                $button.prop('disabled', false).empty().append(original);
            }

            $.ajax({
                url: window.ajaxurl,
                type: 'POST',
                data: {
                    action: 'turnkeydir_restart_wizard',
                    nonce: L.nonce
                },
                success: function(response) {
                    if (response && response.success) {
                        window.location.href = (response.data && response.data.redirect) || L.redirectUrl;
                    } else {
                        window.alert((response && response.data) || L.failedReset);
                        restore();
                    }
                },
                error: function() {
                    window.alert(L.networkError);
                    restore();
                }
            });
        });
    });
})(jQuery);
