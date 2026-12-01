/**
 * TurnKey Directories: live "Open / Closed" badges.
 *
 * The server renders every badge for the moment the page was built, and a
 * page cache can serve that HTML for hours or days. This script works the
 * status out again in the visitor's browser: "now" is the visitor's clock,
 * read in the business's own time zone, and the hours come from the
 * data-tkd-live attribute the templates print (see
 * turnkeydir_live_hours_attrs() in includes/turnkeydir-template-functions.php).
 *
 * Markup it reads:
 *   data-tkd-live         {"tz":"America/Chicago","w":{"1":[[480,1020]],"6":"open24","7":"closed"}}
 *                         ({"tz":"","o":330,"w":...} on a site with a fixed UTC offset)
 *   data-tkd-classes      ["status-open","status-closed"]       classes of the element
 *   data-tkd-icons        ["fa-check-circle","fa-times-circle"]  classes of its first <i>
 *   data-tkd-labels       ["Open","Closed"]  text of [data-tkd-label], else of the first text node
 *   data-tkd-aria         ["...","..."]      aria-label
 *   data-tkd-bg           ["...","..."]      style.background
 *   data-tkd-display      display value to restore when the status becomes known
 *   data-tkd-hide         show / hide closest(selector) instead of the element
 *   data-tkd-kind         "compare": the Compare modal's status pill
 *   data-tkd-today-class  class moved to the child row [data-tkd-day="N"] of today
 *   data-tkd-rotate       "1": re-order those rows so they start at today
 *   [data-tkd-today]      descendant whose text is the attribute, %s = today's hours
 *
 * ES5 on purpose, and everything runs inside try/catch: page optimisers can
 * combine this file with other scripts, and an error here must never stop
 * them.
 *
 * API: window.TURNKEYDIR_LiveHours = { status, refresh, describe, formatMinutes, zonedNow }.
 *
 * @package TurnKey_Directories
 * @since   3.1.9
 */
