/**
 * TurnKey Directories - niche/category directory page logic (favorites,
 * compare/painter, filters, map, card rendering, pagination).
 *
 * Extracted from the large inline script formerly in modern-niche.php. The two
 * data globals it relies on - turnkeydirBusinessLocations and turnkeydirColors - are defined by
 * wp_add_inline_script (see modern-niche.php) so they load before this file.
 * Kept inside the original try/catch, wrapped in an IIFE so the page logic
 * (helper functions, the map/markers state) does not leak onto window.
 *
 * @package TURNKEYDIR
 */
(function () {
try {



// Initialize OpenStreetMap when map is shown
var map = null;
var markers = [];


// RESPONSIVE GRID LAYOUT - MOBILE: 1 COLUMN, DESKTOP: 2 COLUMNS
function enforceGridLayout() {
    const grid = document.querySelector('.tkd-listings-grid') || document.querySelector('#tkd-business-listings-scrollable');
    if (!grid) return;
    
    const isMobile = window.innerWidth <= 768;
    if (isMobile) {
        // Force 1 column on mobile
        grid.style.setProperty('grid-template-columns', '1fr', 'important');
    } else {
        // Desktop: 2 columns
        grid.style.setProperty('grid-template-columns', 'repeat(2, 1fr)', 'important');
    }
    
    const cards = grid.querySelectorAll('.tkd-listing-card');
    
    // Remove any cards outside the grid
    document.querySelectorAll('.tkd-listing-card').forEach(card => {
        if (card.parentElement !== grid) {
            grid.appendChild(card);
        }
    });
    
    // RESPONSIVE GRID STYLES
    if (isMobile) {
        // MOBILE: Single column - FORCE with cssText to override EVERYTHING
        // Remove any existing grid-template-columns first, then set to 1fr
        const currentStyle = grid.getAttribute('style') || '';
        const withoutGridCols = currentStyle.replace(/grid-template-columns[^;]*;?/gi, '').trim();
        const baseStyles = withoutGridCols ? withoutGridCols + '; ' : '';
        grid.style.cssText = baseStyles + 'display: grid !important; grid-template-columns: 1fr !important; gap: 16px !important; padding: 16px !important; width: 100% !important; box-sizing: border-box !important; max-height: 600px !important; height: 600px !important; overflow-y: scroll !important;';
        
        cards.forEach(card => {
            card.style.setProperty('width', '100%', 'important');
            card.style.setProperty('max-width', '100%', 'important');
        });
    } else {
        // DESKTOP: 2-column grid with scroll container
        grid.style.cssText = `
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            grid-auto-rows: min-content !important;
            gap: 16px !important;
            padding: 20px !important;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            height: 600px !important;
            max-height: 600px !important;
            overflow-y: scroll !important;
            overflow-x: hidden !important;
            position: relative !important;
        `;
        
        cards.forEach((card, index) => {
            // V63: NO SHADOW on outer card - shadows only on inner .glass-card-top
            card.style.cssText = `
                background: transparent !important;
                border: none !important;
                border-radius: 0 !important;
                overflow: hidden !important;
                box-shadow: none !important;
                display: flex !important;
                flex-direction: column !important;
                height: auto !important;
                min-height: 350px !important;
                box-sizing: border-box !important;
                width: auto !important;
                max-width: 100% !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                position: relative !important;
                grid-column: auto !important;
                grid-row: auto !important;
                transition: transform 0.35s cubic-bezier(0.4, 0, 0.2, 1) !important;
            `;
            
            // V60: Hover effects are handled by dedicated script at end of page
            // This prevents conflicts and ensures smooth animation
        });
    }
}

// Re-run on window resize
window.addEventListener('resize', function() {
    enforceGridLayout();
});

// Run on DOMContentLoaded and window load
document.addEventListener('DOMContentLoaded', function() {
    enforceGridLayout();
});
window.addEventListener('load', function() {
    enforceGridLayout();
});
// Single safety timeout to catch late-loading content
setTimeout(enforceGridLayout, 500);

// ============================================
// PHASE 2: Favorites Management (localStorage) - Define BEFORE card creation
// ============================================

const FAVORITES_STORAGE_KEY = 'turnkeydir_favorites';

function getFavorites() {
    try {
        const favorites = localStorage.getItem(FAVORITES_STORAGE_KEY);
        return favorites ? JSON.parse(favorites) : [];
    } catch (e) {
        return [];
    }
}

function saveFavorites(favorites) {
    try {
        localStorage.setItem(FAVORITES_STORAGE_KEY, JSON.stringify(favorites));
        return true;
    } catch (e) {
        return false;
    }
}

function isFavorited(businessId) {
    const favorites = getFavorites();
    return favorites.includes(parseInt(businessId));
}

function toggleFavorite(businessId) {
    const favorites = getFavorites();
    const id = parseInt(businessId);
    const index = favorites.indexOf(id);
    
    let isNowFavorited;
    if (index > -1) {
        // Was favorited, now removing it
        favorites.splice(index, 1);
        isNowFavorited = false;
    } else {
        // Was not favorited, now adding it
        favorites.push(id);
        isNowFavorited = true;
    }
    
    saveFavorites(favorites);
    return isNowFavorited;
}

function addFavoriteButtons() {
    document.querySelectorAll('.tkd-listing-card, .glass-card-wrapper').forEach(function(card) {
        const businessId = card.getAttribute('data-id');
        if (!businessId) return;
        
        let heartBtn = card.querySelector('.tkd-favorite-btn');
        
        if (!heartBtn) {
            heartBtn = document.createElement('button');
            heartBtn.className = 'tkd-favorite-btn';
            heartBtn.setAttribute('data-business-id', businessId);
            heartBtn.setAttribute('aria-label', 'Add to favorites');
            heartBtn.innerHTML = '<i class="fas fa-heart"></i>';
            
            const cardImage = card.querySelector('.tkd-card-image');
            if (cardImage) {
                cardImage.style.position = 'relative';
                cardImage.appendChild(heartBtn);
            } else {
                card.style.position = 'relative';
                card.appendChild(heartBtn);
            }
        }
        
        if (isFavorited(businessId)) {
            heartBtn.classList.add('active');
            // V33: Apply inline styles for already-favorited items
            heartBtn.style.setProperty('background', 'rgba(239, 68, 68, 0.95)', 'important');
            heartBtn.style.setProperty('background-color', 'rgba(239, 68, 68, 0.95)', 'important');
            heartBtn.style.setProperty('border-color', 'rgba(239, 68, 68, 1)', 'important');
            heartBtn.style.setProperty('color', 'white', 'important');
            var icon = heartBtn.querySelector('i');
            if (icon) icon.style.setProperty('color', 'white', 'important');
        } else {
            heartBtn.classList.remove('active');
        }
        
        const newHeartBtn = heartBtn.cloneNode(true);
        heartBtn.parentNode.replaceChild(newHeartBtn, heartBtn);
        heartBtn = newHeartBtn;
        
        heartBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const id = this.getAttribute('data-business-id');
            const isNowFavorited = toggleFavorite(id);
            
            if (isNowFavorited) {
                this.classList.add('active');
                // V33: Apply inline styles as fallback
                this.style.setProperty('background', 'rgba(239, 68, 68, 0.95)', 'important');
                this.style.setProperty('background-color', 'rgba(239, 68, 68, 0.95)', 'important');
                this.style.setProperty('border-color', 'rgba(239, 68, 68, 1)', 'important');
                this.style.setProperty('color', 'white', 'important');
                var icon = this.querySelector('i');
                if (icon) icon.style.setProperty('color', 'white', 'important');
                showFavoriteNotification('Added to favorites');
            } else {
                this.classList.remove('active');
                // V33: Remove inline styles
                this.style.removeProperty('background');
                this.style.removeProperty('background-color');
                this.style.removeProperty('border-color');
                this.style.removeProperty('color');
                var icon = this.querySelector('i');
                if (icon) icon.style.removeProperty('color');
                showFavoriteNotification('Removed from favorites');
            }
        });
    });
}

function showFavoriteNotification(message) {
    const existing = document.querySelector('.tkd-favorite-notification');
    if (existing) existing.remove();
    
    const notification = document.createElement('div');
    notification.className = 'tkd-favorite-notification';
    notification.textContent = message;
    document.body.appendChild(notification);
    
    setTimeout(function() {
        notification.classList.add('show');
    }, 10);
    
    setTimeout(function() {
        notification.classList.remove('show');
        setTimeout(function() {
            notification.remove();
        }, 300);
    }, 2000);
}

function createFilterPills() {
    const resultsPanel = document.querySelector('.tkd-results-panel, .tkd-listings-section');
    if (!resultsPanel) {
        return;
    }
    
    // Check if pills container exists
    let pillsContainer = document.querySelector('.tkd-filter-pills');
    const hasProperButtons = pillsContainer && pillsContainer.querySelector('.tkd-filter-pill');
    
    // If container exists but has no buttons (just text), convert it
    if (pillsContainer && !hasProperButtons) {
        // Clear the container
        pillsContainer.innerHTML = '';
    } else if (hasProperButtons) {
        // Already has proper buttons, skip
        return;
    } else {
        // Create new container
        pillsContainer = document.createElement('div');
        pillsContainer.className = 'tkd-filter-pills';
    }
    
    const urlParams = new URLSearchParams(window.location.search);
    const rating = urlParams.get('rating') || '0';
    const openNow = urlParams.get('open_now') || '0';
    const sort = urlParams.get('sort') || 'featured';
    
    const pills = [
        { label: 'Top Rated (4.5+)', filter: 'rating', value: '4.5', active: parseFloat(rating) >= 4.5 },
        { label: 'Open Now', filter: 'open_now', value: '1', active: openNow === '1' },
        { label: 'Highest Rated', filter: 'sort', value: 'rating', active: sort === 'rating' },
        { label: 'Most Reviews', filter: 'sort', value: 'reviews', active: sort === 'reviews' }
    ];
    
    pills.forEach(function(pill) {
        const pillBtn = document.createElement('button');
        pillBtn.className = 'tkd-filter-pill';
        pillBtn.textContent = pill.label;
        pillBtn.setAttribute('data-filter', pill.filter);
        pillBtn.setAttribute('data-value', pill.value);
        
        if (pill.active) {
            pillBtn.classList.add('active');
        }
        
        pillBtn.addEventListener('click', function() {
            const url = new URL(window.location);
            if (pill.active) {
                url.searchParams.delete(pill.filter);
            } else {
                url.searchParams.set(pill.filter, pill.value);
            }
            url.searchParams.delete('page');
            window.location.href = url.toString();
        });
        
        pillsContainer.appendChild(pillBtn);
    });
    
    // Only insert if it's a new container
    if (!document.querySelector('.tkd-filter-pills')) {
        const resultsList = resultsPanel.querySelector('.tkd-listings-grid, .tkd-results-list');
        if (resultsList) {
            resultsList.parentNode.insertBefore(pillsContainer, resultsList);
        } else {
            resultsPanel.insertBefore(pillsContainer, resultsPanel.firstChild);
        }
    }
}

// Immediately convert any existing text pills on page load
(function() {
    function convertTextPills() {
        const pillsContainer = document.querySelector('.tkd-filter-pills');
        if (pillsContainer && !pillsContainer.querySelector('.tkd-filter-pill')) {
            // Container exists but has no buttons, convert it
            createFilterPills();
        }
    }
    
    // Run immediately if DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', convertTextPills);
    } else {
        convertTextPills();
    }
    
    // Also run after a short delay to catch dynamically loaded content
    setTimeout(convertTextPills, 100);
    setTimeout(convertTextPills, 500);
})();

// ============================================
// PHASE 3: Quick Compare & Multi-Select
// ============================================

// Track selected businesses for comparison
let selectedBusinesses = [];

/**
 * Get selected business IDs
 */
function getSelectedBusinessIds() {
    const checkboxes = document.querySelectorAll('.tkd-compare-checkbox:checked');
    return Array.from(checkboxes).map(cb => parseInt(cb.getAttribute('data-business-id')));
}

/**
 * Get business data by ID - tries multiple methods
 */
function getBusinessById(businessId) {
    const id = parseInt(businessId);
    
    // Method 1: Get from card's data attribute (most reliable)
    const card = document.querySelector(`.tkd-listing-card[data-id="${id}"], .glass-card-wrapper[data-id="${id}"]`);
    if (card) {
        const businessData = card.getAttribute('data-business-data');
        if (businessData) {
            try {
                const business = JSON.parse(businessData);
                if (business && business.id) {
                    return business;
                }
            } catch (e) {
                // Error parsing business data
            }
        }
    }
    
    // Method 2: Try turnkeydirBusinessLocations array (if available)
    if (typeof turnkeydirBusinessLocations !== 'undefined' && turnkeydirBusinessLocations && turnkeydirBusinessLocations.length > 0) {
        const business = turnkeydirBusinessLocations.find(b => {
            // Try both string and number comparison
            return b.id === id || parseInt(b.id) === id || b.id == id;
        });
        if (business) {
            return business;
        }
    }
    
    return null;
}

/**
 * Update toolbar visibility and state
 */
function updateToolbar() {
    const toolbar = document.getElementById('tkd-multiselect-toolbar');
    const countEl = document.getElementById('tkd-toolbar-count');
    const compareBtn = document.getElementById('tkd-toolbar-compare');
    const emailBtn = document.getElementById('tkd-toolbar-email');
    const shareBtn = document.getElementById('tkd-toolbar-share');
    
    if (!toolbar) return;
    
    const selectedIds = getSelectedBusinessIds();
    const count = selectedIds.length;
    
    if (count > 0) {
        toolbar.classList.add('show');
        countEl.textContent = count + (count === 1 ? ' selected' : ' selected');
        
        // Enable/disable buttons based on count
        if (count >= 2 && count <= 4) {
            compareBtn.disabled = false;
        } else {
            compareBtn.disabled = true;
        }
        
        emailBtn.disabled = count === 0;
        shareBtn.disabled = count === 0;
    } else {
        toolbar.classList.remove('show');
    }
}

/**
 * Paint the compare checkbox's checked/unchecked visual via inline styles.
 *
 * The control is appearance:none with ALL of its box styling inline (see the
 * card markup) so external CSS can never deform it — which also means no
 * stylesheet :checked rule can be relied on for the tick. This painter is the
 * other half of that contract: accent fill + an embedded data-URI checkmark,
 * applied as inline styles, immune to CSS optimizers and theme overrides.
 */
