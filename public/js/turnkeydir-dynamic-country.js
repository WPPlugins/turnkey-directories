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
document.addEventListener('DOMContentLoaded', function() {
    // #region agent log - DISABLED: Animation causes flickering on load
    // Animation removed to prevent layout shift and flickering
    // Stats now display immediately with their final values
    // #endregion
});

/**
 * Animate stat numbers with counting effect
 * NOTE: Similar function exists in dynamic-city.php and dynamic-state.php
 * This version includes percentage handling via animatePercentage()
 * Future consolidation candidate - see Phase 11 review
 */
function animateStatNumbers(element) {
    const text = element.textContent.trim();

    // Skip animation for non-numeric content
    if (text.includes('<') || text.includes('%') || isNaN(parseFloat(text.replace(/,/g, '')))) {
        // Handle percentage separately
        if (text.includes('%')) {
            const value = parseInt(text.replace('%', ''));
            if (!isNaN(value)) {
                animatePercentage(element, value);
            }
        }
        return;
    }

    const finalValue = parseFloat(text.replace(/,/g, ''));
    const duration = 1500;
    const increment = finalValue / (duration / 16);
    let currentValue = 0;

    const timer = setInterval(() => {
        currentValue += increment;
        if (currentValue >= finalValue) {
            currentValue = finalValue;
            clearInterval(timer);
        }

        if (finalValue % 1 === 0) {
            element.textContent = Math.floor(currentValue).toLocaleString();
        } else {
            element.textContent = currentValue.toFixed(1);
        }
    }, 16);
}

function animatePercentage(element, finalValue) {
    const duration = 1500;
    const increment = finalValue / (duration / 16);
    let currentValue = 0;

    const timer = setInterval(() => {
        currentValue += increment;
        if (currentValue >= finalValue) {
            currentValue = finalValue;
            clearInterval(timer);
        }
        element.textContent = Math.floor(currentValue) + '%';
    }, 16);
}

/**
 * Copy page URL to clipboard
 * NOTE: Similar function exists in dynamic-city.php and dynamic-state.php
 * This version is simplified with alert() - no analytics or fallback
 * Future consolidation candidate - see Phase 11 review
 */
function copyPageUrl(url) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            alert('Page URL copied to clipboard!');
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
