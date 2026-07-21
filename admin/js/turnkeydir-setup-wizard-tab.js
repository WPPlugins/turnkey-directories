/* TURNKEYDIR Setup Wizard tab script. Externalized from admin/partials/tabs/setup-wizard.php for WordPress.org compliance. Behavior unchanged. */
(function($) {
    'use strict';
    
    $(document).ready(function() {
        // Restart wizard button (both #tkd-restart-wizard and #tkd-reset-wizard)
        $('#tkd-restart-wizard, #tkd-reset-wizard').on('click', function(e) {
            e.preventDefault();
            
            if (!confirm(window.turnkeydirSetupWizardTab.confirmRestart)) {
                return;
            }
            
            var $button = $(this);
            var originalHtml = $button.html();
            $button.prop('disabled', true).html('<span class="dashicons dashicons-update tkd-spin"></span> ' + window.turnkeydirSetupWizardTab.resetting);
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'turnkeydir_restart_wizard',
                    nonce: window.turnkeydirSetupWizardTab.nonce
                },
                success: function(response) {
                    if (response.success) {
                        window.location.href = window.turnkeydirSetupWizardTab.redirectUrl;
                    } else {
                        alert(response.data || window.turnkeydirSetupWizardTab.failedReset);
                        $button.prop('disabled', false).html(originalHtml);
                    }
                },
                error: function() {
                    alert(window.turnkeydirSetupWizardTab.networkError);
                    $button.prop('disabled', false).html(originalHtml);
                }
            });
        });
    });
    
    // Spinner animation
    var style = document.createElement('style');
    style.textContent = '@keyframes tkd-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } } .tkd-spin { animation: tkd-spin 1s linear infinite; display: inline-block; }';
    document.head.appendChild(style);
})(jQuery);