function turnkeydirPaintCompareBox(cb) {
    // setProperty with the 'important' priority: inline-!important is the
    // highest weight in the cascade, so no theme/optimizer stylesheet rule
    // (not even one carrying !important itself) can repaint or re-inflate
    // the control. Same rationale as the !important inline geometry in the
    // markup — this element must hold its shape on ANY site.
    function setImp(prop, value) { cb.style.setProperty(prop, value, 'important'); }
    if (cb.checked) {
        var accent = cb.getAttribute('data-accent') || '#1A5BFA';
        setImp('background-color', accent);
        setImp('border-color', accent);
        setImp('background-image', 'url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 16 16%27%3E%3Cpath fill=%27none%27 stroke=%27%23fff%27 stroke-width=%273%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27 d=%27M2.5 8.5l3.5 3.5 7-8%27/%3E%3C/svg%3E")');
        setImp('background-size', '12px 12px');
        setImp('background-repeat', 'no-repeat');
        setImp('background-position', 'center');
    } else {
        setImp('background-color', 'rgba(0,0,0,0.45)');
        setImp('border-color', 'rgba(255,255,255,0.85)');
        setImp('background-image', 'none');
    }
}

/**
 * Initialize compare checkboxes
 */
function initializeCompareCheckboxes() {
    document.querySelectorAll('.tkd-compare-checkbox').forEach(function(checkbox) {
        // Remove existing listeners
        const newCheckbox = checkbox.cloneNode(true);
        checkbox.parentNode.replaceChild(newCheckbox, checkbox);

        // Re-rendered cards arrive unpainted; restored checked state too.
        turnkeydirPaintCompareBox(newCheckbox);

        newCheckbox.addEventListener('change', function() {
            const businessId = parseInt(this.getAttribute('data-business-id'));
            const selectedIds = getSelectedBusinessIds();

            // Limit to 4 selections
            if (this.checked && selectedIds.length > 4) {
                this.checked = false;
                turnkeydirPaintCompareBox(this);
                alert('You can compare up to 4 businesses at once.');
                return;
            }

            turnkeydirPaintCompareBox(this);
            updateToolbar();
        });
    });
}

/**
 * Show compare modal
 */
function showCompareModal() {
    const modal = document.getElementById('tkd-compare-modal');
    const modalBody = document.getElementById('tkd-compare-modal-body');
    const selectedIds = getSelectedBusinessIds();
    
    if (selectedIds.length < 2 || selectedIds.length > 4) {
        alert('Please select 2-4 businesses to compare.');
        return;
    }
    
    // Check if turnkeydirBusinessLocations is available
    if (typeof turnkeydirBusinessLocations === 'undefined' || !turnkeydirBusinessLocations || turnkeydirBusinessLocations.length === 0) {
        alert('Business data not loaded. Please refresh the page and try again.');
        return;
    }
    
    // Get business data
    const businesses = selectedIds.map(id => {
        const business = getBusinessById(id);
        return business;
    }).filter(b => b !== null && b !== undefined);
    
    if (businesses.length < 2) {
        alert('Could not find business data for selected businesses. Please try selecting different businesses.');
        return;
    }
    
    // Build comparison HTML
    let html = '<div class="tkd-compare-grid">';
    
    businesses.forEach(function(business) {
        const hoursStatus = parseBusinessHoursJS(business.business_hours || '');
        const isOpen = hoursStatus.isOpen;
        const closesAt = hoursStatus.closesAt;
        
        // v2.14.31: each field row now carries a FontAwesome icon next to its label
        // (status/clock, location/map-marker, phone, website/globe, description/info)
        // and the status value renders as a rounded pill rather than a coloured bullet.
        // Pure presentational change — data & field set unchanged.
        const statusPill = isOpen === null
            ? '<span class="tkd-compare-status-pill unknown">Unknown</span>'
            : (isOpen
                ? '<span class="tkd-compare-status-pill open"><i class="fas fa-circle"></i> Open' + (closesAt ? ' · closes ' + closesAt : '') + '</span>'
                : '<span class="tkd-compare-status-pill closed"><i class="fas fa-circle"></i> Closed</span>');

        html += `
            <div class="tkd-compare-item">
                <div class="tkd-compare-item-header">
                    <h3 class="tkd-compare-item-name">${turnkeydirEscapeHtml(business.name || 'Unnamed Business')}</h3>
                    <div class="tkd-compare-item-rating">
                        <i class="fas fa-star" style="color: #ffc107;"></i>
                        <span>${business.rating ? business.rating : 'No rating'}${business.reviews ? ' · ' + business.reviews + ' reviews' : ''}</span>
                    </div>
                </div>
                <div class="tkd-compare-item-detail">
                    <div class="tkd-compare-item-label"><i class="fas fa-clock"></i> Status</div>
                    <div class="tkd-compare-item-value">${statusPill}</div>
                </div>
                <div class="tkd-compare-item-detail">
                    <div class="tkd-compare-item-label"><i class="fas fa-map-marker-alt"></i> Location</div>
                    <div class="tkd-compare-item-value">${turnkeydirEscapeHtml(business.address || 'Not available')}</div>
                </div>
                ${business.phone ? `
                    <div class="tkd-compare-item-detail">
                        <div class="tkd-compare-item-label"><i class="fas fa-phone"></i> Phone</div>
                        <div class="tkd-compare-item-value">
                            <a href="tel:${business.phone.replace(/[^0-9+]/g, '')}">${turnkeydirEscapeHtml(business.phone)}</a>
                        </div>
                    </div>
                ` : ''}
                ${business.url ? `
                    <div class="tkd-compare-item-detail">
                        <div class="tkd-compare-item-label"><i class="fas fa-globe"></i> Website</div>
                        <div class="tkd-compare-item-value">
                            <a href="${turnkeydirSafeUrl(business.url)}" target="_blank" rel="noopener">View Details →</a>
                        </div>
                    </div>
                ` : ''}
                ${business.about ? `
                    <div class="tkd-compare-item-detail">
                        <div class="tkd-compare-item-label"><i class="fas fa-info-circle"></i> Description</div>
                        <div class="tkd-compare-item-value">${turnkeydirEscapeHtml(business.about.length > 150 ? business.about.substring(0, 150) + '...' : business.about)}</div>
                    </div>
                ` : ''}
            </div>
        `;
    });
    
    html += '</div>';
    modalBody.innerHTML = html;
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

/**
 * Close compare modal
 */
function closeCompareModal() {
    const modal = document.getElementById('tkd-compare-modal');
    if (modal) {
        modal.classList.remove('show');
        document.body.style.overflow = '';
    }
}

/**
 * Email selected businesses
 */
function emailSelectedBusinesses() {
    const selectedIds = getSelectedBusinessIds();
    if (selectedIds.length === 0) return;
    
    const businesses = selectedIds.map(id => getBusinessById(id)).filter(b => b);
    if (businesses.length === 0) return;
    
    // Create email content
    let subject = 'Business Comparison - ' + businesses.length + ' businesses';
    let body = 'I found ' + businesses.length + ' businesses I\'d like to share:\n\n';
    
    businesses.forEach(function(business, index) {
        body += (index + 1) + '. ' + (business.name || 'Unnamed Business') + '\n';
        if (business.address) body += '   Location: ' + business.address + '\n';
        if (business.phone) body += '   Phone: ' + business.phone + '\n';
        if (business.url) body += '   Link: ' + business.url + '\n';
        body += '\n';
    });
    
    // Open email client
    window.location.href = 'mailto:?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body);
}

/**
 * Share selected businesses
 */
function shareSelectedBusinesses() {
    const selectedIds = getSelectedBusinessIds();
    if (selectedIds.length === 0) return;
    
    const businesses = selectedIds.map(id => getBusinessById(id)).filter(b => b);
    if (businesses.length === 0) return;
    
    // Create share text
    let text = 'Check out these ' + businesses.length + ' businesses:\n\n';
    businesses.forEach(function(business, index) {
        text += (index + 1) + '. ' + (business.name || 'Unnamed Business');
        if (business.url) {
            text += ' - ' + business.url;
        }
        text += '\n';
    });
    
    // Use Web Share API if available
    if (navigator.share) {
        navigator.share({
            title: 'Business Comparison',
            text: text,
            url: window.location.href
        }).catch(function(err) {
            // Fallback to clipboard
            copyToClipboard(text);
        });
    } else {
        // Fallback to clipboard
        copyToClipboard(text);
    }
}

/**
 * Copy text to clipboard
 */
function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(function() {
            showNotification('Copied to clipboard!');
        });
    } else {
        // Fallback for older browsers
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try {
            document.execCommand('copy');
            showNotification('Copied to clipboard!');
        } catch (err) {
            alert('Could not copy to clipboard. Please copy manually:\n\n' + text);
        }
        document.body.removeChild(textarea);
    }
}

/**
 * Show notification
 */
function showNotification(message) {
    const notification = document.createElement('div');
    notification.className = 'tkd-favorite-notification';
    notification.textContent = message;
    document.body.appendChild(notification);
    
    setTimeout(function() {
        notification.classList.add('show');
    }, 10);
    
    setTimeout(function() {
        notification.classList.remove('show');
        setTimeout(function() {
            notification.remove();
        }, 300);
    }, 2000);
}

/**
 * Clear all selections
 */
function clearSelections() {
    document.querySelectorAll('.tkd-compare-checkbox:checked').forEach(function(checkbox) {
        checkbox.checked = false;
        turnkeydirPaintCompareBox(checkbox);
    });
    updateToolbar();
}

// Initialize PHASE 3 event listeners
function initializePhase3() {
    // Toolbar buttons
    const compareBtn = document.getElementById('tkd-toolbar-compare');
    const emailBtn = document.getElementById('tkd-toolbar-email');
    const shareBtn = document.getElementById('tkd-toolbar-share');
    const closeBtn = document.getElementById('tkd-toolbar-close');
    const modalCloseBtn = document.getElementById('tkd-compare-modal-close');
    
    if (compareBtn) {
        compareBtn.addEventListener('click', showCompareModal);
    }
    
    if (emailBtn) {
        emailBtn.addEventListener('click', emailSelectedBusinesses);
    }
    
    if (shareBtn) {
        shareBtn.addEventListener('click', shareSelectedBusinesses);
    }
    
    if (closeBtn) {
        closeBtn.addEventListener('click', clearSelections);
    }
    
    if (modalCloseBtn) {
        modalCloseBtn.addEventListener('click', closeCompareModal);
    }
    
    // Close modal on background click
    const modal = document.getElementById('tkd-compare-modal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeCompareModal();
            }
        });
    }
    
    // Close modal on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeCompareModal();
        }
    });
}

// INITIALIZE CARDS FROM PHP DATA WITH IMAGE PRIORITY
document.addEventListener('DOMContentLoaded', function() {
    const startTime = performance.now();
    
    // Prevent double initialization
    if (window._turnkeydirCardsInitialized) {
        return;
    }
    window._turnkeydirCardsInitialized = true;
    
    // Prevent TURNKEYDIRLazyLoader from ever initializing on this page.
    // The flag stops the bundle's DOMContentLoaded handler (which may run after this).
    window._turnkeydirLazyLoaderDisabled = true;
    if (window.turnkeydirLazyLoader) {
        if (window.turnkeydirLazyLoader.scrollObserver) {
            window.turnkeydirLazyLoader.scrollObserver.disconnect();
        }
        if (window.turnkeydirLazyLoader.observer) {
            window.turnkeydirLazyLoader.observer.disconnect();
        }
        window.turnkeydirLazyLoader = null;
    }
    
    const grid = document.querySelector('.tkd-listings-grid');
    if (!grid) {
        return;
    }
    
    // Store existing cards count BEFORE any checks
    const existingCardsCount = grid.children.length;
    const hasExistingCards = existingCardsCount > 0;
    
    // Check if turnkeydirBusinessLocations exists and has valid data
    if (!turnkeydirBusinessLocations || !Array.isArray(turnkeydirBusinessLocations) || turnkeydirBusinessLocations.length === 0) {
        // Don't clear grid if no data - preserve PHP-rendered cards
        if (hasExistingCards) {
            console.warn('TURNKEYDIR: turnkeydirBusinessLocations not available, preserving', existingCardsCount, 'PHP-rendered cards');
        }
        return;
    }
    
    // Check if createCardHTML function exists
    if (typeof createCardHTML !== 'function') {
        if (hasExistingCards) {
            console.warn('TURNKEYDIR: createCardHTML function not available, preserving', existingCardsCount, 'PHP-rendered cards');
        }
        return;
    }
    
    // Safety limit - don't process more than 100 businesses at once
    const MAX_CARDS = 100;
    const businessesToProcess = turnkeydirBusinessLocations.slice(0, MAX_CARDS);
    
    // Validate we have valid businesses to render
    const validBusinesses = businessesToProcess.filter(b => b && b.id && b.name);
    if (validBusinesses.length === 0) {
        if (hasExistingCards) {
            console.warn('TURNKEYDIR: No valid businesses to render, preserving', existingCardsCount, 'PHP-rendered cards');
        }
        return;
    }
    
    // If PHP already rendered cards, keep them to avoid a visible flash/double-render.
    // Only rebuild from JS when PHP didn't render anything (e.g. JS-only filtering).
    if (hasExistingCards) {
        return;
    }
    
    grid.innerHTML = '';
    
    // PRIORITY SORT: Mapillary images first, then any images, then by rating
    // Use validBusinesses instead of businessesToProcess to ensure we only sort valid data
    const sortedBusinesses = [...validBusinesses].sort((a, b) => {
        // First priority: Mapillary images
        const hasMapillaryA = a.mapillary_image_url ? 1 : 0;
        const hasMapillaryB = b.mapillary_image_url ? 1 : 0;
        
        if (hasMapillaryA !== hasMapillaryB) {
            return hasMapillaryB - hasMapillaryA; // Mapillary first
        }
        
        // Second priority: Any image
        const hasImageA = (a.image_url || a.photo) ? 1 : 0;
        const hasImageB = (b.image_url || b.photo) ? 1 : 0;
        
        if (hasImageA !== hasImageB) {
            return hasImageB - hasImageA; // Images first
        }
        
        // Third priority: Rating
        const ratingA = parseFloat(a.rating) || 0;
        const ratingB = parseFloat(b.rating) || 0;
        
        if (ratingA !== ratingB) {
            return ratingB - ratingA; // Higher rating first
        }
        
        // Fourth priority: Review count
        const reviewsA = parseInt(a.reviews) || 0;
        const reviewsB = parseInt(b.reviews) || 0;
        
        return reviewsB - reviewsA; // More reviews first
    });
    
    // Create cards from the sorted business data
    let cardsCreated = 0;
    try {
        sortedBusinesses.forEach((business, index) => {
            // Skip empty or invalid business entries (shouldn't happen after filtering, but double-check)
            if (!business || !business.id || !business.name) {
                return;
            }
            
            try {
                const card = document.createElement('div');
                card.className = 'tkd-listing-card glass-card-wrapper';
                card.setAttribute('data-id', business.id);
                // PHASE 3: Store business data on card for comparison
                card.setAttribute('data-business-data', JSON.stringify(business));
                card.style.cssText = 'min-height: 420px; box-shadow: none !important;';
                
                // Create the card HTML with both image and content
                const cardHTML = createCardHTML(business);
                if (cardHTML && cardHTML.trim()) {
                    card.innerHTML = cardHTML;
                    grid.appendChild(card);
                    cardsCreated++;
                }
            } catch (cardError) {
                console.error('TURNKEYDIR: Error creating card for business:', business.id, cardError);
                // Continue with next card instead of breaking everything
            }
        });
        
        // Safety check: If no cards were created but we cleared existing ones, log error
        if (cardsCreated === 0 && existingCardsCount > 0) {
            console.error('TURNKEYDIR: CRITICAL - No cards were created but grid was cleared! Existing cards:', existingCardsCount);
        }
    } catch (renderError) {
        console.error('TURNKEYDIR: Error rendering cards:', renderError);
        // If rendering fails completely and we cleared cards, log critical error
        if (cardsCreated === 0 && existingCardsCount > 0) {
            console.error('TURNKEYDIR: CRITICAL - Rendering failed after clearing grid. Existing cards were:', existingCardsCount);
        }
    }
    
    // PHASE 2: Initialize favorites and pills after cards are created
    if (typeof addFavoriteButtons === 'function') {
        addFavoriteButtons();
    }
    if (typeof createFilterPills === 'function') {
        createFilterPills();
    }
    
    // PHASE 3: Initialize compare checkboxes and toolbar
    if (typeof initializeCompareCheckboxes === 'function') {
        initializeCompareCheckboxes();
    }
    if (typeof initializePhase3 === 'function') {
        initializePhase3();
    }
    
    // Force layout after adding cards
    setTimeout(enforceGridLayout, 100);
});

