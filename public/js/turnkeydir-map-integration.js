/**
 * TURNKEYDIR Map Integration for Mobile
 * Provides map view toggle and visual browsing capabilities
 */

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

class TURNKEYDIRMapIntegration {
    constructor() {
        this.mapVisible = false;
        this.mapContainer = null;
        this.businessMarkers = [];
        this.mapInstance = null;
        this.isMobile = window.innerWidth <= 768;
        
        if (this.isMobile) {
            this.init();
        }
    }
    
    init() {
        this.createMapContainer();
        // Only offer the map toggle where there is a results grid to swap
        // for the map; elsewhere the button had nothing to switch to.
        if (!this.mapContainer) {
            return;
        }
        this.createMapToggle();
        this.bindEvents();
    }
    
    createMapToggle() {
        // Add map toggle button to mobile filter panel if it exists
        const filterPanel = document.querySelector('.tkd-mobile-filter-body');
        if (filterPanel) {
            const mapSection = document.createElement('div');
            mapSection.className = 'tkd-mobile-filter-section';
            mapSection.innerHTML = `
                <h4 class="tkd-mobile-filter-section-title">
                    <i class="fas fa-map"></i>
                    ${this.escapeHtml(tkdT('View Type'))}
                </h4>
                <div class="tkd-view-toggle-container">
                    <button class="tkd-view-toggle-btn active" data-view="list">
                        <i class="fas fa-list"></i>
                        <span>${this.escapeHtml(tkdT('List View'))}</span>
                    </button>
                    <button class="tkd-view-toggle-btn" data-view="map">
                        <i class="fas fa-map-marked-alt"></i>
                        <span>${this.escapeHtml(tkdT('Map View'))}</span>
                    </button>
                </div>
            `;
            
            // Insert before the last section (sort section)
            const sortSection = filterPanel.querySelector('.tkd-mobile-filter-section:last-child');
            filterPanel.insertBefore(mapSection, sortSection);
        }
        
        // Add quick toggle in main interface
        this.createQuickMapToggle();
    }
    
    createQuickMapToggle() {
        const resultsHeader = document.querySelector('.tkd-search-results-header, .tkd-section-header');
        if (resultsHeader) {
            const toggleContainer = document.createElement('div');
            toggleContainer.className = 'tkd-map-toggle-container';
            toggleContainer.innerHTML = `
                <div class="tkd-map-quick-toggle">
                    <button class="tkd-map-toggle-btn" id="quick-map-toggle">
                        <i class="fas fa-map"></i>
                        <span>${this.escapeHtml(tkdT('Map'))}</span>
                    </button>
                </div>
            `;
            
            resultsHeader.appendChild(toggleContainer);
        }
    }
    
    createMapContainer() {
        const resultsContainer = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (!resultsContainer) return;
        
        this.mapContainer = document.createElement('div');
        this.mapContainer.className = 'tkd-mobile-map-container';
        this.mapContainer.style.display = 'none';
        this.mapContainer.innerHTML = `
            <div class="tkd-map-wrapper">
                <div class="tkd-map-canvas" id="tkd-mobile-map"></div>
                <div class="tkd-map-controls">
                    <button class="tkd-map-control-btn" id="map-recenter">
                        <i class="fas fa-crosshairs"></i>
                    </button>
                    <button class="tkd-map-control-btn" id="map-zoom-in">
                        <i class="fas fa-plus"></i>
                    </button>
                    <button class="tkd-map-control-btn" id="map-zoom-out">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
                <div class="tkd-map-business-info" id="map-business-info" style="display: none;">
                    <!-- Business info popup will appear here -->
                </div>
            </div>
        `;
        
        resultsContainer.parentNode.insertBefore(this.mapContainer, resultsContainer);
    }
    
