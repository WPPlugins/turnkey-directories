/**
 * TurnKey Directories - single-listing interactions (hours dropdown, map,
 * share button, action-button animations).
 *
 * Extracted from inline script blocks formerly in single-listing.php. Per-page
 * data (AJAX/Leaflet) arrives via wp_add_inline_script as window.turnkeydirSingleListing.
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

// v3.0.5: the no-arg toggleAboutText() that lived here was removed — its only
// caller was an inline onclick attribute (now gone); the read-more button is
// handled by turnkeydir-bundle.js's delegated '.glass-read-more-btn' click handler.

document.addEventListener('DOMContentLoaded', function() {
    // Hours dropdown functionality
    const hoursToggle = document.getElementById('glass-hours-toggle');
    const hoursDropdown = document.getElementById('glass-hours-dropdown');
    const hoursContainer = document.querySelector('.glass-hours-container');
    
    if (hoursToggle && hoursDropdown && hoursContainer) {
        // PR-17 (audit §11 High): native <button> already gives us
        // Enter/Space activation for free, but openDropdown /
        // closeDropdown also need to flip aria-expanded on the toggle
        // and aria-hidden on the controlled region so screen-reader
        // users hear the state change.
        hoursToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const isActive = hoursContainer.classList.contains('active');

            if (isActive) {
                closeDropdown();
            } else {
                openDropdown();
            }
        });

        // Close dropdown when clicking outside.
        document.addEventListener('click', function(e) {
            if (!hoursContainer.contains(e.target)) {
                closeDropdown();
            }
        });

        // Close dropdown on Escape and (per WAI-ARIA APG menu pattern)
        // restore focus to the toggle so keyboard users don't get
        // dropped at the top of the page.
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && hoursContainer.classList.contains('active')) {
                closeDropdown();
                hoursToggle.focus();
            }
        });

        function openDropdown() {
            hoursContainer.classList.add('active');
            hoursDropdown.classList.add('show');
            hoursToggle.setAttribute('aria-expanded', 'true');
            hoursDropdown.setAttribute('aria-hidden', 'false');
        }

        function closeDropdown() {
            hoursContainer.classList.remove('active');
            hoursDropdown.classList.remove('show');
            hoursToggle.setAttribute('aria-expanded', 'false');
            hoursDropdown.setAttribute('aria-hidden', 'true');
        }
    }
});

// Optimized Animation Initialization - Reduced JS Size
function initializeAnimations() {
    setTimeout(() => document.body.classList.add('animations-loaded'), 2000);
    
    // Optimized action button handling
    document.querySelectorAll('.glass-action-btn').forEach(btn => {
        btn.addEventListener('click', e => {
            if (!btn.classList.contains('disabled')) {
                createRippleEffect(e, btn);
                // Spinner only when this tab navigates away; links that open a
                // new tab (Website, Directions, Book) leave this page as is.
                if (btn.href && !btn.href.startsWith('tel:') && btn.target !== '_blank' && !btn.classList.contains('loading')) {
                    const label = btn.querySelector('span');
                    btn.dataset.tkdLabel = btn.innerHTML;
                    btn.classList.add('loading');
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + (label ? label.textContent : btn.textContent.trim());
                }
            }
        });
    });

    // Restore buttons when the page comes back from the browser's back/forward cache.
    window.addEventListener('pageshow', e => {
        if (!e.persisted) return;
        document.querySelectorAll('.glass-action-btn.loading').forEach(btn => {
            btn.classList.remove('loading');
            if (btn.dataset.tkdLabel) btn.innerHTML = btn.dataset.tkdLabel;
        });
    });
    
    // Efficient social icons animation
    document.querySelectorAll('.glass-social-item-refined').forEach((icon, i) => {
        icon.style.animationDelay = (i * 0.1) + 's';
        icon.style.animation = 'glass-fade-in-scale 0.6s ease-out both';
    });
    
    // Optimized intersection observer
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) entry.target.classList.add('animate-in');
            });
        }, {threshold: 0.1, rootMargin: '0px 0px -50px 0px'});
        
        document.querySelectorAll('.glass-card-wrapper').forEach(card => observer.observe(card));
    }
    
    // Keyboard navigation
    ['keydown', 'mousedown'].forEach(event => {
        document.addEventListener(event, e => {
            document.body.classList.toggle('using-keyboard', e.type === 'keydown' && e.key === 'Tab');
        });
    });
}

// Create ripple effect for buttons
function createRippleEffect(event, button) {
    const ripple = document.createElement('span');
    const rect = button.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);
    const x = event.clientX - rect.left - size / 2;
    const y = event.clientY - rect.top - size / 2;
    
    ripple.style.width = ripple.style.height = size + 'px';
    ripple.style.left = x + 'px';
    ripple.style.top = y + 'px';
    ripple.classList.add('glass-ripple');
    
    button.appendChild(ripple);
    
    setTimeout(() => {
        ripple.remove();
    }, 600);
}

// Initialize OpenStreetMap - Simplified and reliable
function initOpenStreetMap() {
    const mapElement = document.getElementById('tkd-map');
    if (!mapElement) {
        return;
    }

    const lat = parseFloat(mapElement.dataset.lat);
    const lng = parseFloat(mapElement.dataset.lng);
    const title = mapElement.dataset.title || '';

    if (!lat || !lng || isNaN(lat) || isNaN(lng)) {
        mapElement.innerHTML = '<div style="padding: 20px; text-align: center; color: rgba(255,255,255,0.7);">' + tkdT('Invalid location coordinates') + '</div>';
        return;
    }

    // Ensure map container has proper dimensions
    mapElement.style.height = '300px';
    mapElement.style.width = '100%';
    mapElement.style.position = 'relative';

    // Show loading state
    mapElement.classList.add('loading');
    mapElement.innerHTML = '<div style="padding: 60px 20px; text-align: center; color: rgba(255,255,255,0.7);"><div style="font-size: 14px; margin-bottom: 8px;">' + tkdT('Loading Map...') + '</div><div style="width: 30px; height: 30px; border: 2px solid rgba(255,255,255,0.3); border-top: 2px solid ' + ((window.turnkeydirSingleListing && window.turnkeydirSingleListing.accentColor) || '#1448C8') + '; border-radius: 50%; animation: spin 1s linear infinite; margin: 0 auto;"></div></div>';
    
    // AUTO PERFORMANCE OPTIMIZATION - Lazy load Leaflet (HTTP request optimization)
    const loadLeafletResources = () => {
        // Load Leaflet CSS only when needed. Bundled locally under
        // public/vendor/leaflet/ so the WP.org build never contacts any external host
        // (Plugin Check OffloadedContent). Lazy-loaded on map visibility.
        if (!document.getElementById('leaflet-css')) {
            const link = document.createElement('link');
            link.id = 'leaflet-css';
            link.rel = 'stylesheet';
            link.href = (window.turnkeydirSingleListing && window.turnkeydirSingleListing.leafletCss) || '';
            document.head.appendChild(link);
        }

        // Load Leaflet JS only when map is visible (performance optimization)
        if (typeof L === 'undefined') {
            const script = document.createElement('script');
            script.src = (window.turnkeydirSingleListing && window.turnkeydirSingleListing.leafletJs) || '';
            script.onload = function() {
                setTimeout(() => createLeafletMap(lat, lng, title), 100);
            };
            script.onerror = function() {
                mapElement.classList.remove('loading');
                mapElement.innerHTML = '<div style="padding: 20px; text-align: center; color: rgba(255,255,255,0.7);">' + tkdT('Map failed to load') + '</div>';
            };
            document.head.appendChild(script);
        } else {
            createLeafletMap(lat, lng, title);
        }
    };
    
    // Use intersection observer for lazy loading
    if ('IntersectionObserver' in window) {
        const mapObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    mapObserver.disconnect();
                    loadLeafletResources();
                }
            });
        }, { rootMargin: '50px' });
        
        mapObserver.observe(mapElement);
    } else {
        // Fallback for older browsers - delay load
        setTimeout(loadLeafletResources, 1000);
    }
}

function createLeafletMap(lat, lng, title) {
    const mapElement = document.getElementById('tkd-map');
    
    if (!mapElement) return;
    
    try {
        mapElement.classList.remove('loading');
        mapElement.innerHTML = '';
        
        if (typeof L === 'undefined') {
            mapElement.innerHTML = '<div style="padding: 20px; text-align: center; color: rgba(255,255,255,0.7);">' + tkdT('Map library not loaded') + '</div>';
            return;
        }
        
        // Create optimized map
        const map = L.map(mapElement, {
            center: [lat, lng],
            zoom: 16,
            zoomControl: true,
            scrollWheelZoom: true,
            doubleClickZoom: true,
            boxZoom: true,
            keyboard: true,
            dragging: true,
            touchZoom: true,
            preferCanvas: true // Performance optimization
        });
        
        // Add optimized tile layer
        const tiles = (window.turnkeydirMapTiles || { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors', maxZoom: 19 });
        const tileLayer = L.tileLayer(tiles.url, {
            attribution: tiles.attribution,
            maxZoom: tiles.maxZoom,
            tileSize: 256,
            zoomOffset: 0,
            updateWhenIdle: true, // Performance optimization
            keepBuffer: 2 // Reduce memory usage
        });
        
        tileLayer.addTo(map);
        
        // Add marker
        const marker = L.marker([lat, lng], {title}).addTo(map);
        
        // Add popup if title is provided and open it immediately. Built as DOM
        // nodes (not an HTML string) so the stored business name renders as
        // plain text; the coordinates are cast to numbers for the link.
        if (title) {
            const popupContent = document.createElement('div');
            const popupTitle = document.createElement('strong');
            popupTitle.textContent = title;
            const popupLink = document.createElement('a');
            popupLink.href = 'https://www.google.com/maps/dir/?api=1&destination=' +
                encodeURIComponent(Number(lat) + ',' + Number(lng));
            popupLink.target = '_blank';
            popupLink.rel = 'noopener noreferrer';
            popupLink.style.cssText = 'color: #007cba; text-decoration: none;';
            popupLink.textContent = tkdT('Get Directions');
            popupContent.appendChild(popupTitle);
            popupContent.appendChild(document.createElement('br'));
            popupContent.appendChild(popupLink);
            marker.bindPopup(popupContent).openPopup();
        }
        
        // Optimize map rendering
        setTimeout(() => map.invalidateSize(), 200);
        
        // Add click handler for directions
        marker.on('click', () => {
            window.open(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`, '_blank');
        });
        
    } catch (error) {
        mapElement.innerHTML = '<div style="padding: 20px; text-align: center; color: rgba(255,255,255,0.7);">' + tkdT('Map failed to load') + '</div>';
    }
}

// Optimized initialization
document.addEventListener('DOMContentLoaded', function() {
    // Initialize only critical functionality immediately
    initializeAnimations();
    
    // Defer non-critical functions for better performance
    // window.: a bare requestIdleCallback is a ReferenceError in Safari,
    // which stopped the map from ever loading there.
    window.requestIdleCallback ? window.requestIdleCallback(() => {
        initOpenStreetMap();
        if (typeof initializeReviewForm === 'function') initializeReviewForm(); // review form moved to Pro - step 8b
        loadNonCriticalStyles();
    }) : setTimeout(() => {
        initOpenStreetMap();
        if (typeof initializeReviewForm === 'function') initializeReviewForm(); // review form moved to Pro - step 8b
        loadNonCriticalStyles();
    }, 250);
});

// Load non-critical styles after page load
function loadNonCriticalStyles() {
    // Load remaining animations CSS only after critical content is painted
    const animationCSS = document.createElement('style');
    animationCSS.textContent = `
        .glass-status-badge.status-open{animation:glass-pulse-gentle 3s ease-in-out infinite}
    `;
    document.head.appendChild(animationCSS);
}

// Customer reviews + image-modal JS moved to Pro (listing-reviews-card.php) - Phase 3 step 8b.
// Delegated binding for the image-overlay Share button. turnkeydir-bundle.js
// defines window.turnkeydirShareLocation at DOM-ready; it is looked up at
// click time.
document.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tkd-action]') : null;
    if (!el) {
        return;
    }
    var action = el.getAttribute('data-tkd-action');
    if (action === 'share-location' && window.turnkeydirShareLocation) {
        window.turnkeydirShareLocation();
    }
});

})();
