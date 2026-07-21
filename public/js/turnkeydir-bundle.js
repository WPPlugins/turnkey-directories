/**
 * Public JavaScript for TurnKey Directories 2.0
 * Theme-compatible version that prevents conflicts
 */
(function($) {
    'use strict';
    
    // Initialize TURNKEYDIR plugin namespace IMMEDIATELY (before DOM ready)
    // This ensures window.TURNKEYDIR exists when we try to assign functions to it later
    if (typeof window.TURNKEYDIR === 'undefined') {
        window.TURNKEYDIR = {};
    }


    // Wait for DOM to be fully loaded
    $(function() {
        
        // Initialize listing page elements if they exist
        if ($('.tkd-listing-wrapper, .tkd-listing-container, .glass-business-container').length > 0) {
            initListingPage();
        }

        // Initialize directory page elements if they exist
        if ($('.tkd-directory-container').length > 0) {
            initDirectoryPage();
        }
        
        // Initialize search functionality for category pages
        if ($('#tkd-search-form').length > 0) {
            initSearchFunctionality();
        }
        
        // Initialize glass design functionality
        initGlassDesign();

        /* The old "content repair" pass was removed in 3.1.1: it decoded
           HTML entities inside THEME content areas and re-injected the
           result as live DOM — i.e. it rewrote non-plugin content and
           defeated WordPress output escaping. The plugin renders its own
           containers correctly without it. */
    });

    /**
     * Initialize glass design functionality
     */
    function initGlassDesign() {
        
        // Initialize read more/less buttons
        initReadMoreButtons();
        
        // Initialize hours dropdown
        initHoursDropdown();
        
        // Initialize image interaction
        initImageInteraction();
        
        // Initialize contribute functionality
        initContributeButtons();
    }

    /**
     * Initialize read more/less functionality
     */
    function initReadMoreButtons() {
        $(document).on('click', '.glass-read-more-btn', function(e) {
            e.preventDefault();
            toggleAboutText(this);
        });
    }

    /**
     * Toggle the about text display
     */
    function toggleAboutText(button) {
        const $button = $(button);
        const $container = $button.closest('.glass-about-text');
        const $preview = $container.find('.glass-text-preview');
        const $full = $container.find('.glass-text-full');
        const $readMoreText = $button.find('.read-more-text');
        const $readLessText = $button.find('.read-less-text');
        const $chevron = $button.find('.glass-chevron');
        
        if ($button.hasClass('expanded')) {
            // Collapse
            $preview.show();
            $full.hide();
            $readMoreText.show();
            $readLessText.hide();
            $button.removeClass('expanded');
            $chevron.css('transform', 'rotate(0deg)');
        } else {
            // Expand
            $preview.hide();
            $full.show();
            $readMoreText.hide();
            $readLessText.show();
            $button.addClass('expanded');
            $chevron.css('transform', 'rotate(180deg)');
        }
    }

    /**
     * Initialize hours dropdown functionality
     */
    function initHoursDropdown() {
        $(document).on('click', '.glass-status-badge.hours-clickable', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $container = $(this).closest('.glass-hours-container');
            const $dropdown = $(this).siblings('.glass-hours-dropdown');
            const $arrow = $(this).find('.glass-dropdown-arrow');
            
            if ($dropdown.hasClass('show')) {
                // Close dropdown - use CSS transitions (no slideUp)
                $container.removeClass('active');
                $dropdown.removeClass('active show');
                $arrow.css('transform', 'rotate(0deg)');
            } else {
                // Close other dropdowns first
                $('.glass-hours-container').removeClass('active');
                $('.glass-hours-dropdown').removeClass('active show');
                $('.glass-dropdown-arrow').css('transform', 'rotate(0deg)');
                
                // Open this dropdown - use CSS transitions (no slideDown)
                $container.addClass('active');
                $dropdown.addClass('active show');
                $arrow.css('transform', 'rotate(180deg)');
            }
        });
        
        // Close dropdown when clicking outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.glass-hours-container').length) {
                $('.glass-hours-container').removeClass('active');
                $('.glass-hours-dropdown').removeClass('active show');
                $('.glass-dropdown-arrow').css('transform', 'rotate(0deg)');
            }
        });
    }

    /**
     * Initialize image interaction functionality
     */
    function initImageInteraction() {
        // Handle image hover effects
        $('.glass-featured-image').on('mouseenter', function() {
            $(this).find('.glass-image-overlay, .glass-fallback-actions').fadeIn(300);
        }).on('mouseleave', function() {
            $(this).find('.glass-image-overlay, .glass-fallback-actions').fadeOut(300);
        });
    }

    /**
     * Initialize contribute functionality
     */
    function initContributeButtons() {
        // Handle share location button (prefixed global; the delegated
        // binding in turnkeydir-single-listing.js resolves it at click time)
        window.turnkeydirShareLocation = function() {
            const url = window.location.href;
            const title = document.title;
            
            if (navigator.share) {
                navigator.share({
                    title: title,
                    url: url
                }).catch(function(error) {
                    // Error sharing - silently fail
                });
            } else {
                // Fallback for browsers that don't support Web Share API
                copyToClipboard(url);
                showToast('Link copied to clipboard!');
            }
        };
        
    }

    /**
     * Copy text to clipboard
     */
    function copyToClipboard(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text);
        } else {
            // Fallback method
            const textArea = document.createElement("textarea");
            textArea.value = text;
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            try {
                document.execCommand('copy');
            } catch (err) {
                // Fallback copy failed - silently fail
            }
            document.body.removeChild(textArea);
        }
    }

    /**
     * Show toast notification
     */
    function showToast(message) {
        // Create toast element if it doesn't exist
        let $toast = $('#glass-toast');
        if (!$toast.length) {
            $toast = $('<div id="glass-toast" style="position: fixed; top: 20px; right: 20px; background: #ffffff; border: 1px solid rgba(0,0,0,0.08); border-radius: 8px; padding: 12px 16px; color: #1a202c; font-size: 14px; z-index: 1000; box-shadow: 0 4px 16px rgba(0,0,0,0.08); transform: translateX(400px); transition: transform 0.3s ease;"></div>');
            $('body').append($toast);
        }
        
        $toast.text(message).css('transform', 'translateX(0)');
        
        setTimeout(function() {
            $toast.css('transform', 'translateX(400px)');
        }, 3000);
    }

    /**
     * Initialize listing page functionality
     */
    function initListingPage() {
        // Use event delegation to handle share button clicks
        $(document).on('click', '.tkd-share-button', function(e) {
            e.preventDefault();
            shareBusinessListing();
        });
        
        // Fire custom event for theme integration
        $(document).trigger('turnkeydir_listing_initialized');
    }

    /**
     * Initialize directory page functionality
     */
    function initDirectoryPage() {
        // Add any filtering or sorting features here
        
        // Fire custom event for theme integration
        $(document).trigger('turnkeydir_directory_initialized');
    }
    
    /**
     * Share the current business listing
     */
    function shareBusinessListing() {
        const url = window.location.href;
        const title = document.title;
        
        if (navigator.share) {
            navigator.share({
                title: title,
                url: url
            }).catch(function(error) {
                // Error sharing - silently fail
            });
        } else {
            // Fallback for browsers that don't support Web Share API
            prompt('Share this business listing:', url);
        }
    }
    
    /**
     * Initialize advanced search functionality for category pages
     */
    function initSearchFunctionality() {
        // Initialize live search suggestions
        initLiveSearchSuggestions();
        
        // Initialize cascading location filters
        initLocationFilters();
        
        // Initialize geolocation functionality
        initGeolocationSearch();
        
        // Initialize form handlers
        initSearchFormHandlers();
        
        // Initialize real-time filtering
        initRealTimeFiltering();
        
        // Initialize keyboard shortcuts
        initKeyboardShortcuts();
    }
    
    /**
     * Initialize live search suggestions
     */
    function initLiveSearchSuggestions() {
        const $searchInput = $('#tkd-search-input');
        const $suggestions = $('#tkd-search-suggestions');
        let searchTimeout;
        
        $searchInput.on('input', function() {
            const query = $(this).val().trim();
            
            clearTimeout(searchTimeout);
            
            if (query.length < 2) {
                $suggestions.hide();
                return;
            }
            
            searchTimeout = setTimeout(function() {
                fetchSearchSuggestions(query, $suggestions);
            }, 300);
        });
        
        // Hide suggestions when clicking outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.tkd-search-input-group').length) {
                $suggestions.hide();
            }
        });
        
        // Handle suggestion selection
        $(document).on('click', '.tkd-search-suggestion', function() {
            const suggestionText = $(this).text();
            $searchInput.val(suggestionText);
            $suggestions.hide();
            $('#tkd-search-form').submit();
        });
    }
    
    /**
     * Fetch search suggestions via AJAX
     */
    function fetchSearchSuggestions(query, $suggestions) {
        // Get current category from URL or form
        const currentPath = window.location.pathname;
        const category = currentPath.split('/')[1] || '';
        
        // Use WordPress AJAX if available, otherwise use REST API
        const ajaxUrl = window.turnkeydir_ajax?.ajax_url || '/wp-admin/admin-ajax.php';
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'turnkeydir_search_suggestions',
                query: query,
                category: category,
                nonce: window.turnkeydir_ajax?.nonce || ''
            },
            success: function(response) {
                if (response.success && response.data.length > 0) {
                    displaySearchSuggestions(response.data, $suggestions);
                } else {
                    $suggestions.hide();
                }
            },
            error: function() {
                // Fallback: show generic suggestions based on input
                const genericSuggestions = generateGenericSuggestions(query);
                if (genericSuggestions.length > 0) {
                    displaySearchSuggestions(genericSuggestions, $suggestions);
                } else {
                    $suggestions.hide();
                }
            }
        });
    }
    
    /**
     * Display search suggestions
     */
    function displaySearchSuggestions(suggestions, $suggestions) {
        const suggestionsHtml = suggestions.map(function(suggestion) {
            return '<div class="tkd-search-suggestion">' + 
                   '<i class="fas fa-search"></i> ' + 
                   escapeHtml(suggestion) + 
                   '</div>';
        }).join('');
        
        $suggestions.html(suggestionsHtml).show();
    }
    
    /**
     * Generate generic suggestions as fallback
     */
    function generateGenericSuggestions(query) {
        const currentPath = window.location.pathname;
        const category = currentPath.split('/')[1] || 'business';
        
        const suggestions = [
            query + ' near me',
            'top rated ' + query,
            'best ' + query,
            query + ' reviews',
            'certified ' + query,
            query + ' services'
        ];
        
        return suggestions.slice(0, 4);
    }
    
    /**
     * Initialize cascading location filters
     */
    function initLocationFilters() {
        const $countrySelect = $('#tkd-country-filter');
        const $stateSelect = $('#tkd-state-filter');
        const $citySelect = $('#tkd-city-filter');
        
        // Handle country change
        $countrySelect.on('change', function() {
            const selectedCountry = $(this).val();
            
            if (selectedCountry) {
                loadStates(selectedCountry, $stateSelect, $citySelect);
            } else {
                resetLocationSelects($stateSelect, $citySelect);
            }
        });
        
        // Handle state change
        $stateSelect.on('change', function() {
            const selectedState = $(this).val();
            const selectedCountry = $countrySelect.val();
            
            if (selectedState && selectedCountry) {
                loadCities(selectedCountry, selectedState, $citySelect);
            } else {
                resetCitySelect($citySelect);
            }
        });
        
        // Initialize based on current URL parameters
        initializeLocationFromURL();
    }
    
    /**
     * Load states for selected country
     */
    function loadStates(country, $stateSelect, $citySelect) {
        const currentPath = window.location.pathname;
        const category = currentPath.split('/')[1] || '';
        const ajaxUrl = window.turnkeydir_ajax?.ajax_url || '/wp-admin/admin-ajax.php';
        
        $stateSelect.prop('disabled', true).html('<option value="">Loading...</option>');
        resetCitySelect($citySelect);
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'turnkeydir_get_states',
                country: country,
                category: category,
                nonce: window.turnkeydir_ajax?.nonce || ''
            },
            success: function(response) {
                if (response.success) {
                    populateStateSelect(response.data, $stateSelect);
                } else {
                    $stateSelect.html('<option value="">No states found</option>');
                }
            },
            error: function() {
                $stateSelect.html('<option value="">Error loading states</option>');
            },
            complete: function() {
                $stateSelect.prop('disabled', false);
            }
        });
    }
    
    /**
     * Load cities for selected state
     */
    function loadCities(country, state, $citySelect) {
        const currentPath = window.location.pathname;
        const category = currentPath.split('/')[1] || '';
        const ajaxUrl = window.turnkeydir_ajax?.ajax_url || '/wp-admin/admin-ajax.php';
        
        $citySelect.prop('disabled', true).html('<option value="">Loading...</option>');
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'turnkeydir_get_cities',
                country: country,
                state: state,
                category: category,
                nonce: window.turnkeydir_ajax?.nonce || ''
            },
            success: function(response) {
                if (response.success) {
                    populateCitySelect(response.data, $citySelect);
                } else {
                    $citySelect.html('<option value="">No cities found</option>');
                }
            },
            error: function() {
                $citySelect.html('<option value="">Error loading cities</option>');
            },
            complete: function() {
                $citySelect.prop('disabled', false);
            }
        });
    }
    
    /**
     * Populate state select with options
     */
    function populateStateSelect(states, $stateSelect) {
        let options = '<option value="">All States/Regions</option>';
        
        states.forEach(function(state) {
            options += '<option value="' + escapeHtml(state.state) + '">' + 
                      escapeHtml(state.state) + ' (' + state.count + ')' + 
                      '</option>';
        });
        
        $stateSelect.html(options);
    }
    
    /**
     * Populate city select with options
     */
    function populateCitySelect(cities, $citySelect) {
        let options = '<option value="">All Cities</option>';
        
        cities.forEach(function(city) {
            options += '<option value="' + escapeHtml(city.city) + '">' + 
                      escapeHtml(city.city) + ' (' + city.count + ')' + 
                      '</option>';
        });
        
        $citySelect.html(options);
    }
    
    /**
     * Reset location selects
     */
    function resetLocationSelects($stateSelect, $citySelect) {
        $stateSelect.prop('disabled', true).html('<option value="">Select Country First</option>');
        resetCitySelect($citySelect);
    }
    
    function resetCitySelect($citySelect) {
        $citySelect.prop('disabled', true).html('<option value="">Select State First</option>');
    }
    
    /**
     * Initialize location selects from URL parameters
     */
    function initializeLocationFromURL() {
        const urlParams = new URLSearchParams(window.location.search);
        const country = urlParams.get('country');
        const state = urlParams.get('state');
        
        if (country) {
            $('#tkd-country-filter').val(country).trigger('change');
            
            if (state) {
                // Wait for states to load, then set state value
                setTimeout(function() {
                    $('#tkd-state-filter').val(state).trigger('change');
                }, 1000);
            }
        }
    }
    
    /**
     * Initialize geolocation search functionality
     */
    function initGeolocationSearch() {
        $('#tkd-near-me-btn').on('click', function() {
            const $btn = $(this);
            const originalText = $btn.find('span').text();
            
            // Check if geolocation is supported
            if (!navigator.geolocation) {
                showToast('Geolocation is not supported by this browser');
                return;
            }
            
            // Update button state
            $btn.prop('disabled', true);
            $btn.find('span').text('Finding...');
            $btn.find('i').removeClass('fa-location-arrow').addClass('fa-spinner fa-spin');
            
            navigator.geolocation.getCurrentPosition(
                function(position) {
                    handleGeolocationSuccess(position, $btn, originalText);
                },
                function(error) {
                    handleGeolocationError(error, $btn, originalText);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 300000 // 5 minutes
                }
            );
        });
    }
    
    /**
     * Handle successful geolocation
     */
    function handleGeolocationSuccess(position, $btn, originalText) {
        const latitude = position.coords.latitude;
        const longitude = position.coords.longitude;
        
        // Store coordinates for filtering
        window.TURNKEYDIR.userLocation = {
            lat: latitude,
            lng: longitude
        };
        
        // Add hidden inputs to form
        const $form = $('#tkd-search-form');
        $form.find('input[name="user_lat"]').remove();
        $form.find('input[name="user_lng"]').remove();
        
        $form.append('<input type="hidden" name="user_lat" value="' + latitude + '">');
        $form.append('<input type="hidden" name="user_lng" value="' + longitude + '">');
        $form.append('<input type="hidden" name="sort" value="distance">');
        
        // Show distance sort option
        $('#tkd-distance-sort').show();
        $('#tkd-sort-filter').val('distance');
        
        // Submit form to show nearby results
        $form.submit();
        
        // Reset button state
        resetGeolocationButton($btn, originalText);
        
        showToast('Found your location! Showing nearby businesses.');
    }
    
    /**
     * Handle geolocation error
     */
    function handleGeolocationError(error, $btn, originalText) {
        let message = 'Could not get your location';
        
        switch(error.code) {
            case error.PERMISSION_DENIED:
                message = 'Location access denied. Please enable location services.';
                break;
            case error.POSITION_UNAVAILABLE:
                message = 'Location information is unavailable.';
                break;
            case error.TIMEOUT:
                message = 'Location request timed out.';
                break;
        }
        
        showToast(message);
        resetGeolocationButton($btn, originalText);
    }
    
    /**
     * Reset geolocation button state
     */
    function resetGeolocationButton($btn, originalText) {
        $btn.prop('disabled', false);
        $btn.find('span').text(originalText);
        $btn.find('i').removeClass('fa-spinner fa-spin').addClass('fa-location-arrow');
    }
    
    /**
     * Initialize search form handlers
     */
    function initSearchFormHandlers() {
        // Clear filters button
        $('#tkd-clear-filters').on('click', function() {
            clearAllFilters();
        });
        
        // Auto-submit on filter changes (optional)
        $('.tkd-filter-select').on('change', function() {
            if ($(this).hasClass('auto-submit')) {
                $('#tkd-search-form').submit();
            }
        });
        
        // Handle form submission
        $('#tkd-search-form').on('submit', function(e) {
            // Add loading state
            const $searchBtn = $('.tkd-search-btn');
            $searchBtn.prop('disabled', true);
            $searchBtn.find('i').removeClass('fa-search').addClass('fa-spinner fa-spin');
            
            // Form will submit normally, this just adds loading state
        });
    }
    
    /**
     * Clear all filters and reload page
     */
    function clearAllFilters() {
        const currentPath = window.location.pathname;
        window.location.href = currentPath;
    }
    
    /**
     * Initialize real-time filtering (optional enhancement)
     */
    function initRealTimeFiltering() {
        let filterTimeout;
        
        // Enable real-time filtering on rating and sort changes
        $('#tkd-rating-filter, #tkd-sort-filter').on('change', function() {
            clearTimeout(filterTimeout);
            
            filterTimeout = setTimeout(function() {
                if ($('#tkd-search-input').val().length > 0 || $('.tkd-filter-select').filter(function() { return $(this).val() !== ''; }).length > 0) {
                    // Only auto-submit if there are active filters
                    $('#tkd-search-form').submit();
                }
            }, 500);
        });
    }
    
    /**
     * Initialize keyboard shortcuts
     */
    function initKeyboardShortcuts() {
        $(document).on('keydown', function(e) {
            // Ctrl/Cmd + K to focus search
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                $('#tkd-search-input').focus();
            }
            
            // Escape to clear search suggestions
            if (e.key === 'Escape') {
                $('#tkd-search-suggestions').hide();
            }
        });
        
        // Arrow key navigation for suggestions
        $(document).on('keydown', '#tkd-search-input', function(e) {
            const $suggestions = $('#tkd-search-suggestions');
            const $items = $suggestions.find('.tkd-search-suggestion');
            const $active = $items.filter('.active');
            
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if ($active.length === 0) {
                    $items.first().addClass('active');
                } else {
                    $active.removeClass('active').next().addClass('active');
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if ($active.length === 0) {
                    $items.last().addClass('active');
                } else {
                    $active.removeClass('active').prev().addClass('active');
                }
            } else if (e.key === 'Enter' && $active.length > 0) {
                e.preventDefault();
                $active.click();
            }
        });
    }
    
    /**
     * Utility function to escape HTML
     */
    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }
    
    // Make public functions available through the TURNKEYDIR namespace
    window.TURNKEYDIR.shareBusinessListing = shareBusinessListing;
    window.TURNKEYDIR.toggleAboutText = toggleAboutText;
    window.TURNKEYDIR.initSearchFunctionality = initSearchFunctionality;
    window.TURNKEYDIR.fetchSearchSuggestions = fetchSearchSuggestions;

})(jQuery); 
/**
 * TURNKEYDIR Lazy Loading System
 * Handles progressive loading of business cards for better performance
 */

