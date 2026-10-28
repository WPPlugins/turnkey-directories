/* TURNKEYDIR Add Listing — AJAX submit for the manual "Add New Listing" form.
 * Externalized .js (no inline script) for WordPress.org compliance.
 *
 * Messages are built with DOM methods (text through .text()), never from
 * raw HTML. Opened from the setup wizard (?from=wizard, P.wizard_mode), a
 * saved listing shows "Listing created" with Continue setup / Add another /
 * Edit this listing; otherwise the page goes on to the listing editor.
 */
(function ($) {
    'use strict';

    var P = window.turnkeydir_add_params || {};
    var isSaving = false;
    var SVG_NS = 'http://www.w3.org/2000/svg';

    /* A copy restored from the back/forward cache could show a half-finished
       "Creating listing..." state: load the page fresh instead. */
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            window.location.reload();
        }
    });

    // Icon shapes (24×24, stroked), drawn with createElementNS.
    var icons = {
        success: [
            ['path', { d: 'M22 11.08V12a10 10 0 11-5.93-9.14' }],
            ['polyline', { points: '22 4 12 14.01 9 11.01' }]
        ],
        error: [
            ['path', { d: 'M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z' }],
            ['line', { x1: '12', y1: '9', x2: '12', y2: '13' }],
            ['line', { x1: '12', y1: '17', x2: '12.01', y2: '17' }]
        ],
        info: [
            ['circle', { cx: '12', cy: '12', r: '10' }],
            ['line', { x1: '12', y1: '16', x2: '12', y2: '12' }],
            ['line', { x1: '12', y1: '8', x2: '12.01', y2: '8' }]
        ]
    };

    function svgIcon(type) {
        var svg = document.createElementNS(SVG_NS, 'svg');
        var attrs = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' };
        Object.keys(attrs).forEach(function (k) { svg.setAttribute(k, attrs[k]); });
        (icons[type] || icons.info).forEach(function (shape) {
            var el = document.createElementNS(SVG_NS, shape[0]);
            Object.keys(shape[1]).forEach(function (k) { el.setAttribute(k, shape[1][k]); });
            svg.appendChild(el);
        });
        return svg;
    }

    function noticeShell(type) {
        return $('<div></div>')
            .addClass('tkd-el-notice tkd-el-notice-' + (icons[type] ? type : 'info'))
            .attr('role', type === 'error' ? 'alert' : 'status')
            .append($('<span class="tkd-el-icon tkd-el-notice-icon"></span>').append(svgIcon(type)));
    }

    function showMessage(type, text) {
        var $box = $('#tkd-messages');
        if (!$box.length) {
            return;
        }
        $box.empty().append(noticeShell(type).append($('<span></span>').text(String(text))));
    }

    /* Wizard mode: what next after a listing was created. */
    function showCreated(response, resetForm) {
        var $box = $('#tkd-messages');
        if (!$box.length) {
            return;
        }
        var data = (response && response.data) || {};
        var $actions = $('<div class="tkd-el-notice-actions"></div>');

        if (P.wizard_continue_url) {
            $actions.append(
                $('<a class="tkd-el-btn tkd-el-btn-primary"></a>').attr('href', P.wizard_continue_url).text(P.continue_setup || 'Continue setup')
            );
        }
        $actions.append(
            $('<button type="button" class="tkd-el-btn tkd-el-add-another"></button>').text(P.add_another || 'Add another').on('click', resetForm)
        );
        if (typeof data.redirect === 'string' && data.redirect) {
            $actions.append(
                $('<a class="tkd-el-btn"></a>').attr('href', data.redirect).text(P.edit_listing || 'Edit this listing')
            );
        }

        $box.empty().append(
            noticeShell('success').addClass('tkd-el-notice-created').append(
                $('<div class="tkd-el-notice-body"></div>').append(
                    $('<strong class="tkd-el-notice-title"></strong>').text(P.listing_created || 'Listing created'),
                    $actions
                )
            )
        );

        $('html, body').animate({ scrollTop: Math.max(0, $box.offset().top - 50) }, 300);
        $actions.find('a, button').first().trigger('focus');
    }

    $(document).ready(function () {
        var $form = $('#tkd-add-listing-form');
        var $btn = $('#tkd-create-btn');
        var original = $btn.contents().clone();

        function restoreButton() {
            $btn.prop('disabled', false).empty().append(original.clone());
        }

        // "Add another": a clean form, ready for the next listing.
        function resetForm() {
            if ($form.length) {
                $form[0].reset();
            }
            $('#tkd-messages').empty();
            isSaving = false;
            restoreButton();
            $('html, body').animate({ scrollTop: 0 }, 200);
            $form.find('input:not([type="hidden"]), textarea').first().trigger('focus');
        }

        $form.on('submit', function (e) {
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
            $btn.prop('disabled', true).empty().append(
                $('<span class="tkd-el-spinner"></span>'),
                document.createTextNode(' ' + (P.create_in_progress || 'Creating...'))
            );

            showMessage('info', P.create_in_progress || 'Creating...');

            $.ajax({
                url: P.ajax_url,
                type: 'POST',
                data: $(this).serialize() + '&action=turnkeydir_create_listing',
                dataType: 'json',
                success: function (response) {
                    if (response && response.success) {
                        if (P.wizard_mode) {
                            // The Create button stays off until "Add another"
                            // resets the form (no accidental duplicate), and
                            // says the listing was created instead of spinning.
                            $btn.prop('disabled', true).empty().append(
                                $('<span class="tkd-el-icon"></span>').append(svgIcon('success')),
                                document.createTextNode(' ' + (P.listing_created || 'Listing created'))
                            );
                            showCreated(response, resetForm);
                            return;
                        }
                        showMessage('success', (response.data && response.data.message) || P.create_complete || 'Listing created.');
                        if (response.data && response.data.redirect) {
                            setTimeout(function () {
                                window.location.href = response.data.redirect;
                            }, 1000);
                            return;
                        }
                        isSaving = false;
                        restoreButton();
                    } else {
                        isSaving = false;
                        restoreButton();
                        var msg = (response && typeof response.data === 'string') ? response.data : (P.create_error || 'Create failed.');
                        showMessage('error', msg);
                    }
                },
                error: function () {
                    isSaving = false;
                    restoreButton();
                    showMessage('error', P.create_error || 'Create failed.');
                }
            });
        });
    });

})(jQuery);
