/**
 * TurnKey Directories - Search Page Enhancements
 * PHASE 2, 3, 4 Features
 * 
 * Features:
 * - Favorites (localStorage)
 * - Filter Quick Apply Pills
 * - Quick Compare
 * - Multi-Select Actions
 * - Quick Preview on Hover
 * - Social Proof Badges
 */

(function($) {
    'use strict';

    // ============================================
    // PHASE 2: Favorites Management (localStorage)
    // ============================================
    
    const FAVORITES_STORAGE_KEY = 'turnkeydir_favorites';
    
    /**
     * Get all favorite business IDs from localStorage
     */
    function getFavorites() {
        try {
            const favorites = localStorage.getItem(FAVORITES_STORAGE_KEY);
            return favorites ? JSON.parse(favorites) : [];
        } catch (e) {
            return [];
        }
    }
    
    /**
     * Save favorites to localStorage
     */
    function saveFavorites(favorites) {
        try {
            localStorage.setItem(FAVORITES_STORAGE_KEY, JSON.stringify(favorites));
            return true;
        } catch (e) {
            return false;
        }
    }
    
    /**
     * Check if business is favorited
     */
    function isFavorited(businessId) {
        const favorites = getFavorites();
        return favorites.includes(parseInt(businessId));
    }
    
    /**
     * Toggle favorite status
     */
    function toggleFavorite(businessId) {
        const favorites = getFavorites();
        const id = parseInt(businessId);
        const index = favorites.indexOf(id);
        
        if (index > -1) {
            favorites.splice(index, 1);
        } else {
            favorites.push(id);
        }
        
        saveFavorites(favorites);
        return !isFavorited(businessId);
    }
    
    /**
     * Add favorite heart icon to business cards
     */
    function addFavoriteButtons() {
        // Safety limit - don't process more than 200 cards at once to prevent freezing
        const allCards = document.querySelectorAll('.tkd-listing-card, .glass-card-wrapper');
        const maxCards = 200;
        const cardsToProcess = allCards.length > maxCards ? Array.from(allCards).slice(0, maxCards) : allCards;
        
        // Add heart icon to business cards (with limit)
        cardsToProcess.forEach(function(card) {
            const businessId = card.getAttribute('data-id');
            if (!businessId) return;
            
            // Skip if already processed (prevents infinite loop)
            if (card.hasAttribute('data-favorites-processed')) return;
            card.setAttribute('data-favorites-processed', 'true');
            
            // Find existing heart button or create new one
            let heartBtn = card.querySelector('.tkd-favorite-btn');
            
            if (!heartBtn) {
                // Create heart button
                heartBtn = document.createElement('button');
                heartBtn.className = 'tkd-favorite-btn';
                heartBtn.setAttribute('data-business-id', businessId);
                heartBtn.setAttribute('aria-label', 'Add to favorites');
                heartBtn.innerHTML = '<i class="fas fa-heart"></i>';
                
                // Find card image container to append to
                const cardImage = card.querySelector('.tkd-card-image');
                if (cardImage) {
                    cardImage.style.position = 'relative';
                    cardImage.appendChild(heartBtn);
                } else {
                    // Fallback: append to card itself
                    card.style.position = 'relative';
                    card.appendChild(heartBtn);
                }
                
                // Add click handler (only once, when button is created)
                heartBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const id = this.getAttribute('data-business-id');
                    const isNowFavorited = toggleFavorite(id);
                    
                    if (isNowFavorited) {
                        this.classList.add('active');
                        showFavoriteNotification('Added to favorites');
                    } else {
                        this.classList.remove('active');
                        showFavoriteNotification('Removed from favorites');
                    }
                });
            }
            
            // Update initial state from localStorage
            if (isFavorited(businessId)) {
                heartBtn.classList.add('active');
            } else {
                heartBtn.classList.remove('active');
            }
        });
    }
    
    /**
     * Show favorite notification
     */
    function showFavoriteNotification(message) {
        // Remove existing notification
        const existing = document.querySelector('.tkd-favorite-notification');
        if (existing) {
            existing.remove();
        }
        
        // Create notification
        const notification = document.createElement('div');
        notification.className = 'tkd-favorite-notification';
        notification.textContent = message;
        document.body.appendChild(notification);
        
        // Show notification
        setTimeout(function() {
            notification.classList.add('show');
        }, 10);
        
        // Hide after 2 seconds
        setTimeout(function() {
            notification.classList.remove('show');
            setTimeout(function() {
                notification.remove();
            }, 300);
        }, 2000);
    }
    
    // ============================================
    // PHASE 2: Filter Quick Apply Pills
    // ============================================
    
    /**
     * Create filter pills above results
     */
    function createFilterPills() {
        const resultsPanel = document.querySelector('.tkd-results-panel, .tkd-listings-section');
        if (!resultsPanel) return;
        
        // Check if pills container exists
        let pillsContainer = document.querySelector('.tkd-filter-pills');
        const hasProperButtons = pillsContainer && pillsContainer.querySelector('.tkd-filter-pill');
        
        // If container exists but has no buttons (just text), convert it
        if (pillsContainer && !hasProperButtons) {
            // Get the text content
            const textContent = pillsContainer.textContent.trim();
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
        
        // Get current filter values
        const urlParams = new URLSearchParams(window.location.search);
        const rating = urlParams.get('rating') || '0';
        const openNow = urlParams.get('open_now') || '0';
        const sort = urlParams.get('sort') || 'featured';
        
        // Define available pills
        const pills = [
            {
                label: 'Top Rated (4.5+)',
                filter: 'rating',
                value: '4.5',
                active: parseFloat(rating) >= 4.5
            },
            {
                label: 'Open Now',
                filter: 'open_now',
                value: '1',
                active: openNow === '1'
            },
            {
                label: 'Highest Rated',
                filter: 'sort',
                value: 'rating',
                active: sort === 'rating'
            },
            {
                label: 'Most Reviews',
                filter: 'sort',
                value: 'reviews',
                active: sort === 'reviews'
            }
        ];
        
        // Create pill buttons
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
                applyFilterPill(pill.filter, pill.value, pill.active);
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
    
    /**
     * Apply filter from pill
     */
    function applyFilterPill(filterName, filterValue, isActive) {
        const url = new URL(window.location);
        
        if (isActive) {
            // Remove filter
            url.searchParams.delete(filterName);
        } else {
            // Add/update filter
            url.searchParams.set(filterName, filterValue);
        }
        
        // Reset to page 1
        url.searchParams.delete('page');
        
        // Navigate to new URL
        window.location.href = url.toString();
    }
    
    // ============================================
    // Initialize on DOM ready
    // ============================================
    
    $(document).ready(function() {
        // PHASE 2: Initialize favorites
        addFavoriteButtons();
        
        // Re-add favorites when cards are dynamically loaded
        // Use debounce and flag to prevent infinite loops from DOM modifications
        let isProcessingFavorites = false;
        let favoriteDebounceTimer = null;
        let observerDisconnected = false;
        let processingCount = 0;
        const MAX_PROCESSING_COUNT = 10; // Safety limit to prevent infinite loops
        
        const observer = new MutationObserver(function(mutations) {
            // Skip if we're already processing or disconnected (prevents infinite loop)
            if (isProcessingFavorites || observerDisconnected) return;
            
            // Safety check - prevent infinite loops
            if (processingCount >= MAX_PROCESSING_COUNT) {
                console.warn('TURNKEYDIR: MutationObserver processing limit reached, disconnecting to prevent freeze');
                observer.disconnect();
                return;
            }
            
            // Temporarily disconnect observer to prevent loops
            observerDisconnected = true;
            processingCount++;
            
            // Check if any added nodes are actual business cards (not our modifications)
            let hasNewCards = false;
            try {
                mutations.forEach(function(mutation) {
                    mutation.addedNodes.forEach(function(node) {
                        if (node.nodeType === 1 && 
                            (node.classList && 
                             (node.classList.contains('tkd-listing-card') || 
                              node.classList.contains('glass-card-wrapper')))) {
                            hasNewCards = true;
                        }
                    });
                });
            } catch (e) {
                console.error('TURNKEYDIR: Error processing mutations', e);
                observerDisconnected = false;
                processingCount = 0;
                return;
            }
            
            if (hasNewCards) {
                // Debounce to batch multiple card additions
                clearTimeout(favoriteDebounceTimer);
                favoriteDebounceTimer = setTimeout(function() {
                    try {
                        isProcessingFavorites = true;
                        addFavoriteButtons();
                        isProcessingFavorites = false;
                        processingCount = 0; // Reset counter on success
                    } catch (e) {
                        console.error('TURNKEYDIR: Error adding favorite buttons', e);
                        isProcessingFavorites = false;
                        processingCount = 0;
                    } finally {
                        // Reconnect observer after processing
                        observerDisconnected = false;
                    }
                }, 1000); // Increased debounce time to prevent rapid firing
            } else {
                // Reconnect immediately if no new cards
                observerDisconnected = false;
                processingCount = 0;
            }
        });
        
        const grid = document.querySelector('.tkd-listings-grid, .tkd-search-results-grid, .tkd-businesses-grid');
        if (grid) {
            try {
                observer.observe(grid, { 
                    childList: true, 
                    subtree: false, // subtree: false to avoid deep mutations
                    attributes: false, // Don't observe attribute changes
                    characterData: false // Don't observe text changes
                });
            } catch (e) {
                console.error('TURNKEYDIR: Error setting up MutationObserver', e);
            }
        }
        
        // PHASE 2: Create filter pills
        createFilterPills();
    });
    
    // Also run after a delay to catch dynamically loaded content
    // Use requestIdleCallback if available for better performance
    if ('requestIdleCallback' in window) {
        requestIdleCallback(function() {
            try {
                addFavoriteButtons();
                createFilterPills();
            } catch (e) {
                console.error('TURNKEYDIR: Error in idle callback', e);
            }
        }, { timeout: 2000 });
    } else {
        setTimeout(function() {
            try {
                addFavoriteButtons();
                createFilterPills();
            } catch (e) {
                console.error('TURNKEYDIR: Error in timeout callback', e);
            }
        }, 1000);
    }
    
})(jQuery);