(function (root) {
    'use strict';

    try {
        if (!root || (root.TURNKEYDIR_LiveHours && root.TURNKEYDIR_LiveHours.loaded)) {
            return;
        }

        var WEEKDAYS = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };
        var formatters = {};

        var isArray = Array.isArray || function (value) {
            return '[object Array]' === Object.prototype.toString.call(value);
        };

        var hasOwn = function (object, key) {
            return Object.prototype.hasOwnProperty.call(object, key);
        };

        /**
         * Translated text from window.turnkeydirI18n (keyed by the English
         * string), English when missing. %s and %1$s take value.
         */
        var t = function (text, value) {
            var dict = root.turnkeydirI18n;
            var out = (dict && 'string' === typeof dict[text] && '' !== dict[text]) ? dict[text] : text;
            if (arguments.length > 1) {
                out = fillPlaceholder(out, value);
            }
            return out;
        };

        var fillPlaceholder = function (template, value) {
            var text = String(value);
            return String(template).replace(/%(?:1\$)?s/g, function () {
                return text;
            });
        };

        /**
         * Minutes after midnight to "1:30 PM" (PHP TURNKEYDIR_Hours::format_minutes()).
         */
        var formatMinutes = function (minutes) {
            var m = parseInt(minutes, 10);
            if (isNaN(m)) {
                m = 0;
            }
            m = m % 1440;
            var minute = m % 60;
            var hour = (m - minute) / 60;
            var period = hour >= 12 ? 'PM' : 'AM';
            var hour12 = hour % 12;
            if (0 === hour12) {
                hour12 = 12;
            }
            return hour12 + ':' + (minute < 10 ? '0' : '') + minute + ' ' + period;
        };

        /**
         * A day's ranges as [[open, close], ...], or null when the value is
         * not a list of ranges ('open24', 'closed', missing, unreadable).
         */
        var rangeList = function (spec) {
            if (!spec || 'object' !== typeof spec) {
                return null;
            }
            var items = [];
            var i;
            if (isArray(spec)) {
                items = spec;
            } else {
                // A list that was encoded as an object ({"0":[..],"1":[..]}).
                var keys = [];
                for (var key in spec) {
                    if (hasOwn(spec, key)) {
                        keys.push(key);
                    }
                }
                keys.sort(function (a, b) {
                    return parseInt(a, 10) - parseInt(b, 10);
                });
                for (i = 0; i < keys.length; i++) {
                    items.push(spec[keys[i]]);
                }
            }
            var out = [];
            for (i = 0; i < items.length; i++) {
                var range = items[i];
                if (!range || 'object' !== typeof range) {
                    continue;
                }
                var open = Number(range[0]);
                var close = Number(range[1]);
                if (isFinite(open) && isFinite(close)) {
                    out.push([open, close]);
                }
            }
            return out.length ? out : null;
        };

        /**
         * Human text for a day's spec ("9:00 AM - 5:00 PM", "Closed", ...),
         * as PHP TURNKEYDIR_Hours::describe().
         */
        var describe = function (spec) {
            if ('open24' === spec) {
                return t('Open 24 hours');
            }
            var ranges = 'closed' === spec ? null : rangeList(spec);
            if (!ranges) {
                return t('Closed');
            }
            var parts = [];
            for (var i = 0; i < ranges.length; i++) {
                parts.push(formatMinutes(ranges[i][0]) + ' - ' + formatMinutes(ranges[i][1]));
            }
            return parts.join(', ');
        };

        var readData = function (data) {
            if ('string' === typeof data) {
                if ('' === data) {
                    return null;
                }
                try {
                    data = JSON.parse(data);
                } catch (e) {
                    return null;
                }
            }
            return (data && 'object' === typeof data) ? data : null;
        };

        var formatterFor = function (tz) {
            if (hasOwn(formatters, tz)) {
                return formatters[tz];
            }
            var formatter = false;
            try {
                if ('undefined' !== typeof Intl && Intl && 'function' === typeof Intl.DateTimeFormat) {
                    formatter = new Intl.DateTimeFormat('en-US', {
                        timeZone: tz,
                        weekday: 'short',
                        hour: 'numeric',
                        minute: 'numeric',
                        hour12: false
                    });
                    if ('function' !== typeof formatter.formatToParts) {
                        formatter = false;
                    }
                }
            } catch (e) {
                formatter = false; // RangeError: a zone this browser doesn't know.
            }
            formatters[tz] = formatter;
            return formatter;
        };

        /**
         * Day (ISO 1 = Monday) and minutes after midnight in the business's
         * zone: Intl with data.tz; else UTC + data.o minutes; else the
         * browser's own time.
         */
        var zonedNow = function (data, nowMs) {
            var ms = nowMs;
            if (ms && 'object' === typeof ms && 'function' === typeof ms.getTime) {
                ms = ms.getTime();
            }
            if ('number' !== typeof ms || !isFinite(ms)) {
                ms = Date.now();
            }
            var parsed = readData(data);
            var tz = (parsed && 'string' === typeof parsed.tz) ? parsed.tz : '';
            if ('' !== tz) {
                var formatter = formatterFor(tz);
                if (formatter) {
                    try {
                        var parts = formatter.formatToParts(new Date(ms));
                        var weekday = '';
                        var hour = NaN;
                        var minute = NaN;
                        for (var i = 0; i < parts.length; i++) {
                            if ('weekday' === parts[i].type) {
                                weekday = parts[i].value;
                            } else if ('hour' === parts[i].type) {
                                hour = parseInt(parts[i].value, 10);
                            } else if ('minute' === parts[i].type) {
                                minute = parseInt(parts[i].value, 10);
                            }
                        }
                        if (hasOwn(WEEKDAYS, weekday) && !isNaN(hour) && !isNaN(minute)) {
                            // Some engines report midnight as "24" with hour12: false.
                            return { day: WEEKDAYS[weekday], minutes: (hour % 24) * 60 + minute };
                        }
                    } catch (e) {
                        // Fall through to the offset / local time.
                    }
                }
            }
            if (parsed && 'number' === typeof parsed.o && isFinite(parsed.o)) {
                var shifted = new Date(ms + parsed.o * 60000);
                return { day: shifted.getUTCDay() || 7, minutes: shifted.getUTCHours() * 60 + shifted.getUTCMinutes() };
            }
            var local = new Date(ms);
            // guessed: the business has a zone this browser can't read, so the
            // visitor's own clock is only a guess (update() then keeps the
            // server-rendered state instead of overwriting it).
            return { day: local.getDay() || 7, minutes: local.getHours() * 60 + local.getMinutes(), guessed: '' !== tz };
        };

        var daySpec = function (week, day) {
            var spec = week[day];
            return (undefined === spec || null === spec) ? null : spec;
        };

        var result = function (base, isOpen, today, opensAt, closesAt) {
            base.isOpen = isOpen;
            base.today = today;
            base.opensAt = opensAt;
            base.closesAt = closesAt;
            return base;
        };

        /**
         * Open / closed right now: a line-for-line port of PHP
         * TURNKEYDIR_Hours::status_for_week(), so browser and server agree.
         *
         * @param {Object|string} data  The data-tkd-live value ({tz, o?, w}).
         * @param {number}        nowMs Optional Unix time in ms (default Date.now()).
         * @return {{isOpen: (boolean|null), day: number, today: string, opensAt: string, closesAt: string}}
         */
        var status = function (data, nowMs) {
            var parsed = readData(data);
            var now = zonedNow(parsed, nowMs);
            var out = { isOpen: null, day: now.day, today: '', opensAt: '', closesAt: '' };
            if (now.guessed) {
                out.guessed = true;
            }
            if (!parsed || !parsed.w || 'object' !== typeof parsed.w) {
                return out;
            }
            var week = parsed.w;
            var day = now.day;
            var minutes = now.minutes;
            var yesterday = 1 === day ? 7 : day - 1;
            var i;
            var range;

            // Still inside yesterday's range that runs past midnight?
            var before = rangeList(daySpec(week, yesterday));
            if (before) {
                for (i = 0; i < before.length; i++) {
                    range = before[i];
                    if (range[1] <= range[0] && minutes < range[1]) {
                        var todaySpec = daySpec(week, day);
                        return result(out, true, null !== todaySpec ? describe(todaySpec) : '', formatMinutes(range[0]), formatMinutes(range[1]));
                    }
                }
            }

            var spec = daySpec(week, day);
            if (null === spec) {
                return out;
            }
            if ('open24' === spec) {
                return result(out, true, describe(spec), '', '');
            }
            if ('closed' === spec) {
                return result(out, false, describe(spec), '', '');
            }

            var ranges = rangeList(spec);
            if (!ranges) {
                return out; // Unreadable: unknown, as on the server.
            }
            var nextOpen = null;
            for (i = 0; i < ranges.length; i++) {
                range = ranges[i];
                var open = range[0];
                var close = range[1];
                var overnight = close <= open;
                if (minutes >= open && (overnight || minutes < close)) {
                    return result(out, true, describe(spec), formatMinutes(open), formatMinutes(close));
                }
                if (open > minutes && (null === nextOpen || open < nextOpen[0])) {
                    nextOpen = range;
                }
            }

            var first = nextOpen ? nextOpen : ranges[0];
            return result(out, false, describe(spec), formatMinutes(first[0]), formatMinutes(first[1]));
        };

        // Public API first, before any DOM work.
        root.TURNKEYDIR_LiveHours = {
            loaded: true,
            status: status,
            refresh: function (scope) {
                return ('function' === typeof refresh) ? refresh(scope) : 0;
            },
            describe: describe,
            formatMinutes: formatMinutes,
            zonedNow: zonedNow
        };

        /* ------------------------------------------------------------------
         * DOM
         * ------------------------------------------------------------------ */

        var getDocument = function () {
            if (root.document) {
                return root.document;
            }
            return ('undefined' !== typeof document) ? document : null;
        };

        var attr = function (el, name) {
            return (el && 'function' === typeof el.getAttribute) ? el.getAttribute(name) : null;
        };

        /** A two-value JSON list attribute ([open, closed]) or null. */
        var pairAttr = function (el, name) {
            var raw = attr(el, name);
            if (!raw) {
                return null;
            }
            try {
                var list = JSON.parse(raw);
                return (isArray(list) && list.length >= 2) ? list : null;
            } catch (e) {
                return null;
            }
        };

        var classTokens = function (value) {
            var text = (null === value || undefined === value) ? '' : String(value);
            var tokens = text.split(/\s+/);
            var out = [];
            for (var i = 0; i < tokens.length; i++) {
                if ('' !== tokens[i]) {
                    out.push(tokens[i]);
                }
            }
            return out;
        };

        var classString = function (el) {
            if ('string' === typeof el.className) {
                return el.className;
            }
            return attr(el, 'class') || '';
        };

        var hasClass = function (el, name) {
            if (el.classList && 'function' === typeof el.classList.contains) {
                return el.classList.contains(name);
            }
            return (' ' + classString(el) + ' ').indexOf(' ' + name + ' ') > -1;
        };

        var addClass = function (el, name) {
            if (hasClass(el, name)) {
                return;
            }
            if (el.classList && 'function' === typeof el.classList.add) {
                el.classList.add(name);
            } else {
                el.setAttribute('class', (classString(el) + ' ' + name).replace(/^\s+/, ''));
            }
        };

        var removeClass = function (el, name) {
            if (!hasClass(el, name)) {
                return;
            }
            if (el.classList && 'function' === typeof el.classList.remove) {
                el.classList.remove(name);
            } else {
                var kept = [];
                var tokens = classTokens(classString(el));
                for (var i = 0; i < tokens.length; i++) {
                    if (tokens[i] !== name) {
                        kept.push(tokens[i]);
                    }
                }
                el.setAttribute('class', kept.join(' '));
            }
        };

        /** Give el the classes of pair[index] and drop those of the other entry. */
        var swapClasses = function (el, pair, index) {
            var wanted = classTokens(pair[index]);
            var other = classTokens(pair[1 - index]);
            var i;
            for (i = 0; i < other.length; i++) {
                if (wanted.indexOf(other[i]) < 0) {
                    removeClass(el, other[i]);
                }
            }
            for (i = 0; i < wanted.length; i++) {
                addClass(el, wanted[i]);
            }
        };

        var matches = function (el, selector) {
            var fn = el.matches || el.msMatchesSelector || el.webkitMatchesSelector;
            return fn ? fn.call(el, selector) : false;
        };

        var closest = function (el, selector) {
            if ('function' === typeof el.closest) {
                return el.closest(selector);
            }
            var node = el;
            while (node && 1 === node.nodeType) {
                if (matches(node, selector)) {
                    return node;
                }
                node = node.parentNode;
            }
            return null;
        };

        var inlineDisplay = function (el) {
            var style = el.style;
            if (!style) {
                return { value: '', priority: '' };
            }
            if ('function' === typeof style.getPropertyValue) {
                return {
                    value: style.getPropertyValue('display') || '',
                    priority: ('function' === typeof style.getPropertyPriority) ? (style.getPropertyPriority('display') || '') : ''
                };
            }
            return { value: style.display || '', priority: '' };
        };

        var hide = function (el) {
            if (!el.style) {
                return;
            }
            var current = inlineDisplay(el);
            if ('none' === current.value && 'important' === current.priority) {
                return;
            }
            if (null === attr(el, 'data-tkd-display') && '' !== current.value && 'none' !== current.value) {
                el.setAttribute('data-tkd-display', current.value);
            }
            el.style.setProperty('display', 'none', 'important');
        };

        var show = function (el) {
            if (!el.style) {
                return;
            }
            var restore = attr(el, 'data-tkd-display');
            var current = inlineDisplay(el);
            if (restore) {
                if (current.value !== restore || '' !== current.priority) {
                    el.style.setProperty('display', restore);
                }
            } else if ('none' === current.value) {
                el.style.removeProperty('display');
            }
        };

        var setText = function (el, text) {
            if (el.textContent !== text) {
                el.textContent = text;
            }
        };

        var firstTextNode = function (el) {
            for (var node = el.firstChild; node; node = node.nextSibling) {
                if (3 === node.nodeType && /\S/.test(node.nodeValue)) {
                    return node;
                }
            }
            return null;
        };

        var hasElementChild = function (el) {
            for (var node = el.firstChild; node; node = node.nextSibling) {
                if (1 === node.nodeType) {
                    return true;
                }
            }
            return false;
        };

        /** Label into [data-tkd-label], else the first non-blank direct text node. */
        var setLabel = function (el, text) {
            var target = null !== attr(el, 'data-tkd-label') ? el : el.querySelector('[data-tkd-label]');
            if (target && (target !== el || !hasElementChild(el))) {
                setText(target, text);
                return;
            }
            var node = firstTextNode(el);
            if (node) {
                var value = ' ' + text + ' ';
                if (node.nodeValue !== value) {
                    node.nodeValue = value;
                }
            }
        };

        var setIcon = function (el, icons, index) {
            var icon = el.querySelector('i');
            if (icon) {
                swapClasses(icon, icons, index);
                return;
            }
            // Font Awesome's SVG + JS mode replaces the <i> with an <svg>.
            var svg = el.querySelector('svg.svg-inline--fa');
            if (!svg) {
                return;
            }
            var name = String(icons[index]);
            if (0 === name.indexOf('fa-')) {
                name = name.substring(3);
                if (attr(svg, 'data-icon') !== name) {
                    svg.setAttribute('data-icon', name);
                }
            } else if (svg.classList) {
                swapClasses(svg, icons, index);
            }
        };

        var rowDay = function (row) {
            return parseInt(attr(row, 'data-tkd-day'), 10) || 0;
        };

        /** Re-append the [data-tkd-day] rows so they start at today (or the next day that has a row). */
        var rotateRows = function (el, day) {
            var rows = [];
            var node;
            var i;
            for (node = el.firstChild; node; node = node.nextSibling) {
                if (1 === node.nodeType && null !== attr(node, 'data-tkd-day')) {
                    rows.push(node);
                }
            }
            if (rows.length < 2) {
                return;
            }
            // Stable sort by day number (Array.prototype.sort need not be stable in ES5).
            var sorted = rows.slice(0);
            for (i = 1; i < sorted.length; i++) {
                var current = sorted[i];
                var j = i - 1;
                while (j >= 0 && rowDay(sorted[j]) > rowDay(current)) {
                    sorted[j + 1] = sorted[j];
                    j--;
                }
                sorted[j + 1] = current;
            }
            var start = 0;
            for (i = 0; i < sorted.length; i++) {
                if (rowDay(sorted[i]) >= day) {
                    start = i;
                    break;
                }
            }
            var wanted = sorted.slice(start).concat(sorted.slice(0, start));
            var same = true;
            for (i = 0; i < rows.length; i++) {
                if (rows[i] !== wanted[i]) {
                    same = false;
                    break;
                }
            }
            if (same) {
                return;
            }
            for (i = 0; i < wanted.length; i++) {
                el.appendChild(wanted[i]);
            }
        };

        var updateTodayRows = function (el, st) {
            var cls = classTokens(attr(el, 'data-tkd-today-class'));
            var rows = el.querySelectorAll('[data-tkd-day]');
            for (var i = 0; i < rows.length; i++) {
                for (var k = 0; k < cls.length; k++) {
                    if (rowDay(rows[i]) === st.day) {
                        addClass(rows[i], cls[k]);
                    } else {
                        removeClass(rows[i], cls[k]);
                    }
                }
            }
            if ('1' === attr(el, 'data-tkd-rotate')) {
                rotateRows(el, st.day);
            }
        };

        var updateComparePill = function (el, st) {
            var state = true === st.isOpen ? 'open' : (false === st.isOpen ? 'closed' : 'unknown');
            var className = 'tkd-compare-status-pill ' + state;
            if (classString(el) !== className) {
                el.setAttribute('class', className);
            }
            var label;
            if (true === st.isOpen) {
                label = t('Open');
                if (st.closesAt) {
                    label += ' \u00b7 ' + t('closes %s', st.closesAt);
                }
            } else if (false === st.isOpen) {
                label = t('Closed');
            } else {
                label = t('Unknown');
            }
            // Same markup as the pill turnkeydir-niche-page.js builds.
            var doc = el.ownerDocument || getDocument();
            while (el.firstChild) {
                el.removeChild(el.firstChild);
            }
            if (null === st.isOpen) {
                el.appendChild(doc.createTextNode(label));
                return;
            }
            var icon = doc.createElement('i');
            icon.className = 'fas fa-circle';
            el.appendChild(icon);
            el.appendChild(doc.createTextNode(' ' + label));
        };

        var updateBadge = function (el, st) {
            var target = el;
            var hideSelector = attr(el, 'data-tkd-hide');
            if (hideSelector) {
                var ancestor = closest(el, hideSelector);
                if (ancestor) {
                    target = ancestor;
                }
            }
            if (null === st.isOpen) {
                hide(target);
                return;
            }
            show(target);
            if (target !== el && 'none' === inlineDisplay(el).value) {
                show(el);
            }

            var index = st.isOpen ? 0 : 1;
            var pair = pairAttr(el, 'data-tkd-classes');
            if (pair) {
                swapClasses(el, pair, index);
            }
            pair = pairAttr(el, 'data-tkd-icons');
            if (pair) {
                setIcon(el, pair, index);
            }
            pair = pairAttr(el, 'data-tkd-labels');
            if (pair) {
                setLabel(el, String(pair[index]));
            }
            pair = pairAttr(el, 'data-tkd-aria');
            if (pair && attr(el, 'aria-label') !== String(pair[index])) {
                el.setAttribute('aria-label', String(pair[index]));
            }
            pair = pairAttr(el, 'data-tkd-bg');
            if (pair && el.style) {
                el.style.setProperty('background', String(pair[index]));
            }

            var todayNodes = el.querySelectorAll('[data-tkd-today]');
            for (var i = 0; i < todayNodes.length; i++) {
                var node = todayNodes[i];
                var alt = pairAttr(node, 'data-tkd-today-alt');
                var text;
                if (alt && '' === st.opensAt) {
                    text = String(alt[st.isOpen ? 0 : 1]);
                } else {
                    text = fillPlaceholder(attr(node, 'data-tkd-today') || t('Today: %s'), st.today);
                }
                setText(node, text);
            }
        };

        /** Bring one live element up to date; does nothing when its state is unchanged. */
        var update = function (el, nowMs) {
            var raw = attr(el, 'data-tkd-live');
            if (!raw) {
                return;
            }
            if (el.__tkdRaw !== raw) {
                el.__tkdRaw = raw;
                el.__tkdData = readData(raw);
            }
            var st = status(el.__tkdData, nowMs);
            if (st.guessed) {
                return; // No reliable clock for the business's zone: keep the server's state.
            }
            var key = raw + '|' + String(st.isOpen) + '|' + st.day + '|' + st.today + '|' + st.opensAt + '|' + st.closesAt;
            if (el.__tkdLast === key) {
                return;
            }
            if ('compare' === attr(el, 'data-tkd-kind')) {
                updateComparePill(el, st);
            } else if (attr(el, 'data-tkd-today-class')) {
                updateTodayRows(el, st);
            } else {
                updateBadge(el, st);
            }
            el.__tkdLast = key;
        };

        /**
         * Re-apply every [data-tkd-live] element under scope (default: the
         * whole document), including scope itself. Returns how many it saw.
         */
        var refresh = function (scope) {
            var doc = getDocument();
            var base = scope || doc;
            if (!base || 'function' !== typeof base.querySelectorAll) {
                return 0;
            }
            var list = [];
            if (scope && scope !== doc && null !== attr(scope, 'data-tkd-live')) {
                list.push(scope);
            }
            var nodes = base.querySelectorAll('[data-tkd-live]');
            for (var i = 0; i < nodes.length; i++) {
                list.push(nodes[i]);
            }
            var nowMs = Date.now();
            for (var k = 0; k < list.length; k++) {
                try {
                    update(list[k], nowMs);
                } catch (e) {
                    // One odd element must not stop the others.
                }
            }
            return list.length;
        };

        var run = function () {
            try {
                refresh();
            } catch (e) {
                // Never let a timer or event handler throw.
            }
        };

        /** Run again just after each minute boundary (re-aligned every time, so it doesn't drift). */
        var schedule = function () {
            if ('function' !== typeof setTimeout) {
                return;
            }
            var wait = 60000 - (Date.now() % 60000) + 500;
            if (!(wait > 0 && wait <= 60500)) {
                wait = 60000;
            }
            var handle = setTimeout(function () {
                run();
                schedule();
            }, wait);
            if (handle && 'function' === typeof handle.unref) {
                handle.unref(); // Node (tests): don't keep the process alive.
            }
        };

        var start = function () {
            var doc = getDocument();
            if (!doc) {
                return;
            }
            var canListen = 'function' === typeof doc.addEventListener;
            if ('loading' === doc.readyState && canListen) {
                doc.addEventListener('DOMContentLoaded', run);
            } else {
                run();
            }
            schedule();
            if (canListen) {
                doc.addEventListener('visibilitychange', function () {
                    if (!doc.visibilityState || 'visible' === doc.visibilityState) {
                        run();
                    }
                });
            }
            if ('function' === typeof root.addEventListener) {
                // Pages restored from the back/forward cache.
                root.addEventListener('pageshow', run);
            }
        };

        start();
    } catch (e) {
        // Never break other scripts (page optimisers may combine files).
    }
})('undefined' !== typeof window ? window : this);