    bindEvents() {
        // View toggle buttons in filter panel
        document.addEventListener('click', (e) => {
            if (e.target.closest('.tkd-view-toggle-btn')) {
                const btn = e.target.closest('.tkd-view-toggle-btn');
                const view = btn.dataset.view;
                this.switchView(view);
                this.updateViewToggleButtons(btn);
            }
        });
        
        // Quick map toggle
        const quickToggle = document.getElementById('quick-map-toggle');
        if (quickToggle) {
            quickToggle.addEventListener('click', () => {
                this.toggleMapView();
            });
        }
        
        // Map controls
        document.addEventListener('click', (e) => {
            const target = e.target.closest('.tkd-map-control-btn');
            if (target) {
                this.handleMapControl(target.id);
            }
        });
        
        // Handle business card clicks in list view to show on map
        document.addEventListener('click', (e) => {
            if (e.target.closest('.tkd-business-card') && this.mapVisible) {
                const card = e.target.closest('.tkd-business-card');
                const businessId = card.dataset.businessId;
                if (businessId) {
                    this.highlightBusinessOnMap(businessId);
                }
            }
        });
    }
    
    switchView(viewType) {
        if (viewType === 'map') {
            this.showMapView();
        } else {
            this.showListView();
        }
    }
    
    toggleMapView() {
        if (this.mapVisible) {
            this.showListView();
        } else {
            this.showMapView();
        }
    }
    
    async showMapView() {
        if (!this.mapContainer) return;
        
        this.mapVisible = true;
        
        // Hide list view
        const resultsGrid = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (resultsGrid) {
            resultsGrid.style.display = 'none';
        }
        
        // Show map container
        this.mapContainer.style.display = 'block';
        
        // Update toggle button
        const quickToggle = document.getElementById('quick-map-toggle');
        if (quickToggle) {
            quickToggle.classList.add('active');
            quickToggle.innerHTML = '<i class="fas fa-list"></i><span>' + this.escapeHtml(tkdT('List')) + '</span>';
        }
        
        // Initialize map if not already done
        if (!this.mapInstance) {
            await this.initializeMap();
        }
        
        // Load business markers
        this.loadBusinessMarkers();
        
        // Track analytics
        this.trackEvent('map_view_opened');
    }
    
    showListView() {
        if (!this.mapContainer) return;
        
        this.mapVisible = false;
        
        // Show list view
        const resultsGrid = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (resultsGrid) {
            resultsGrid.style.display = 'grid';
        }
        
        // Hide map container
        this.mapContainer.style.display = 'none';
        
        // Update toggle button
        const quickToggle = document.getElementById('quick-map-toggle');
        if (quickToggle) {
            quickToggle.classList.remove('active');
            quickToggle.innerHTML = '<i class="fas fa-map"></i><span>' + this.escapeHtml(tkdT('Map')) + '</span>';
        }
        
        // Track analytics
        this.trackEvent('list_view_opened');
    }
    
    updateViewToggleButtons(activeBtn) {
        const allButtons = document.querySelectorAll('.tkd-view-toggle-btn');
        allButtons.forEach(btn => btn.classList.remove('active'));
        activeBtn.classList.add('active');
    }
    
    async initializeMap() {
        try {
            // OpenStreetMap with the bundled Leaflet library
            await this.initLeafletMap();
        } catch (error) {
            this.showMapError();
        }
    }