class TURNKEYDIRLazyLoader {
    constructor(options = {}) {
        if (window._turnkeydirLazyLoaderInitialized || window._turnkeydirLazyLoaderDisabled) {
            return;
        }
        window._turnkeydirLazyLoaderInitialized = true;
        
        this.options = {
            threshold: 200,
            batchSize: 20,
            loadingClass: 'tkd-loading',
            loadedClass: 'tkd-loaded',
            errorClass: 'tkd-error',
            ...options
        };
        
        this.currentPage = 1;
        this.isLoading = false;
        this.hasMoreContent = true;
        this.loadQueue = [];
        
        this.init();
    }
    
    init() {
        // Initialize intersection observer for viewport detection
        this.initIntersectionObserver();
        
        // Initialize infinite scroll
        this.initInfiniteScroll();
        
        // Handle existing business cards
        this.processExistingCards();
        
        // Set up event listeners
        this.setupEventListeners();
    }
    
    initIntersectionObserver() {
        if (!('IntersectionObserver' in window)) {
            // Fallback for older browsers
            this.fallbackToScrollListener();
            return;
        }
        
        this.observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    this.loadBusinessCard(entry.target);
                    this.observer.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: `${this.options.threshold}px`
        });
    }
    
    initInfiniteScroll() {
        if (!('IntersectionObserver' in window)) {
            return;
        }
        
        // Create scroll observer FIRST (before sentinel needs it)
        this.scrollObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && this.hasMoreContent && !this.isLoading) {
                    this.loadMoreBusinesses();
                }
            });
        }, {
            rootMargin: '100px'
        });
        
        // Now create sentinel element and attach observer
        this.createScrollSentinel();
    }
    
    createScrollSentinel() {
        const container = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (!container) return;
        
        this.sentinel = document.createElement('div');
        this.sentinel.className = 'tkd-scroll-sentinel';
        this.sentinel.style.cssText = 'height: 10px; margin: 20px 0;';
        
        container.parentNode.insertBefore(this.sentinel, container.nextSibling);
        this.scrollObserver.observe(this.sentinel);
    }
    
    processExistingCards() {
        const cards = document.querySelectorAll('.tkd-business-card[data-lazy="true"]');
        cards.forEach(card => {
            if (this.isInViewport(card)) {
                this.loadBusinessCard(card);
            } else {
                this.observer.observe(card);
            }
        });
    }
    
    loadBusinessCard(card) {
        if (card.classList.contains(this.options.loadedClass)) {
            return;
        }
        
        card.classList.add(this.options.loadingClass);
        
        // Get business data
        const businessId = card.dataset.businessId;
        const businessSlug = card.dataset.businessSlug;
        
        if (!businessId && !businessSlug) {
            card.classList.remove(this.options.loadingClass);
            card.classList.add(this.options.errorClass);
            return;
        }
        
        // Load business details via AJAX
        this.fetchBusinessDetails(businessId || businessSlug)
            .then(business => {
                this.renderBusinessCard(card, business);
                card.classList.remove(this.options.loadingClass);
                card.classList.add(this.options.loadedClass);
            })
            .catch(error => {
                card.classList.remove(this.options.loadingClass);
                card.classList.add(this.options.errorClass);
                this.showErrorCard(card);
            });
    }
    
    async fetchBusinessDetails(identifier) {
        const cached = this.getCachedBusiness(identifier);
        if (cached) {
            return cached;
        }
        
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 15000);
        
        try {
            const response = await fetch(turnkeydir_ajax.ajax_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'turnkeydir_get_business_details',
                    nonce: turnkeydir_ajax.nonce,
                    business_id: identifier
                }),
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            
            if (!data.success) {
                throw new Error(data.data || 'Failed to load business details');
            }
            
            this.cacheBusiness(identifier, data.data);
            return data.data;
        } catch (error) {
            clearTimeout(timeoutId);
            if (error.name === 'AbortError') {
                throw new Error('Request timed out. Please try again.');
            }
            throw error;
        }
    }
    
    renderBusinessCard(card, business) {
        // Create the full business card HTML
        const cardHTML = this.generateBusinessCardHTML(business);
        card.innerHTML = cardHTML;
        
        // Add event listeners to the card
        this.addCardEventListeners(card, business);
    }
    
    generateBusinessCardHTML(business) {
        const rating = parseFloat(business.rating) || 0;
        const reviews = parseInt(business.reviews) || 0;
        const sponsored = business.sponsored == '1';
        const claimed = business.claimed == '1';
        const imageUrl = business.mapillary_image_url || business.image_url || business.photo || '';
        
        // Get dynamic colors from global turnkeydirColors object (set in template)
        const colors = window.turnkeydirColors || {
            textColor: '#ffffff',
            accentColor: '#1A5BFA',
            mainBackground: '#1a1a1a',
            glassBackground: '#1a1a1a',
            textR: 255, textG: 255, textB: 255,
            accentR: 26, accentG: 91, accentB: 250
        };
        
        // Calculate text color with opacity for secondary text
        const textColorSecondary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.8)`;
        const textColorTertiary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.6)`;
        
        return `
            <!-- GLASS CARD WRAPPER - Uses dynamic colors from dashboard -->
            <div class="glass-card-wrapper" style="position: relative; width: 100%; min-height: 200px; margin: 0 auto;">
                <!-- Glass Card Base - Blurred background layer -->
                <!-- Glass Card Top - Frosted glass with high opacity -->
                <div class="glass-card-top" style="position: relative; width: 100%; min-height: 200px; height: auto !important; overflow: hidden;">
                    
                    <!-- Card Content -->
                    <div class="glass-card-content" style="position: relative; padding: 12px; min-height: 100% !important; height: auto !important; display: flex; flex-direction: column; color: ${colors.textColor}; box-sizing: border-box;">
                        
                        <!-- Business Image -->
                        <div class="tkd-card-image" style="width: 100% !important; height: 160px !important; background-size: cover !important; background-position: center !important; position: relative !important; border-radius: 12px !important; overflow: hidden !important; margin-bottom: 10px !important; background: ${colors.mainBackground};">
                ${imageUrl ? `
                    <img src="${this.escapeHtml(imageUrl)}" alt="${this.escapeHtml(business.business_name)}" 
                                     style="width: 100% !important; height: 100% !important; object-fit: cover !important;">
                                ${business.mapillary_image_url ? '<div class="tkd-mapillary-badge" style="position: absolute; bottom: 12px; left: 12px; background: rgba(0, 0, 0, 0.75); color: white; padding: 6px 10px; border-radius: 16px; font-size: 12px; font-weight: 600; display: flex; align-items: center; gap: 4px;"><i class="fas fa-street-view"></i> Street View</div>' : ''}
                ` : `
                                <div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: ${textColorTertiary};">
                        <div style="text-align: center;">
                            <i class="fas fa-building" style="font-size: 24px; display: block; margin-bottom: 8px;"></i>
                            <span style="font-size: 12px;">No Image Available</span>
                        </div>
                    </div>
                `}
            </div>
                        
                         <!-- Business Name -->
                         <h4 class="tkd-business-name" style="font-size: 16px !important; font-weight: 700 !important; margin: 0 0 4px 0 !important; color: ${colors.textColor} !important; line-height: 1.3 !important; text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3) !important; overflow: hidden !important; text-overflow: ellipsis !important; display: -webkit-box !important; -webkit-line-clamp: 2 !important; -webkit-box-orient: vertical !important; word-wrap: break-word !important; word-break: break-word !important; height: 2.6em !important; min-height: 2.6em !important; max-height: 2.6em !important;">
                             <a href="${this.getBusinessURL(business)}" target="_blank" rel="noopener" style="color: ${colors.textColor} !important; text-decoration: none !important;">
                         ${this.escapeHtml(business.business_name)}
                     </a>
                 </h4>
                 
                         <!-- Inline Badges -->
                         <div class="tkd-social-badges" style="display: flex !important; flex-wrap: nowrap !important; gap: 4px !important; margin-bottom: 4px !important; overflow: hidden !important;">
                            ${sponsored ? `<span class="tkd-badge tkd-badge-sponsored" style="display: inline-flex !important; align-items: center !important; gap: 4px !important; padding: 4px 10px !important; border-radius: 12px !important; font-size: 11px !important; font-weight: 600 !important; background: rgba(255, 152, 0, 0.15) !important; color: #f57c00 !important; border: 1px solid rgba(255, 152, 0, 0.4) !important;"><i class="fas fa-dollar-sign" style="font-size: 10px !important;"></i> Sponsored</span>` : ''}
                            ${claimed ? `<span class="tkd-badge tkd-badge-claimed" style="display: inline-flex !important; align-items: center !important; gap: 4px !important; padding: 4px 10px !important; border-radius: 12px !important; font-size: 11px !important; font-weight: 600 !important; background: rgba(33, 150, 243, 0.15) !important; color: #2196f3 !important; border: 1px solid rgba(33, 150, 243, 0.4) !important;"><i class="fas fa-shield-alt" style="font-size: 10px !important;"></i> Claimed</span>` : ''}
                         </div>
                
                        <!-- Rating -->
                ${rating > 0 ? `
                            <div class="tkd-rating-info" style="margin-bottom: 12px !important;">
                                <div class="tkd-rating-row" style="display: flex; align-items: center; gap: 6px;">
                                    ${this.generateRatingHTML(rating, reviews, colors.accentColor)}
                                </div>
                    </div>
                ` : ''}
                
                        <!-- Location -->
                        ${[business.address, business.city, business.state].filter(p => p && p.trim()).length > 0 ? `
                        <div class="tkd-business-location" style="font-size: 13px !important; color: ${textColorSecondary} !important; margin-bottom: 6px !important; display: flex; align-items: flex-start; gap: 6px;">
                    <i class="fas fa-map-marker-alt" style="font-size: 12px; margin-top: 2px; flex-shrink: 0;"></i>
                    <span>${this.escapeHtml([business.address, business.city, business.state].filter(p => p && p.trim()).join(', '))}</span>
                </div>
                        ` : ''}
                
                        <!-- Phone -->
                ${business.phone ? `
                            <div class="tkd-business-phone" style="font-size: 13px !important; color: ${textColorSecondary} !important; margin-bottom: 6px !important; display: flex; align-items: center; gap: 6px;">
                        <i class="fas fa-phone" style="font-size: 12px; flex-shrink: 0;"></i>
                        <span>${this.escapeHtml(business.phone)}</span>
                    </div>
                ` : ''}
                
                        <!-- View Details Button -->
                        <div style="margin-top: auto;">
                    <a href="${this.getBusinessURL(business)}" 
                       target="_blank" 
                       rel="noopener"
                               class="tkd-view-details tkd-btn-primary" 
                               style="display: block; background: linear-gradient(135deg, ${colors.accentColor}, rgba(${colors.accentR}, ${colors.accentG}, ${colors.accentB}, 0.8)) !important; color: white !important; padding: 12px 20px !important; border-radius: 12px !important; text-decoration: none !important; font-size: 14px !important; font-weight: 600 !important; text-align: center !important; width: 100% !important; box-sizing: border-box !important; border: none !important; cursor: pointer !important; transition: all 0.3s ease !important; box-shadow: 0 4px 12px rgba(${colors.accentR}, ${colors.accentG}, ${colors.accentB}, 0.3) !important;">
                        View Details <i class="fas fa-arrow-right" style="margin-left: 4px;"></i>
                    </a>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
    
    generateRatingHTML(rating, reviews, accentColor = '#FF5A5F') {
        const fullStars = Math.floor(rating);
        const halfStar = (rating - fullStars) >= 0.5;
        const emptyStars = 5 - fullStars - (halfStar ? 1 : 0);
        
        let starsHTML = '<div class="tkd-stars" style="display: flex; align-items: center; gap: 2px;">';
        
        // Full stars
        for (let i = 0; i < fullStars; i++) {
            starsHTML += `<i class="fas fa-star" style="color: ${accentColor}; font-size: 14px;"></i>`;
        }
        
        // Half star
        if (halfStar) {
            starsHTML += `<i class="fas fa-star-half-alt" style="color: ${accentColor}; font-size: 14px;"></i>`;
        }
        
        // Empty stars
        for (let i = 0; i < emptyStars; i++) {
            starsHTML += '<i class="far fa-star" style="color: #ddd; font-size: 14px;"></i>';
        }
        
        starsHTML += '</div>';
        
        // Add rating number and review count - use dynamic text color
        const colors = window.turnkeydirColors || { textR: 255, textG: 255, textB: 255 };
        const textColorSecondary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.8)`;
        const textColorTertiary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.6)`;
        
        starsHTML += `<span style="margin-left: 8px; font-size: 14px; color: ${textColorSecondary}; font-weight: 500;">${rating.toFixed(1)}</span>`;
        if (reviews > 0) {
            starsHTML += `<span style="margin-left: 4px; font-size: 13px; color: ${textColorTertiary};">(${reviews.toLocaleString()} reviews)</span>`;
        }
        
        return starsHTML;
    }
    
    async loadMoreBusinesses() {
        if (this.isLoading || !this.hasMoreContent) {
            return;
        }
        
        this.isLoading = true;
        this.showLoadingIndicator();
        
        try {
            const nextPage = this.currentPage + 1;
            const businesses = await this.fetchMoreBusinesses(nextPage);
            
            if (businesses && businesses.length > 0) {
                this.appendBusinessCards(businesses);
                this.currentPage = nextPage;
                
                // Check if there are more pages
                if (businesses.length < this.options.batchSize) {
                    this.hasMoreContent = false;
                    this.hideSentinel();
                }
            } else {
                this.hasMoreContent = false;
                this.hideSentinel();
            }
        } catch (error) {
            this.showLoadMoreError();
        } finally {
            this.isLoading = false;
            this.hideLoadingIndicator();
        }
    }
    
    async fetchMoreBusinesses(page) {
        const params = new URLSearchParams({
            action: 'turnkeydir_load_more_businesses',
            nonce: turnkeydir_ajax.nonce,
            page: page,
            category: this.getCurrentCategory(),
            ...this.getCurrentFilters()
        });
        
        // Add timeout to prevent hanging
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 30000); // 30 second timeout
        
        try {
            const response = await fetch(turnkeydir_ajax.ajax_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params,
                signal: controller.signal
            });
            
            clearTimeout(timeoutId);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            
            if (!data.success) {
                throw new Error(data.data || 'Failed to load more businesses');
            }
            
            return data.data.businesses;
        } catch (error) {
            clearTimeout(timeoutId);
            if (error.name === 'AbortError') {
                throw new Error('Request timed out. Please try again.');
            }
            throw error;
        }
    }
    
    appendBusinessCards(businesses) {
        const container = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (!container) return;
        
        businesses.forEach(business => {
            const card = document.createElement('div');
            card.className = 'tkd-business-card';
            card.dataset.businessId = business.id;
            card.dataset.businessSlug = business.slug;
            card.setAttribute('role', 'listitem');
            
            card.innerHTML = this.generateBusinessCardHTML(business);
            card.classList.add(this.options.loadedClass);
            container.appendChild(card);
            
            this.addCardEventListeners(card, business);
            this.cacheBusiness(business.id, business);
        });
    }
    
    createBusinessCardSkeleton(business) {
        const card = document.createElement('div');
        card.className = 'tkd-business-card';
        card.dataset.lazy = 'true';
        card.dataset.businessId = business.id;
        card.dataset.businessSlug = business.slug;
        
        // Add skeleton loader
        card.innerHTML = `
            <div class="tkd-skeleton-loader">
                <div class="tkd-skeleton-line tkd-skeleton-title"></div>
                <div class="tkd-skeleton-line tkd-skeleton-subtitle"></div>
                <div class="tkd-skeleton-line tkd-skeleton-text"></div>
                <div class="tkd-skeleton-line tkd-skeleton-text short"></div>
            </div>
        `;
        
        return card;
    }
    
    showLoadingIndicator() {
        if (!this.loadingIndicator) {
            this.loadingIndicator = document.createElement('div');
            this.loadingIndicator.className = 'tkd-loading-more';
            this.loadingIndicator.innerHTML = `
                <div class="tkd-spinner"></div>
                <span>Loading more businesses...</span>
            `;
        }
        
        if (this.sentinel && this.sentinel.parentNode) {
            this.sentinel.parentNode.insertBefore(this.loadingIndicator, this.sentinel);
        }
    }
    
    hideLoadingIndicator() {
        if (this.loadingIndicator && this.loadingIndicator.parentNode) {
            this.loadingIndicator.parentNode.removeChild(this.loadingIndicator);
        }
    }
    
    showLoadMoreError() {
        const errorElement = document.createElement('div');
        errorElement.className = 'tkd-load-more-error';
        errorElement.innerHTML = `
            <p>Failed to load more businesses. <a href="#" class="tkd-retry-load">Try again</a></p>
        `;
        
        if (this.sentinel && this.sentinel.parentNode) {
            this.sentinel.parentNode.insertBefore(errorElement, this.sentinel);
        }
        
        // Add retry functionality
        errorElement.querySelector('.tkd-retry-load').addEventListener('click', (e) => {
            e.preventDefault();
            errorElement.remove();
            this.loadMoreBusinesses();
        });
    }
    
    getCurrentFilters() {
        const form = document.getElementById('tkd-search-form');
        if (!form) return {};
        
        const formData = new FormData(form);
        const filters = {};
        
        for (let [key, value] of formData.entries()) {
            if (value) {
                filters[key] = value;
            }
        }
        
        return filters;
    }
    
    getBusinessURL(business) {
        // Business slug already contains the full path
        return business.slug ? `/${this.escapeHtml(business.slug)}/` : '#';
    }
    
    getCurrentCategory() {
        // Extract category from current URL
        const path = window.location.pathname;
        const parts = path.split('/').filter(Boolean);
        return parts[0] || 'business';
    }
    
    // Caching utilities
    getCachedBusiness(identifier) {
        const cache = JSON.parse(localStorage.getItem('turnkeydir_business_cache') || '{}');
        const cached = cache[identifier];
        
        if (cached && (Date.now() - cached.timestamp) < 600000) { // 10 minutes
            return cached.data;
        }
        
        return null;
    }
    
    cacheBusiness(identifier, data) {
        try {
            const cache = JSON.parse(localStorage.getItem('turnkeydir_business_cache') || '{}');
            cache[identifier] = {
                data: data,
                timestamp: Date.now()
            };
            
            // Limit cache size to prevent storage overflow
            const keys = Object.keys(cache);
            if (keys.length > 100) {
                // Remove oldest entries
                keys.sort((a, b) => cache[a].timestamp - cache[b].timestamp);
                keys.slice(0, 20).forEach(key => delete cache[key]);
            }
            
            localStorage.setItem('turnkeydir_business_cache', JSON.stringify(cache));
        } catch (e) {
            // Storage quota exceeded or disabled - silently fail
        }
    }
    
    // Utility functions
    isInViewport(element) {
        const rect = element.getBoundingClientRect();
        return (
            rect.top >= 0 &&
            rect.left >= 0 &&
            rect.bottom <= (window.innerHeight || document.documentElement.clientHeight) &&
            rect.right <= (window.innerWidth || document.documentElement.clientWidth)
        );
    }
    
    escapeHtml(text) {
        if (text == null) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
    
    truncateText(text, wordLimit) {
        const words = text.split(' ');
        if (words.length <= wordLimit) return text;
        return words.slice(0, wordLimit).join(' ') + '...';
    }
    
    hideSentinel() {
        if (this.sentinel) {
            this.sentinel.style.display = 'none';
        }
    }
    
    showErrorCard(card) {
        card.innerHTML = `
            <div class="tkd-error-card">
                <i class="fas fa-exclamation-triangle"></i>
                <p>Failed to load business details</p>
                <button class="tkd-retry-btn" type="button">
                    Retry
                </button>
            </div>
        `;
    }
    
    addCardEventListeners(card, business) {
        // Add click tracking for analytics
        card.addEventListener('click', () => {
            this.trackBusinessClick(business);
        });
        
        // Add glass card hover effects
        const glassCardTop = card.querySelector('.glass-card-top');
        if (glassCardTop) {
            card.addEventListener('mouseenter', (e) => {
                glassCardTop.style.transform = 'translateY(-2px)';
                glassCardTop.style.boxShadow = '0 12px 40px rgba(0, 0, 0, 0.3), inset 0 1px 0 rgba(255, 255, 255, 0.15)';
            });
        
            card.addEventListener('mouseleave', (e) => {
                glassCardTop.style.transform = 'translateY(0)';
                glassCardTop.style.boxShadow = '0 8px 32px rgba(0, 0, 0, 0.2)';
            });
        }
        
        // Add hover effect for business name links
        const businessNameLink = card.querySelector('.tkd-business-name a');
        if (businessNameLink) {
            const colors = window.turnkeydirColors || { accentColor: '#1A5BFA', textColor: '#ffffff' };
            businessNameLink.addEventListener('mouseenter', () => {
                businessNameLink.style.color = colors.accentColor;
            });
            businessNameLink.addEventListener('mouseleave', () => {
                businessNameLink.style.color = colors.textColor;
            });
        }
        
        // Add hover effect for view details button
        const viewDetailsBtn = card.querySelector('.tkd-view-details');
        if (viewDetailsBtn) {
            const colors = window.turnkeydirColors || { accentR: 26, accentG: 91, accentB: 250 };
            viewDetailsBtn.addEventListener('mouseenter', () => {
                viewDetailsBtn.style.transform = 'translateY(-1px)';
                viewDetailsBtn.style.boxShadow = `0 6px 16px rgba(${colors.accentR}, ${colors.accentG}, ${colors.accentB}, 0.4)`;
            });
            viewDetailsBtn.addEventListener('mouseleave', () => {
                viewDetailsBtn.style.transform = 'translateY(0)';
                viewDetailsBtn.style.boxShadow = `0 4px 12px rgba(${colors.accentR}, ${colors.accentG}, ${colors.accentB}, 0.3)`;
            });
        }
    }
    
    trackBusinessClick(business) {
        // Send analytics data if available
    }
    
    setupEventListeners() {
        // Handle form submission to reset lazy loading
        const searchForm = document.getElementById('tkd-search-form');
        if (searchForm) {
            searchForm.addEventListener('submit', () => {
                this.resetLazyLoading();
            });
        }
        
        // Handle filter changes
        const filterSelects = document.querySelectorAll('.tkd-filter-select');
        filterSelects.forEach(select => {
            select.addEventListener('change', () => {
                this.resetLazyLoading();
            });
        });
    }
    
    resetLazyLoading() {
        this.currentPage = 1;
        this.hasMoreContent = true;
        this.isLoading = false;
        
        // Clear existing cards except the initial ones
        const container = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (container) {
            // Keep only the initial server-rendered cards
            const initialCards = container.querySelectorAll('.tkd-business-card[data-initial="true"]');
            container.innerHTML = '';
            initialCards.forEach(card => container.appendChild(card));
        }
        
        // Re-observe the sentinel
        if (this.sentinel) {
            this.sentinel.style.display = 'block';
            this.scrollObserver.observe(this.sentinel);
        }
    }
    
    fallbackToScrollListener() {
        // Fallback for browsers without IntersectionObserver
        let ticking = false;
        
        const checkScroll = () => {
            const cards = document.querySelectorAll('.tkd-business-card[data-lazy="true"]:not(.tkd-loaded)');
            cards.forEach(card => {
                if (this.isInViewport(card)) {
                    this.loadBusinessCard(card);
                }
            });
            ticking = false;
        };
        
        window.addEventListener('scroll', () => {
            if (!ticking) {
                requestAnimationFrame(checkScroll);
                ticking = true;
            }
        });
        
        // Initial check
        checkScroll();
    }
}

// Initialize lazy loading when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (window.turnkeydirLazyLoader || window._turnkeydirLazyLoaderDisabled) {
        return;
    }
    
    // modern-niche.php uses its own card rendering and PHP pagination;
    // TURNKEYDIRLazyLoader's infinite scroll would conflict and cause endless requests
    if (document.querySelector('.tkd-modern-niche-container, #tkd-business-listings-scrollable')) {
        window._turnkeydirLazyLoaderDisabled = true;
        return;
    }
    
    if (typeof turnkeydir_ajax !== 'undefined') {
        window.turnkeydirLazyLoader = new TURNKEYDIRLazyLoader();
    }
});

// Delegated handler for the retry button rendered by showErrorCard()
document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('.tkd-retry-btn') : null;
    if (!btn || !window.turnkeydirLazyLoader) return;
    var card = btn.closest('.tkd-business-card');
    if (card) { window.turnkeydirLazyLoader.loadBusinessCard(card); }
});

// Add CSS for skeleton loading and animations

/**
 * TurnKey Directories 2.0 - Mobile Layout Optimization
 * Consolidated from: tkd-mobile-sidebar-fix, tkd-mobile-content-stretch, 
 * tkd-mobile-force-fullwidth, tkd-mobile-force-hide-sidebars, tkd-mobile-business-listings
 * 
 * Handles:
 * - Hiding sidebars on mobile
 * - Making content full-width on mobile
 * - Lazy loading optimization
 * - Touch interaction optimization
 */

(function() {
    'use strict';
    
    // Mobile breakpoint
    const MOBILE_BREAKPOINT = 768;
    
    /**
     * Check if device is mobile
     */
    function isMobile() {
        return window.innerWidth <= MOBILE_BREAKPOINT;
    }
    
    /**
     * Hide sidebars on mobile with maximum specificity
     */
    function hideSidebars() {
        if (!isMobile()) return;
        
        // Target all sidebar elements
        const selectors = [
            '.glass-ad-sidebar-left',
            '.glass-ad-sidebar-right',
            'div[style*="width: 300px"]',
            '.glass-business-container > div[style*="position: sticky"]'
        ];
        
        selectors.forEach(selector => {
            const elements = document.querySelectorAll(selector);
            elements.forEach(element => {
                if (element.classList.contains('glass-ad-sidebar-left') || 
                    element.classList.contains('glass-ad-sidebar-right') ||
                    (element.style.width && element.style.width === '300px')) {
                    
                    // Hide with inline styles to override everything
                    element.style.cssText = 
                        'display: none !important;' +
                        'visibility: hidden !important;' +
                        'opacity: 0 !important;' +
                        'width: 0 !important;' +
                        'height: 0 !important;' +
                        'position: absolute !important;' +
                        'left: -9999px !important;';
                    element.setAttribute('aria-hidden', 'true');
                }
            });
        });
    }
    
    /**
     * Make content full-width on mobile
     */
    function stretchContent() {
        if (!isMobile()) return;
        
        // Container
        const container = document.querySelector('.glass-business-container');
        if (container) {
            container.style.cssText = container.style.cssText +
                '; display: block !important;' +
                ' width: 100% !important;' +
                ' max-width: 100% !important;' +
                ' margin: 0 !important;' +
                ' padding: 0 !important;' +
                ' gap: 0 !important;';
        }
        
        // Main card
        const mainCard = document.querySelector('.glass-main-card');
        if (mainCard) {
            mainCard.style.cssText = mainCard.style.cssText +
                '; width: 100% !important;' +
                ' max-width: 100% !important;' +
                ' margin: 0 !important;' +
                ' padding: 0 !important;' +
                ' border-radius: 0 !important;' +
                ' box-shadow: none !important;';
        }
        
        // Info sections
        const sections = document.querySelectorAll('.glass-info-section, .glass-section-card, .glass-ad-middle');
        sections.forEach(section => {
            section.style.width = 'calc(100% - 20px)';
            section.style.margin = '10px';
            section.style.boxSizing = 'border-box';
        });
    }
    
    /**
     * Setup lazy loading for images
     */
    function setupLazyLoading() {
        if (!isMobile()) return;
        
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        if (img.dataset.src) {
                            img.src = img.dataset.src;
                            img.removeAttribute('data-src');
                            img.classList.add('loaded');
                        }
                        observer.unobserve(img);
                    }
                });
            }, {
                rootMargin: '50px'
            });
            
            document.querySelectorAll('img[data-src]').forEach(img => {
                imageObserver.observe(img);
            });
        }
    }
    
    /**
     * Optimize touch interactions
     */
    function setupTouchOptimizations() {
        if (!isMobile()) return;
        if (!('ontouchstart' in window)) return;
        
        // Add touch feedback to buttons
        const buttons = document.querySelectorAll('.glass-contact-button, .glass-ad-cta, .glass-social-link');
        buttons.forEach(button => {
            button.addEventListener('touchstart', function() {
                this.style.opacity = '0.8';
            }, { passive: true });
            
            button.addEventListener('touchend', function() {
                this.style.opacity = '';
            }, { passive: true });
        });
        
        // Prevent double-tap zoom on buttons
        let lastTouchEnd = 0;
        document.addEventListener('touchend', function(e) {
            const now = Date.now();
            if (now - lastTouchEnd <= 300) {
                e.preventDefault();
            }
            lastTouchEnd = now;
        }, false);
    }
    
    /**
     * Optimize viewport
     */
    function optimizeViewport() {
        if (!isMobile()) return;
        
        // Add viewport meta if not present
        let viewport = document.querySelector('meta[name="viewport"]');
        if (!viewport) {
            viewport = document.createElement('meta');
            viewport.name = 'viewport';
            viewport.content = 'width=device-width, initial-scale=1.0, maximum-scale=5.0';
            document.head.appendChild(viewport);
        }
        
        // Prevent horizontal scroll
        document.body.style.overflowX = 'hidden';
        document.documentElement.style.overflowX = 'hidden';
    }
    
    /**
     * Run all optimizations
     */
    function runOptimizations() {
        hideSidebars();
        stretchContent();
        setupLazyLoading();
        setupTouchOptimizations();
        optimizeViewport();
    }
    
    /**
     * Initialize
     */
    function init() {
        // Run immediately
        runOptimizations();
        
        // Run on DOM ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', runOptimizations);
        }
        
        // Run on load
        window.addEventListener('load', runOptimizations);
        
        // Run on resize (debounced)
        let resizeTimeout;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(runOptimizations, 250);
        });
        
        // Mutation observer for dynamically added content
        if ('MutationObserver' in window) {
            const observer = new MutationObserver(function(mutations) {
                if (!isMobile()) return;
                
                let shouldRun = false;
                mutations.forEach(mutation => {
                    if (mutation.addedNodes.length > 0) {
                        mutation.addedNodes.forEach(node => {
                            if (node.nodeType === 1 && 
                                (node.classList.contains('glass-ad-sidebar-left') || 
                                 node.classList.contains('glass-ad-sidebar-right'))) {
                                shouldRun = true;
                            }
                        });
                    }
                });
                
                if (shouldRun) {
                    hideSidebars();
                }
            });
            
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        }
    }
    
    // Run initialization
    init();
    
})();