// PHASE 1: Filter businesses by open status (client-side)
function filterBusinessesByOpenStatus(businessList, openNowOnly) {
    if (!openNowOnly) {
        return businessList; // No filtering needed
    }
    
    var businessesWithHours = 0;
    var openBusinesses = 0;
    
    var filtered = businessList.filter(function(business) {
        // Check if business has hours data
        if (!business.business_hours || business.business_hours === '' || business.business_hours === '0') {
            // No hours data - skip this business
            return false;
        }
        
        businessesWithHours++;
        
        var hoursStatus = parseBusinessHoursJS(business.business_hours || '');
        var isOpen = hoursStatus.isOpen === true;
        
        if (isOpen) {
            openBusinesses++;
        }
        
        return isOpen;
    });
    
    // If no businesses have hours data at all, show a warning and return all
    if (businessesWithHours === 0) {
        return businessList; // Fallback to showing all
    }
    
    return filtered;
}

// PHASE 1: Memoization cache for business hours parsing
var businessHoursCache = {};

// PHASE 1: JavaScript function to parse business hours and determine open/closed status
function parseBusinessHoursJS(hoursData) {
    // Return cached result if available
    var cacheKey = typeof hoursData === 'string' ? hoursData : JSON.stringify(hoursData);
    if (businessHoursCache[cacheKey]) {
        return businessHoursCache[cacheKey];
    }
    
    if (!hoursData) {
        var result = { isOpen: null, closesAt: '', opensAt: '' };
        businessHoursCache[cacheKey] = result;
        return result;
    }
    
    // Parse JSON if it's a string
    let hoursObj = hoursData;
    if (typeof hoursData === 'string') {
        try {
            hoursObj = JSON.parse(hoursData);
        } catch (e) {
            // Keep as string for plain text parsing below
        }
    }
    
    const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    // v2.14.12: revert PR-3 sweep — `gmdate` is a PHP function; in JS this throws ReferenceError
    const now = new Date();
    const currentDay = days[now.getDay()];
    const currentTime = now.getHours() * 60 + now.getMinutes(); // Minutes since midnight
    
    // Handle JSON object format (e.g., {"Monday": "9AM-5PM", "Tuesday": "9AM-5PM"})
    if (typeof hoursObj === 'object' && hoursObj !== null) {
        // Find today's hours - check various key formats
        let todayHours = null;
        for (let key in hoursObj) {
            // Match keys containing current day name (handles "Monday", "Mondayday", etc.)
            if (key.toLowerCase().includes(currentDay.toLowerCase())) {
                todayHours = hoursObj[key];
                break;
            }
        }
        
        if (!todayHours) {
            var result = { isOpen: null, closesAt: '', opensAt: '' };
            businessHoursCache[cacheKey] = result;
            return result;
        }
        
        // Check for "Open 24 hours"
        if (/open 24 hours/i.test(todayHours)) {
            var result = { isOpen: true, closesAt: '12:00 AM', opensAt: '12:00 AM' };
            businessHoursCache[cacheKey] = result;
            return result;
        }
        
        // Check for "Closed"
        if (/closed/i.test(todayHours)) {
            var result = { isOpen: false, closesAt: '', opensAt: '' };
            businessHoursCache[cacheKey] = result;
            return result;
        }
        
        // Parse time range (handles "7AM-5PM", "7:30AM-5PM", "9:00 AM - 5:00 PM")
        const timeMatch = todayHours.match(/(\d{1,2}):?(\d{2})?\s*(AM|PM)?[\s\-]+(\d{1,2}):?(\d{2})?\s*(AM|PM)?/i);
        if (timeMatch) {
            let openHour = parseInt(timeMatch[1]);
            const openMin = timeMatch[2] ? parseInt(timeMatch[2]) : 0;
            const openPeriod = timeMatch[3] ? timeMatch[3].toUpperCase() : '';
            let closeHour = parseInt(timeMatch[4]);
            const closeMin = timeMatch[5] ? parseInt(timeMatch[5]) : 0;
            const closePeriod = timeMatch[6] ? timeMatch[6].toUpperCase() : '';
            
            // Convert to 24-hour format
            if (openPeriod === 'PM' && openHour !== 12) openHour += 12;
            if (openPeriod === 'AM' && openHour === 12) openHour = 0;
            if (closePeriod === 'PM' && closeHour !== 12) closeHour += 12;
            if (closePeriod === 'AM' && closeHour === 12) closeHour = 0;
            
            const openTime = openHour * 60 + openMin;
            const closeTime = closeHour * 60 + closeMin;
            const isOpen = currentTime >= openTime && currentTime < closeTime;
            
            // Format closing time for display
            let displayCloseHour = closeHour;
            let displayClosePeriod = 'AM';
            if (displayCloseHour >= 12) {
                displayClosePeriod = 'PM';
                if (displayCloseHour > 12) displayCloseHour -= 12;
            }
            if (displayCloseHour === 0) displayCloseHour = 12;
            
            const closesAt = `${displayCloseHour}:${String(closeMin).padStart(2, '0')} ${displayClosePeriod}`;
            
            var result = { isOpen, closesAt, opensAt: '' };
            businessHoursCache[cacheKey] = result;
            return result;
        }
    }
    
    var result = { isOpen: null, closesAt: '', opensAt: '' };
    businessHoursCache[cacheKey] = result;
    return result;
}

/**
 * PHASE 4: Get social proof badges for a business
 */
function getSocialProofBadges(business) {
    const badges = [];
    const rating = parseFloat(business.rating) || 0;
    const reviews = parseInt(business.reviews) || 0;
    
    if (business.sponsored == '1' || business.sponsored === true || business.sponsored === 1) {
        badges.push({ type: 'sponsored', label: 'Sponsored', icon: 'fa-dollar-sign' });
    }
    
    if (business.verified == '1' || business.verified === true || business.verified === 1) {
        badges.push({ type: 'verified', label: 'Verified', icon: 'fa-check-circle' });
    }
    
    if (business.claimed == '1' || business.claimed === true || business.claimed === 1) {
        badges.push({ type: 'claimed', label: 'Claimed', icon: 'fa-shield-alt' });
    }
    
    if (rating >= 4.5 && reviews >= 50) {
        badges.push({ type: 'top-rated', label: 'Top Rated', icon: 'fa-star' });
    }
    
    if (badges.length < 3 && reviews >= 100) {
        badges.push({ type: 'popular', label: '100+ Reviews', icon: 'fa-users' });
    }
    
    return badges.slice(0, 3);
}

/**
 * Escape a string for safe insertion into HTML text OR attribute contexts.
 */
