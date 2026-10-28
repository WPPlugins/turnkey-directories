/**
 * TurnKey Directories - HTML sitemap pagination controls.
 *
 * Extracted from the inline script in sitemap-html.php (a standalone page
 * rendered with wp_footer removed, so it is loaded via a direct script src).
 * Uses window.location.pathname instead of a PHP-injected URL.
 *
 * IIFE-scoped: the file adds no globals. Every control is bound via
 * addEventListener inside DOMContentLoaded (no inline onclick attributes).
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

    // Jump to page functionality
    function sitemapJumpToPage() {
        const pageInput = document.getElementById('sitemap-jump-page');
        const pageNumber = parseInt(pageInput.value);
        const maxPages = parseInt(pageInput.getAttribute('max'));
        const perPageSelect = document.getElementById('sitemap-per-page');
        const perPage = perPageSelect ? perPageSelect.value : '50';

        if (isNaN(pageNumber) || pageNumber < 1 || pageNumber > maxPages) {
            alert(tkdT('Please enter a valid page number between 1 and %s', maxPages));
            pageInput.focus();
            return;
        }

        window.location.href = window.location.pathname + '?page=' + pageNumber + '&per_page=' + perPage;
    }

    // Handle Enter key in jump-to-page input
    document.addEventListener('DOMContentLoaded', function() {
        const jumpInput = document.getElementById('sitemap-jump-page');
        if (jumpInput) {
            jumpInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    sitemapJumpToPage();
                }
            });

            // Auto-select text when focused for easy replacement
            jumpInput.addEventListener('focus', function() {
                this.select();
            });
        }

        // v3.0.5: binding replacing the former inline onclick attribute
        // on the Go button (wp.org enqueue compliance).
        const jumpBtn = document.querySelector('.sitemap-jump-btn');
        if (jumpBtn) {
            jumpBtn.addEventListener('click', sitemapJumpToPage);
        }

        // Handle results per page change
        const perPageSelect = document.getElementById('sitemap-per-page');
        if (perPageSelect) {
            perPageSelect.addEventListener('change', function() {
                const url = new URL(window.location);
                url.searchParams.set('per_page', this.value);
                url.searchParams.set('page', 1); // Reset to first page
                window.location.href = url.toString();
            });
        }
    });
})();
