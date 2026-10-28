/**
 * TurnKey Directories - Modern Niche Page JavaScript
 * Handles search functionality, filters, and interactions
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        initSearchForm();
        initQuickFilters();
    });

    /**
     * Initialize search form functionality
     */
    function initSearchForm() {
        // Handle form submission
        $('.tkd-search-form').on('submit', function(e) {
            // Let the form submit naturally, but add loading state
            $('.tkd-listings-section').addClass('loading');
        });

        // Auto-submit on filter change
        $('.tkd-filter-chip input').on('change', function() {
            $('.tkd-search-form').submit();
        });

        // Search input focus effects
        $('.tkd-search-field input').on('focus', function() {
            $(this).closest('.tkd-search-field').addClass('focused');
        }).on('blur', function() {
            $(this).closest('.tkd-search-field').removeClass('focused');
        });
    }

    /**
     * Initialize quick filters
     */
    function initQuickFilters() {
        // Handle filter chip clicks
        $('.tkd-filter-chip').on('click', function(e) {
            if (e.target.tagName !== 'INPUT') {
                $(this).find('input').prop('checked', true).trigger('change');
            }
        });

        // Smooth scroll for mobile filter row
        if ($(window).width() <= 768) {
            const $filters = $('.tkd-quick-filters');
            let isDown = false;
            let startX;
            let scrollLeft;

            $filters.on('mousedown touchstart', function(e) {
                isDown = true;
                startX = e.pageX || e.originalEvent.touches[0].pageX - $filters.offset().left;
                scrollLeft = $filters.scrollLeft();
            });

            $filters.on('mouseleave mouseup touchend', function() {
                isDown = false;
            });

            $filters.on('mousemove touchmove', function(e) {
                if (!isDown) return;
                e.preventDefault();
                const x = e.pageX || e.originalEvent.touches[0].pageX - $filters.offset().left;
                const walk = (x - startX) * 2;
                $filters.scrollLeft(scrollLeft - walk);
            });
        }
    }

    /**
     * Smooth scroll to top when pagination is clicked
     */
    $('.tkd-pagination a').on('click', function(e) {
        // Scroll to results section
        const $header = $('.tkd-results-header');
        if ($header.length) {
            $('html, body').animate({
                scrollTop: $header.offset().top - 20
            }, 300);
        }
    });

    /**
     * Add loading state to pagination links
     */
    $('.tkd-page-btn, .tkd-page-num').on('click', function() {
        $('.tkd-listings-section').addClass('loading');
    });

    /**
     * Remove loading state when page loads
     */
    $(window).on('load', function() {
        $('.tkd-listings-section').removeClass('loading');
    });

})(jQuery);