function turnkeydirEscapeHtml(text) {
    if (text == null) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Return a URL only if it uses a safe scheme (http/https, protocol- or
 * root-relative, or a fragment), HTML-escaped for attribute use; otherwise ''.
 * Blocks javascript:, data:, etc. from reaching an href/src attribute.
 */
function turnkeydirSafeUrl(url) {
    url = (url == null) ? '' : String(url).trim();
    if (url === '') return '';
    if (!/^(https?:\/\/|\/\/|\/|#)/i.test(url)) return '';
    return turnkeydirEscapeHtml(url);
}

function createCardHTML(business) {
    // Validate business object
    if (!business || !business.name) {
        return '';
    }
    
    // PHASE 1: Parse business hours for open/closed status
    const hoursStatus = parseBusinessHoursJS(business.business_hours || '');
    const isOpen = hoursStatus.isOpen;
    const closesAt = hoursStatus.closesAt;
    
    // PHASE 4: Get social proof badges
    const socialBadges = getSocialProofBadges(business);
    
    // Check if we have image data in the business object
    // Prioritize: mapillary_image_url > image_url > photo
    const imageUrl = (business.mapillary_image_url && business.mapillary_image_url.trim()) || 
                     (business.image_url && business.image_url.trim()) || 
                     (business.photo && business.photo.trim()) || 
                     '';
    const hasMapillaryImage = !!(business.mapillary_image_url && business.mapillary_image_url.trim());
    
    // Ensure we have required fields
    const businessName = turnkeydirEscapeHtml(business.name || 'Unnamed Business');
    const businessUrl = turnkeydirSafeUrl(business.url) || '#';
    const addressParts = [business.address, business.city, business.state].filter(p => p && p.trim());
    const businessAddress = turnkeydirEscapeHtml(addressParts.length > 0 ? addressParts.join(', ') : '');
    const businessRating = parseFloat(business.rating) || 0;
    const businessReviews = parseInt(business.reviews) || 0;
    
    // Use dynamic colors from dashboard settings
    const textColor = turnkeydirColors.textColor || '#ffffff';
    const accentColor = turnkeydirColors.accentColor || '#1A5BFA';
    const textColorRgba = `rgba(${turnkeydirColors.textR}, ${turnkeydirColors.textG}, ${turnkeydirColors.textB}, 0.8)`;
    const textColorLight = `rgba(${turnkeydirColors.textR}, ${turnkeydirColors.textG}, ${turnkeydirColors.textB}, 0.6)`;
    const accentColorRgba = `rgba(${turnkeydirColors.accentR}, ${turnkeydirColors.accentG}, ${turnkeydirColors.accentB}, 0.8)`;
    
    return `
        <!-- Glass Card Base -->
        
        <!-- Glass Card Top - V71: EXACT from single-listing.php -->
        <div class="glass-card-top">
            <!-- Border Overlays -->
            <div class="glass-border-overlay-1"></div>
            <div class="glass-border-overlay-2"></div>
            
            <!-- Card Content -->
            <div class="glass-card-content">
                <div class="tkd-card-image" style="width: 100%; height: 160px; background: ${turnkeydirColors.mainBackground || '#1a1a1a'}; position: relative; overflow: hidden; border-radius: 12px; margin-bottom: 10px;">
                    ${imageUrl ? (imageUrl.indexOf('mapillary.com/embed') !== -1 ? `
                        <iframe src="${turnkeydirSafeUrl(imageUrl)}"
                                style="width: 100%; height: 100%; border: none;" 
                                frameborder="0" 
                                allowfullscreen
                                title="Street view of ${businessName}">
                        </iframe>
                        ${hasMapillaryImage ? `
                            <div style="position: absolute; bottom: 8px; left: 8px; background: rgba(0,0,0,0.7); color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                <i class="fas fa-street-view"></i> Street View
                            </div>
                        ` : ''}
                    ` : `
                        <img src="${turnkeydirSafeUrl(imageUrl)}" alt="${businessName}"
                             style="width: 100%; height: 100%; object-fit: cover;"
                             loading="lazy">
                        <div class="tkd-image-error-placeholder" style="display: none; width: 100%; height: 100%; align-items: center; justify-content: center; background: ${turnkeydirColors.mainBackground || '#f8f9fa'}; color: ${textColorLight}; font-size: 14px; text-align: center;">
                            <div>
                                <i class="fas fa-building" style="font-size: 24px; margin-bottom: 8px; display: block;"></i>
                                ${businessName}
                            </div>
                        </div>
                        ${hasMapillaryImage ? `
                            <div style="position: absolute; bottom: 8px; left: 8px; background: rgba(0,0,0,0.7); color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                <i class="fas fa-street-view"></i> Street View
                            </div>
                        ` : ''}
                    `) : `
                        <div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; background: ${turnkeydirColors.mainBackground || '#f8f9fa'}; color: ${textColorLight}; font-size: 14px; text-align: center;">
                            <div>
                                <i class="fas fa-building" style="font-size: 24px; margin-bottom: 8px; display: block;"></i>
                                ${businessName}
                            </div>
                        </div>
                    `}
                    <!-- PHASE 2: Favorite Heart Button -->
                    <button class="tkd-favorite-btn" data-business-id="${business.id}" aria-label="Add to favorites">
                        <i class="fas fa-heart"></i>
                    </button>
                    <!-- PHASE 3: Compare Checkbox -->
                    <input type="checkbox" class="tkd-compare-checkbox" data-business-id="${business.id}" data-accent="${accentColor}" aria-label="Select for comparison" style="position:absolute !important;top:10px !important;left:10px !important;width:20px !important;height:20px !important;min-width:0 !important;min-height:0 !important;max-width:20px !important;max-height:20px !important;padding:0 !important;margin:0 !important;-webkit-appearance:none !important;-moz-appearance:none !important;appearance:none !important;border-radius:4px !important;border:2px solid rgba(255,255,255,0.85) !important;background-color:rgba(0,0,0,0.45) !important;cursor:pointer !important;z-index:10 !important;box-sizing:border-box !important;display:block !important;">
                </div>
                
                <div class="tkd-card-header" style="padding: 0; margin-bottom: 6px;">
                    <h3 class="tkd-business-name" style="font-size: 16px; font-weight: 700; margin: 0 0 4px 0; color: ${textColor}; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-wrap: break-word; word-break: break-word; height: auto; line-height: 1.3;">
                        <a href="${businessUrl}" target="_blank" rel="noopener" style="color: ${textColor}; text-decoration: none; text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);">
                            ${businessName}
                        </a>
                        ${isOpen !== null ? `
                            <span class="tkd-status-badge-inline ${isOpen ? 'tkd-status-open' : 'tkd-status-closed'}" style="display: inline-flex !important; align-items: center !important; gap: 4px !important; padding: 2px 8px !important; border-radius: 4px !important; font-size: 11px !important; font-weight: 600 !important; margin-left: 8px !important; background: ${isOpen ? 'rgba(34, 197, 94, 0.2)' : 'rgba(239, 68, 68, 0.2)'} !important; color: ${isOpen ? '#22c55e' : '#ef4444'} !important; border: 1px solid ${isOpen ? 'rgba(34, 197, 94, 0.3)' : 'rgba(239, 68, 68, 0.3)'} !important;">
                                <i class="fas fa-${isOpen ? 'check' : 'times'}-circle" style="color: inherit !important;"></i>
                                ${isOpen ? 'Open' : 'Closed'}
                            </span>
                        ` : ''}
                    </h3>
                    ${socialBadges.length > 0 ? `
                        <div class="tkd-social-badges" style="display: flex !important; flex-wrap: nowrap !important; gap: 4px !important; margin-top: 4px !important; overflow: hidden !important;">
                            ${socialBadges.slice(0, 3).map(badge => `
                                <span class="tkd-badge tkd-badge-${badge.type}" style="display: inline-flex !important; align-items: center !important; gap: 4px !important; padding: 4px 10px !important; border-radius: 12px !important; font-size: 11px !important; font-weight: 600 !important; background: ${badge.type === 'sponsored' ? `rgba(255, 152, 0, 0.15)` : badge.type === 'top-rated' ? `rgba(255, 193, 7, 0.2)` : badge.type === 'popular' ? `rgba(33, 150, 243, 0.2)` : badge.type === 'claimed' ? `rgba(33, 150, 243, 0.15)` : badge.type === 'verified' ? `rgba(76, 175, 80, 0.15)` : `rgba(156, 39, 176, 0.2)`} !important; color: ${badge.type === 'sponsored' ? `#f57c00` : badge.type === 'top-rated' ? `#ffc107` : badge.type === 'popular' ? `#2196f3` : badge.type === 'claimed' ? `#2196f3` : badge.type === 'verified' ? `#4caf50` : `#9c27b0`} !important; border: 1px solid ${badge.type === 'sponsored' ? `rgba(255, 152, 0, 0.4)` : badge.type === 'top-rated' ? `rgba(255, 193, 7, 0.4)` : badge.type === 'popular' ? `rgba(33, 150, 243, 0.4)` : badge.type === 'claimed' ? `rgba(33, 150, 243, 0.4)` : badge.type === 'verified' ? `rgba(76, 175, 80, 0.4)` : `rgba(156, 39, 176, 0.4)`} !important;">
                                    <i class="fas ${badge.icon}" style="font-size: 10px !important; color: inherit !important;"></i>
                                    ${badge.label}
                                </span>
                            `).join('')}
                        </div>
                    ` : ''}
                </div>
                
                <div class="tkd-card-body" style="padding: 0; margin-bottom: 8px; flex-grow: 1; display: flex; flex-direction: column; overflow: hidden; min-height: 60px;">
                    ${businessRating > 0 ? `
                        <div class="tkd-rating-info" style="display: flex !important; flex-direction: column !important; align-items: flex-start !important; gap: 6px !important; margin-bottom: 8px !important;">
                            <div class="tkd-stars" style="display: flex !important; gap: 2px !important; color: ${accentColor} !important; -webkit-text-fill-color: ${accentColor} !important; font-size: 13px !important;">
                                <span style="color: ${accentColor} !important; -webkit-text-fill-color: ${accentColor} !important;">${'★'.repeat(Math.floor(businessRating))}</span><span style="color: ${textColorLight} !important; -webkit-text-fill-color: ${textColorLight} !important;">${'☆'.repeat(5 - Math.floor(businessRating))}</span>
                            </div>
                            <span class="tkd-rating-text" style="font-size: 13px !important; font-weight: 500 !important; color: ${textColor} !important; -webkit-text-fill-color: ${textColor} !important;">${businessRating}</span>
                            ${businessReviews > 0 ? `<span class="tkd-rating-text" style="font-size: 13px !important; font-weight: 500 !important; color: ${textColor} !important; -webkit-text-fill-color: ${textColor} !important;">(${businessReviews} reviews)</span>` : ''}
                        </div>
                    ` : ''}
                    
                    ${businessAddress ? `
                    <div style="display: flex; align-items: flex-start; gap: 6px; color: ${textColorRgba}; font-size: 13px; margin-bottom: 6px;">
                        <i class="fas fa-map-marker-alt" style="font-size: 12px; color: ${accentColor}; width: 14px; margin-top: 2px; flex-shrink: 0;"></i>
                        <span>${businessAddress}</span>
                    </div>
                    ` : ''}
                    
                    ${business.phone ? `
                        <div style="display: flex; align-items: center; gap: 6px; font-size: 13px; margin-bottom: 6px;">
                            <i class="fas fa-phone" style="font-size: 12px; color: ${accentColor}; width: 14px; flex-shrink: 0;"></i>
                            <a href="tel:${business.phone.replace(/[^0-9+]/g, '')}" 
                               class="tkd-phone-link-inline" 
                               style="color: ${accentColor}; text-decoration: none; font-weight: 500;">
                                ${turnkeydirEscapeHtml(business.phone)}
                            </a>
                        </div>
                    ` : ''}
                </div>
                
                <div class="tkd-card-footer" style="padding: 0; border-top: none; margin-top: auto; display: flex; gap: 6px;">
                    ${business.phone ? `
                        <a href="tel:${business.phone.replace(/[^0-9+]/g, '')}" 
                           class="tkd-call-btn"
                           style="flex: 1; display: flex; align-items: center; justify-content: center; gap: 4px; background: rgba(${turnkeydirColors.accentR}, ${turnkeydirColors.accentG}, ${turnkeydirColors.accentB}, 0.15); color: ${accentColor}; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; text-align: center; transition: all 0.3s ease; border: 1.5px solid ${accentColor}; min-height: 32px; max-height: 32px;"
                           >
                            <i class="fas fa-phone" style="font-size: 11px;"></i> Call
                        </a>
                    ` : ''}
                    <a href="${businessUrl}" 
                       target="_blank" 
                       rel="noopener"
                       class="tkd-view-details"
                       style="flex: 1; display: flex; align-items: center; justify-content: center; gap: 4px; background: ${accentColor}; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; text-align: center; transition: all 0.3s ease; min-height: 32px; max-height: 32px;">
                        View Details <i class="fas fa-arrow-right" style="font-size: 11px;"></i>
                    </a>
                </div>
            </div>
        </div>
    `;
}

function initializeOpenStreetMap() {
    if (map) return; // Already initialized
    
    // Check if Leaflet library is loaded
    if (typeof L === 'undefined') {
        console.warn('TURNKEYDIR: Leaflet library not loaded, attempting to load...');
        var mapElement = document.getElementById('business-map');
        if (mapElement) {
            mapElement.innerHTML = '<div style="padding: 40px 20px; text-align: center; color: #666;"><p style="margin: 0 0 10px;">Loading map...</p></div>';
        }
        
        // Try to load Leaflet if not available. Bundled locally under
        // public/vendor/leaflet/ so the WP.org build never contacts any external host
        // (Plugin Check OffloadedContent). SRI integrity/crossOrigin dropped:
        // the file is same-origin and trusted (our own plugin asset).
        var leafletScript = document.createElement('script');
        leafletScript.src = (typeof turnkeydirColors !== 'undefined' && turnkeydirColors.leafletJs) || '';
        leafletScript.onload = function() {
            // Retry initialization after Leaflet loads
            setTimeout(initializeOpenStreetMap, 100);
        };
        leafletScript.onerror = function() {
            // Show fallback message if Leaflet fails to load
            var mapElement = document.getElementById('business-map');
            if (mapElement) {
                mapElement.innerHTML = '<div style="padding: 40px 20px; text-align: center; color: #666;"><p style="margin: 0 0 10px;">Map unavailable</p><p style="margin: 0; font-size: 12px; color: #999;">Please check your connection or try refreshing the page</p></div>';
            }
        };
        document.head.appendChild(leafletScript);
        return; // Exit and wait for script to load
    }
    
    try {
        // Initialize map centered on first business or default location
        var centerLat = turnkeydirBusinessLocations.length > 0 && turnkeydirBusinessLocations[0].lat ? turnkeydirBusinessLocations[0].lat : 40.7128;
        var centerLng = turnkeydirBusinessLocations.length > 0 && turnkeydirBusinessLocations[0].lng ? turnkeydirBusinessLocations[0].lng : -74.0060;
        
        var mapElement = document.getElementById('business-map');
        if (!mapElement) {
            console.warn('TURNKEYDIR: Map element not found');
            return;
        }
        
        map = L.map('business-map').setView([centerLat, centerLng], 12);
        
        // Add OpenStreetMap tiles
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        
        // Add markers for businesses (limit initial markers to prevent slow loading)
        var markerCount = 0;
        var maxInitialMarkers = 50; // Limit initial markers for faster map load
        
        if (typeof turnkeydirBusinessLocations !== 'undefined' && turnkeydirBusinessLocations && turnkeydirBusinessLocations.length > 0) {
            turnkeydirBusinessLocations.forEach(function(business) {
                if (business.lat && business.lng && markerCount < maxInitialMarkers) {
                    var marker = L.marker([business.lat, business.lng]).addTo(map);
                    markerCount++;
                    
                    // Create popup content (stored business fields are escaped;
                    // bindPopup interprets strings as HTML)
                    var popupContent = `
                        <div style="min-width: 200px;">
                            <h4 style="margin: 0 0 4px;">
                                <a href="${turnkeydirSafeUrl(business.url)}" target="_blank" rel="noopener noreferrer"
                                   class="tkd-popup-business-link"
                                   style="color: #222; text-decoration: none; font-weight: 600; font-size: 14px;">
                                    ${turnkeydirEscapeHtml(business.name)}
                                </a>
                            </h4>
                            <p style="margin: 0 0 4px; color: #666; font-size: 12px;">${turnkeydirEscapeHtml(business.address)}</p>
                            ${business.rating > 0 ? `
                                <div style="color: ${turnkeydirColors.accentColor}; font-size: 12px;">
                                    ${'★'.repeat(Math.floor(business.rating))} ${turnkeydirEscapeHtml(business.rating)}
                                    ${business.reviews > 0 ? `<span style="color: rgba(${turnkeydirColors.textR}, ${turnkeydirColors.textG}, ${turnkeydirColors.textB}, 0.6);">(${turnkeydirEscapeHtml(business.reviews)} reviews)</span>` : ''}
                                </div>
                            ` : ''}
                        </div>
                    `;

                    marker.bindPopup(popupContent);
                    markers.push(marker);
                }
            });
            
            // Fit map to show all markers
            if (markers.length > 0) {
                var group = new L.featureGroup(markers);
                map.fitBounds(group.getBounds().pad(0.1));
            }
        }
    } catch (error) {
        console.error('TURNKEYDIR: Error initializing map:', error);
        var mapElement = document.getElementById('business-map');
        if (mapElement) {
            mapElement.innerHTML = '<div style="padding: 40px 20px; text-align: center; color: #666;"><p style="margin: 0 0 10px;">Map unavailable</p><p style="margin: 0; font-size: 12px; color: #999;">Please try refreshing the page</p></div>';
        }
    }
}

// MODERN PAGINATION FUNCTIONALITY
function jumpToPage() {
    const pageInput = document.getElementById('tkd-jump-page');
    const pageNumber = parseInt(pageInput.value);
    const maxPages = parseInt(pageInput.getAttribute('max'));
    
    if (isNaN(pageNumber) || pageNumber < 1 || pageNumber > maxPages) {
        alert(`Please enter a valid page number between 1 and ${maxPages}`);
        pageInput.focus();
        return;
    }
    
    // Get current URL and update page parameter
    const url = new URL(window.location);
    url.searchParams.set('page', pageNumber);
    window.location.href = url.toString();
}

// v3.0.5: capture-phase listeners replacing the former inline onload/onerror
// attributes on .tkd-business-image (wp.org enqueue compliance). load/error
// events do not bubble, so capture phase is required; the DOMContentLoaded
// sweep below covers images that settled before this footer script ran.
document.addEventListener('load', function(e) {
    const t = e.target;
    if (t && t.classList && t.classList.contains('tkd-business-image')) {
        t.classList.add('loaded');
    }
}, true);
document.addEventListener('error', function(e) {
    const t = e.target;
    if (t && t.classList && t.classList.contains('tkd-business-image')) {
        t.style.display = 'none';
        if (t.nextElementSibling) {
            t.nextElementSibling.style.display = 'flex';
        }
        return;
    }
    // Card images rendered by the JS card builder: hide the broken image and
    // show its .tkd-image-error-placeholder sibling (replaces the former
    // inline onerror attribute).
    if (t && t.tagName === 'IMG' && t.nextElementSibling && t.nextElementSibling.classList &&
        t.nextElementSibling.classList.contains('tkd-image-error-placeholder')) {
        t.style.display = 'none';
        t.nextElementSibling.style.display = 'flex';
    }
}, true);

// Delegated hover styling (replaces the former inline onmouseover/onmouseout
// attributes on the JS-built Call buttons and Leaflet popup links).
document.addEventListener('mouseover', function(e) {
    if (!e.target.closest) { return; }
    var callBtn = e.target.closest('.tkd-call-btn');
    if (callBtn && typeof turnkeydirColors !== 'undefined') {
        callBtn.style.background = turnkeydirColors.accentColor || '#1A5BFA';
        callBtn.style.color = 'white';
        return;
    }
    var popLink = e.target.closest('.tkd-popup-business-link');
    if (popLink && typeof turnkeydirColors !== 'undefined') {
        popLink.style.color = turnkeydirColors.accentColor || '#1A5BFA';
    }
});
document.addEventListener('mouseout', function(e) {
    if (!e.target.closest) { return; }
    var callBtn = e.target.closest('.tkd-call-btn');
    if (callBtn && typeof turnkeydirColors !== 'undefined') {
        callBtn.style.background = 'rgba(' + turnkeydirColors.accentR + ', ' + turnkeydirColors.accentG + ', ' + turnkeydirColors.accentB + ', 0.15)';
        callBtn.style.color = turnkeydirColors.accentColor || '#1A5BFA';
        return;
    }
    var popLink = e.target.closest('.tkd-popup-business-link');
    if (popLink) {
        popLink.style.color = '#222';
    }
});

// Handle Enter key in jump-to-page input
document.addEventListener('DOMContentLoaded', function() {
    const jumpInput = document.getElementById('tkd-jump-page');
    if (jumpInput) {
        jumpInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                jumpToPage();
            }
        });

        // Auto-select text when focused for easy replacement
        jumpInput.addEventListener('focus', function() {
            this.select();
        });
    }

    // v3.0.5: bindings replacing the former inline onclick attributes
    // (jump-to-page Go button and empty-state Reset Search button).
    const jumpBtn = document.querySelector('.tkd-jump-btn');
    if (jumpBtn) {
        jumpBtn.addEventListener('click', jumpToPage);
    }
    document.querySelectorAll('[data-tkd-reload]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            window.location.reload();
        });
    });
    // Sweep business images that loaded (or failed) before the capture
    // listeners above were attached.
    document.querySelectorAll('img.tkd-business-image').forEach(function(img) {
        if (!img.complete) {
            return;
        }
        if (img.naturalWidth > 0) {
            img.classList.add('loaded');
        } else {
            img.style.display = 'none';
            if (img.nextElementSibling) {
                img.nextElementSibling.style.display = 'flex';
            }
        }
    });

    // Handle results per page change
    const perPageSelect = document.getElementById('tkd-per-page');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function() {
            const url = new URL(window.location);
            url.searchParams.set('per_page', this.value);
            url.searchParams.set('page', 1); // Reset to first page
            window.location.href = url.toString();
        });
    }
});

// CROSS-PLATFORM V11: MINIMAL JavaScript - Let CSS handle everything
// This version does NOT set inline styles that would override CSS
(function() {
    'use strict';
    
})();

// Handle location dropdown and geolocation
document.addEventListener('DOMContentLoaded', function() {
    // Location dropdown functionality
    var locationSelector = document.getElementById('location-selector');
    var locationDropdown = document.getElementById('location-dropdown');
    var locationText = document.getElementById('location-text');
    var locationInput = document.getElementById('location-input');
    var nearMeBtn = document.getElementById('near-me-btn');
    
    // Toggle dropdown
    if (locationSelector) {
        locationSelector.addEventListener('click', function(e) {
            e.stopPropagation();
            
            // Close filters dropdown if open
            if (filtersDropdown) {
                filtersDropdown.classList.remove('active');
                filtersSelector.classList.remove('active');
                document.body.classList.remove('tkd-filter-open');
            }
            
            var isActive = locationDropdown.classList.contains('active');
            locationDropdown.classList.toggle('active');
            locationSelector.classList.toggle('active');
            
            // Lock body scroll on mobile when dropdown is open
            if (window.innerWidth <= 768) {
                if (!isActive) {
                    document.body.classList.add('tkd-filter-open');
                } else {
                    document.body.classList.remove('tkd-filter-open');
                }
            }
        });
    }
    
    // Close dropdown when clicking outside.
    //
    // v2.15.20: also accept clicks inside the dropdown ITSELF as
    // "inside". v2.15.17 portals the dropdowns to <body> on mobile so
    // they escape transformed ancestors — but that means chips and
    // rating buttons inside the dropdown are no longer inside
    // .tkd-field-filters / .tkd-field-location ancestors. Without this
    // fix, clicking a chip fires `!closest('.tkd-field-filters') ===
    // true` and immediately removes the .active class, collapsing the
    // modal to its base CSS state (which on a 375px viewport renders
    // as the half-width absolute-positioned desktop layout — the
    // "everything shrinks" symptom the user reported).
    document.addEventListener('click', function(e) {
        var clickedInsideLocation = e.target.closest('.tkd-field-location')
            || e.target.closest('.tkd-location-dropdown');
        if (!clickedInsideLocation) {
            locationDropdown.classList.remove('active');
            locationSelector.classList.remove('active');
            document.body.classList.remove('tkd-filter-open');
        }
        var clickedInsideFilters = e.target.closest('.tkd-field-filters')
            || e.target.closest('.tkd-filters-dropdown');
        if (!clickedInsideFilters) {
            if (filtersDropdown) {
                filtersDropdown.classList.remove('active');
                filtersSelector.classList.remove('active');
                document.body.classList.remove('tkd-filter-open');
            }
        }
    });
    
    // Handle filters dropdown
    var filtersSelector = document.getElementById('filters-selector');
    var filtersDropdown = document.getElementById('filters-dropdown');
    var filtersText = document.getElementById('filters-text');
    var ratingInput = document.getElementById('rating-input');
    var sortInput = document.getElementById('sort-input');

    // v2.15.17: Portal the filter + location dropdowns to <body> on
    // mobile. The dropdowns natively render inside the .tkd-search-form
    // container, but something in the modern-niche.php / Kadence theme
    // / turnkeydir-bundle.css stack creates a transformed (or contain: paint)
    // ancestor — that makes the dropdown's position:fixed positioning
    // relative to THAT ancestor instead of the viewport. The visible
    // result on test-wp.shop is the modal anchored below the search
    // bar with chips clipped on the right edge. Earlier CSS-only
    // attempts (v2.15.15 / v2.15.16) couldn't escape this because no
    // CSS rule can break out of a transformed-ancestor's frame of
    // reference — only DOM relocation can.
    //
    // Move once on first interaction; getElementById() still finds the
    // element from its original ID regardless of where it sits in the
    // DOM, so the existing click handlers continue to work unchanged.
    function turnkeydirPortalDropdownsToBody() {
        if (window.innerWidth > 768) {
            return;
        }
        if (filtersDropdown && filtersDropdown.parentNode !== document.body) {
            document.body.appendChild(filtersDropdown);
        }
        var ld = document.getElementById('location-dropdown');
        if (ld && ld.parentNode !== document.body) {
            document.body.appendChild(ld);
        }
    }
    turnkeydirPortalDropdownsToBody();
    window.addEventListener('resize', turnkeydirPortalDropdownsToBody);

    // Toggle filters dropdown - SIMPLIFIED to match location dropdown exactly
    if (filtersSelector && filtersDropdown) {
        filtersSelector.addEventListener('click', function(e) {
            e.stopPropagation();
            
            // Close location dropdown if open
            if (locationDropdown) {
                locationDropdown.classList.remove('active');
                locationSelector.classList.remove('active');
            }
            
            var isActive = filtersDropdown.classList.contains('active');
            filtersDropdown.classList.toggle('active');
            filtersSelector.classList.toggle('active');
            
            // Lock body scroll on mobile when dropdown is open - EXACTLY like location dropdown
            if (window.innerWidth <= 768) {
                if (!isActive) {
                    document.body.classList.add('tkd-filter-open');
                    
                    // CRITICAL FIX: Force dropdown container to be visible FIRST
                    var dropdownComputed = window.getComputedStyle(filtersDropdown);
                    // Force dropdown container to be visible
                    filtersDropdown.style.setProperty('display', 'flex', 'important');
                    filtersDropdown.style.setProperty('visibility', 'visible', 'important');
                    filtersDropdown.style.setProperty('opacity', '1', 'important');
                    filtersDropdown.style.setProperty('position', 'fixed', 'important');
                    filtersDropdown.style.setProperty('top', '0', 'important');
                    // CRITICAL: Force left: 0 on mobile - desktop centering code is pushing it off-screen
                    filtersDropdown.style.setProperty('left', '0', 'important');
                    filtersDropdown.style.setProperty('right', '0', 'important');
                    filtersDropdown.style.setProperty('bottom', '0', 'important');
                    filtersDropdown.style.setProperty('width', '100vw', 'important');
                    filtersDropdown.style.setProperty('height', '100vh', 'important');
                    filtersDropdown.style.setProperty('z-index', '99999', 'important');
                    filtersDropdown.style.setProperty('flex-direction', 'column', 'important');
                    filtersDropdown.style.setProperty('background', 'white', 'important');
                    filtersDropdown.style.setProperty('transform', 'none', 'important');
                    filtersDropdown.style.setProperty('margin-left', '0', 'important');
                    filtersDropdown.style.setProperty('margin-right', '0', 'important');
                    
                    // CRITICAL: Force left: 0 again after a delay to override any desktop centering code
                    setTimeout(function() {
                        filtersDropdown.style.setProperty('left', '0', 'important');
                        var rect = filtersDropdown.getBoundingClientRect();
                        if (rect.left !== 0) {
                            filtersDropdown.style.setProperty('left', '0', 'important');
                            filtersDropdown.style.setProperty('transform', 'translateX(0)', 'important');
                        }
                    }, 10);
                    
                    // v2.15.19: The legacy force-children block that used
                    // to live here has been removed. It was a workaround
                    // for the previous broken positioning (dropdown stuck
                    // in a transformed ancestor) and applied
                    // setProperty('!important') on every descendant —
                    // including `background: white !important` on rating
                    // buttons. That `background: white` then beat the
                    // CSS `.tkd-rating-btn.active { background: <accent> }`
                    // rule (inline !important > stylesheet !important),
                    // leaving active rating buttons white-on-white. The
                    // forced `min-height: 28px / height: 28px / max-height:
                    // 28px` on rating buttons also locked them to an
                    // awkward size that broke layout when active classes
                    // toggled.
                    //
                    // Now that v2.15.17's body-portal moves the dropdown
                    // out of the transformed ancestor, CSS positions and
                    // sizes the modal natively — no JS force-styling
                    // required. The .tkd-filters-content scrolling,
                    // section layout, chip/button styling, and active-
                    // state colours all come from the existing CSS in
                    // turnkeydir-search-mobile.css (lines 326+) and the inline
                    // style blocks above in this template (the same
                    // ruleset the previous v2.0.6 used to deliver the
                    // working UX the user wants restored).
                } else {
                    document.body.classList.remove('tkd-filter-open');
                }
            }
            
            // MINIMAL FIX: Center dropdown on button when opening (staging alignment fix)
            // ONLY RUNS ON DESKTOP - mobile uses full-screen positioning
            if (!isActive && filtersDropdown.classList.contains('active') && window.innerWidth > 768) {
                requestAnimationFrame(function() {
                    try {
                        var searchField = filtersSelector.closest('.tkd-search-field');
                        if (!searchField) return;
                        
                        var buttonRect = filtersSelector.getBoundingClientRect();
                        var fieldRect = searchField.getBoundingClientRect();
                        var dropdownWidth = 980;
                        
                        // Calculate button center relative to field
                        var buttonCenterX = buttonRect.left + (buttonRect.width / 2);
                        var buttonCenterRelativeToField = buttonCenterX - fieldRect.left;
                        
                        // Calculate left offset to center dropdown on button
                        var leftOffset = buttonCenterRelativeToField - (dropdownWidth / 2);
                        
                        // Apply only if calculation is valid (positive or small negative)
                        if (leftOffset > -500 && leftOffset < 2000) {
                            filtersDropdown.style.setProperty('left', leftOffset + 'px', 'important');
                            filtersDropdown.style.setProperty('transform', 'none', 'important');
                        }
                        
                        // Update debug data when dropdown is open
                        if (typeof collectStylingData === 'function') {
                            setTimeout(function() {
                                collectStylingData();
                            }, 200); // Wait for dropdown to fully render
                        }
                        
                        
                    } catch (e) {
                        // Silently fail - dropdown will use CSS default positioning
                    }
                });
            } else if (isActive) {
                // Reset to CSS default when closing
                filtersDropdown.style.removeProperty('left');
                filtersDropdown.style.removeProperty('transform');
            }
        });
    }
    
    // Prevent form submission while fetching location
    var isFetchingLocation = false;
    var searchForm = document.querySelector('.tkd-search-form');
    
    // Fix: Open Now Checkbox Interaction
    // NOTE: Main event listener is defined later (after renderBusinessCards function)
    // This ensures proper function declaration order

    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            if (isFetchingLocation) {
                e.preventDefault();
                e.stopImmediatePropagation(); // Stop other handlers
                return false;
            }
        });
    }

    // Handle filter chips
    var filterChips = document.querySelectorAll('.tkd-filter-chip');
    filterChips.forEach(function(chip) {
        chip.addEventListener('click', function(e) {
            e.preventDefault();
            this.classList.toggle('active');
            
            var filter = this.getAttribute('data-filter');
            var value = this.getAttribute('data-value');
            
            if (filter === 'rating' && this.classList.contains('active')) {
                ratingInput.value = value;
                // Update other rating buttons
                document.querySelectorAll('.tkd-rating-btn').forEach(function(btn) {
                    btn.classList.remove('active');
                });
                var ratingBtn = document.querySelector('[data-rating="' + value + '"]');
                if (ratingBtn) ratingBtn.classList.add('active');
            } else if (filter === 'claimed') {
                var verifiedInput = document.getElementById('verified-input');
                if (verifiedInput) {
                    verifiedInput.value = this.classList.contains('active') ? '1' : '0';
                }
            } else if (filter === 'nearby') {
                // Nearby filter requires distance and geolocation
                var distanceInput = document.getElementById('distance-input');
                var distanceRange = document.getElementById('distance-range');
                var userLatInput = document.getElementById('user-lat-input');
                var userLngInput = document.getElementById('user-lng-input');
                
                if (this.classList.contains('active')) {
                    // Set default distance if not set (only when nearby is explicitly activated)
                    if (distanceRange && (!distanceInput || distanceInput.value == '0')) {
                        distanceRange.value = '5';
                        var distanceValue = document.getElementById('distance-value');
                        if (distanceValue) distanceValue.textContent = '5';
                        if (distanceInput) distanceInput.value = '5';
                    }
                    
                    // Request geolocation immediately when nearby is activated
                    if (navigator.geolocation) {
                        navigator.geolocation.getCurrentPosition(
                            function(position) {
                                if (userLatInput) userLatInput.value = position.coords.latitude;
                                if (userLngInput) userLngInput.value = position.coords.longitude;
                            },
                            function(error) {
                                // Don't show alert here - user will see it when they apply filters
                            },
                            {
                                enableHighAccuracy: true,
                                timeout: 5000,
                                maximumAge: 60000 // Cache for 1 minute
                            }
                        );
                    }
                } else {
                    // If nearby is deactivated, reset distance to 0 if it was set to 5 by nearby
                    if (distanceRange) {
                        var currentDistance = parseInt(distanceRange.value) || 0;
                        if (currentDistance == 5) {
                            distanceRange.value = '0';
                            var distanceValue = document.getElementById('distance-value');
                            if (distanceValue) distanceValue.textContent = '0';
                            if (distanceInput) distanceInput.value = '0';
                        }
                    }
                    // Clear location when nearby is deactivated
                    if (userLatInput) userLatInput.value = '';
                    if (userLngInput) userLngInput.value = '';
                }
            }
            
            updateFiltersText();
        });
    });
    
    // Handle rating buttons
    var ratingButtons = document.querySelectorAll('.tkd-rating-btn');
    ratingButtons.forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Remove active from all rating buttons
            ratingButtons.forEach(function(b) { b.classList.remove('active'); });
            this.classList.add('active');
            
            var rating = this.getAttribute('data-rating');
            ratingInput.value = rating;
            
            // Update filter chips
            filterChips.forEach(function(chip) {
                if (chip.getAttribute('data-filter') === 'rating') {
                    chip.classList.remove('active');
                }
            });
            
            if (rating > 0) {
                var ratingChip = document.querySelector('[data-filter="rating"][data-value="' + rating + '"]');
                if (ratingChip) ratingChip.classList.add('active');
            }
            
            updateFiltersText();
        });
    });
    
    // Handle sort options
    var sortOptions = document.querySelectorAll('input[name="sort_filter"]');
    sortOptions.forEach(function(option) {
        option.addEventListener('change', function() {
            var sortValue = this.value;
            // Convert 'nearest' to 'distance' for backend
            if (sortValue === 'nearest') {
                sortInput.value = 'distance';
            } else {
                sortInput.value = sortValue;
            }
            updateFiltersText();
        });
    });
    
    // Clear filters
    var clearFiltersBtn = document.querySelector('.tkd-clear-filters');
    if (clearFiltersBtn) {
        clearFiltersBtn.addEventListener('click', function() {
            // Reset all filter states
            filterChips.forEach(function(chip) { chip.classList.remove('active'); });
            ratingButtons.forEach(function(btn) { btn.classList.remove('active'); });
            var anyRatingBtn = document.querySelector('[data-rating="0"]');
            if (anyRatingBtn) anyRatingBtn.classList.add('active');
            var featuredSort = document.querySelector('input[value="featured"]');
            if (featuredSort) featuredSort.checked = true;
            
            ratingInput.value = '0';
            sortInput.value = 'featured';
            
            // Reset distance slider
            if (distanceRange) {
                distanceRange.value = '0';
                var distanceValue = document.getElementById('distance-value');
                if (distanceValue) distanceValue.textContent = '0';
                var distanceInput = document.getElementById('distance-input');
                if (distanceInput) distanceInput.value = '0';
            }
            
            // Clear user location
            var userLatInput = document.getElementById('user-lat-input');
            var userLngInput = document.getElementById('user-lng-input');
            if (userLatInput) userLatInput.value = '';
            if (userLngInput) userLngInput.value = '';
            
            // Reset reviews slider
            if (reviewsRange) {
                reviewsRange.value = '0';
                var reviewsValue = document.getElementById('reviews-value');
                if (reviewsValue) reviewsValue.textContent = '0';
                var minReviewsInput = document.getElementById('min-reviews-input');
                if (minReviewsInput) minReviewsInput.value = '0';
            }
            
            // Reset service type
            var serviceTypeSelect = document.getElementById('service-type');
            if (serviceTypeSelect) serviceTypeSelect.value = '';
            var serviceTypeInput = document.getElementById('service-type-input');
            if (serviceTypeInput) serviceTypeInput.value = '';
            
            // Reset open now
            var openNowCheckbox = document.getElementById('open-now-filter');
            if (openNowCheckbox) openNowCheckbox.checked = false;
            // var openNowInput = document.getElementById('open-now-input');
            // if (openNowInput) openNowInput.value = '0';
            
            // Reset verified
            var verifiedInput = document.getElementById('verified-input');
            if (verifiedInput) verifiedInput.value = '0';
            
            updateFiltersText();
        });
    }
    
    // Close filters dropdown (X button)
    var filtersCloseBtn = document.getElementById('filters-close');
    if (filtersCloseBtn) {
        filtersCloseBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            filtersDropdown.classList.remove('active');
            filtersSelector.classList.remove('active');
            document.body.classList.remove('tkd-filter-open');
            
            // CRITICAL: Clear all inline styles that were set by JavaScript
            // This prevents the "second layer" issue where styled elements persist after closing
            if (filtersDropdown) {
                filtersDropdown.style.removeProperty('display');
                filtersDropdown.style.removeProperty('visibility');
                filtersDropdown.style.removeProperty('opacity');
                filtersDropdown.style.removeProperty('left');
                filtersDropdown.style.removeProperty('right');
                filtersDropdown.style.removeProperty('top');
                filtersDropdown.style.removeProperty('bottom');
                filtersDropdown.style.removeProperty('width');
                filtersDropdown.style.removeProperty('height');
                filtersDropdown.style.removeProperty('transform');
                filtersDropdown.style.removeProperty('margin-left');
                filtersDropdown.style.removeProperty('margin-right');
                
                // Clear content styles too
                var filtersContent = filtersDropdown.querySelector('.tkd-filters-content');
                if (filtersContent) {
                    filtersContent.style.removeProperty('display');
                    filtersContent.style.removeProperty('flex-direction');
                    filtersContent.style.removeProperty('grid');
                    filtersContent.style.removeProperty('grid-template-columns');
                    filtersContent.style.removeProperty('visibility');
                    filtersContent.style.removeProperty('opacity');
                }
            }
        });
    }
    
    // Close location dropdown (X button)
    var locationCloseBtn = document.getElementById('location-close');
    if (locationCloseBtn) {
        locationCloseBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            locationDropdown.classList.remove('active');
            locationSelector.classList.remove('active');
            document.body.classList.remove('tkd-filter-open');
        });
    }
    
    // Location selection tracking for Apply button
    var selectedLocationValue = '';
    var selectedLocationText = '';
    
    // Handle location option selection - just select, don't submit yet (for mobile Apply button)
    var locationItems = document.querySelectorAll('.tkd-location-item');
    locationItems.forEach(function(item) {
        item.addEventListener('click', function() {
            // Remove selected class from all items
            locationItems.forEach(function(i) { i.classList.remove('selected'); });
            
            // Add selected class to clicked item
            this.classList.add('selected');
            
            // Store selected values
            selectedLocationValue = this.getAttribute('data-value');
            var nameElement = this.querySelector('.tkd-location-name');
            selectedLocationText = nameElement ? nameElement.textContent.trim() : this.textContent.trim();
            
            // On desktop (no Apply button visible), submit immediately
            var locationActionsEl = document.querySelector('.tkd-location-actions');
            if (locationActionsEl && window.getComputedStyle(locationActionsEl).display === 'none') {
                // Desktop behavior - submit immediately
                locationText.textContent = selectedLocationText;
                locationInput.value = selectedLocationValue;
                locationDropdown.classList.remove('active');
                locationSelector.classList.remove('active');
                var form = document.querySelector('.tkd-search-form');
                if (form) form.submit();
            }
        });
    });
    
    // Location Clear button
    var locationClearBtn = document.getElementById('location-clear');
    if (locationClearBtn) {
        locationClearBtn.addEventListener('click', function() {
            // Clear selection
            locationItems.forEach(function(i) { i.classList.remove('selected'); });
            selectedLocationValue = '';
            selectedLocationText = '';
            
            // Clear input and text
            locationText.textContent = 'Choose location';
            locationInput.value = '';
            
            // Clear user location
            var userLatInput = document.getElementById('user-lat-input');
            var userLngInput = document.getElementById('user-lng-input');
            if (userLatInput) userLatInput.value = '';
            if (userLngInput) userLngInput.value = '';
        });
    }
    
    // Location Apply button
    var locationApplyBtn = document.getElementById('location-apply');
    if (locationApplyBtn) {
        locationApplyBtn.addEventListener('click', function() {
            // Update the location text and input
            if (selectedLocationValue) {
                locationText.textContent = selectedLocationText;
                locationInput.value = selectedLocationValue;
            }
            
            // Close dropdown
            locationDropdown.classList.remove('active');
            locationSelector.classList.remove('active');
            document.body.classList.remove('tkd-filter-open');
            
            // Submit the form
            var form = document.querySelector('.tkd-search-form');
            if (form) {
                form.submit();
            }
        });
    }
    
    // Apply filters
    var applyFiltersBtn = document.querySelector('.tkd-apply-filters');
    if (applyFiltersBtn) {
        applyFiltersBtn.addEventListener('click', function() {
            filtersDropdown.classList.remove('active');
            filtersSelector.classList.remove('active');
            
            // Update all hidden inputs with current filter values
            var verifiedInput = document.getElementById('verified-input');
            var minReviewsInput = document.getElementById('min-reviews-input');
            var distanceInput = document.getElementById('distance-input');
            var serviceTypeInput = document.getElementById('service-type-input');
            var openNowInput = document.getElementById('open-now-input');
            var reviewsRange = document.getElementById('reviews-range');
            var distanceRange = document.getElementById('distance-range');
            var serviceTypeSelect = document.getElementById('service-type');
            var openNowCheckbox = document.getElementById('open-now-filter');
            
            // Update claimed filter
            var verifiedChip = document.querySelector('.tkd-filter-chip[data-filter="claimed"]');
            if (verifiedInput && verifiedChip && verifiedChip.classList.contains('active')) {
                verifiedInput.value = '1';
            } else if (verifiedInput) {
                verifiedInput.value = '0';
            }
            
            // Update min reviews filter
            if (minReviewsInput && reviewsRange) {
                minReviewsInput.value = reviewsRange.value || '0';
            }
            
            // Update distance filter - only if user has explicitly set it (value > 0)
            if (distanceInput && distanceRange) {
                var distanceValue = parseInt(distanceRange.value) || 0;
                if (distanceValue > 0) {
                    distanceInput.value = distanceValue;
                } else {
                    distanceInput.value = '0';
                }
            }
            
            // Update service type filter
            if (serviceTypeInput && serviceTypeSelect) {
                serviceTypeInput.value = serviceTypeSelect.value || '';
            }
            
            // Update open now filter
            // if (openNowInput && openNowCheckbox) {
            //    openNowInput.value = openNowCheckbox.checked ? '1' : '0';
            // }
            
            // Handle nearby filter - get user location if needed
            var nearbyChip = document.querySelector('.tkd-filter-chip[data-filter="nearby"]');
            var userLatInput = document.getElementById('user-lat-input');
            var userLngInput = document.getElementById('user-lng-input');
            
            // Check if distance filter is active (either from nearby chip or manual slider)
            var isDistanceFilterActive = (distanceInput && parseInt(distanceInput.value) > 0);
            var isNearbyActive = (nearbyChip && nearbyChip.classList.contains('active'));
            
            if (isDistanceFilterActive) {
                // Get user location for distance filtering
                if (navigator.geolocation) {
                    // Show loading indicator
                    var applyBtn = document.querySelector('.tkd-apply-filters');
                    if (applyBtn) {
                        var originalText = applyBtn.textContent;
                        applyBtn.textContent = 'Getting location...';
                        applyBtn.disabled = true;
                    }
                    
                    navigator.geolocation.getCurrentPosition(
                        function(position) {
                            // Success - set location and submit
                            if (userLatInput) userLatInput.value = position.coords.latitude;
                            if (userLngInput) userLngInput.value = position.coords.longitude;
                            
                            // Restore button
                            if (applyBtn) {
                                applyBtn.textContent = originalText;
                                applyBtn.disabled = false;
                            }
                            
                            // Submit the form with location
                            var form = document.querySelector('.tkd-search-form');
                            if (form) {
                                form.submit();
                            }
                        },
                        function(error) {
                            // Restore button
                            if (applyBtn) {
                                applyBtn.textContent = originalText;
                                applyBtn.disabled = false;
                            }
                            
                            // Show error message
                            alert('Unable to get your location. Please enable location services or try again.');
                            
                            // Don't submit if we can't get location for distance filtering
                            // User can manually set location or disable distance filter
                            return false;
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 10000,
                            maximumAge: 0
                        }
                    );
                    
                    // Don't submit immediately - wait for geolocation
                    return;
                } else {
                    // Geolocation not supported
                    alert('Geolocation is not supported by your browser. Distance filtering requires location access.');
                    return;
                }
            } else {
                // No distance filter active, submit normally
                var form = document.querySelector('.tkd-search-form');
                if (form) {
                    form.submit();
                }
            }
        });
    }
    
    // Update filters text display
    function updateFiltersText() {
        var activeFilters = [];
        
        var rating = ratingInput.value;
        if (rating > 0) {
            activeFilters.push(rating + '+ stars');
        }
        
        // Claimed filter
        var verifiedChip = document.querySelector('.tkd-filter-chip[data-filter="claimed"]');
        if (verifiedChip && verifiedChip.classList.contains('active')) {
            activeFilters.push('Claimed Only');
        }
        
        // Nearby filter
        var nearbyChip = document.querySelector('.tkd-filter-chip[data-filter="nearby"]');
        if (nearbyChip && nearbyChip.classList.contains('active')) {
            var distanceValue = document.getElementById('distance-value');
            var distance = distanceValue ? distanceValue.textContent : '5';
            activeFilters.push('Nearby (' + distance + 'mi)');
        }
        
        // Min reviews filter
        var reviewsRange = document.getElementById('reviews-range');
        var reviewsValue = document.getElementById('reviews-value');
        if (reviewsRange && reviewsRange.value > 0) {
            var minReviews = reviewsValue ? reviewsValue.textContent : reviewsRange.value;
            activeFilters.push('At least ' + minReviews + ' reviews');
        }
        
        // Distance filter (if set separately from nearby and greater than 0)
        var distanceRange = document.getElementById('distance-range');
        var distanceValue = document.getElementById('distance-value');
        if (distanceRange && parseInt(distanceRange.value) > 0 && (!nearbyChip || !nearbyChip.classList.contains('active'))) {
            var distance = distanceValue ? distanceValue.textContent : distanceRange.value;
            activeFilters.push('Within ' + distance + ' miles');
        }
        
        // Service type filter
        var serviceTypeSelect = document.getElementById('service-type');
        if (serviceTypeSelect && serviceTypeSelect.value) {
            var serviceTypeText = {
                'emergency': 'Emergency Services',
                'residential': 'Residential',
                'commercial': 'Commercial'
            };
            activeFilters.push(serviceTypeText[serviceTypeSelect.value] || serviceTypeSelect.value);
        }
        
        // Open now filter
        var openNowCheckbox = document.getElementById('open-now-filter');
        if (openNowCheckbox && openNowCheckbox.checked) {
            activeFilters.push('Open now');
        }
        
        var sort = sortInput.value;
        if (sort && sort !== 'featured') {
            var sortText = {
                'rating': 'Highest rated',
                'reviews': 'Most reviews',
                'nearest': 'Nearest first'
            };
            activeFilters.push(sortText[sort] || sort);
        }
        
        if (activeFilters.length > 0) {
            filtersText.textContent = activeFilters.join(', ');
        } else {
            filtersText.textContent = 'Add filters';
        }
    }
    
    // Handle range sliders
    var distanceRange = document.getElementById('distance-range');
    var distanceValue = document.getElementById('distance-value');
    var reviewsRange = document.getElementById('reviews-range');
    var reviewsValue = document.getElementById('reviews-value');
    
    if (distanceRange && distanceValue) {
        distanceRange.addEventListener('input', function() {
            var value = this.value;
            distanceValue.textContent = value;
            var distanceInput = document.getElementById('distance-input');
            if (distanceInput) {
                // Only set value if slider is moved from 0 (user explicitly set it)
                if (value > 0) {
                    distanceInput.value = value;
                } else {
                    distanceInput.value = '0';
                }
            }
            // Update filled track visual
            updateSliderFill(this);
        });
    }
    
    if (reviewsRange && reviewsValue) {
        reviewsRange.addEventListener('input', function() {
            reviewsValue.textContent = this.value;
            var minReviewsInput = document.getElementById('min-reviews-input');
            if (minReviewsInput) minReviewsInput.value = this.value;
            // Update filled track visual
            updateSliderFill(this);
        });
    }
    
    // MOBILE: Fill track functionality DISABLED - user wants minimal design without fill overlay
    // Remove any existing fill elements and prevent new ones from being created
    function removeSliderFills() {
        var fills = document.querySelectorAll('.tkd-slider-fill');
        fills.forEach(function(fill) {
            fill.remove();
        });
    }
    
    function createSliderFill(slider) {
        // DISABLED - no fill overlay wanted
        return;
    }
    
    function updateSliderFill(slider) {
        // DISABLED - no fill overlay wanted
        return;
    }
    
    function initializeSliderFills() {
        // DISABLED - no fill overlay wanted
        // Remove any existing fills instead
        removeSliderFills();
    }
    
    // Remove any existing fill elements on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', removeSliderFills);
    } else {
        removeSliderFills();
    }
    
    // Also remove fills when filter modal opens (in case they were created)
    var filtersDropdown = document.querySelector('.tkd-filters-dropdown');
    if (filtersDropdown) {
        var observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                    if (filtersDropdown.classList.contains('active')) {
                        setTimeout(removeSliderFills, 100);
                    }
                }
            });
        });
        observer.observe(filtersDropdown, { attributes: true });
    }
    
    // Handle service type select
    var serviceTypeSelect = document.getElementById('service-type');
    if (serviceTypeSelect) {
        serviceTypeSelect.addEventListener('change', function() {
            var serviceTypeInput = document.getElementById('service-type-input');
            if (serviceTypeInput) serviceTypeInput.value = this.value;
            updateFiltersText();
        });
    }
    
    // Handle open now checkbox - REMOVED DUPLICATE
    // var openNowCheckbox = document.getElementById('open-now-filter');
    // if (openNowCheckbox) {
    //     openNowCheckbox.addEventListener('change', function() {
    //         var openNowInput = document.getElementById('open-now-input');
    //         if (openNowInput) openNowInput.value = this.checked ? '1' : '0';
    //         updateFiltersText();
    //     });
    // }
    
    // Handle sort select
    var sortSelect = document.getElementById('sort-select');
    if (sortSelect && sortInput) {
        sortSelect.addEventListener('change', function() {
            sortInput.value = this.value;
            updateFiltersText();
        });
    }
    
    // Initialize filter states based on current values
    if (ratingInput.value > 0) {
        var activeRatingBtn = document.querySelector('[data-rating="' + ratingInput.value + '"]');
        if (activeRatingBtn) activeRatingBtn.classList.add('active');
        
        var activeRatingChip = document.querySelector('[data-filter="rating"][data-value="' + ratingInput.value + '"]');
        if (activeRatingChip) activeRatingChip.classList.add('active');
    } else {
        var anyRatingBtn = document.querySelector('[data-rating="0"]');
        if (anyRatingBtn) anyRatingBtn.classList.add('active');
    }
    
    // Initialize range sliders from URL parameters
    var urlParams = new URLSearchParams(window.location.search);
    var currentDistance = urlParams.get('distance') || '0';
    var currentMinReviews = urlParams.get('min_reviews') || '0';
    
    if (distanceRange && distanceValue) {
        distanceRange.value = currentDistance;
        distanceValue.textContent = currentDistance;
        // Only show distance if it's actually set (greater than 0)
        if (currentDistance == '0') {
            distanceValue.textContent = '0';
        }
    }
    
    if (reviewsRange && reviewsValue) {
        reviewsRange.value = currentMinReviews;
        reviewsValue.textContent = currentMinReviews;
    }
    
    // Initialize sort select
    if (sortSelect) {
        var currentSort = urlParams.get('sort') || sortInput.value || 'featured';
        sortSelect.value = currentSort;
    }
    
    updateFiltersText();
    
    // Initialize nearby chip state on page load if distance filter is active
    var urlParams = new URLSearchParams(window.location.search);
    var distanceParam = urlParams.get('distance');
    var userLatParam = urlParams.get('user_lat');
    var userLngParam = urlParams.get('user_lng');
    
    if (distanceParam && parseInt(distanceParam) > 0 && (userLatParam || userLngParam)) {
        var nearbyChip = document.querySelector('.tkd-filter-chip[data-filter="nearby"]');
        if (nearbyChip) {
            nearbyChip.classList.add('active');
        }
    }
    
    // Handle active filter chip removal
    document.querySelectorAll('.tkd-remove-filter-chip').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            var param = this.getAttribute('data-param');
            var alsoRemove = this.getAttribute('data-also-remove');
            var filterType = this.getAttribute('data-filter-type');
            
            // If removing distance filter, also deactivate nearby chip
            if (filterType === 'distance') {
                var nearbyChip = document.querySelector('.tkd-filter-chip[data-filter="nearby"]');
                if (nearbyChip) {
                    nearbyChip.classList.remove('active');
                }
            }
            
            // Build URL without the removed filter
            var url = new URL(window.location);
            url.searchParams.delete(param);
            
            // Also remove related params if specified
            if (alsoRemove) {
                var alsoRemoveParams = alsoRemove.split(',');
                alsoRemoveParams.forEach(function(p) {
                    url.searchParams.delete(p.trim());
                });
            }
            
            // Remove page param to go back to page 1
            url.searchParams.delete('page');
            
            // Redirect to updated URL
            window.location.href = url.toString();
        });
    });
    
    // Handle clear all filters button
    var clearAllFiltersBtn = document.querySelector('.tkd-clear-all-filters');
    if (clearAllFiltersBtn) {
        clearAllFiltersBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            // Deactivate nearby chip if active
            var nearbyChip = document.querySelector('.tkd-filter-chip[data-filter="nearby"]');
            if (nearbyChip) {
                nearbyChip.classList.remove('active');
            }
            
            // Redirect to base URL without any filter params
            var url = new URL(window.location);
            var paramsToRemove = ['rating', 'verified', 'min_reviews', 'distance', 'service_type', 'open_now', 'sort', 'user_lat', 'user_lng', 'search', 'location', 'page'];
            paramsToRemove.forEach(function(param) {
                url.searchParams.delete(param);
            });
            
            window.location.href = url.toString();
        });
    }

    // Handle reset search button
    var resetSearchBtn = document.getElementById('reset-search');
    if (resetSearchBtn) {
        resetSearchBtn.addEventListener('click', function() {
            // Clear all form inputs
            var form = document.querySelector('.tkd-search-form');
            if (form) {
                // Clear search input
                var searchInput = form.querySelector('#search');
                if (searchInput) searchInput.value = '';
                
                // Reset location
                if (locationText) locationText.textContent = 'Choose location';
                if (locationInput) locationInput.value = '';
                
                // Reset filters
                if (ratingInput) ratingInput.value = '';
                if (sortInput) sortInput.value = 'featured';
                
                // Clear all active states
                document.querySelectorAll('.tkd-filter-chip.active').forEach(function(chip) {
                    chip.classList.remove('active');
                });
                document.querySelectorAll('.tkd-rating-btn.active').forEach(function(btn) {
                    btn.classList.remove('active');
                });
                
                // Reset any rating button to "Any Rating"
                var anyRatingBtn = document.querySelector('[data-rating="0"]');
                if (anyRatingBtn) anyRatingBtn.classList.add('active');
                
                // Reset sort radio buttons
                document.querySelectorAll('input[name="sort_filter"]').forEach(function(radio) {
                    radio.checked = radio.value === 'featured';
                });
                
                // Update filters text
                updateFiltersText();
                
                // Submit the form to reset search results
                window.location.href = window.location.pathname;
            }
        });
    }

    // Handle filter tabs
    var filterTabs = document.querySelectorAll('.tkd-filter-tab');
    var filterContents = document.querySelectorAll('.tkd-filter-content');
    
    filterTabs.forEach(function(tab) {
        tab.addEventListener('click', function(e) {
            e.preventDefault(); // Prevent form submission
            e.stopPropagation(); // Stop event bubbling
            
            var filter = this.getAttribute('data-filter');
            
            // Update active tab
            filterTabs.forEach(function(t) { t.classList.remove('active'); });
            this.classList.add('active');
            
            // Update active content
            filterContents.forEach(function(content) {
                content.classList.remove('active');
                if (content.getAttribute('data-content') === filter) {
                    content.classList.add('active');
                }
            });
        });
    });
    
    // PHASE 1: Function to render business cards with optional filtering (define BEFORE event listener)
    var renderChunkTimeout; // Variable to track render timeout
    var isRendering = false; // Flag to prevent concurrent renders
    var pendingRender = null; // Store pending render request
    
    function renderBusinessCards(applyOpenFilter) {
        // If already rendering, queue this request
        if (isRendering) {
            pendingRender = applyOpenFilter;
            return;
        }
        
        var grid = document.querySelector('.tkd-listings-grid');
        if (!grid) return;
        
        // Set rendering flag
        isRendering = true;
        
        // Show loading indicator
        var loadingOverlay = document.createElement('div');
        loadingOverlay.className = 'tkd-filter-loading';
        loadingOverlay.innerHTML = '<div class="tkd-spinner"></div><div>Filtering businesses...</div>';
        loadingOverlay.style.cssText = 'position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; flex-direction: column; align-items: center; justify-content: center; z-index: 9999; color: white; gap: 16px;';
        var spinnerStyle = document.createElement('style');
        spinnerStyle.textContent = '.tkd-spinner { border: 4px solid rgba(255,255,255,0.3); border-top-color: white; border-radius: 50%; width: 40px; height: 40px; animation: tkd-spin 0.8s linear infinite; } @keyframes tkd-spin { to { transform: rotate(360deg); } }';
        document.head.appendChild(spinnerStyle);
        document.body.appendChild(loadingOverlay);
        
        // Cancel any pending render
        if (renderChunkTimeout) {
            clearTimeout(renderChunkTimeout);
            renderChunkTimeout = null;
        }
        
        // Small delay to allow UI to update with loading indicator
        setTimeout(function() {
            // Check if turnkeydirBusinessLocations exists and has data before clearing
            if (!turnkeydirBusinessLocations || !Array.isArray(turnkeydirBusinessLocations) || turnkeydirBusinessLocations.length === 0) {
                // Remove loading overlay
                if (loadingOverlay && loadingOverlay.parentNode) {
                    loadingOverlay.parentNode.removeChild(loadingOverlay);
                }
                console.warn('TURNKEYDIR: turnkeydirBusinessLocations not available for filtering, keeping existing cards');
                isRendering = false;
                return;
            }
            
            // Check if createCardHTML function exists
            if (typeof createCardHTML !== 'function') {
                // Remove loading overlay
                if (loadingOverlay && loadingOverlay.parentNode) {
                    loadingOverlay.parentNode.removeChild(loadingOverlay);
                }
                console.warn('TURNKEYDIR: createCardHTML function not available for filtering, keeping existing cards');
                isRendering = false;
                return;
            }
            
            // Store existing cards count for safety
            var existingCardsCount = grid.children.length;
            
            // Clear existing cards
            grid.innerHTML = '';
            
            // Get businesses to render
            var businessesToRender = [...turnkeydirBusinessLocations]; // Clone array
            
            // Apply sorting (same as initial load)
            businessesToRender.sort(function(a, b) {
                const hasMapillaryA = a.mapillary_image_url ? 1 : 0;
                const hasMapillaryB = b.mapillary_image_url ? 1 : 0;
                if (hasMapillaryA !== hasMapillaryB) {
                    return hasMapillaryB - hasMapillaryA;
                }
                const hasImageA = (a.image_url || a.photo) ? 1 : 0;
                const hasImageB = (b.image_url || b.photo) ? 1 : 0;
                if (hasImageA !== hasImageB) {
                    return hasImageB - hasImageA;
                }
                const ratingA = parseFloat(a.rating) || 0;
                const ratingB = parseFloat(b.rating) || 0;
                if (ratingA !== ratingB) {
                    return ratingB - ratingA;
                }
                const reviewsA = parseInt(a.reviews) || 0;
                const reviewsB = parseInt(b.reviews) || 0;
                return reviewsB - reviewsA;
            });
            
            // Apply Open Now filter if requested
            if (applyOpenFilter) {
                businessesToRender = filterBusinessesByOpenStatus(businessesToRender, true);
            }
            
            // Update results count immediately
            var resultsCount = document.querySelector('.tkd-results-count');
            if (resultsCount) {
                resultsCount.textContent = businessesToRender.length + ' businesses found';
            }
            
            // If no businesses to render, show message and exit early
            if (businessesToRender.length === 0) {
                // Remove loading overlay
                if (loadingOverlay && loadingOverlay.parentNode) {
                    loadingOverlay.parentNode.removeChild(loadingOverlay);
                }
                
                // Show "no results" message
                var noResultsMsg = document.createElement('div');
                noResultsMsg.className = 'tkd-no-results';
                noResultsMsg.style.cssText = 'text-align: center; padding: 60px 20px; color: #666; font-size: 18px;';
                noResultsMsg.innerHTML = '<i class="fas fa-clock" style="font-size: 48px; color: #ccc; margin-bottom: 16px; display: block;"></i><strong>No open businesses found</strong><p style="margin-top: 8px; font-size: 14px;">Try checking back during business hours (typically 9 AM - 5 PM)</p>';
                grid.appendChild(noResultsMsg);
                
                // Clear rendering flag
                isRendering = false;
                
                // Check for pending render
                if (pendingRender !== null) {
                    var nextRender = pendingRender;
                    pendingRender = null;
                    renderBusinessCards(nextRender);
                }
                
                return; // Exit early
            }
            
            // Render cards in chunks to prevent freezing
            var chunkSize = 15; // Render 15 at a time
            var index = 0;
            
            function renderChunk() {
                var chunk = businessesToRender.slice(index, index + chunkSize);
                
                chunk.forEach(function(business) {
                    if (!business || !business.id || !business.name) return;
                    
                    var card = document.createElement('div');
                    card.className = 'tkd-listing-card glass-card-wrapper';
                    card.setAttribute('data-id', business.id);
                    // PHASE 3: Store business data on card for comparison
                    card.setAttribute('data-business-data', JSON.stringify(business));
                    card.style.cssText = 'min-height: 420px; box-shadow: none !important;';
                    
                    var cardHTML = createCardHTML(business);
                    if (cardHTML.trim()) {
                        card.innerHTML = cardHTML;
                        grid.appendChild(card);
                    }
                });
                
                index += chunkSize;
                
                if (index < businessesToRender.length) {
                    // Schedule next chunk with a small delay to let UI breathe
                    renderChunkTimeout = setTimeout(renderChunk, 10);
                } else {
                    // Finished rendering
                    renderChunkTimeout = null;
                    
                    // Remove loading overlay
                    if (loadingOverlay && loadingOverlay.parentNode) {
                        loadingOverlay.parentNode.removeChild(loadingOverlay);
                    }
                    
                    // PHASE 2: Initialize favorites and pills after cards are rendered
                    if (typeof addFavoriteButtons === 'function') {
                        addFavoriteButtons();
                    }
                    if (typeof createFilterPills === 'function') {
                        createFilterPills();
                    }
                    
                    // PHASE 3: Initialize compare checkboxes and toolbar
                    if (typeof initializeCompareCheckboxes === 'function') {
                        initializeCompareCheckboxes();
                    }
                    
                    // PHASE 3: Initialize phase 3 features
                    if (typeof initializePhase3 === 'function') {
                        initializePhase3();
                    }
                    
                    // Force layout
                    setTimeout(enforceGridLayout, 100);
                    
                    // Clear rendering flag
                    isRendering = false;
                    
                    // Check for pending render
                    if (pendingRender !== null) {
                        var nextRender = pendingRender;
                        pendingRender = null;
                        renderBusinessCards(nextRender);
                    }
                }
            }
            
            // Start rendering first chunk
            renderChunk();
        }, 50); // 50ms delay for UI update
    }
    
    // PHASE 1: Handle "Open Now" checkbox - Server-side filtering approach
    // Instead of client-side filtering (which crashes with large datasets),
    // we trigger a page reload with the filter parameter
    var openNowCheckbox = document.getElementById('open-now-filter');
    
    if (openNowCheckbox) {
        openNowCheckbox.addEventListener('change', function() {
            // Update filter text immediately for instant feedback
            updateFiltersText();
            
            // Instead of client-side filtering, reload page with server-side filter
            var url = new URL(window.location.href);
            
            if (this.checked) {
                url.searchParams.set('open_now', '1');
            } else {
                url.searchParams.delete('open_now');
            }
            
            // Reset to page 1 when filter changes
            url.searchParams.delete('page');
            
            
            // Reload the page with new parameters
            window.location.href = url.toString();
        });
    }
    
    // Search locations functionality
    var locationSearchInput = document.getElementById('location-search-input');
    if (locationSearchInput) {
        locationSearchInput.addEventListener('input', function() {
            var query = this.value.toLowerCase();
            
            // Filter location items across all tabs
            locationItems.forEach(function(item) {
                var text = item.textContent.toLowerCase();
                if (text.includes(query)) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    }
    
    // Geolocation "Near Me" functionality
    if (nearMeBtn) {
        nearMeBtn.addEventListener('click', function() {
            if (!navigator.geolocation) {
                alert('Geolocation is not supported by this browser.');
                return;
            }
            
            // Add loading state
            var originalContent = this.innerHTML;
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i><div class="tkd-near-me-content"><span>Getting location...</span><small>Please wait</small></div>';
            this.style.pointerEvents = 'none';
            
            var self = this;
            
            navigator.geolocation.getCurrentPosition(
                function(position) {
                    var lat = position.coords.latitude;
                    var lng = position.coords.longitude;
                    
                    // Use reverse geocoding to get location name
                    reverseGeocode(lat, lng, function(locationName) {
                        locationText.textContent = locationName || 'Near me';
                        locationInput.value = locationName || 'near_me_' + lat + ',' + lng;
                        locationDropdown.classList.remove('active');
                        locationSelector.classList.remove('active');
                        
                        // Restore button
                        self.innerHTML = originalContent;
                        self.style.pointerEvents = 'auto';
                        
                        // Submit the form to trigger search
                        var form = document.querySelector('.tkd-search-form');
                        if (form) {
                            form.submit();
                        }
                    });
                },
                function(error) {
                    alert('Unable to get your location. Please select manually.');
                    
                    // Restore button
                    self.innerHTML = originalContent;
                    self.style.pointerEvents = 'auto';
                }
            );
        });
    }
    
    // Simple reverse geocoding using Nominatim (OpenStreetMap)
    function reverseGeocode(lat, lng, callback) {
        var url = 'https://nominatim.openstreetmap.org/reverse?lat=' + lat + '&lon=' + lng + '&format=json&addressdetails=1';
        
        fetch(url)
            .then(function(response) {
                return response.json();
            })
            .then(function(data) {
                if (data && data.address) {
                    var city = data.address.city || data.address.town || data.address.village;
                    var state = data.address.state;
                    var country = data.address.country;
                    
                    var locationName = '';
                    if (city) locationName += city;
                    if (state) locationName += (locationName ? ', ' : '') + state;
                    if (country) locationName += (locationName ? ', ' : '') + country;
                    
                    callback(locationName || 'Near me');
                } else {
                    callback('Near me');
                }
            })
            .catch(function(error) {
                // Geocoding error
                callback('Near me');
            });
    }
    
    // Handle map toggle
    var toggleBtn = document.getElementById('toggle-map');
    var splitView = document.getElementById('split-view');
    
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            splitView.classList.toggle('show-map');
            
            if (splitView.classList.contains('show-map')) {
                toggleBtn.querySelector('.tkd-toggle-text').textContent = 'Hide Map';
                toggleBtn.classList.add('active');
                
                // Initialize map when shown
                setTimeout(function() {
                    initializeOpenStreetMap();
                    if (map) {
                        map.invalidateSize(); // Fix map display
                    }
                }, 100);
            } else {
                toggleBtn.querySelector('.tkd-toggle-text').textContent = 'Show Map';
                toggleBtn.classList.remove('active');
            }
        });
    }
    
    // Handle slider updates
    var distanceSlider = document.getElementById('distance-slider');
    var distanceValue = document.getElementById('distance-value');
    if (distanceSlider && distanceValue) {
        distanceSlider.addEventListener('input', function() {
            distanceValue.textContent = this.value;
        });
    }
    
    var reviewsSlider = document.getElementById('reviews-slider');
    var reviewsValue = document.getElementById('reviews-value');
    if (reviewsSlider && reviewsValue) {
        reviewsSlider.addEventListener('input', function() {
            reviewsValue.textContent = this.value;
        });
    }
    
    // Initialize map immediately for Zillow layout (defer slightly for faster page load)
    // Wait for Leaflet to be available before initializing
    var leafletRetries = 0;
    var MAX_LEAFLET_RETRIES = 50;
    function waitForLeafletAndInit() {
        if (typeof L !== 'undefined') {
            initializeOpenStreetMap();
        } else if (leafletRetries < MAX_LEAFLET_RETRIES) {
            leafletRetries++;
            setTimeout(waitForLeafletAndInit, 100);
        }
    }
    
    setTimeout(waitForLeafletAndInit, 100);
    
    // V43: Force Street View badge text to white
    function forceStreetViewBadgeStyles() {
        document.querySelectorAll('.tkd-mapillary-badge').forEach(function(badge) {
            badge.style.setProperty('color', 'white', 'important');
            badge.style.setProperty('-webkit-text-fill-color', 'white', 'important');
            badge.style.setProperty('background', 'rgba(0,0,0,0.85)', 'important');
            badge.style.setProperty('background-color', 'rgba(0,0,0,0.85)', 'important');
            // Force all children
            badge.querySelectorAll('*').forEach(function(child) {
                child.style.setProperty('color', 'white', 'important');
                child.style.setProperty('-webkit-text-fill-color', 'white', 'important');
            });
        });
    }
    
    // V50: Force accent colors on card elements - uses multiple selectors for bulletproof matching
    function forceCardAccentColors() {
        var accentColor = turnkeydirColors.accentColor;
        var textColorLight = 'rgba(' + turnkeydirColors.textR + ', ' + turnkeydirColors.textG + ', ' + turnkeydirColors.textB + ', 0.3)';
        
        // Hours info - full element and children
        document.querySelectorAll('.tkd-hours-info-inline').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
            el.querySelectorAll('i, span').forEach(function(child) {
                child.style.setProperty('color', accentColor, 'important');
                child.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
            });
        });
        
        // Phone link
        document.querySelectorAll('.tkd-phone-link-inline').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
        });
        
        // V47: Location icons - use direct icon class selectors for bulletproof matching
        document.querySelectorAll('.tkd-card-body .fa-map-marker-alt, .glass-card-content .fa-map-marker-alt, .tkd-location-info i').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
        });
        
        // V47: Phone icons
        document.querySelectorAll('.tkd-card-body .fa-phone, .glass-card-content .fa-phone, .tkd-contact-info i').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
        });
        
        // V47: Clock icons (hours)
        document.querySelectorAll('.tkd-card-body .fa-clock, .glass-card-content .fa-clock').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
        });
        
        // V50: Star icons - FILLED stars use accent color
        document.querySelectorAll('.tkd-stars i.filled, .tkd-stars .fa-star.filled, .tkd-stars .fa-star-half-alt.filled').forEach(function(el) {
            el.style.setProperty('color', accentColor, 'important');
            el.style.setProperty('-webkit-text-fill-color', accentColor, 'important');
        });
        
        // V50: Star icons - EMPTY stars use light gray
        document.querySelectorAll('.tkd-stars i.far, .tkd-stars .far.fa-star').forEach(function(el) {
            el.style.setProperty('color', textColorLight, 'important');
            el.style.setProperty('-webkit-text-fill-color', textColorLight, 'important');
        });
        
        // V50: Card header layout fix - ensure it's block not flex
        document.querySelectorAll('.tkd-card-header').forEach(function(el) {
            el.style.setProperty('display', 'block', 'important');
            el.style.setProperty('width', '100%', 'important');
        });
        
        // V50: Business name layout fix - ensure it's block not flex
        document.querySelectorAll('.tkd-business-name').forEach(function(el) {
            el.style.setProperty('display', 'block', 'important');
            el.style.setProperty('width', '100%', 'important');
        });
        
        // Description styling
        document.querySelectorAll('.tkd-business-description').forEach(function(el) {
            el.style.setProperty('font-size', '13px', 'important');
            el.style.setProperty('font-weight', '300', 'important');
            el.style.setProperty('line-height', '1.5', 'important');
        });
    }
    
    // PHASE 2: Initialize features after page load
    setTimeout(function() {
        if (typeof addFavoriteButtons === 'function') {
            addFavoriteButtons();
        }
        if (typeof createFilterPills === 'function') {
            createFilterPills();
        }
        // V43: Force Street View badge styles
        forceStreetViewBadgeStyles();
        // V46: Force accent colors on card elements
        forceCardAccentColors();
        
        // PHASE 3: Initialize compare checkboxes and toolbar
        if (typeof initializeCompareCheckboxes === 'function') {
            initializeCompareCheckboxes();
        }
        if (typeof initializePhase3 === 'function') {
            initializePhase3();
        }
        
        // Watch for dynamically added cards - with safety limits
        const grid = document.querySelector('.tkd-listings-grid');
        if (grid) {
            let observerProcessing = false;
            let observerCount = 0;
            const MAX_OBSERVER_ITERATIONS = 5;
            
            const observer = new MutationObserver(function(mutations) {
                // Safety check to prevent infinite loops
                if (observerProcessing || observerCount >= MAX_OBSERVER_ITERATIONS) {
                    return;
                }
                
                observerProcessing = true;
                observerCount++;
                
                try {
                    // Only process if there are actual new nodes
                    let hasNewNodes = false;
                    mutations.forEach(function(mutation) {
                        if (mutation.addedNodes.length > 0) {
                            hasNewNodes = true;
                        }
                    });
                    
                    if (hasNewNodes) {
                        if (typeof addFavoriteButtons === 'function') {
                            addFavoriteButtons();
                        }
                        if (typeof initializeCompareCheckboxes === 'function') {
                            initializeCompareCheckboxes();
                        }
                        // V43: Re-apply Street View badge styles
                        if (typeof forceStreetViewBadgeStyles === 'function') {
                            forceStreetViewBadgeStyles();
                        }
                        // V46: Re-apply accent colors
                        if (typeof forceCardAccentColors === 'function') {
                            forceCardAccentColors();
                        }
                    }
                } catch (e) {
                    console.error('TURNKEYDIR: Error in MutationObserver', e);
                } finally {
                    observerProcessing = false;
                    // Reset counter after a delay
                    setTimeout(function() {
                        observerCount = 0;
                    }, 1000);
                }
            });
            
            try {
                observer.observe(grid, { 
                    childList: true, 
                    subtree: false, // Changed to false to prevent deep scanning
                    attributes: false,
                    characterData: false
                });
            } catch (e) {
                console.error('TURNKEYDIR: Error setting up MutationObserver', e);
            }
        }
        
        // V43+V46: Keep enforcing styles periodically - with safety check
        let styleIntervalCount = 0;
        const MAX_STYLE_INTERVALS = 50; // Stop after 50 iterations (100 seconds)
        const styleInterval = setInterval(function() {
            if (styleIntervalCount >= MAX_STYLE_INTERVALS) {
                clearInterval(styleInterval);
                return;
            }
            styleIntervalCount++;
            
            try {
                if (typeof forceStreetViewBadgeStyles === 'function') {
                    forceStreetViewBadgeStyles();
                }
                if (typeof forceCardAccentColors === 'function') {
                    forceCardAccentColors();
                }
            } catch (e) {
                console.error('TURNKEYDIR: Error in style interval', e);
                clearInterval(styleInterval);
            }
        }, 2000);
    }, 1000);
});

} catch (e) {
    // Critical error - silently fail
}
})();