    async initLeafletMap() {
        // Load Leaflet if not already loaded
        if (typeof L === 'undefined') {
            await this.loadLeaflet();
        }
        
        const mapElement = document.getElementById('tkd-mobile-map');
        if (!mapElement) return;
        
        // Default center
        const defaultCenter = [40.7128, -74.0060]; // New York
        
        this.mapInstance = L.map(mapElement, {
            zoomControl: false
        }).setView(defaultCenter, 10);
        this.mapInstance.attributionControl.setPrefix(false);
        
        // Tile layer (attribution is required by the tile provider's terms)
        const tiles = (window.turnkeydirMapTiles || { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors', maxZoom: 19 });
        L.tileLayer(tiles.url, {
            attribution: tiles.attribution,
            maxZoom: tiles.maxZoom
        }).addTo(this.mapInstance);
    }
    
    async loadLeaflet() {
        return new Promise((resolve, reject) => {
            // Leaflet is bundled locally under public/vendor/leaflet/ and its
            // URLs are passed in via wp_localize_script (turnkeydirMapAssets).
            // Without that localized object there are no valid URLs to load,
            // so fail the promise instead of requesting page-relative paths
            // that can only 404.
            const assets = (typeof turnkeydirMapAssets !== 'undefined') ? turnkeydirMapAssets : {};
            const cssHref = assets.leafletCss;
            const jsSrc   = assets.leafletJs;
            if (!cssHref || !jsSrc) {
                reject(new Error('turnkeydirMapAssets is not available'));
                return;
            }

            // Load Leaflet CSS
            const cssLink = document.createElement('link');
            cssLink.rel = 'stylesheet';
            cssLink.href = cssHref;
            document.head.appendChild(cssLink);

            // Load Leaflet JS
            const script = document.createElement('script');
            script.src = jsSrc;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }
    
    loadBusinessMarkers() {
        // Get business data from existing cards
        const businessCards = document.querySelectorAll('.tkd-business-card[data-business-id]');
        const businesses = [];
        
        businessCards.forEach(card => {
            const businessData = this.extractBusinessDataFromCard(card);
            if (businessData && businessData.lat && businessData.lng) {
                businesses.push(businessData);
            }
        });
        
        // Clear existing markers
        this.clearMarkers();
        
        // Add new markers
        businesses.forEach(business => {
            this.addBusinessMarker(business);
        });
        
        // Fit map to show all markers
        if (businesses.length > 0) {
            this.fitMapToBounds(businesses);
        }
    }
    
    extractBusinessDataFromCard(card) {
        // Extract business data from DOM
        const businessId = card.dataset.businessId;
        const nameElement = card.querySelector('.tkd-business-name a');
        const locationElement = card.querySelector('.tkd-business-location span');
        const ratingElement = card.querySelector('.tkd-rating-number');
        
        // Try to get coordinates from data attributes or fetch from cache
        const lat = parseFloat(card.dataset.lat);
        const lng = parseFloat(card.dataset.lng);
        
        if (!lat || !lng) {
            // If coordinates not available, try to geocode address
            return null;
        }
        
        return {
            id: businessId,
            name: nameElement ? nameElement.textContent.trim() : tkdT('Unknown Business'),
            location: locationElement ? locationElement.textContent.trim() : '',
            rating: ratingElement ? parseFloat(ratingElement.textContent) : 0,
            lat: lat,
            lng: lng,
            url: nameElement ? nameElement.href : '#'
        };
    }
    
    addBusinessMarker(business) {
        if (typeof L !== 'undefined' && this.mapInstance) {
            this.addLeafletMarker(business);
        }
    }

    addLeafletMarker(business) {
        const marker = L.marker([business.lat, business.lng], {
            icon: this.createLeafletIcon(business.rating)
        }).addTo(this.mapInstance);
        
        marker.on('click', () => {
            this.showBusinessInfo(business, marker);
        });
        
        this.businessMarkers.push(marker);
    }
    
    createLeafletIcon(rating) {
        const color = rating >= 4.5 ? '#4CAF50' : rating >= 4.0 ? '#FF9800' : rating >= 3.0 ? '#FFC107' : '#757575';
        
        return L.divIcon({
            className: 'tkd-custom-marker',
            html: `<div style="background-color: ${color}; width: 16px; height: 16px; border-radius: 50%; border: 2px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);"></div>`,
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });
    }
    
    escapeHtml(text) {
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text == null ? '' : text).replace(/[&<>"']/g, (m) => map[m]);
    }

    showBusinessInfo(business, marker) {
        const infoContent = `
            <div class="tkd-map-info-window">
                <h4 class="tkd-map-business-name">${this.escapeHtml(business.name)}</h4>
                ${business.rating > 0 ? `
                    <div class="tkd-map-rating">
                        <span class="tkd-rating-stars">${this.generateStars(business.rating)}</span>
                        <span class="tkd-rating-number">${business.rating.toFixed(1)}</span>
                    </div>
                ` : ''}
                <p class="tkd-map-location">${this.escapeHtml(business.location)}</p>
                <div class="tkd-map-actions">
                    <a href="${this.escapeHtml(business.url)}" class="tkd-map-view-btn">${this.escapeHtml(tkdT('View Details'))}</a>
                </div>
            </div>
        `;

        // Show in the bottom info panel
        this.showBusinessInfoPanel(infoContent);
    }
    
    showBusinessInfoPanel(content) {
        const infoPanel = document.getElementById('map-business-info');
        if (infoPanel) {
            infoPanel.innerHTML = content;
            infoPanel.style.display = 'block';
            
            // Auto-hide after 5 seconds
            setTimeout(() => {
                infoPanel.style.display = 'none';
            }, 5000);
        }
    }
    
    generateStars(rating) {
        const fullStars = Math.floor(rating);
        const halfStar = (rating - fullStars) >= 0.5;
        let stars = '';
        
        for (let i = 0; i < fullStars; i++) {
            stars += '★';
        }
        if (halfStar) {
            stars += '☆';
        }
        
        return stars;
    }
    
    clearMarkers() {
        this.businessMarkers.forEach(marker => {
            if (marker.remove) {
                marker.remove();
            }
        });
        this.businessMarkers = [];
    }

    fitMapToBounds(businesses) {
        if (businesses.length === 0) return;

        if (typeof L !== 'undefined' && this.mapInstance) {
            const group = new L.featureGroup(this.businessMarkers);
            this.mapInstance.fitBounds(group.getBounds(), { padding: [20, 20] });
        }
    }
    
    handleMapControl(controlId) {
        switch (controlId) {
            case 'map-recenter':
                this.recenterMap();
                break;
            case 'map-zoom-in':
                this.zoomIn();
                break;
            case 'map-zoom-out':
                this.zoomOut();
                break;
        }
    }
    
    recenterMap() {
        if (this.businessMarkers.length > 0) {
            const businesses = this.businessMarkers.map(marker => {
                const pos = marker.getLatLng();
                return { lat: pos.lat, lng: pos.lng };
            });
            this.fitMapToBounds(businesses);
        }
    }

    zoomIn() {
        if (this.mapInstance) {
            this.mapInstance.zoomIn();
        }
    }

    zoomOut() {
        if (this.mapInstance) {
            this.mapInstance.zoomOut();
        }
    }

    highlightBusinessOnMap(businessId) {
        // Find and highlight specific business marker
        const marker = this.businessMarkers.find(m => m.businessId === businessId);
        if (marker) {
            // Center map on this marker and show info
            this.mapInstance.setView(marker.getLatLng(), 15);
            marker.fire('click');
        }
    }
    
    showMapError() {
        const mapElement = document.getElementById('tkd-mobile-map');
        if (mapElement) {
            mapElement.innerHTML = `
                <div class="tkd-map-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <h4>${this.escapeHtml(tkdT('Map Unavailable'))}</h4>
                    <p>${this.escapeHtml(tkdT('Unable to load map. Please check your internet connection.'))}</p>
                    <button class="tkd-retry-map-btn" type="button">
                        ${this.escapeHtml(tkdT('Retry'))}
                    </button>
                </div>
            `;
            const retryBtn = mapElement.querySelector('.tkd-retry-map-btn');
            if (retryBtn) {
                retryBtn.addEventListener('click', () => this.initializeMap());
            }
        }
    }
    
    trackEvent(eventName, eventData = {}) {
        // Analytics tracking
    }
}

// Initialize map integration when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (window.innerWidth <= 768) {
        window.turnkeydirMapIntegration = new TURNKEYDIRMapIntegration();
    }
});
