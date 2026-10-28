/**
 * TurnKey Directories — country directory page scripts.
 *
 * Extracted verbatim from the inline script blocks formerly in
 * public/templates/dynamic-country.php so the WordPress.org build enqueues
 * its JavaScript instead of inlining it (Plugin Check / review guideline).
 * No per-page PHP data is needed here, so the file is enqueued as-is.
 *
 * @package TURNKEYDIR
 */
(function () {
'use strict';
// Translated UI text (keys are the English strings; see turnkeydir_js_i18n_strings() in PHP).
var tkdT = function (text) {
    var dict = window.turnkeydirI18n;
    var out = (dict && typeof dict[text] === 'string') ? dict[text] : text;
    var args = Array.prototype.slice.call(arguments, 1), i = 0;
    return args.length ? out.replace(/%(?:(\d+)\$)?s/g, function (m, n) {
        var v = n ? args[n - 1] : args[i++];
        return v === undefined ? m : String(v);
    }) : out;
};

/**
 * Copy page URL to clipboard.
 * (Stat count-up animation comes from turnkeydir-shared-functions.js.)
 */
function copyPageUrl(url) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            alert(tkdT('Page URL copied to clipboard!'));
        });
    }
}

// v3.0.5: delegated binding replacing the former inline onclick attribute
// on the copy-link button (wp.org enqueue compliance).
document.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tkd-copy-url]') : null;
    if (el) {
        e.preventDefault();
        copyPageUrl(el.getAttribute('data-tkd-copy-url'));
    }
});
})();
