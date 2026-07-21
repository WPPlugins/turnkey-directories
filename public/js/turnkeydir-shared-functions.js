/**
 * TurnKey Directories - Shared JavaScript Functions
 *
 * Provides the stat-number count-up animation used across the public
 * directory pages. (The former copy-URL / notification / share helpers were
 * removed in 3.1.1: every page ships its own copy handler, so the exports
 * here had no callers.)
 */

(function($) {
    'use strict';

    /**
     * Animate stat numbers with counting effect
     * @param {string} selector - CSS selector for elements to animate (default: '.stat-number, .tkd-stat-number')
     * @param {number} duration - Animation duration in ms (default: 1500)
     */
    function animateStatNumbers(selectorOrElement, duration) {
        // Handle both selector string and element
        var elements;
        if (typeof selectorOrElement === 'string') {
            elements = document.querySelectorAll(selectorOrElement);
        } else if (selectorOrElement instanceof Element) {
            elements = [selectorOrElement];
        } else {
            elements = document.querySelectorAll('.stat-number, .tkd-stat-number');
        }

        duration = duration || 1500;

        elements.forEach(function(element) {
            var text = element.textContent.trim();

            // Skip animation for non-numeric content
            if (text.includes('<') || text.includes('%') || isNaN(parseFloat(text.replace(/,/g, '')))) {
                return;
            }

            var finalValue = parseFloat(text.replace(/,/g, ''));
            var increment = finalValue / (duration / 16);
            var currentValue = 0;

            var timer = setInterval(function() {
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
        });
    }

    // Initialize stat animations using IntersectionObserver if available
    document.addEventListener('DOMContentLoaded', function() {
        if ('IntersectionObserver' in window) {
            var statsObserver = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        animateStatNumbers(entry.target);
                        statsObserver.unobserve(entry.target);
                    }
                });
            });

            document.querySelectorAll('.tkd-stat-number, .stat-number').forEach(function(stat) {
                statsObserver.observe(stat);
            });
        }
    });

})(jQuery);
