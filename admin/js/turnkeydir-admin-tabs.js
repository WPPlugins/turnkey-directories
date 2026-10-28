/**
 * Admin Tabs JavaScript
 * Tab switching, floating save bar, count-up animation, toast notifications
 */
(function($) {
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

    $(document).ready(function() {
        var $wrapper = $('.tkd-tabs-wrapper');
        if ($wrapper.length) {
            var currentTab = $wrapper.attr('data-current-tab');
            if (currentTab) {
                $wrapper.find('.tkd-tab').removeClass('active');
                $wrapper.find('.tkd-tab[data-tab="' + currentTab + '"]').addClass('active');
            }
        }

        $('.tkd-tab').on('click', function(e) {
            // Full-page navigation via anchor href
        });

        initFloatingSaveBar();
        initCountUp();
    });

    /* ── Floating Save Bar ── */
    function initFloatingSaveBar() {
        // Settings forms only. Modal forms (plan editor, upgrade-product
        // editor, …) are excluded on purpose: a modal carries its own Save
        // button, and the floating bar must never appear behind — or proxy
        // a click into — an open modal.
        var modalForms = '.tkd-modal-overlay form, [id*="-modal"] form';
        var $forms = $('.tkd-subtab-panel form, .tkd-settings-card form, .tkd-tab-panel form')
            .not(modalForms);
        if (!$forms.length) return;

        var $bar = $('<div class="tkd-floating-save" id="tkd-floating-save">' +
            '<span class="tkd-floating-save-text">' + tkdT('You have unsaved changes') + '</span>' +
            '<button type="button" class="tkd-floating-discard-btn">' + tkdT('Discard') + '</button>' +
            '<button type="button" class="tkd-floating-save-btn">' + tkdT('Save Changes') + '</button>' +
            '</div>');
        $('body').append($bar);

        // Show or hide the bar. While it is shown the page keeps room for it
        // at the bottom (body class, see turnkeydir-ui-components.css), so
        // the last fields and buttons of a screen can still be scrolled above
        // it instead of sitting under it (on phones the bar is ~150px tall).
        function showBar(show) {
            $bar.toggleClass('tkd-visible', show);
            $('body').toggleClass('tkd-floating-save-open', show);
        }

        // One key per control: radios of a group and a checkbox with its
        // hidden "0" twin share a name, so the type (and a radio's value)
        // are part of the key.
        function fieldKey(fi, el, index) {
            var $el = $(el);
            var name = $el.attr('name') || $el.attr('id') || '';
            var key = fi + '_' + name + '|' + (el.type || '');
            if ($el.is(':radio')) {
                key += '|' + $el.val();
            }
            if (!name) {
                key += '#' + index; // unnamed helper control (e.g. a colour picker)
            }
            return key;
        }

        var initialValues = {};
        $forms.each(function(fi) {
            $(this).find('input, select, textarea').each(function(index) {
                var key = fieldKey(fi, this, index);
                if ($(this).is(':checkbox') || $(this).is(':radio')) {
                    initialValues[key] = $(this).is(':checked');
                } else {
                    initialValues[key] = $(this).val();
                }
            });
        });

        // The form whose fields actually changed — the save proxy targets
        // THIS form, not blindly the first form on the page (a tab can hold
        // several forms: settings + an action form like import/block-IP).
        var $dirtyForm = null;

        function checkChanges() {
            var changed = false;
            $dirtyForm = null;
            $forms.each(function(fi) {
                var formChanged = false;
                $(this).find('input, select, textarea').each(function(index) {
                    var key = fieldKey(fi, this, index);
                    var current;
                    if ($(this).is(':checkbox') || $(this).is(':radio')) {
                        current = $(this).is(':checked');
                    } else {
                        current = $(this).val();
                    }
                    if (initialValues.hasOwnProperty(key) && initialValues[key] !== current) {
                        changed = true;
                        formChanged = true;
                    }
                });
                if (formChanged && !$dirtyForm) {
                    $dirtyForm = $(this);
                }
            });
            showBar(changed);
        }

        $forms.on('input change', 'input, select, textarea', checkChanges);

        $bar.on('click', '.tkd-floating-save-btn', function() {
            // Look for a real submit control in the CHANGED form first.
            // Some panels use type="submit", others use AJAX-driven
            // buttons with class names like `.tkd-save-settings-btn`,
            // `.tkd-kw-settings-save-btn`, `.tkd-kw-sync-btn`. Try
            // each in priority order, then fall back to a form submit
            // event so any custom handler attached to the form still
            // fires. Without these fallbacks the floating Save bar
            // appears but does nothing on AJAX-driven settings panels.
            // The in-form lookup deliberately ignores visibility — the
            // in-tab save buttons are hidden by CSS (the floating bar is
            // the single visible save control) but still receive the
            // proxied click. The page-wide fallback never reaches into a
            // modal: modals keep their own save buttons.
            var $scope = ($dirtyForm && $dirtyForm.length) ? $dirtyForm : $forms.first();
            var selectors = [
                'input[type="submit"]',
                'button[type="submit"]',
                '.tkd-save-settings-btn',
                '.tkd-kw-settings-save-btn',
                '.tkd-btn-primary[data-action="save"]'
            ];
            for (var i = 0; i < selectors.length; i++) {
                var $target = $scope.find(selectors[i]).first();
                if (!$target.length) {
                    // Some AJAX save buttons live OUTSIDE the form.
                    $target = $(selectors[i]).not('.tkd-modal-overlay *, [id*="-modal"] *').filter(':visible').first();
                }
                if ($target.length) {
                    $target.trigger('click');
                    return;
                }
            }
            $scope.trigger('submit');
        });

        $bar.on('click', '.tkd-floating-discard-btn', function() {
            $forms.each(function(fi) {
                $(this).find('input, select, textarea').each(function(index) {
                    var key = fieldKey(fi, this, index);
                    if (initialValues.hasOwnProperty(key)) {
                        if ($(this).is(':checkbox') || $(this).is(':radio')) {
                            $(this).prop('checked', initialValues[key]).trigger('change');
                        } else {
                            $(this).val(initialValues[key]).trigger('change');
                        }
                    }
                });
            });
            showBar(false);
        });

        // After a successful AJAX save, the form values become the
        // new "initial" baseline so the floating bar dismisses
        // itself. Listen for the toast we know fires on save.
        $(document).on('turnkeydir:settings-saved turnkeydir:keywords-saved', function() {
            initialValues = {};
            $forms.each(function(fi) {
                $(this).find('input, select, textarea').each(function(index) {
                    var key = fieldKey(fi, this, index);
                    if ($(this).is(':checkbox') || $(this).is(':radio')) {
                        initialValues[key] = $(this).is(':checked');
                    } else {
                        initialValues[key] = $(this).val();
                    }
                });
            });
            showBar(false);
        });
    }

    /* ── Number Count-Up ── */
    function initCountUp() {
        var $targets = $('.tkd-count-up, .tkd-stat-value, .tkd-stat-number, .tkd-idx-metric-num, .tkd-sm-metric-num');
        if (!$targets.length) return;

        $targets.each(function() {
            var $el = $(this);
            var text = $el.text().trim();
            var match = text.match(/^([$€£]?)([0-9,]+)(\.\d+)?(%?)$/);
            if (!match) return;

            var prefix = match[1] || '';
            var raw = parseInt(match[2].replace(/,/g, ''), 10);
            var decimals = match[3] || '';
            var suffix = match[4] || '';
            if (isNaN(raw) || raw === 0) return;

            $el.data('tkd-counted', true);
            var duration = Math.min(800, Math.max(300, raw * 2));
            var start = performance.now();

            function step(now) {
                var elapsed = now - start;
                var progress = Math.min(elapsed / duration, 1);
                var eased = 1 - Math.pow(1 - progress, 3);
                var current = Math.round(eased * raw);
                $el.text(prefix + current.toLocaleString() + decimals + suffix);
                if (progress < 1) requestAnimationFrame(step);
            }

            $el.text(prefix + '0' + decimals + suffix);
            requestAnimationFrame(step);
        });
    }

    /* ── Toast Notification System ── */
    window.turnkeydirToast = function(message, type, duration) {
        type = type || 'info';
        duration = duration || 3500;

        var $container = $('#tkd-toast-container');
        if (!$container.length) {
            $container = $('<div class="tkd-toast-container" id="tkd-toast-container"></div>');
            $('body').append($container);
        }

        var iconMap = {
            success: '&#10003;',
            error:   '&#10007;',
            info:    'i',
            warning: '!'
        };

        var $toast = $(
            '<div class="tkd-toast tkd-toast-' + type + '">' +
                '<span class="tkd-toast-icon">' + (iconMap[type] || 'i') + '</span>' +
                '<span class="tkd-toast-message">' + message + '</span>' +
                '<button class="tkd-toast-close">&times;</button>' +
            '</div>'
        );

        $container.append($toast);
        requestAnimationFrame(function() {
            $toast.addClass('tkd-toast-show');
        });

        var timer = setTimeout(function() { dismiss(); }, duration);

        $toast.on('click', '.tkd-toast-close', function() {
            clearTimeout(timer);
            dismiss();
        });

        function dismiss() {
            $toast.removeClass('tkd-toast-show').addClass('tkd-toast-exit');
            setTimeout(function() { $toast.remove(); }, 400);
        }
    };

})(jQuery);
