/**
 * Street-view search progress (the fast Mapillary search after an import).
 *
 * Keeps the Settings > Integrations panel #tkd-mapillary-fast (printed by
 * TURNKEYDIR_Mapillary_API::render_fast_panel()) up to date, runs its
 * Pause / Resume / Dismiss buttons and every "Find street-view photos"
 * button on the page ([data-tkd-fast-start="missing|recheck"], optional
 * data-tkd-fast-confirm="question"). Other plugin screens have no panel:
 * there the script only polls every 15 seconds while a search runs, which
 * still nudges a stalled search.
 *
 * Data: window.turnkeydirMapillaryFast (wp_localize_script): ajax_url,
 * settings_url, nonce, state (TURNKEYDIR_Mapillary_API::fast_payload()),
 * i18n. Every text shown comes translated from the server.
 *
 * For other scripts: window.TKDMapillaryProgress.start(mode) / control(op)
 * (jqXHR), wantStats(bool), state(), refresh(); and the jQuery event
 * 'turnkeydir:mapillary-fast' on document with the latest state, plus
 * 'turnkeydir:mapillary-fast-control' with each control request's outcome.
 */
(function ($) {
    'use strict';

    var P = window.turnkeydirMapillaryFast || {};
    var I = P.i18n || {};
    var last = P.state || null;
    var timer = null;
    var inFlight = false;
    var withStats = false;
    var polls = 0;
    var stopped = false; // The session expired: no more polls.
    var TYPES = 'is-info is-success is-warning is-error';

    function $box() {
        return $('#tkd-mapillary-fast');
    }

    function send(data) {
        return $.ajax({
            url: P.ajax_url,
            type: 'POST',
            dataType: 'json',
            // A status poll may work on a stalled search for 8 seconds.
            timeout: 45000,
            data: $.extend({ nonce: P.nonce }, data)
        });
    }

    // The server's own message of a refused request (expired session,
    // permission), else the general one.
    function errorText(xhr) {
        var r = xhr && xhr.responseJSON;
        var d = r && r.data;
        if (d && typeof d === 'object' && d.message) {
            return String(d.message);
        }
        if (typeof d === 'string' && d) {
            return d;
        }
        return I.error;
    }

    function setLine($el, text) {
        $el.text(text || '').prop('hidden', !text);
    }

    function hasMessage() {
        return !!$box().find('.tkd-fast-message').text();
    }

    // The panel's colour: the search's own (s.type), or red while an
    // error message shows.
    function colour(type) {
        $box().removeClass(TYPES).addClass('is-' + (type || 'info'));
    }

    function show(s) {
        var $b = $box();
        if (!s) {
            return;
        }
        last = s;
        if ($b.length) {
            var t = s.text || {};
            var status = s.status || 'idle';
            $b.attr('data-status', status).toggleClass('tkd-fast-idle', !s.visible);
            $b.find('.tkd-fast-title').text(t.title || '');
            $b.find('.tkd-fast-percent').text(s.visible && status !== 'stopped' ? s.percent + '%' : '');
            $b.find('.tkd-fast-progress').val(s.percent || 0);
            setLine($b.find('.tkd-fast-counts'), t.counts);
            setLine($b.find('.tkd-fast-eta'), t.eta);
            setLine($b.find('.tkd-fast-note'), t.note);
            $b.find('[data-tkd-fast-op="pause"]').prop('hidden', status !== 'running');
            $b.find('[data-tkd-fast-op="resume"]').prop('hidden', status !== 'paused');
            $b.find('[data-tkd-fast-op="dismiss"]').prop('hidden', status !== 'done' && status !== 'stopped' && !hasMessage());
            var $link = $b.find('[data-tkd-fast-link]');
            if (t.link) {
                $link.attr('href', t.link).text(t.link_label || $link.text());
            }
            $link.prop('hidden', !t.link);
            if (!$b.find('.tkd-fast-message').is('.is-error')) {
                colour(s.type);
            }
            if (s.visible) {
                $b.prop('hidden', false);
            } else if (!hasMessage()) {
                $b.prop('hidden', true);
            }
        }
        if (!s.no_token) {
            $('#tkd-mapillary-no-token').remove();
        }
        $(document).trigger('turnkeydir:mapillary-fast', [s]);
    }

    // A short message in the panel (start refused, nothing to do, error).
    function message(text, type) {
        var $b = $box();
        if (!$b.length) {
            return;
        }
        var error = !!text && type === 'error';
        var $m = $b.find('.tkd-fast-message');
        $m.text(text || '').prop('hidden', !text).toggleClass('is-error', error);
        colour(error ? 'error' : (last && last.type));
        if (text) {
            $b.prop('hidden', false);
            $b.find('[data-tkd-fast-op="dismiss"]').prop('hidden', false);
        }
    }

    function schedule() {
        clearTimeout(timer);
        timer = null;
        if (!last || stopped) {
            return;
        }
        var wait = 0;
        if (last.status === 'running') {
            wait = $box().length ? 3000 : 15000;
        } else if (last.status === 'queued' || (last.status === 'paused' && (last.pause_reason === 'rate' || last.pause_reason === 'errors'))) {
            // A short pause ends by itself; the status poll carries it on.
            wait = 15000;
        }
        if (wait) {
            // Slower in a background tab; it still keeps a stalled search going.
            timer = setTimeout(poll, document.hidden ? Math.max(wait, 15000) : wait);
        }
    }

    function poll() {
        if (inFlight || stopped) {
            return;
        }
        inFlight = true;
        polls++;
        send({
            action: 'turnkeydir_mapillary_fast_status',
            with_stats: withStats && polls % 4 === 1 ? 1 : 0
        }).done(function (r) {
            if (r && r.success) {
                show(r.data);
            }
        }).fail(function (xhr) {
            if (xhr && xhr.status === 403) {
                // Expired session: say so instead of freezing the numbers.
                stopped = true;
                message(errorText(xhr), 'error');
                reportControl('status', {}, false, errorText(xhr), 'error');
            }
        }).always(function () {
            inFlight = false;
            schedule();
        });
    }

    // t: the answer's text (fast_payload()), whose link / link_label point
    // to the Mapillary settings when the token is missing or refused.
    function reportControl(op, extra, ok, text, type, t) {
        $(document).trigger('turnkeydir:mapillary-fast-control', [{
            op: op,
            mode: (extra && extra.mode) || (last && last.mode) || 'missing',
            ok: !!ok,
            status: (last && last.status) || 'idle',
            message: text || '',
            type: type || 'info',
            link: (t && t.link) || '',
            link_label: (t && t.link_label) || ''
        }]);
    }

    function control(op, extra) {
        return send($.extend({ action: 'turnkeydir_mapillary_fast_control', op: op }, extra || {}))
            .done(function (r) {
                if (r && r.success && r.data) {
                    message('', '');
                    show(r.data);
                    if (r.data.message) {
                        message(r.data.message, r.data.message_type);
                    }
                    reportControl(op, extra, r.data.message_type !== 'error', r.data.message, r.data.message_type, r.data.text);
                    schedule();
                } else {
                    var text = (r && r.data && r.data.message) || I.error;
                    message(text, 'error');
                    reportControl(op, extra, false, text, 'error');
                }
            })
            .fail(function (xhr) {
                var text = errorText(xhr);
                message(text, 'error');
                reportControl(op, extra, false, text, 'error');
            });
    }

    // Pause and Resume swap places: keep the keyboard focus on the button
    // shown now (or the panel) instead of losing it.
    function keepFocus($btn, hadFocus) {
        if (!hadFocus) {
            return;
        }
        if (!$btn.prop('hidden') && $btn.is(':visible')) {
            $btn.trigger('focus');
            return;
        }
        var $next = $box().find('[data-tkd-fast-op]:not([hidden]), [data-tkd-fast-link]:not([hidden])').filter(':visible').first();
        if ($next.length) {
            $next.trigger('focus');
        } else {
            $box().attr('tabindex', '-1').trigger('focus');
        }
    }

    $(function () {
        if (last) {
            show(last);
        }
        schedule();

        $(document).on('click', '#tkd-mapillary-fast [data-tkd-fast-op], #tkd-mapillary-no-token [data-tkd-fast-op]', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var op = String($btn.attr('data-tkd-fast-op') || '');
            var hadFocus = $btn.is(':focus');
            if (op === 'dismiss_no_token') {
                $('#tkd-mapillary-no-token').remove();
                control(op);
                return;
            }
            if (op === 'dismiss' && last && last.status !== 'done' && last.status !== 'stopped') {
                // Only a message is shown: close it here.
                message('', '');
                show(last);
                keepFocus($btn, hadFocus);
                return;
            }
            $btn.prop('disabled', true);
            control(op).always(function () {
                $btn.prop('disabled', false);
                keepFocus($btn, hadFocus);
            });
        });

        $(document).on('click', '[data-tkd-fast-start]', function (e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.prop('disabled')) {
                return;
            }
            var ask = $btn.attr('data-tkd-fast-confirm');
            if (ask && !window.confirm(ask)) {
                return;
            }
            var mode = $btn.attr('data-tkd-fast-start') === 'recheck' ? 'recheck' : 'missing';
            $btn.prop('disabled', true).addClass('is-busy');
            control('start', { mode: mode }).always(function () {
                $btn.prop('disabled', false).removeClass('is-busy');
            });
        });

        $(document).on('visibilitychange', function () {
            if (!document.hidden && last && last.status === 'running') {
                poll();
            }
        });
    });

    window.TKDMapillaryProgress = {
        start: function (mode) {
            return control('start', { mode: mode === 'recheck' ? 'recheck' : 'missing' });
        },
        control: control,
        wantStats: function (on) {
            withStats = !!on;
            if (withStats && !inFlight) {
                polls = 0;
                poll();
            }
        },
        state: function () {
            return last;
        },
        refresh: poll
    };
})(jQuery);
