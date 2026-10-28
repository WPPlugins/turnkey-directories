/**
 * TurnKey Directories 2.0 - Installation Wizard JavaScript
 *
 * Handles wizard navigation, step validation, AJAX saves,
 * accordion sub-steps, the "Exit setup" dialog and UI interactions.
 *
 * Behaviour is keyed by step SLUG (turnkeydir_wizard_params.slug / .steps),
 * not by step number: add-ons insert their own steps, which shifts the
 * numbers. Next/Skip/Previous links come from the server (next_url /
 * prev_url), which skips sub-steps such as the Pro column-mapping step.
 *
 * @package TurnKey_Directories
 * @since 2.0.0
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

    var wizard = {
        currentStep: 1,
        totalSteps: 5,
        slug: '',
        steps: {},
        substeps: {},
        nonce: '',
        stepNonce: '',
        leaveNonce: '',
        ajaxurl: '',
        nextUrl: '',
        prevUrl: '',
        exitUrl: '',
        activities: [],
        returnDashboard: false,
        strings: {},
        saving: false,
        busy: false,
        busyLabel: '',
        leaveLoading: false,
        exitRetried: false
    };

    // sessionStorage key: "Exit setup" was clicked on a page whose security
    // tokens had expired; the reloaded page carries on with the exit.
    var EXIT_RETRY_KEY = 'turnkeydir_wizard_exit_retry';

    /* A page restored from the back/forward cache would show stale status
       (an import that has since finished, a step already saved): reload. */
    window.addEventListener('pageshow', function(e) {
        if (e.persisted) {
            window.location.reload();
        }
    });

    /* ── Initialise on ready ─────────────────────────────── */
    $(document).ready(function() {
        var p = window.turnkeydir_wizard_params;
        if (p) {
            wizard.nonce           = p.nonce || '';
            wizard.stepNonce       = p.step_nonce || '';
            wizard.leaveNonce      = p.leave_nonce || '';
            wizard.ajaxurl         = p.ajaxurl || window.ajaxurl || '';
            wizard.currentStep     = parseInt(p.step, 10) || 1;
            wizard.totalSteps      = parseInt(p.total_steps, 10) || 5;
            wizard.steps           = (p.steps && typeof p.steps === 'object') ? p.steps : {};
            wizard.substeps        = (p.substeps && typeof p.substeps === 'object' && !Array.isArray(p.substeps)) ? p.substeps : {};
            wizard.slug            = p.slug || wizard.steps[wizard.currentStep] || '';
            wizard.nextUrl         = p.next_url || '';
            wizard.prevUrl         = p.prev_url || '';
            wizard.exitUrl         = p.exit_url || '';
            wizard.activities      = Array.isArray(p.activities) ? p.activities : [];
            // wp_localize_script turns a top-level boolean into '1' / ''.
            wizard.returnDashboard = !!p.return_dashboard && p.return_dashboard !== '0';
            wizard.strings         = p.strings || {};
        }

        initWizard();
        initAccordion();
        initToolbar();
        initLeave();
    });

    /* ══════════════════════════════════════════════════════
       CORE WIZARD LOGIC
       ══════════════════════════════════════════════════════ */

    function initWizard() {
        /* Next button (welcome step: "Start guided setup") */
        $('.tkd-wizard-next').on('click', function(e) {
            e.preventDefault();
            if (wizard.saving) return;
            var $btn = $(this);
            if (validateCurrentStep()) {
                saveStepAndContinue($btn);
            }
        });

        /* Save step button */
        $('.tkd-wizard-save-step').on('click', function(e) {
            e.preventDefault();
            if (wizard.saving) return;
            var $btn  = $(this);
            var step  = parseInt($btn.data('step'), 10) || wizard.currentStep;
            if (validateStep(step)) {
                saveStep(step, function(r) {
                    navigateTo((r && r.data && r.data.next_url) || wizard.nextUrl);
                }, $btn);
            }
        });

        /* Skip step: links carry the server's next_url already; a button
           (older add-on markup) goes there too, never to "step + 1". */
        $('.tkd-wizard-skip-step').on('click', function(e) {
            if (this.tagName === 'A' && this.getAttribute('href')) {
                return;
            }
            e.preventDefault();
            if (wizard.nextUrl) {
                navigateTo(wizard.nextUrl);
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
            updateStatus($item, tkdT('Pending'));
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
        updateStatus($item, tkdT('Current'));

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
        $num.empty().append($('<span class="dashicons dashicons-yes tkd-accordion-done-icon" aria-hidden="true"></span>'));
        updateStatus($item, tkdT('Done'));
    }

    /**
     * Update the status badge text
     */
    function updateStatus($item, text) {
        $item.find('.tkd-accordion-status').text(text);
    }

    /* ── Session persistence (keyed by step slug) ─────────── */

    function accordionKey() {
        return 'turnkeydir_accordion_' + (getCurrentSlug() || getCurrentStep());
    }

    function saveAccordionState($container) {
        var state = {};
        $container.find('.tkd-substep-accordion').each(function() {
            var id = $(this).data('substep');
            if ($(this).hasClass('tkd-substep-done'))   state[id] = 'done';
            else if ($(this).hasClass('tkd-substep-active')) state[id] = 'active';
            else state[id] = 'collapsed';
        });
        try {
            sessionStorage.setItem(accordionKey(), JSON.stringify(state));
        } catch(e) {}
    }

    function restoreAccordionState($container) {
        try {
            var raw = sessionStorage.getItem(accordionKey());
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
                    updateStatus($(this), tkdT('Current'));
                } else {
                    $(this).addClass('tkd-substep-collapsed');
                    updateStatus($(this), tkdT('Pending'));
                }
            });
        } catch(e) {}
    }

    /* ══════════════════════════════════════════════════════
       STEP-SPECIFIC HANDLERS
       ══════════════════════════════════════════════════════ */

    function initStepHandlers() {
        switch (getCurrentSlug()) {
            case 'google':      initGoogleStep();     break;
            case 'mapillary':   initMapillaryStep();  break;
            case 'data-import': initDataImportStep(); break;
        }
    }

    function initGoogleStep() { /* Handlers live in turnkeydir-wizard-google.js */ }

    function initMapillaryStep() {
        $('#mapillary_api_key').on('blur', function() {
            var $input = $(this);
            var val    = $input.val().trim();
            if (val && val.indexOf('MLY|') !== 0) {
                $input.addClass('error');
                showFieldError($input, tkdT('API key should start with "MLY|"'));
            } else {
                $input.removeClass('error');
                hideFieldError($input);
            }
        });
    }

    function initDataImportStep() { /* Cards act through their own buttons (add-ons bind them). */ }

    /* ══════════════════════════════════════════════════════
       VALIDATION
       ══════════════════════════════════════════════════════ */

    function validateCurrentStep() {
        return validateStep(getCurrentStep());
    }

    function validateStep(step) {
        var isValid = true;
        var errors  = [];

        switch (slugOf(step)) {
            case 'mapillary':
                var key = ($('#mapillary_api_key').val() || '').trim();
                if (key && key.indexOf('MLY|') !== 0) {
                    errors.push(tkdT('Mapillary API key should start with "MLY|".'));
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

    /**
     * Save a step over AJAX.
     *
     * @param {number}   step
     * @param {Function} callback Called with the response on success.
     * @param {jQuery}   $button  Shows "Saving..." while the request runs.
     * @param {Function} onFail   Optional: called instead of showing the
     *                            error (the button stays busy).
     */
    function saveStep(step, callback, $button, onFail) {
        if (wizard.saving) return;
        wizard.saving = true;

        var originalText;
        if ($button) {
            $button.prop('disabled', true).addClass('is-busy');
            originalText = $button.contents().clone();
            $button.text(wizard.strings.saving || 'Saving...');
        }

        function restoreButton() {
            if ($button) {
                $button.prop('disabled', false).removeClass('is-busy').empty().append(originalText);
            }
        }

        var data = {
            action: 'turnkeydir_wizard_save_step',
            nonce:  wizard.nonce,
            step:   step,
            data:   getStepData(step)
        };
        if (wizard.returnDashboard) {
            data['return'] = 'dashboard';
        }

        $.ajax({
            url: wizard.ajaxurl || window.ajaxurl,
            type: 'POST',
            data: data,
            success: function(r) {
                wizard.saving = false;
                if (r && r.success) {
                    if (callback) callback(r);
                } else if (onFail) {
                    onFail();
                } else {
                    showStepErrors([(r && r.data) || wizard.strings.error || 'An error occurred. Please try again.']);
                    restoreButton();
                }
            },
            error: function() {
                wizard.saving = false;
                if (onFail) {
                    onFail();
                    return;
                }
                showStepErrors([tkdT('Network error. Please check your connection and try again.')]);
                restoreButton();
            }
        });
    }

    function saveStepAndContinue($button) {
        // A link knows where it goes (the welcome step's guided start) and
        // goes there even if the save is refused (an expired page, a
        // blocked admin-ajax): the link itself records the step. Otherwise
        // follow the server's next step.
        var href = ($button && $button.is('a')) ? $button.attr('href') : '';
        saveStep(getCurrentStep(), function(r) {
            navigateTo(href || (r && r.data && r.data.next_url) || wizard.nextUrl || getStepUrl(getNextStep()));
        }, $button, href ? function() { navigateTo(href); } : null);
    }

    function getStepData(step) {
        var data = {};
        switch (slugOf(step)) {
            case 'mapillary':
                data.mapillary_api_key = ($('#mapillary_api_key').val() || '').trim();
                break;
        }
        return data;
    }

    /* ══════════════════════════════════════════════════════
       TOOLBAR
       ══════════════════════════════════════════════════════ */

    /* On narrow screens the section pills scroll sideways: bring the
       current one into view, and any pill that gets keyboard focus (with
       room for its focus ring). */
    function initToolbar() {
        var list = document.querySelector('.tkd-wizard-sections');
        if (!list) {
            return;
        }
        revealPill(list, list.querySelector('.tkd-wizard-section-pill.is-current'));
        list.addEventListener('focusin', function(e) {
            revealPill(list, e.target);
        });
    }

    function revealPill(list, el) {
        if (!el || list.scrollWidth <= list.clientWidth) {
            return;
        }
        var room = 5;
        var box = list.getBoundingClientRect();
        var pill = el.getBoundingClientRect();
        if (pill.right > box.right - room) {
            list.scrollLeft += pill.right - box.right + room;
        } else if (pill.left < box.left + room) {
            list.scrollLeft -= box.left + room - pill.left;
        }
    }

    /* ══════════════════════════════════════════════════════
       EXIT SETUP (leave dialog)
       ══════════════════════════════════════════════════════ */

    function dialogSupported(dialog) {
        return !!dialog && typeof window.HTMLDialogElement === 'function' && typeof dialog.showModal === 'function';
    }

    function initLeave() {
        var dialog = document.getElementById('tkd-wizard-leave');

        // Remember the labels, so "Checking…" can be undone.
        $('.tkd-wizard-exit').find('.tkd-exit-label, .tkd-exit-label-short').each(function() {
            $(this).data('tkdLabel', $(this).text());
        });

        $(document).on('click', '.tkd-wizard-exit', function(e) {
            // Without <dialog> support the plain link navigates: the server
            // applies each job's default (running work keeps going).
            if (!dialogSupported(dialog)) {
                return;
            }
            e.preventDefault();
            openLeaveDialog();
        });

        if (!dialog) {
            return;
        }

        $(dialog).on('click', '.tkd-leave-stay', function(e) {
            e.preventDefault();
            if (dialog.open) {
                dialog.close();
            }
        });

        $(dialog).on('submit', '.tkd-wizard-leave-form', function(e) {
            var submitter = e.originalEvent && e.originalEvent.submitter;
            if (submitter && submitter.getAttribute('formmethod') === 'dialog') {
                return;
            }
            // Leaving on purpose: no "unsaved changes" prompt.
            removeUnloadGuard();
            $(this).find('.tkd-leave-confirm').prop('disabled', true).addClass('is-busy');
        });

        // This page was reloaded to renew expired security tokens after
        // "Exit setup" was clicked: carry on with the exit (once).
        var retry = 0;
        try {
            retry = parseInt(window.sessionStorage.getItem(EXIT_RETRY_KEY), 10) || 0;
            window.sessionStorage.removeItem(EXIT_RETRY_KEY);
        } catch (err) {}
        if (retry && Date.now() - retry < 120000 && dialogSupported(dialog)) {
            wizard.exitRetried = true;
            openLeaveDialog();
        }
    }

    /* While Exit asks the server what is still going: "Checking…". */
    function setExitChecking(on) {
        var $exit = $('.tkd-wizard-exit');
        $exit.toggleClass('is-busy', on);
        if (on) {
            $exit.attr('aria-busy', 'true');
        } else {
            $exit.removeAttr('aria-busy');
        }
        $exit.find('.tkd-exit-label, .tkd-exit-label-short').each(function() {
            var label = $(this).data('tkdLabel');
            if (on && wizard.strings.checking) {
                $(this).text(wizard.strings.checking);
            } else if (!on && typeof label === 'string') {
                $(this).text(label);
            }
        });
    }

    /**
     * Open the "Exit setup" dialog: ask the server what is still going
     * (8 s at most, else the list from page load), then either leave
     * straight away (nothing going) or show the choices.
     */
    function openLeaveDialog() {
        var dialog = document.getElementById('tkd-wizard-leave');
        if (!dialogSupported(dialog)) {
            navigateTo(wizard.exitUrl);
            return;
        }
        if (wizard.leaveLoading || dialog.open) {
            return;
        }
        wizard.leaveLoading = true;
        setExitChecking(true);

        fetchActivities(function(list) {
            wizard.leaveLoading = false;
            if (!list.length && !wizard.busy) {
                // Leaving: the link keeps saying "Checking…" until the
                // next page loads.
                navigateTo(wizard.exitUrl);
                return;
            }
            setExitChecking(false);
            buildLeaveDialog(dialog, list);
            dialog.showModal();
        });
    }

    /**
     * The security tokens on this page have expired (a tab left open
     * overnight): WordPress answers -1 (or 0 when logged out). Reload for
     * fresh ones and carry on with the exit there, instead of ending on
     * "The link you followed has expired." Only once per click.
     *
     * @return {boolean} true when the page is reloading.
     */
    function renewExpiredPage(r, xhr) {
        var body = xhr && typeof xhr.responseText === 'string' ? xhr.responseText.trim() : '';
        var expired = r === -1 || r === 0 || r === '-1' || r === '0' ||
            (!!xhr && (xhr.status === 403 || xhr.status === 400) && (body === '-1' || body === '0'));
        if (!expired || wizard.exitRetried) {
            return false;
        }
        try {
            window.sessionStorage.setItem(EXIT_RETRY_KEY, String(Date.now()));
        } catch (err) {}
        // A second click still works if the reload is held up.
        wizard.leaveLoading = false;
        removeUnloadGuard();
        window.location.reload();
        return true;
    }

    function fetchActivities(done) {
        var finished = false;
        var fallback = wizard.activities;
        function finish(list) {
            if (finished) return;
            finished = true;
            done(normalizeActivities(list));
        }
        $.ajax({
            url: wizard.ajaxurl || window.ajaxurl,
            type: 'POST',
            dataType: 'json',
            timeout: 8000,
            data: {
                action: 'turnkeydir_wizard_activities',
                nonce:  wizard.nonce,
                from:   getCurrentSlug()
            },
            success: function(r, status, xhr) {
                if (renewExpiredPage(r, xhr)) return;
                finish(r && r.success && r.data && Array.isArray(r.data.activities) ? r.data.activities : fallback);
            },
            error: function(xhr) {
                if (renewExpiredPage(null, xhr)) return;
                finish(fallback);
            }
        });
    }

    function normalizeActivities(list) {
        var out = [];
        if (!Array.isArray(list)) return out;
        list.forEach(function(a) {
            if (!a || typeof a !== 'object' || typeof a.id !== 'string' || !/^[a-z0-9_\-]+$/.test(a.id)) return;
            var choices = {};
            ['keep', 'stop'].forEach(function(k) {
                if (a.choices && typeof a.choices[k] === 'string' && a.choices[k] !== '') {
                    choices[k] = a.choices[k];
                }
            });
            var keys = Object.keys(choices);
            if (!keys.length) return;
            out.push({
                id:      a.id,
                label:   typeof a.label === 'string' ? a.label : a.id,
                detail:  typeof a.detail === 'string' ? a.detail : '',
                choices: choices,
                'default': choices[a['default']] ? a['default'] : keys[0]
            });
        });
        return out;
    }

    /**
     * Fill the dialog with one fieldset per activity, built with DOM
     * methods (all text through .text()).
     */
    function buildLeaveDialog(dialog, list) {
        var $d    = $(dialog);
        var $box  = $d.find('.tkd-leave-activities').empty();
        var $busy = $d.find('.tkd-leave-busy').empty();

        if (wizard.busy) {
            var busyText = wizard.busyLabel
                ? String(wizard.strings.busy_named || '%s').replace('%s', wizard.busyLabel)
                : (wizard.strings.busy || '');
            $busy.append(
                $('<span class="dashicons dashicons-update tkd-spin" aria-hidden="true"></span>'),
                $('<p></p>').text(busyText)
            ).prop('hidden', false);
        } else {
            $busy.prop('hidden', true);
        }

        $d.find('.tkd-leave-intro').prop('hidden', !list.length);

        list.forEach(function(a) {
            var base = 'tkd-leave-' + a.id;
            var name = 'activity[' + a.id + ']';
            var keys = Object.keys(a.choices);
            var $fs  = $('<fieldset class="tkd-leave-activity"></fieldset>').attr('data-activity', a.id);

            $fs.append($('<legend></legend>').text(a.label));
            if (a.detail) {
                $fs.append($('<p class="tkd-leave-detail"></p>').text(a.detail));
            }

            if (keys.length > 1) {
                keys.forEach(function(k) {
                    var id = base + '-' + k;
                    var $input = $('<input type="radio">').attr({ name: name, id: id, value: k }).prop('checked', k === a['default']);
                    $fs.append(
                        $('<label class="tkd-leave-choice"></label>').attr('for', id).append($input, $('<span></span>').text(a.choices[k]))
                    );
                });
            } else {
                // One possible outcome: say what will happen.
                $fs.append($('<p class="tkd-leave-choice is-single"></p>').text(a.choices[keys[0]]));
                $fs.append($('<input type="hidden">').attr({ name: name, value: keys[0] }));
            }
            $box.append($fs);
        });

        $d.find('.tkd-leave-confirm').prop('disabled', false).removeClass('is-busy');
    }

    /* ── Busy state (beforeunload guard) ─────────────────── */

    function unloadGuard(e) {
        if (!wizard.busy) return undefined;
        e.preventDefault();
        e.returnValue = '';
        return '';
    }

    function removeUnloadGuard() {
        window.removeEventListener('beforeunload', unloadGuard);
    }

    /**
     * Mark the page as busy (an upload, staging an import): leaving asks
     * first, and the Exit dialog shows a "still working" line.
     *
     * @param {string} label What is running, e.g. "Uploading your file".
     */
    function setBusy(label) {
        wizard.busy = true;
        wizard.busyLabel = typeof label === 'string' ? label : '';
        removeUnloadGuard();
        window.addEventListener('beforeunload', unloadGuard);
    }

    function clearBusy() {
        wizard.busy = false;
        wizard.busyLabel = '';
        removeUnloadGuard();
    }

    function navigateTo(url) {
        if (!url) return;
        removeUnloadGuard();
        window.location.href = url;
    }

    /* ══════════════════════════════════════════════════════
       HELPERS
       ══════════════════════════════════════════════════════ */

    function getCurrentStep() {
        if (wizard.currentStep) {
            return wizard.currentStep;
        }
        var params = new URLSearchParams(window.location.search);
        return parseInt(params.get('step'), 10) || 1;
    }

    function getCurrentSlug() {
        return wizard.slug || slugOf(getCurrentStep());
    }

    function slugOf(step) {
        return wizard.steps[step] || '';
    }

    function isSubstep(slug) {
        return !!slug && Object.prototype.hasOwnProperty.call(wizard.substeps, slug);
    }

    /* Next step number, skipping sub-steps (kept for add-ons; the wizard
       itself follows the server's next_url). */
    function getNextStep() {
        var cur = getCurrentStep();
        for (var n = cur + 1; n <= wizard.totalSteps; n++) {
            if (!isSubstep(slugOf(n))) {
                return n;
            }
        }
        return wizard.totalSteps;
    }

    function getStepUrl(step) {
        /* section=<slug> plus the step nonce, which lets the visit save the
           resume point (the step also renders without it). */
        var slug = slugOf(step);
        var url = window.location.href.split('?')[0] + '?page=turnkeydir-wizard' +
            (slug ? '&section=' + encodeURIComponent(slug) : '&step=' + encodeURIComponent(step));
        if (wizard.returnDashboard) {
            url += '&return=dashboard';
        }
        if (wizard.stepNonce) {
            url += '&_wpnonce=' + encodeURIComponent(wizard.stepNonce);
        }
        return url;
    }

    function showStepErrors(errors) {
        $('.tkd-wizard-step-errors').remove();
        if (!errors.length) return;

        var $list = $('<ul></ul>');
        errors.forEach(function(e) { $list.append($('<li></li>').text(String(e))); });
        var $box = $('<div class="tkd-wizard-step-errors tkd-wizard-error" role="alert"></div>').append(
            $('<span class="dashicons dashicons-warning" aria-hidden="true"></span>'),
            $('<div></div>').append($list)
        );

        var $anchor = $('.tkd-wizard-step-content h2').first();
        if ($anchor.length) {
            $anchor.after($box);
        } else {
            $('.tkd-wizard-step-content').first().prepend($box);
        }
        $('html, body').animate({ scrollTop: $box.offset().top - 50 }, 300);
    }

    function showFieldError($input, msg) {
        hideFieldError($input);
        $('<span class="tkd-field-error"></span>')
            .text(msg)
            .insertAfter($input);
    }

    function hideFieldError($input) {
        $input.siblings('.tkd-field-error').remove();
    }

    function showLoading(msg) {
        hideLoading();
        $('.tkd-wizard-content').first().append(
            $('<div class="tkd-wizard-loading"></div>').append(
                $('<div class="tkd-loading-spinner"></div>'),
                $('<p></p>').text(msg || tkdT('Loading...'))
            )
        );
    }

    function hideLoading() {
        $('.tkd-wizard-loading').remove();
    }

    /* ── Public API ──────────────────────────────────────── */
    window.TURNKEYDIRWizard = {
        getCurrentStep:  getCurrentStep,
        getCurrentSlug:  getCurrentSlug,
        getNextStep:     getNextStep,
        getStepUrl:      getStepUrl,
        saveStep:        saveStep,
        validateStep:    validateStep,
        showLoading:     showLoading,
        hideLoading:     hideLoading,
        initAccordion:   initAccordion,
        setBusy:         setBusy,
        clearBusy:       clearBusy,
        isBusy:          function() { return wizard.busy; },
        openLeaveDialog: openLeaveDialog
    };

})(jQuery);
