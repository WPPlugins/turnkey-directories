/* TURNKEYDIR Add Listing — AJAX submit for the manual "Add New Listing" form.
 * Externalized .js (no inline script) for WordPress.org compliance.
 */
(function ($) {
    'use strict';

    var P = window.turnkeydir_add_params || {};
    var isSaving = false;

    var icons = {
        success: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        error:   '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        info:    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
    };

    function showMessage(type, text) {
        var $box = $('#tkd-messages');
        if (!$box.length) {
            return;
        }
        var icon = icons[type] || icons.info;
        $box.html(
            '<div class="tkd-el-message tkd-el-message-' + type + '">' +
            '<span class="tkd-el-icon">' + icon + '</span>' +
            '<span>' + text + '</span></div>'
        );
    }

    $(document).ready(function () {
        $('#tkd-add-listing-form').on('submit', function (e) {
            e.preventDefault();
            if (isSaving) {
                return;
            }

            // Let the browser's native required-field validation run first.
            var formEl = this;
            if (formEl.checkValidity && !formEl.checkValidity()) {
                if (formEl.reportValidity) {
                    formEl.reportValidity();
                }
                return;
            }

            isSaving = true;
            var $btn = $('#tkd-create-btn');
            var originalHtml = $btn.html();

            $btn.prop('disabled', true).html(
                '<span class="tkd-el-spinner"></span> ' + (P.create_in_progress || 'Creating...')
            );

            showMessage('info', P.create_in_progress || 'Creating...');

            $.ajax({
                url: P.ajax_url,
                type: 'POST',
                data: $(this).serialize() + '&action=turnkeydir_create_listing',
                dataType: 'json',
                success: function (response) {
                    if (response && response.success) {
                        showMessage('success', (response.data && response.data.message) || P.create_complete || 'Listing created.');
                        if (response.data && response.data.redirect) {
                            setTimeout(function () {
                                window.location.href = response.data.redirect;
                            }, 1000);
                            return;
                        }
                    } else {
                        isSaving = false;
                        $btn.prop('disabled', false).html(originalHtml);
                        var msg = (response && response.data) ? response.data : (P.create_error || 'Create failed.');
                        showMessage('error', msg);
                    }
                },
                error: function () {
                    isSaving = false;
                    $btn.prop('disabled', false).html(originalHtml);
                    showMessage('error', P.create_error || 'Create failed.');
                }
            });
        });
    });

})(jQuery);
