/**
 * TurnKey Directories 2.0 - Installation Wizard JavaScript
 *
 * Handles wizard navigation, step validation, AJAX saves,
 * accordion sub-steps, and UI interactions.
 *
 * @package TurnKey_Directories
 * @since 2.0.0
 */
(function($) {
    'use strict';

    var wizard = {
        currentStep: 1,
        totalSteps: 5,
        nonce: '',
        stepNonce: '',
        ajaxurl: '',
        strings: {},
        saving: false
    };

    /* ── Initialise on ready ─────────────────────────────── */
    $(document).ready(function() {
        if (typeof turnkeydir_wizard_params !== 'undefined') {
            wizard.nonce      = turnkeydir_wizard_params.nonce || '';
            wizard.stepNonce  = turnkeydir_wizard_params.step_nonce || '';
            wizard.ajaxurl    = turnkeydir_wizard_params.ajaxurl || ajaxurl;
            wizard.currentStep = turnkeydir_wizard_params.step || 1;
            wizard.totalSteps  = turnkeydir_wizard_params.total_steps || 5;
            wizard.strings     = turnkeydir_wizard_params.strings || {};
        }

        initWizard();
        initAccordion();
    });

    /* ══════════════════════════════════════════════════════
       CORE WIZARD LOGIC
       ══════════════════════════════════════════════════════ */

    function initWizard() {
        /* Next button */
        $('.tkd-wizard-next').on('click', function(e) {
            e.preventDefault();
            if (wizard.saving) return;
            var $btn = $(this);
            if (validateCurrentStep()) {
                saveStepAndContinue($btn, getNextStep());
            }
        });

        /* Save step button */
        $('.tkd-wizard-save-step').on('click', function(e) {
            e.preventDefault();
            if (wizard.saving) return;
            var $btn  = $(this);
            var step  = parseInt($btn.data('step')) || wizard.currentStep;
            if (validateStep(step)) {
                saveStep(step, function() {
                    var next = step + 1;
                    if (next <= wizard.totalSteps) {
                        window.location.href = getStepUrl(next);
                    }
                }, $btn);
            }
        });

        /* Skip step */
        $('.tkd-wizard-skip-step').on('click', function(e) {
            e.preventDefault();
            window.location.href = getStepUrl(getNextStep());
        });

        /* Import option selection */
        $('.tkd-import-option').on('click', function() {
            var $opt = $(this);
            if ($opt.find('.button').length === 0) {
                $('.tkd-import-option').removeClass('selected');
                $opt.addClass('selected');
                $('.tkd-wizard-next').show();
            }
        });

        initStepHandlers();
    }

    /* ══════════════════════════════════════════════════════
       ACCORDION SUB-STEPS
       ══════════════════════════════════════════════════════ */

    function initAccordion() {
        var $container = $('#tkd-google-accordion, #tkd-mapillary-accordion');
        if (!$container.length) return;

        /* Restore progress from sessionStorage */
        restoreAccordionState($container);

        /* Header click toggles */
        $container.on('click', '.tkd-accordion-header', function() {
            var $item = $(this).closest('.tkd-substep-accordion');
            if ($item.hasClass('tkd-substep-collapsed')) return;
            toggleAccordion($container, $item);
        });

        /* "I've done this — Next" button */
        $container.on('click', '.tkd-substep-advance', function(e) {
            e.stopPropagation();
            var $item     = $(this).closest('.tkd-substep-accordion');
            var nextId    = $(this).data('next');
            var $next     = $container.find('[data-substep="' + nextId + '"]');

            markDone($item);

            if ($next.length) {
                activateStep($container, $next);
            }

            saveAccordionState($container);
        });
    }

    /**
     * Toggle an accordion item open/closed
     */
    function toggleAccordion($container, $item) {
        if ($item.hasClass('tkd-substep-active')) {
            /* Collapse */
            $item.removeClass('tkd-substep-active');
            updateStatus($item, 'Pending');
        } else {
            /* Collapse all others, expand this one */
            $container.find('.tkd-substep-accordion').not($item).each(function() {
                if (!$(this).hasClass('tkd-substep-done')) {
                    $(this).removeClass('tkd-substep-active');
                }
            });
            activateStep($container, $item);
        }
    }

    /**
     * Activate a specific accordion step
     */
    function activateStep($container, $item) {
        $container.find('.tkd-substep-accordion').not('.tkd-substep-done').removeClass('tkd-substep-active');
        $item.removeClass('tkd-substep-collapsed').addClass('tkd-substep-active');
        updateStatus($item, 'Current');

        /* Smooth scroll into view */
        setTimeout(function() {
            $('html, body').animate({
                scrollTop: $item.offset().top - 80
            }, 350);
        }, 100);
    }

    /**
     * Mark an accordion step as done
     */
    function markDone($item) {
        $item.removeClass('tkd-substep-active tkd-substep-collapsed').addClass('tkd-substep-done');
        var $num = $item.find('.tkd-accordion-number');
        $num.html('<span class="dashicons dashicons-yes" style="font-size:18px;width:18px;height:18px;"></span>');
        updateStatus($item, 'Done');
    }

    /**
     * Update the status badge text
     */
    function updateStatus($item, text) {
        $item.find('.tkd-accordion-status').text(text);
    }

    /* ── Session persistence ─────────────────────────────── */

    function saveAccordionState($container) {
        var state = {};
        $container.find('.tkd-substep-accordion').each(function() {
            var id = $(this).data('substep');
            if ($(this).hasClass('tkd-substep-done'))   state[id] = 'done';
            else if ($(this).hasClass('tkd-substep-active')) state[id] = 'active';
            else state[id] = 'collapsed';
        });
        try {
            sessionStorage.setItem('turnkeydir_accordion_' + getCurrentStep(), JSON.stringify(state));
        } catch(e) {}
    }

    function restoreAccordionState($container) {
        try {
            var raw = sessionStorage.getItem('turnkeydir_accordion_' + getCurrentStep());
            if (!raw) return;
            var state = JSON.parse(raw);
            $container.find('.tkd-substep-accordion').each(function() {
                var id = $(this).data('substep');
                if (!state[id]) return;
                $(this).removeClass('tkd-substep-active tkd-substep-collapsed tkd-substep-done');
                if (state[id] === 'done') {
                    markDone($(this));
                } else if (state[id] === 'active') {
                    $(this).addClass('tkd-substep-active');
                    updateStatus($(this), 'Current');
                } else {
                    $(this).addClass('tkd-substep-collapsed');
                    updateStatus($(this), 'Pending');
                }
            });
        } catch(e) {}
    }

    /* ══════════════════════════════════════════════════════
       STEP-SPECIFIC HANDLERS
       ══════════════════════════════════════════════════════ */

    function initStepHandlers() {
        switch (getCurrentStep()) {
            case 2: initGoogleStep();        break;
            case 3: initMapillaryStep();     break;
            case 4: initDataImportStep();    break;
        }
    }

    function initGoogleStep() { /* Handlers live in template script block */ }

    function initMapillaryStep() {
        $('#mapillary_api_key').on('blur', function() {
            var $input = $(this);
            var val    = $input.val().trim();
            if (val && !val.startsWith('MLY|')) {
                $input.addClass('error');
                showFieldError($input, 'API key should start with "MLY|"');
            } else {
                $input.removeClass('error');
                hideFieldError($input);
            }
        });
    }

    function initDataImportStep() { /* Handlers in template */ }

    /* ══════════════════════════════════════════════════════
       VALIDATION
       ══════════════════════════════════════════════════════ */

    function validateCurrentStep() {
        return validateStep(getCurrentStep());
    }

    function validateStep(step) {
        var isValid = true;
        var errors  = [];

        switch (step) {
            case 3:
                var key = $('#mapillary_api_key').val().trim();
                if (key && !key.startsWith('MLY|')) {
                    errors.push('Mapillary API key should start with "MLY|".');
                    isValid = false;
                }
                break;
        }

        if (!isValid && errors.length) showStepErrors(errors);
        return isValid;
    }

    /* ══════════════════════════════════════════════════════
       AJAX SAVE
       ══════════════════════════════════════════════════════ */

    function saveStep(step, callback, $button) {
        if (wizard.saving) return;
        wizard.saving = true;

        var originalText;
        if ($button) {
            $button.prop('disabled', true);
            originalText = $button.text();
            $button.text(wizard.strings.saving || 'Saving...');
        }

        $.ajax({
            url: wizard.ajaxurl || ajaxurl,
            type: 'POST',
            data: {
                action: 'turnkeydir_wizard_save_step',
                nonce:  wizard.nonce,
                step:   step,
                data:   getStepData(step)
            },
            success: function(r) {
                wizard.saving = false;
                if (r.success) {
                    if (callback) callback();
                } else {
                    showStepErrors([r.data || wizard.strings.error || 'An error occurred. Please try again.']);
                    if ($button) $button.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                wizard.saving = false;
                showStepErrors(['Network error. Please check your connection and try again.']);
                if ($button) $button.prop('disabled', false).text(originalText);
            }
        });
    }

    function saveStepAndContinue($button, nextStep) {
        saveStep(getCurrentStep(), function() {
            window.location.href = getStepUrl(nextStep);
        }, $button);
    }

    function getStepData(step) {
        var data = {};
        switch (step) {
            case 3:
                data.mapillary_api_key = $('#mapillary_api_key').val().trim();
                break;
        }
        return data;
    }

    /* ══════════════════════════════════════════════════════
       HELPERS
       ══════════════════════════════════════════════════════ */

    function getCurrentStep() {
        var params = new URLSearchParams(window.location.search);
        return parseInt(params.get('step')) || 1;
    }

    function getNextStep() {
        var cur = getCurrentStep();
        return cur < wizard.totalSteps ? cur + 1 : wizard.totalSteps;
    }

    function getStepUrl(step) {
        /* Step navigation persists progress server-side, so every step URL
           must carry the nonce checked in handle_wizard_actions(). */
        var url = window.location.href.split('?')[0] + '?page=turnkeydir-wizard&step=' + step;
        if (wizard.stepNonce) {
            url += '&_wpnonce=' + encodeURIComponent(wizard.stepNonce);
        }
        return url;
    }

    function showStepErrors(errors) {
        $('.tkd-wizard-step-errors').remove();
        if (!errors.length) return;

        var html = '<div class="tkd-wizard-step-errors tkd-wizard-error">';
        html += '<span class="dashicons dashicons-warning"></span><div><ul>';
        errors.forEach(function(e) { html += '<li>' + escapeHtml(e) + '</li>'; });
        html += '</ul></div></div>';

        $('.tkd-wizard-step-content h2').first().after(html);
        $('html, body').animate({ scrollTop: $('.tkd-wizard-step-errors').offset().top - 50 }, 300);
    }

    function showFieldError($input, msg) {
        hideFieldError($input);
        $('<span class="tkd-field-error"></span>')
            .text(msg)
            .css({ color: '#d63638', display: 'block', marginTop: '5px', fontSize: '12px' })
            .insertAfter($input);
    }

    function hideFieldError($input) {
        $input.siblings('.tkd-field-error').remove();
    }

    function escapeHtml(text) {
        var d = document.createElement('div');
        d.textContent = text;
        return d.innerHTML;
    }

    function showLoading(msg) {
        $('.tkd-wizard-content').append(
            '<div class="tkd-wizard-loading"><div class="tkd-loading-spinner"></div><p>' + (msg || 'Loading...') + '</p></div>'
        );
    }

    function hideLoading() {
        $('.tkd-wizard-loading').remove();
    }

    /* ── Public API ──────────────────────────────────────── */
    window.TURNKEYDIRWizard = {
        getCurrentStep: getCurrentStep,
        getNextStep:    getNextStep,
        getStepUrl:     getStepUrl,
        saveStep:       saveStep,
        validateStep:   validateStep,
        showLoading:    showLoading,
        hideLoading:    hideLoading,
        initAccordion:  initAccordion
    };

})(jQuery);
