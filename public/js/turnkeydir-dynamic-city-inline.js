/**
 * TurnKey Directories - Dynamic City Page JavaScript
 * 
 * Extracted from public/templates/dynamic-city.php
 * Phase 8: JavaScript Extraction
 * 
 * @requires jQuery
 * @requires window.turnkeydirCityData (localized via wp_localize_script)
 */

(function($) {
    'use strict';

    // Access passed data from PHP
    var turnkeydirCityData = window.turnkeydirCityData || {};

    // ============================================
    // INITIALIZATION
    // ============================================
    
    document.addEventListener('DOMContentLoaded', function() {
        initializeSearchFilters();
        initializeAutocomplete();
        initializeLiveSearch();
        initializeQuickFilters();
        initializeAdvancedFilters();
        initializeActiveFilters();
        initializeMobileQuickFilters();
        initializeSmoothScrolling();
        initializeExternalLinks();
    });

    // ============================================
    // MOBILE QUICK FILTERS
    // ============================================
    
    function initializeMobileQuickFilters() {
        var quickFiltersToggle = document.querySelector('.tkd-quick-filters-mobile-toggle');
        var quickFiltersContainer = document.querySelector('.tkd-quick-filters');
        
        if (quickFiltersToggle && quickFiltersContainer) {
            quickFiltersToggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                quickFiltersContainer.classList.toggle('active');
                quickFiltersToggle.classList.toggle('active');
            });
            
            document.addEventListener('click', function(e) {
                if (!quickFiltersContainer.contains(e.target) && !quickFiltersToggle.contains(e.target)) {
                    quickFiltersContainer.classList.remove('active');
                    quickFiltersToggle.classList.remove('active');
                }
            });
        }
    }

    // ============================================
    // SEARCH FILTER SYSTEM
    // ============================================
    
    function initializeSearchFilters() {
        var searchInput = document.getElementById('search-input');
        var clearSearchBtn = document.getElementById('clear-search');
        var searchForm = document.getElementById('tkd-search-form');
        var searchBtn = document.getElementById('search-btn');
        
        if (clearSearchBtn && searchInput) {
            clearSearchBtn.addEventListener('click', function() {
                searchInput.value = '';
                searchInput.focus();
                hideAutocomplete();
            });
        }
        
        if (searchForm && searchBtn) {
            searchForm.addEventListener('submit', function() {
                searchBtn.classList.add('loading');
                var icon = searchBtn.querySelector('i');
                var span = searchBtn.querySelector('span');
                if (icon) {
                    icon.classList.remove('fa-search');
                    icon.classList.add('fa-spinner');
                }
                if (span) {
                    span.textContent = 'Searching...';
                }
            });
        }
    }

    // ============================================
    // ENHANCED AUTOCOMPLETE SYSTEM
    // ============================================
    
    var currentHighlight = -1;
    
    function initializeAutocomplete() {
        var searchInput = document.getElementById('search-input');
        var dropdown = document.getElementById('autocomplete-dropdown');
        
        if (!searchInput || !dropdown) return;
        
        var autocompleteTimeout;
        currentHighlight = -1;
        
        // Get data from localized script
        var currentCategory = turnkeydirCityData.categoryClean || '';
        var categoryLower = currentCategory.toLowerCase();
        var businessSpecialties = turnkeydirCityData.businessSpecialties || [];
        
        // Build autocomplete data
        var autocompleteData = [];
        
        // Add the category-level service labels as search suggestions
        if (businessSpecialties && businessSpecialties.length > 0) {
            businessSpecialties.forEach(function(service) {
                autocompleteData.push({
                    text: service,
                    icon: getCategoryIcon(categoryLower, 'service'),
                    type: 'service'
                });
            });
        }
        
        // Add category-specific features
        var categoryFeatures = getCategoryFeatures(categoryLower);
        categoryFeatures.forEach(function(feature) {
            autocompleteData.push({
                text: feature,
                icon: getCategoryIcon(categoryLower, 'feature'),
                type: 'feature'
            });
        });
        
        // Add location-based suggestions
        var locationSuggestions = [
            { text: 'Near Me', icon: 'fas fa-map-marker-alt', type: 'location' },
            { text: 'Open Now', icon: 'fas fa-clock', type: 'status' },
            { text: 'Emergency Service', icon: 'fas fa-exclamation-circle', type: 'urgency' },
            { text: 'Free Consultation', icon: 'fas fa-comments', type: 'offer' },
            { text: 'Same Day Service', icon: 'fas fa-calendar-day', type: 'timing' }
        ];
        locationSuggestions.forEach(function(suggestion) {
            autocompleteData.push(suggestion);
        });
        
        searchInput.addEventListener('input', function() {
            var query = this.value.trim();
            
            clearTimeout(autocompleteTimeout);
            
            if (query.length < 2) {
                hideAutocomplete();
                return;
            }
            
            autocompleteTimeout = setTimeout(function() {
                showAutocomplete(query, autocompleteData);
            }, 300);
        });
        
        searchInput.addEventListener('keydown', function(e) {
            var items = dropdown.querySelectorAll('.tkd-autocomplete-item');
            
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                currentHighlight = Math.min(currentHighlight + 1, items.length - 1);
                updateHighlight(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                currentHighlight = Math.max(currentHighlight - 1, -1);
                updateHighlight(items);
            } else if (e.key === 'Enter' && currentHighlight >= 0) {
                e.preventDefault();
                items[currentHighlight].click();
            } else if (e.key === 'Escape') {
                hideAutocomplete();
            }
        });
        
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !dropdown.contains(e.target)) {
                hideAutocomplete();
            }
        });
    }
    
    function getCategoryIcon(category, type) {
        var iconMap = {
            'plumber': { service: 'fas fa-wrench', feature: 'fas fa-tools' },
            'electrician': { service: 'fas fa-bolt', feature: 'fas fa-plug' },
            'contractor': { service: 'fas fa-hammer', feature: 'fas fa-hard-hat' },
            'lawyer': { service: 'fas fa-gavel', feature: 'fas fa-balance-scale' },
            'doctor': { service: 'fas fa-stethoscope', feature: 'fas fa-heartbeat' },
            'dentist': { service: 'fas fa-tooth', feature: 'fas fa-user-md' },
            'salon': { service: 'fas fa-cut', feature: 'fas fa-palette' },
            'restaurant': { service: 'fas fa-utensils', feature: 'fas fa-star' },
            'mechanic': { service: 'fas fa-car', feature: 'fas fa-cog' },
            'cleaner': { service: 'fas fa-broom', feature: 'fas fa-shield-check' },
            'landscaper': { service: 'fas fa-seedling', feature: 'fas fa-leaf' },
            'realtor': { service: 'fas fa-home', feature: 'fas fa-key' },
            'gym': { service: 'fas fa-dumbbell', feature: 'fas fa-running' },
            'spa': { service: 'fas fa-spa', feature: 'fas fa-heart' }
        };
        
        for (var key in iconMap) {
            if (category.includes(key)) {
                return iconMap[key][type] || 'fas fa-star';
            }
        }
        
        return type === 'service' ? 'fas fa-concierge-bell' : 'fas fa-check-circle';
    }
    
    function getCategoryFeatures(category) {
        var featureMap = {
            'plumber': ['Licensed & Insured', 'Emergency Service', '24/7 Available', 'Free Estimates'],
            'electrician': ['Licensed Electrician', 'Safety Certified', 'Emergency Service', 'Free Estimates'],
            'contractor': ['Licensed & Bonded', 'Project Management', 'Material Sourcing', 'Timeline Guarantee'],
            'lawyer': ['Confidential Consultation', 'Case Review', 'Legal Expertise', 'Free Consultation'],
            'doctor': ['Board Certified', 'Insurance Accepted', 'Same Day Appointments', 'Telemedicine'],
            'dentist': ['Insurance Accepted', 'Payment Plans', 'Modern Equipment', 'Emergency Care'],
            'salon': ['Experienced Stylists', 'Premium Products', 'Appointment Booking', 'Walk-ins Welcome'],
            'restaurant': ['Fresh Ingredients', 'Dietary Options', 'Online Ordering', 'Catering Available'],
            'mechanic': ['ASE Certified', 'Diagnostic Services', 'Parts Warranty', 'Loaner Vehicles'],
            'cleaner': ['Eco-Friendly Products', 'Background Checked', 'Satisfaction Guarantee', 'Licensed & Insured'],
            'landscaper': ['Licensed & Insured', 'Seasonal Services', 'Free Estimates', 'Maintenance Plans'],
            'realtor': ['Market Expertise', 'Negotiation Skills', 'Full Service', 'Local Knowledge'],
            'gym': ['Certified Trainers', 'Modern Equipment', 'Flexible Hours', 'Membership Options'],
            'spa': ['Licensed Therapists', 'Relaxation Therapy', 'Customized Treatments', 'Gift Certificates']
        };
        
        for (var key in featureMap) {
            if (category.includes(key)) {
                return featureMap[key];
            }
        }
        
        return ['Professional Service', 'Customer Support', 'Quality Assurance', 'Satisfaction Guarantee'];
    }
    
    function showAutocomplete(query, data) {
        var dropdown = document.getElementById('autocomplete-dropdown');
        var filtered = data.filter(function(item) {
            return item.text.toLowerCase().includes(query.toLowerCase());
        }).slice(0, 6);
        
        if (filtered.length === 0) {
            hideAutocomplete();
            return;
        }
        
        dropdown.innerHTML = filtered.map(function(item) {
            return '<div class="tkd-autocomplete-item" data-value="' + item.text + '">' +
                '<i class="' + item.icon + '"></i>' +
                '<span>' + highlightMatch(item.text, query) + '</span>' +
            '</div>';
        }).join('');
        
        dropdown.style.display = 'block';
        
        dropdown.querySelectorAll('.tkd-autocomplete-item').forEach(function(item) {
            item.addEventListener('click', function() {
                document.getElementById('search-input').value = this.dataset.value;
                hideAutocomplete();
                
                var liveSearchToggle = document.getElementById('live-search-toggle');
                if (liveSearchToggle && liveSearchToggle.checked) {
                    triggerLiveSearch();
                }
            });
        });
    }
    
    function hideAutocomplete() {
        var dropdown = document.getElementById('autocomplete-dropdown');
        if (dropdown) {
            dropdown.style.display = 'none';
            currentHighlight = -1;
        }
    }
    
    function updateHighlight(items) {
        items.forEach(function(item, index) {
            item.classList.toggle('highlighted', index === currentHighlight);
        });
    }
    
    function highlightMatch(text, query) {
        var regex = new RegExp('(' + query + ')', 'gi');
        return text.replace(regex, '<strong>$1</strong>');
    }

    // ============================================
    // LIVE SEARCH
    // ============================================
    
    function initializeLiveSearch() {
        var liveSearchToggle = document.getElementById('live-search-toggle');
        var searchForm = document.getElementById('tkd-search-form');
        var searchInput = document.getElementById('search-input');
        var liveSearchTimeout;
        
        if (!liveSearchToggle || !searchForm) return;
        
        liveSearchToggle.addEventListener('change', function() {
            if (this.checked) {
                showNotification('Live search enabled. Results will update as you type.', 'info');
                searchInput.addEventListener('input', handleLiveSearch);
                searchForm.querySelectorAll('select, input[type="checkbox"]').forEach(function(element) {
                    element.addEventListener('change', handleLiveSearch);
                });
            } else {
                showNotification('Live search disabled.', 'info');
                searchInput.removeEventListener('input', handleLiveSearch);
                searchForm.querySelectorAll('select, input[type="checkbox"]').forEach(function(element) {
                    element.removeEventListener('change', handleLiveSearch);
                });
            }
        });
        
        function handleLiveSearch() {
            clearTimeout(liveSearchTimeout);
            liveSearchTimeout = setTimeout(triggerLiveSearch, 500);
        }
    }
    
    function triggerLiveSearch() {
        showNotification('Updating results...', 'info');
        setTimeout(function() {
            showNotification('Results updated!', 'success');
        }, 1000);
    }

    // ============================================
    // QUICK FILTERS
    // ============================================
    
    function initializeQuickFilters() {
        var quickFilterTags = document.querySelectorAll('.tkd-quick-filter-tag');
        
        quickFilterTags.forEach(function(tag) {
            tag.addEventListener('click', function() {
                var filterType = this.dataset.filter;
                var filterValue = this.dataset.value;
                var isActive = this.classList.contains('active');
                var currentTag = this;
                
                if (isActive) {
                    this.classList.remove('active');
                    removeUrlParameter(filterType);
                } else {
                    this.classList.add('active');
                    setUrlParameter(filterType, filterValue);
                    
                    quickFilterTags.forEach(function(otherTag) {
                        if (otherTag !== currentTag && otherTag.dataset.filter === filterType) {
                            otherTag.classList.remove('active');
                        }
                    });
                }
                
                updateActiveFilters();
                
                var liveSearchToggle = document.getElementById('live-search-toggle');
                if (liveSearchToggle && liveSearchToggle.checked) {
                    triggerLiveSearch();
                }
            });
        });
    }

    // ============================================
    // ADVANCED FILTERS
    // ============================================
    
    function initializeAdvancedFilters() {
        var advancedToggle = document.getElementById('advanced-toggle');
        var advancedPanel = document.getElementById('advanced-filters');
        
        if (!advancedToggle || !advancedPanel) return;
        
        advancedToggle.addEventListener('click', function(e) {
            e.preventDefault();
            
            var isExpanded = this.classList.contains('expanded');
            var span = this.querySelector('span');
            
            if (isExpanded) {
                this.classList.remove('expanded');
                advancedPanel.classList.remove('show');
                if (span) span.textContent = 'Advanced Filters';
            } else {
                this.classList.add('expanded');
                advancedPanel.classList.add('show');
                if (span) span.textContent = 'Hide Advanced';
            }
        });
    }

    // ============================================
    // ACTIVE FILTERS MANAGEMENT
    // ============================================
    
    function initializeActiveFilters() {
        var removeFilterBtns = document.querySelectorAll('.remove-filter');
        
        removeFilterBtns.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                var filterType = this.dataset.filter;
                
                removeUrlParameter(filterType);
                
                document.querySelectorAll('[data-filter="' + filterType + '"]').forEach(function(tag) {
                    tag.classList.remove('active');
                });
                
                clearFormField(filterType);
                updateActiveFilters();
                
                var liveSearchToggle = document.getElementById('live-search-toggle');
                if (liveSearchToggle && liveSearchToggle.checked) {
                    triggerLiveSearch();
                }
            });
        });
    }

    // ============================================
    // URL PARAMETER MANAGEMENT
    // ============================================
    
    function setUrlParameter(key, value) {
        var url = new URL(window.location);
        url.searchParams.set(key, value);
        window.history.replaceState({}, '', url);
    }
    
    function removeUrlParameter(key) {
        var url = new URL(window.location);
        url.searchParams.delete(key);
        window.history.replaceState({}, '', url);
    }
    
    function clearFormField(filterType) {
        var field = document.querySelector('[name="' + filterType + '"]');
        if (field) {
            if (field.type === 'checkbox') {
                field.checked = false;
            } else {
                field.value = '';
            }
        }
    }
    
    function updateActiveFilters() {
        var activeFiltersContainer = document.querySelector('.tkd-active-filters');
        if (!activeFiltersContainer) return;
        
        var searchInput = document.getElementById('search-input');
        var hasFilters = document.querySelectorAll('.tkd-quick-filter-tag.active').length > 0 ||
                        (searchInput && searchInput.value.trim() !== '');
        
        if (hasFilters) {
            activeFiltersContainer.classList.add('has-filters');
        } else {
            activeFiltersContainer.classList.remove('has-filters');
        }
    }

    // ============================================
    // NOTIFICATION SYSTEM
    // ============================================
    
    function showNotification(message, type) {
        type = type || 'info';
        
        // Remove existing notifications
        var existingNotification = document.querySelector('.tkd-notification');
        if (existingNotification) {
            existingNotification.remove();
        }
        
        var notification = document.createElement('div');
        notification.className = 'tkd-notification tkd-notification-' + type;
        notification.innerHTML = 
            '<div class="tkd-notification-content">' +
                '<i class="fas fa-' + getNotificationIcon(type) + '"></i>' +
                '<span>' + message + '</span>' +
                '<button class="tkd-notification-close">' +
                    '<i class="fas fa-times"></i>' +
                '</button>' +
            '</div>';
        
        notification.style.cssText = 
            'position: fixed;' +
            'top: 20px;' +
            'right: 20px;' +
            'background: rgba(30, 30, 30, 0.95);' +
            'border: 1px solid rgba(255, 255, 255, 0.2);' +
            'border-radius: 12px;' +
            'padding: 1rem 1.5rem;' +
            'color: white;' +
            'font-size: 0.9rem;' +
            'font-weight: 500;' +
            'z-index: 10000;' +
            'max-width: 350px;' +
            'box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);' +
            'animation: slideInRight 0.3s ease-out;' +
            'border-left: 4px solid ' + getNotificationColor(type) + ';';
        
        document.body.appendChild(notification);
        
        notification.querySelector('.tkd-notification-close').addEventListener('click', function() {
            notification.style.animation = 'slideOutRight 0.3s ease-in forwards';
            setTimeout(function() { notification.remove(); }, 300);
        });
        
        setTimeout(function() {
            if (notification.parentNode) {
                notification.style.animation = 'slideOutRight 0.3s ease-in forwards';
                setTimeout(function() { notification.remove(); }, 300);
            }
        }, 5000);
    }
    
    function getNotificationIcon(type) {
        var icons = {
            'success': 'check-circle',
            'error': 'exclamation-triangle',
            'warning': 'exclamation-circle',
            'info': 'info-circle'
        };
        return icons[type] || 'info-circle';
    }
    
    function getNotificationColor(type) {
        var colors = {
            'success': '#10b981',
            'error': '#ef4444',
            'warning': '#f59e0b',
            'info': '#3b82f6'
        };
        return colors[type] || '#3b82f6';
    }
    
    // Add notification animation CSS
    if (!document.querySelector('#tkd-notification-styles')) {
        var style = document.createElement('style');
        style.id = 'tkd-notification-styles';
        style.textContent = 
            '@keyframes slideInRight {' +
                'from { opacity: 0; transform: translateX(100%); }' +
                'to { opacity: 1; transform: translateX(0); }' +
            '}' +
            '@keyframes slideOutRight {' +
                'from { opacity: 1; transform: translateX(0); }' +
                'to { opacity: 0; transform: translateX(100%); }' +
            '}' +
            '.tkd-notification-content {' +
                'display: flex; align-items: center; gap: 0.75rem;' +
            '}' +
            '.tkd-notification-close {' +
                'background: none; border: none; color: rgba(255, 255, 255, 0.7);' +
                'cursor: pointer; padding: 0; margin-left: auto; transition: color 0.2s ease;' +
            '}' +
            '.tkd-notification-close:hover { color: white; }';
        document.head.appendChild(style);
    }

    // ============================================
    // SHARING FUNCTIONS
    // ============================================

    function copyPageUrl(url) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function() {
                showNotification('Page URL copied to clipboard!', 'success');
            }).catch(function() {
                fallbackCopyUrl(url);
            });
        } else {
            fallbackCopyUrl(url);
        }
    }

    function fallbackCopyUrl(url) {
        var tempInput = document.createElement('input');
        tempInput.value = url;
        document.body.appendChild(tempInput);
        tempInput.select();

        try {
            document.execCommand('copy');
            showNotification('Page URL copied to clipboard!', 'success');
        } catch (err) {
            showNotification('Failed to copy URL. Please copy manually: ' + url, 'error');
        }

        document.body.removeChild(tempInput);
    }

    // ============================================
    // SMOOTH SCROLLING & EXTERNAL LINKS
    // ============================================
    
    function initializeSmoothScrolling() {
        document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
            anchor.addEventListener('click', function(e) {
                var href = this.getAttribute('href');
                if (!href || href === '#' || href.length <= 1) return;
                e.preventDefault();
                var target = document.querySelector(href);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
    }
    
    function initializeExternalLinks() {
        document.querySelectorAll('a[target="_blank"]').forEach(function(link) {
            link.addEventListener('click', function() {
                var span = this.querySelector('span');
                if (span) {
                    var originalSpanText = span.textContent;
                    span.innerHTML = 'Opening...';
                    setTimeout(function() { span.textContent = originalSpanText; }, 1000);
                }
            });
        });
    }
    
    // (The visitor-analytics subsystem was removed in 3.0.7; its remaining
    // no-op tracking stubs, the scroll-to-top/ripple helpers and the dead
    // view-mode/save/share handler layer were removed in 3.1.1.)

    // ============================================
    // STAT NUMBER ANIMATION
    // ============================================
    
    if ('IntersectionObserver' in window) {
        var statsObserver = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    animateStatNumbers(entry.target);
                    statsObserver.unobserve(entry.target);
                }
            });
        });
        
        document.querySelectorAll('.tkd-stat-number').forEach(function(stat) {
            statsObserver.observe(stat);
        });
    }
    
    function animateStatNumbers(element) {
        var text = element.textContent.trim();
        
        if (text.includes('<') || text.includes('%') || isNaN(parseFloat(text.replace(/,/g, '')))) {
            if (text.includes('%')) {
                var value = parseInt(text.replace('%', ''));
                if (!isNaN(value)) {
                    animatePercentage(element, value);
                }
            }
            return;
        }
        
        var finalValue = parseFloat(text.replace(/,/g, ''));
        var duration = 1500;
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
    }
    
    function animatePercentage(element, finalValue) {
        var duration = 1500;
        var increment = finalValue / (duration / 16);
        var currentValue = 0;
        
        var timer = setInterval(function() {
            currentValue += increment;
            if (currentValue >= finalValue) {
                currentValue = finalValue;
                clearInterval(timer);
            }
            element.textContent = Math.floor(currentValue) + '%';
        }, 16);
    }

    // ============================================
    // IMAGE LAZY LOADING
    // ============================================
    
    if ('IntersectionObserver' in window) {
        var imageObserver = new IntersectionObserver(function(entries, observer) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    var img = entry.target;
                    if (img.dataset.src) {
                        img.src = img.dataset.src;
                        img.removeAttribute('data-src');
                        observer.unobserve(img);
                    }
                }
            });
        });
        
        document.querySelectorAll('img[data-src]').forEach(function(img) {
            imageObserver.observe(img);
        });
    }


    // Delegated binding for the copy-URL buttons (replaces the former inline
    // onclick attributes). The share anchors are plain links and navigate on
    // their own — no JS involvement is needed for them.
    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('[data-tkd-copy-url]') : null;
        if (el) {
            e.preventDefault();
            copyPageUrl(el.getAttribute('data-tkd-copy-url'));
        }
    });

    // Image/iframe failure fallbacks (replaces the former inline onerror
    // attributes). error events do not bubble, so a capture-phase listener
    // is required; the DOMContentLoaded sweep covers images that settled
    // before this footer script ran.
    function turnkeydirCityImageError(el) {
        el.style.display = 'none';
        var container = el.closest ? el.closest('.glass-featured-image') : null;
        var fallback = container ? container.querySelector('.mapillary-fallback') : null;
        if (fallback) {
            fallback.style.display = (el.tagName === 'IFRAME') ? 'flex' : 'block';
        }
    }
    document.addEventListener('error', function (e) {
        var t = e.target;
        if (t && t.matches && (t.matches('.glass-featured-image img.mapillary-thumbnail') || t.matches('.glass-featured-image iframe'))) {
            turnkeydirCityImageError(t);
        }
    }, true);
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.glass-featured-image img.mapillary-thumbnail').forEach(function (img) {
            if (img.complete && img.naturalWidth === 0) {
                turnkeydirCityImageError(img);
            }
        });
    });

})(jQuery);
