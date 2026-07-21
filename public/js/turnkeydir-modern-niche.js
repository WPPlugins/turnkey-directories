/**
 * TurnKey Directories - Modern Niche Page JavaScript
 * Handles search functionality, filters, and interactions
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        initSearchForm();
        initQuickFilters();
        initSortDropdown();
        initLocationAutocomplete();
        initStickySearchBar();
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
     * Initialize sort dropdown
     */
    function initSortDropdown() {
        $('#sort-select').on('change', function() {
            updateSort($(this).val());
        });
    }

    /**
     * Update sort parameter and reload
     */
    function updateSort(sortValue) {
        const url = new URL(window.location.href);
        url.searchParams.set('sort', sortValue);
        window.location.href = url.toString();
    }

    /**
     * Initialize location autocomplete
     */
    function initLocationAutocomplete() {
        const $locationInput = $('#location');
        let autocompleteTimeout;

        $locationInput.on('input', function() {
            clearTimeout(autocompleteTimeout);
            const query = $(this).val();

            if (query.length < 2) {
                hideAutocomplete();
                return;
            }

            autocompleteTimeout = setTimeout(function() {
                // In a real implementation, this would call an API
                // For now, we'll just show a placeholder
                showAutocompleteResults([]);
            }, 300);
        });

        // Hide autocomplete on click outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.tkd-field-where').length) {
                hideAutocomplete();
            }
        });
    }

    /**
     * Show autocomplete results
     */
    function showAutocompleteResults(results) {
        // Placeholder for autocomplete functionality
        // Would be implemented with real location data
    }

    /**
     * Hide autocomplete dropdown
     */
    function hideAutocomplete() {
        $('.tkd-autocomplete-dropdown').remove();
    }

    /**
     * Handle listing card hover for map interaction
     */
    $('.tkd-listing-card').on('mouseenter', function() {
        const businessId = $(this).data('id');
        // Highlight corresponding map marker
        // Implementation depends on map library
    }).on('mouseleave', function() {
        // Remove highlight from map marker
    });

    /**
     * Smooth scroll to top when pagination is clicked
     */
    $('.tkd-pagination a').on('click', function(e) {
        // Scroll to results section
        $('html, body').animate({
            scrollTop: $('.tkd-results-header').offset().top - 20
        }, 300);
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

    /**
     * Initialize sticky search bar functionality
     * Makes search bar stick to top when scrolling, like Airbnb/Yelp
     */
    function initStickySearchBar() {
        const $searchWidget = $('.tkd-search-widget');
        const $heroSection = $('.tkd-hero-section');
        const $container = $('.tkd-modern-niche-container');
        
        if ($searchWidget.length === 0 || $heroSection.length === 0) {
            return;
        }

        let ticking = false;
        let isSticky = false;
        let scrollThreshold = 0;

        function calculateThreshold() {
            const heroSectionOffset = $heroSection.offset();
            const heroHeight = $heroSection.outerHeight() || 0;
            
            if (heroSectionOffset) {
                // Start sticking when we've scrolled past 80% of the hero section
                scrollThreshold = heroSectionOffset.top + (heroHeight * 0.8);
            }
        }

        function updateStickyState() {
            const scrollTop = window.pageYOffset || $(window).scrollTop();
            const shouldBeSticky = scrollTop > scrollThreshold && scrollThreshold > 0;

            if (shouldBeSticky !== isSticky) {
                isSticky = shouldBeSticky;
                
                if (isSticky) {
                    $searchWidget.addClass('tkd-sticky-search');
                    $heroSection.addClass('tkd-search-sticky-active');
                    $container.addClass('tkd-search-sticky-active');
                } else {
                    $searchWidget.removeClass('tkd-sticky-search');
                    $heroSection.removeClass('tkd-search-sticky-active');
                    $container.removeClass('tkd-search-sticky-active');
                }
            }

            ticking = false;
        }

        function handleScroll() {
            if (!ticking) {
                window.requestAnimationFrame(updateStickyState);
                ticking = true;
            }
        }

        // Initialize after everything is loaded
        function initThreshold() {
            calculateThreshold();
            updateStickyState();
        }

        // Multiple initialization attempts to ensure it works
        $(document).ready(function() {
            setTimeout(initThreshold, 100);
        });

        $(window).on('load', function() {
            setTimeout(initThreshold, 200);
        });

        // Fallback initialization
        setTimeout(initThreshold, 1000);

        // Handle scroll events with passive listener for better performance
        $(window).on('scroll', handleScroll);
        
        // Handle resize events to recalculate positions
        let resizeTimeout;
        $(window).on('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function() {
                calculateThreshold();
                updateStickyState();
            }, 150);
        });
    }

})(jQuery);
