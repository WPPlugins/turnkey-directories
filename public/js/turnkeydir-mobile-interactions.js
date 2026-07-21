/**
 * TURNKEYDIR Mobile Interactions
 * Enhanced mobile functionality for touch devices
 * Phase 6: Mobile & UI Enhancement
 */

class TURNKEYDIRMobileEnhancements {
    constructor() {
        this.isTouch = 'ontouchstart' in window;
        this.isMobile = window.innerWidth <= 768;
        this.isTablet = window.innerWidth <= 1024 && window.innerWidth > 768;
        this.touchStartX = 0;
        this.touchStartY = 0;
        this.swipeThreshold = 50;
        this.quickViewCache = new Map();
        this.performanceOptimizations = {
            lazyLoadImages: true,
            debounceScroll: true,
            optimizeAnimations: true,
            reduceMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches
        };
        
        this.init();
    }
    
    init() {
        if (!this.isMobile && !this.isTablet) return;
        
        this.setupPerformanceOptimizations();
        // (The floating mobile filter FAB was removed for good — the browse
        // pages have their own in-page search & filter cards.)
        this.setupInfiniteScroll();
        this.setupQuickViewModals();
        this.setupSwipeGestures();
        this.setupTouchOptimizations();
        this.setupNativeIntegration();
        this.setupLazyLoading();
        this.bindEvents();
        
        // Update on resize
        window.addEventListener('resize', () => {
            this.isMobile = window.innerWidth <= 768;
            this.isTablet = window.innerWidth <= 1024 && window.innerWidth > 768;
            this.updateMobileState();
        });
    }
    
    /**
     * Setup performance optimizations for mobile and tablet
     */
    setupPerformanceOptimizations() {
        // Optimize scroll performance
        if (this.performanceOptimizations.debounceScroll) {
            this.setupScrollOptimization();
        }
        
        // Optimize animations for reduced motion
        if (this.performanceOptimizations.reduceMotion) {
            this.setupReducedMotion();
        }
        
        // Optimize images for mobile
        if (this.performanceOptimizations.lazyLoadImages) {
            this.setupImageOptimization();
        }
        
        // Optimize touch interactions
        this.setupTouchOptimization();
    }
    
    setupScrollOptimization() {
        let ticking = false;
        
        const optimizedScrollHandler = () => {
            if (!ticking) {
                requestAnimationFrame(() => {
                    this.updateScrollDependentElements();
                    ticking = false;
                });
                ticking = true;
            }
        };
        
        window.addEventListener('scroll', optimizedScrollHandler, { passive: true });
    }
    
    setupReducedMotion() {
        // Disable animations for users who prefer reduced motion
        const style = document.createElement('style');
        style.textContent = `
            * {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        `;
        document.head.appendChild(style);
    }
    
    setupImageOptimization() {
        // Optimize images for mobile viewing
        const images = document.querySelectorAll('img');
        images.forEach(img => {
            // Add loading="lazy" for better performance
            if (!img.hasAttribute('loading')) {
                img.setAttribute('loading', 'lazy');
            }
            
            // Optimize image sizes for mobile
            if (img.src && !img.src.includes('data:')) {
                img.style.maxWidth = '100%';
                img.style.height = 'auto';
            }
        });
    }
    
    setupTouchOptimization() {
        // Prevent zoom on double tap for better UX
        let lastTouchEnd = 0;
        document.addEventListener('touchend', (e) => {
            const now = (new Date()).getTime();
            if (now - lastTouchEnd <= 300) {
                e.preventDefault();
            }
            lastTouchEnd = now;
        }, false);
        
        // Optimize touch targets
        this.improveTouchTargets();
    }
    
    setupLazyLoading() {
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        if (img.dataset.src) {
                            img.src = img.dataset.src;
                            img.removeAttribute('data-src');
                            observer.unobserve(img);
                        }
                    }
                });
            });
            
            document.querySelectorAll('img[data-src]').forEach(img => {
                imageObserver.observe(img);
            });
        }
    }

    /**
     * Setup infinite scroll for mobile
     */
    setupInfiniteScroll() {
        if (!this.isMobile) return;
        
        // modern-niche uses PHP pagination, not infinite scroll
        if (document.querySelector('.tkd-modern-niche-container, #tkd-business-listings-scrollable')) {
            return;
        }
        
        this.currentPage = 1;
        this.isLoading = false;
        this.hasMoreContent = true;
        
        this.createInfiniteScrollTrigger();
        this.setupInfiniteScrollObserver();
    }
    
    createInfiniteScrollTrigger() {
        const container = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (!container) return;
        
        this.scrollTrigger = document.createElement('div');
        this.scrollTrigger.className = 'tkd-mobile-infinite-scroll';
        this.scrollTrigger.innerHTML = `
            <button class="tkd-mobile-load-more" id="mobile-load-more-btn">
                <i class="fas fa-plus"></i>
                <span>Load More</span>
            </button>
        `;
        
        container.parentNode.insertBefore(this.scrollTrigger, container.nextSibling);
        
        // Add click handler
        document.getElementById('mobile-load-more-btn').addEventListener('click', () => {
            this.loadMoreBusinesses();
        });
    }
    
    setupInfiniteScrollObserver() {
        if (!('IntersectionObserver' in window) || !this.scrollTrigger) return;
        
        this.scrollObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && this.hasMoreContent && !this.isLoading) {
                    this.loadMoreBusinesses();
                }
            });
        }, {
            rootMargin: '100px'
        });
        
        this.scrollObserver.observe(this.scrollTrigger);
    }
    
    async loadMoreBusinesses() {
        if (this.isLoading || !this.hasMoreContent) return;
        
        this.isLoading = true;
        const loadBtn = document.getElementById('mobile-load-more-btn');
        const originalText = loadBtn.querySelector('span').textContent;
        
        loadBtn.disabled = true;
        loadBtn.querySelector('span').textContent = 'Loading...';
        loadBtn.querySelector('i').className = 'fas fa-spinner fa-spin';
        
        try {
            const nextPage = this.currentPage + 1;
            const businesses = await this.fetchMoreBusinesses(nextPage);
            
            if (businesses && businesses.length > 0) {
                this.appendBusinessCards(businesses);
                this.currentPage = nextPage;
                
                if (businesses.length < 15) { // Assuming 15 per page
                    this.hasMoreContent = false;
                    this.hideLoadMoreButton();
                }
            } else {
                this.hasMoreContent = false;
                this.hideLoadMoreButton();
            }
        } catch (error) {
            this.showToast('Failed to load more businesses. Please try again.');
        } finally {
            this.isLoading = false;
            loadBtn.disabled = false;
            loadBtn.querySelector('span').textContent = originalText;
            loadBtn.querySelector('i').className = 'fas fa-plus';
        }
    }
    
    async fetchMoreBusinesses(page) {
        const currentFilters = this.getCurrentURLFilters();
        const params = new URLSearchParams({
            action: 'turnkeydir_load_more_businesses',
            nonce: turnkeydir_ajax.nonce,
            page: page,
            category: this.getCurrentCategory(),
            ...currentFilters
        });
        
        const response = await fetch(turnkeydir_ajax.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params
        });
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
        
        if (!data.success) {
            throw new Error(data.data || 'Failed to load more businesses');
        }
        
        return data.data.businesses;
    }
    
    appendBusinessCards(businesses) {
        const container = document.querySelector('.tkd-search-results-grid, .tkd-businesses-grid');
        if (!container) return;
        
        businesses.forEach(business => {
            const cardElement = this.createMobileBusinessCard(business);
            container.appendChild(cardElement);
            
            // Add to quick view cache
            this.quickViewCache.set(business.id, business);
            
            // Setup swipe gestures for this card
            this.setupCardSwipeGestures(cardElement, business);
        });
    }
    
    createMobileBusinessCard(business) {
        const card = document.createElement('div');
        card.className = 'tkd-business-card tkd-mobile-card-container';
        card.dataset.businessId = business.id;
        
        const rating = parseFloat(business.rating) || 0;
        const reviews = parseInt(business.reviews) || 0;
        const sponsored = business.sponsored == '1';
        const claimed = business.claimed == '1';

        // Get dynamic colors from global turnkeydirColors object
        const colors = window.turnkeydirColors || {
            textColor: '#ffffff',
            accentColor: '#1A5BFA',
            textR: 255, textG: 255, textB: 255,
            accentR: 26, accentG: 91, accentB: 250
        };
        
        const textColorSecondary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.8)`;
        const textColorTertiary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.6)`;
        
        card.innerHTML = `
            <div class="tkd-mobile-swipe-card" style="background: #ffffff; border: 1px solid rgba(0, 0, 0, 0.08);">
                <div class="tkd-business-card-header">
                    <h4 class="tkd-business-name" style="color: ${colors.textColor}; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-wrap: break-word; word-break: break-word; height: auto; line-height: 1.3;">
                        <a href="${this.getBusinessURL(business)}" target="_blank" rel="noopener" style="color: ${colors.textColor}; text-decoration: none;">
                            ${this.escapeHtml(business.business_name)}
                        </a>
                        ${sponsored ? `<span class="tkd-sponsored-badge" style="background: ${colors.accentColor}; color: white; padding: 2px 8px; border-radius: 12px; font-size: 11px; margin-left: 8px;"><i class="fas fa-dollar-sign"></i> Sponsored</span>` : ''}
                        ${claimed ? `<span class="tkd-claimed-badge" style="background: #2196F3; color: white; padding: 2px 8px; border-radius: 12px; font-size: 11px; margin-left: 4px;">Claimed</span>` : ''}
                    </h4>
                    ${rating > 0 ? this.generateRatingHTML(rating, reviews, colors.accentColor) : ''}
                </div>
                
                <div class="tkd-business-location" style="color: ${textColorSecondary};">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>${this.escapeHtml(business.city)}, ${this.escapeHtml(business.state)}, ${this.escapeHtml(business.country)}</span>
                </div>
                
                    <p class="tkd-business-description" style="color: ${textColorTertiary};">
                    ${this.escapeHtml(this.truncateText(business.about || 'No description has been added for this business yet.', 20))}
                    </p>
                
                <div class="tkd-business-actions">
                    <button class="tkd-quick-view-btn tkd-view-business-btn" data-business-id="${business.id}" style="background: ${colors.accentColor}; color: white; border: none; padding: 8px 16px; border-radius: 8px; font-size: 14px;">
                        <i class="fas fa-eye"></i>
                        Quick View
                    </button>
                    ${business.phone ? `
                        <a href="tel:${this.escapeHtml(business.phone)}" class="tkd-call-btn tkd-view-business-btn" style="background: rgba(${colors.accentR}, ${colors.accentG}, ${colors.accentB}, 0.8); color: white; text-decoration: none; padding: 8px 16px; border-radius: 8px; font-size: 14px;">
                            <i class="fas fa-phone"></i>
                            Call
                        </a>
                    ` : ''}
                </div>
            </div>
            
            <div class="tkd-mobile-swipe-actions">
                ${business.phone ? `
                    <button class="tkd-mobile-swipe-action" data-action="call" data-phone="${this.escapeHtml(business.phone)}">
                        <i class="fas fa-phone"></i>
                        <span>Call</span>
                    </button>
                ` : ''}
                <button class="tkd-mobile-swipe-action" data-action="view" data-business-id="${business.id}">
                    <i class="fas fa-eye"></i>
                    <span>View</span>
                </button>
            </div>
        `;
        
        return card;
    }
    
    hideLoadMoreButton() {
        if (this.scrollTrigger) {
            this.scrollTrigger.style.display = 'none';
        }
    }
    
    /**
     * Setup quick view modals
     */
    setupQuickViewModals() {
        this.createQuickViewModal();
        this.bindQuickViewEvents();
    }
    
    createQuickViewModal() {
        const modal = document.createElement('div');
        modal.className = 'tkd-quick-view-modal';
        modal.innerHTML = `
            <div class="tkd-quick-view-content">
                <div class="tkd-quick-view-header">
                    <h3 class="tkd-quick-view-title">Business Details</h3>
                    <button class="tkd-quick-view-close" aria-label="Close quick view">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <div class="tkd-quick-view-body" id="quick-view-body">
                    <!-- Content will be loaded here -->
                </div>
                
                <div class="tkd-quick-view-actions" id="quick-view-actions">
                    <!-- Actions will be loaded here -->
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
        this.quickViewModal = modal;
    }
    
    bindQuickViewEvents() {
        // Close modal events
        this.quickViewModal.querySelector('.tkd-quick-view-close').addEventListener('click', () => {
            this.closeQuickView();
        });
        
        this.quickViewModal.addEventListener('click', (e) => {
            if (e.target === this.quickViewModal) {
                this.closeQuickView();
            }
        });
        
        // Bind to quick view buttons (using event delegation)
        document.addEventListener('click', (e) => {
            if (e.target.closest('.tkd-quick-view-btn')) {
                e.preventDefault();
                const businessId = e.target.closest('.tkd-quick-view-btn').dataset.businessId;
                this.showQuickView(businessId);
            }
        });
        
        // Keyboard support
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.quickViewModal.style.display === 'block') {
                this.closeQuickView();
            }
        });
    }
    
    async showQuickView(businessId) {
        // Check cache first
        let business = this.quickViewCache.get(businessId);
        
        if (!business) {
            try {
                business = await this.fetchBusinessDetails(businessId);
                this.quickViewCache.set(businessId, business);
            } catch (error) {
                this.showToast('Failed to load business details');
                return;
            }
        }
        
        this.renderQuickView(business);
        this.openQuickView();
    }
    
    renderQuickView(business) {
        const body = document.getElementById('quick-view-body');
        const actions = document.getElementById('quick-view-actions');
        
        this.quickViewModal.querySelector('.tkd-quick-view-title').textContent = business.business_name;
        
        const rating = parseFloat(business.rating) || 0;
        const reviews = parseInt(business.reviews) || 0;
        
        // Get dynamic colors from global turnkeydirColors object
        const colors = window.turnkeydirColors || {
            textColor: '#ffffff',
            accentColor: '#1A5BFA',
            textR: 255, textG: 255, textB: 255,
            accentR: 26, accentG: 91, accentB: 250
        };
        
        body.innerHTML = `
            <div class="tkd-quick-view-business-info">
                ${rating > 0 ? `
                    <div class="tkd-business-rating">
                        ${this.generateRatingHTML(rating, reviews, colors.accentColor)}
                    </div>
                ` : ''}
                
                <div class="tkd-business-location">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>${this.escapeHtml(business.full_address || `${business.city}, ${business.state}, ${business.country}`)}</span>
                </div>
                
                ${business.about ? `
                    <div class="tkd-business-description">
                        <p>${this.escapeHtml(business.about)}</p>
                    </div>
                ` : ''}
                
                ${business.site && this.escapeUrl(business.site) ? `
                    <div class="tkd-business-website">
                        <i class="fas fa-globe"></i>
                        <a href="${this.escapeUrl(business.site)}" target="_blank" rel="noopener noreferrer">
                            Visit Website
                        </a>
                    </div>
                ` : ''}

                ${business.working_hours ? `
                    <div class="tkd-business-hours">
                        <h4><i class="fas fa-clock"></i> Business Hours</h4>
                        <div class="tkd-hours-display">
                            ${this.formatBusinessHours(business.working_hours)}
                        </div>
                    </div>
                ` : ''}
            </div>
        `;
        
        actions.innerHTML = `
            ${business.phone ? `
                <a href="tel:${this.escapeHtml(business.phone)}" class="tkd-quick-view-call">
                    <i class="fas fa-phone"></i>
                    Call Now
                </a>
            ` : ''}
            <a href="${this.escapeHtml(this.getBusinessURL(business))}" class="tkd-quick-view-details">
                <i class="fas fa-eye"></i>
                View Details
            </a>
        `;
    }
    
    formatBusinessHours(hoursData) {
        if (typeof hoursData === 'string') {
            try {
                hoursData = JSON.parse(hoursData);
            } catch (e) {
                return this.escapeHtml(hoursData);
            }
        }

        if (typeof hoursData === 'object') {
            const days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

            return days.map((day, index) => {
                const hours = hoursData[day] || 'Closed';
                return `
                    <div class="tkd-hours-row">
                        <span class="tkd-day">${dayNames[index]}</span>
                        <span class="tkd-hours">${this.escapeHtml(hours)}</span>
                    </div>
                `;
            }).join('');
        }

        return this.escapeHtml(hoursData);
    }
    
    openQuickView() {
        this.quickViewModal.style.display = 'block';
        document.body.style.overflow = 'hidden';
        
        // Focus close button for accessibility
        setTimeout(() => {
            this.quickViewModal.querySelector('.tkd-quick-view-close').focus();
        }, 100);
    }
    
    closeQuickView() {
        this.quickViewModal.style.display = 'none';
        document.body.style.overflow = '';
    }
    
    /**
     * Setup swipe gestures for business cards
     */
    setupSwipeGestures() {
        if (!this.isTouch) return;
        
        // Setup for existing cards
        document.querySelectorAll('.tkd-business-card').forEach(card => {
            const business = this.getBusinessDataFromCard(card);
            if (business) {
                this.setupCardSwipeGestures(card, business);
            }
        });
    }
    
    setupCardSwipeGestures(cardElement, business) {
        if (!this.isTouch) return;
        
        const swipeCard = cardElement.querySelector('.tkd-mobile-swipe-card');
        if (!swipeCard) return;
        
        let startX = 0;
        let currentX = 0;
        let cardWidth = cardElement.offsetWidth;
        let threshold = cardWidth * 0.3; // 30% of card width
        
        swipeCard.addEventListener('touchstart', (e) => {
            startX = e.touches[0].clientX;
            currentX = startX;
            swipeCard.classList.add('swiping');
        }, { passive: true });
        
        swipeCard.addEventListener('touchmove', (e) => {
            if (!startX) return;
            
            currentX = e.touches[0].clientX;
            const diffX = startX - currentX;
            
            // Only allow right-to-left swipe (reveal actions on the right)
            if (diffX > 0) {
                const translateX = Math.min(diffX, 120); // Max 120px
                swipeCard.style.transform = `translateX(-${translateX}px)`;
            }
        }, { passive: true });
        
        swipeCard.addEventListener('touchend', () => {
            if (!startX) return;
            
            const diffX = startX - currentX;
            swipeCard.classList.remove('swiping');
            
            if (diffX > threshold) {
                // Reveal actions
                swipeCard.style.transform = 'translateX(-120px)';
                this.setupSwipeActions(cardElement, business);
            } else {
                // Snap back
                swipeCard.style.transform = 'translateX(0)';
            }
            
            startX = 0;
            currentX = 0;
        });
        
        // Close swipe actions when tapping elsewhere
        document.addEventListener('touchstart', (e) => {
            if (!cardElement.contains(e.target)) {
                swipeCard.style.transform = 'translateX(0)';
            }
        });
    }
    
    setupSwipeActions(cardElement, business) {
        const swipeActions = cardElement.querySelectorAll('.tkd-mobile-swipe-action');
        
        swipeActions.forEach(action => {
            action.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                const actionType = action.dataset.action;
                
                switch (actionType) {
                    case 'call':
                        if (business.phone) {
                            window.location.href = `tel:${business.phone}`;
                        }
                        break;
                    case 'view':
                        this.showQuickView(business.id);
                        break;
                }
                
                // Reset card position
                const swipeCard = cardElement.querySelector('.tkd-mobile-swipe-card');
                swipeCard.style.transform = 'translateX(0)';
            });
        });
    }
    
    /**
     * Setup touch optimizations
     */
    setupTouchOptimizations() {
        // Improve touch targets
        this.improveTouchTargets();
        
        // Add touch feedback
        this.addTouchFeedback();
        
        // Optimize scrolling
        this.optimizeScrolling();
    }
    
    improveTouchTargets() {
        const style = document.createElement('style');
        style.textContent = `
            @media (max-width: 768px) {
                .tkd-business-card .tkd-view-business-btn,
                .tkd-city-explore-btn,
                .tkd-faq-question,
                .tkd-filter-select,
                .tkd-search-btn {
                    min-height: 44px !important;
                    min-width: 44px !important;
                }
            }
        `;
        document.head.appendChild(style);
    }
    
    addTouchFeedback() {
        const addActiveClass = (element) => {
            element.classList.add('tkd-touch-active');
        };
        
        const removeActiveClass = (element) => {
            element.classList.remove('tkd-touch-active');
        };
        
        // Add touch feedback to interactive elements
        document.addEventListener('touchstart', (e) => {
            const target = e.target.closest('.tkd-business-card, .tkd-city-card, button, .tkd-view-business-btn');
            if (target) {
                addActiveClass(target);
            }
        }, { passive: true });
        
        document.addEventListener('touchend', (e) => {
            const target = e.target.closest('.tkd-business-card, .tkd-city-card, button, .tkd-view-business-btn');
            if (target) {
                setTimeout(() => removeActiveClass(target), 150);
            }
        }, { passive: true });
        
        // Add CSS for touch feedback
        const touchStyle = document.createElement('style');
        touchStyle.textContent = `
            .tkd-touch-active {
                opacity: 0.7 !important;
                transform: scale(0.98) !important;
            }
        `;
        document.head.appendChild(touchStyle);
    }
    
    optimizeScrolling() {
        // Add smooth scrolling behavior
        document.documentElement.style.scrollBehavior = 'smooth';
        
        // Optimize scroll performance
        let ticking = false;
        
        window.addEventListener('scroll', () => {
            if (!ticking) {
                requestAnimationFrame(() => {
                    // Update scroll-dependent elements
                    this.updateScrollDependentElements();
                    ticking = false;
                });
                ticking = true;
            }
        }, { passive: true });
    }
    
    updateScrollDependentElements() {
        // No scroll-dependent chrome right now (the floating filter FAB,
        // which faded with scroll position, was removed for good).
    }
    
    /**
     * Setup native integration features
     */
    setupNativeIntegration() {
        this.setupClickToCall();
        this.setupDirectionsIntegration();
        this.setupShareIntegration();
    }
    
    setupClickToCall() {
        // Click-to-call is handled by HTML tel: links
        // This method can add analytics or additional handling
        
        document.addEventListener('click', (e) => {
            const telLink = e.target.closest('a[href^="tel:"]');
            if (telLink) {
                // Track phone call events
                this.trackEvent('phone_call', {
                    business_name: this.getBusinessNameFromElement(telLink),
                    phone_number: telLink.href.replace('tel:', '')
                });
            }
        });
    }
    
    setupDirectionsIntegration() {
        // Add directions buttons that open native maps app
        document.addEventListener('click', (e) => {
            if (e.target.closest('.tkd-directions-btn')) {
                e.preventDefault();
                const button = e.target.closest('.tkd-directions-btn');
                const address = button.dataset.address;
                const lat = button.dataset.lat;
                const lng = button.dataset.lng;
                
                let mapsUrl;

                if (lat && lng) {
                    // Use coordinates for better accuracy
                    if (/iPad|iPhone|iPod/.test(navigator.userAgent)) {
                        mapsUrl = `maps://maps.google.com/maps?daddr=${lat},${lng}`;
                    } else {
                        mapsUrl = `geo:${lat},${lng}?q=${lat},${lng}`;
                    }
                } else if (address) {
                    // Fallback to address
                    const encodedAddress = encodeURIComponent(address);
                    if (/iPad|iPhone|iPod/.test(navigator.userAgent)) {
                        mapsUrl = `maps://maps.google.com/maps?daddr=${encodedAddress}`;
                    } else {
                        mapsUrl = `geo:0,0?q=${encodedAddress}`;
                    }
                }

                if (mapsUrl) {
                    // Open web maps only if the native maps app did not take
                    // over (the page is still visible after the deep link).
                    const fallbackTimer = setTimeout(() => {
                        if (!document.hidden) {
                            const target = (lat && lng) ? `${lat},${lng}` : encodeURIComponent(address);
                            window.open(`https://maps.google.com/maps?daddr=${target}`, '_blank', 'noopener');
                        }
                    }, 2000);
                    window.addEventListener('pagehide', () => clearTimeout(fallbackTimer), { once: true });

                    window.location.href = mapsUrl;
                }
            }
        });
    }
    
    setupShareIntegration() {
        document.addEventListener('click', (e) => {
            if (e.target.closest('.tkd-share-btn')) {
                e.preventDefault();
                this.shareBusinessListing(e.target.closest('.tkd-share-btn'));
            }
        });
    }
    
    async shareBusinessListing(button) {
        const businessName = button.dataset.businessName || document.title;
        const url = button.dataset.url || window.location.href;
        
        if (navigator.share) {
            try {
                await navigator.share({
                    title: businessName,
                    text: `Check out ${businessName}`,
                    url: url
                });
                
                this.trackEvent('business_share', {
                    business_name: businessName,
                    method: 'native'
                });
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.fallbackShare(url, businessName);
                }
            }
        } else {
            this.fallbackShare(url, businessName);
        }
    }
    
    fallbackShare(url, businessName) {
        // Copy to clipboard
        this.copyToClipboard(url);
        this.showToast('Link copied to clipboard!');
        
        this.trackEvent('business_share', {
            business_name: businessName,
            method: 'clipboard'
        });
    }
    
    /**
     * Utility methods
     */
    getCurrentCategory() {
        const path = window.location.pathname;
        const parts = path.split('/').filter(Boolean);
        return parts[0] || 'business';
    }
    
    getCurrentURLFilters() {
        const params = new URLSearchParams(window.location.search);
        const filters = {};
        
        for (let [key, value] of params.entries()) {
            if (value) {
                filters[key] = value;
            }
        }
        
        return filters;
    }
    
    getBusinessURL(business) {
        // Business slug already contains the full path
        return business.slug ? `/${business.slug}/` : '#';
    }
    
    getBusinessDataFromCard(cardElement) {
        // Extract business data from card element
        const businessId = cardElement.dataset.businessId;
        return this.quickViewCache.get(businessId) || null;
    }
    
    getBusinessNameFromElement(element) {
        const card = element.closest('.tkd-business-card');
        if (card) {
            const nameElement = card.querySelector('.tkd-business-name a');
            return nameElement ? nameElement.textContent.trim() : '';
        }
        return '';
    }
    
    async fetchBusinessDetails(businessId) {
        // Add timeout to prevent hanging
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 10000); // 10 second timeout
        
        const response = await fetch(ajaxUrl, {
            signal: controller.signal,
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'turnkeydir_get_business_details',
                nonce: turnkeydir_ajax.nonce,
                business_id: businessId
            })
        });
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        
        if (!data.success) {
            throw new Error(data.data || 'Failed to load business details');
        }
        
        return data.data;
    }
    
    generateRatingHTML(rating, reviews, accentColor = '#1A5BFA') {
        const fullStars = Math.floor(rating);
        const halfStar = (rating - fullStars) >= 0.5;
        const emptyStars = 5 - fullStars - (halfStar ? 1 : 0);
        
        let html = '<div class="tkd-business-rating"><div class="tkd-rating-display">';
        html += `<span class="tkd-rating-number" style="color: ${accentColor};">${rating.toFixed(1)}</span>`;
        html += '<div class="tkd-stars">';
        
        for (let i = 0; i < fullStars; i++) {
            html += `<span class="tkd-star tkd-star-full" style="color: ${accentColor};">★</span>`;
        }
        
        if (halfStar) {
            html += `<span class="tkd-star tkd-star-half" style="color: ${accentColor};">☆</span>`;
        }
        
        for (let i = 0; i < emptyStars; i++) {
            html += '<span class="tkd-star tkd-star-empty" style="color: #ddd;">☆</span>';
        }
        
        html += '</div></div>';
        
        if (reviews > 0) {
            const colors = window.turnkeydirColors || { textR: 255, textG: 255, textB: 255 };
            const textColorSecondary = `rgba(${colors.textR}, ${colors.textG}, ${colors.textB}, 0.8)`;
            html += `<span class="tkd-review-count" style="color: ${textColorSecondary};">(${reviews.toLocaleString()} reviews)</span>`;
        }
        
        html += '</div>';
        return html;
    }
    
    escapeHtml(text) {
        // Map-based escaping (the old div.innerHTML trick left quotes
        // untouched, which is unsafe in attribute contexts).
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text == null ? '' : text).replace(/[&<>"']/g, (m) => map[m]);
    }

    escapeUrl(url) {
        // Attribute-safe URL: allow only http(s) destinations, escape the rest.
        const value = String(url == null ? '' : url).trim();
        if (!/^https?:\/\//i.test(value)) {
            return '';
        }
        return this.escapeHtml(value);
    }


    truncateText(text, wordLimit) {
        const words = text.split(' ');
        if (words.length <= wordLimit) return text;
        return words.slice(0, wordLimit).join(' ') + '...';
    }
    
    async copyToClipboard(text) {
        if (navigator.clipboard) {
            try {
                await navigator.clipboard.writeText(text);
            } catch (err) {
                this.fallbackCopyToClipboard(text);
            }
        } else {
            this.fallbackCopyToClipboard(text);
        }
    }
    
    fallbackCopyToClipboard(text) {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.style.position = 'fixed';
        textArea.style.left = '-999999px';
        textArea.style.top = '-999999px';
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        
        try {
            document.execCommand('copy');
        } catch (err) {
            // Copy failed silently
        }
        
        document.body.removeChild(textArea);
    }
    
    showToast(message, duration = 3000) {
        // Remove existing toast
        const existingToast = document.querySelector('.tkd-mobile-toast');
        if (existingToast) {
            existingToast.remove();
        }
        
        // Create new toast
        const toast = document.createElement('div');
        toast.className = 'tkd-mobile-toast';
        toast.textContent = message;
        toast.style.cssText = `
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 12px 20px;
            border-radius: 25px;
            font-size: 14px;
            z-index: 10000;
            opacity: 0;
            transition: opacity 0.3s ease;
        `;
        
        document.body.appendChild(toast);
        
        // Show toast
        setTimeout(() => {
            toast.style.opacity = '1';
        }, 100);
        
        // Hide toast
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 300);
        }, duration);
    }
    
    trackEvent(eventName, eventData = {}) {
        // Google Analytics integration
        
        // Custom analytics
        if (window.TURNKEYDIR && window.TURNKEYDIR.analytics) {
            window.TURNKEYDIR.analytics.track(eventName, eventData);
        }
    }
    
    updateMobileState() {
        // Update performance optimizations based on device type
        this.updatePerformanceOptimizations();
    }
    
    updatePerformanceOptimizations() {
        // Adjust performance settings based on device capabilities
        if (this.isMobile) {
            // More aggressive optimizations for mobile
            this.performanceOptimizations.lazyLoadImages = true;
            this.performanceOptimizations.debounceScroll = true;
            this.performanceOptimizations.optimizeAnimations = true;
        } else if (this.isTablet) {
            // Moderate optimizations for tablet
            this.performanceOptimizations.lazyLoadImages = true;
            this.performanceOptimizations.debounceScroll = false;
            this.performanceOptimizations.optimizeAnimations = false;
        }
    }
    
    bindEvents() {
        // Global event delegation for dynamic content
        document.addEventListener('click', this.handleGlobalClick.bind(this));
        document.addEventListener('touchstart', this.handleGlobalTouch.bind(this), { passive: true });
        
        // Resize handler
        window.addEventListener('resize', this.handleResize.bind(this));
        
        // Orientation change
        window.addEventListener('orientationchange', () => {
            setTimeout(() => {
                this.handleResize();
            }, 100);
        });
    }
    
    handleGlobalClick(e) {
        // Handle various click events globally
        
        // Quick view buttons
        if (e.target.closest('.tkd-quick-view-btn')) {
            e.preventDefault();
            const businessId = e.target.closest('.tkd-quick-view-btn').dataset.businessId;
            this.showQuickView(businessId);
        }
        
        // Share buttons
        if (e.target.closest('.tkd-share-btn')) {
            e.preventDefault();
            this.shareBusinessListing(e.target.closest('.tkd-share-btn'));
        }
    }
    
    handleGlobalTouch(e) {
        // Handle touch events globally
        if (this.isTouch && e.target.closest('.tkd-business-card')) {
            // Touch feedback will be handled by addTouchFeedback
        }
    }
    
    handleResize() {
        const wasMobile = this.isMobile;
        this.isMobile = window.innerWidth <= 768;
        
        if (wasMobile !== this.isMobile) {
            this.updateMobileState();
        }
        
        // Update touch targets if needed
        if (this.isMobile) {
            this.improveTouchTargets();
        }
    }
    
    destroy() {
        // Cleanup method for when the component needs to be destroyed
        if (this.scrollObserver) {
            this.scrollObserver.disconnect();
        }
        
        if (this.quickViewModal) {
            this.quickViewModal.remove();
        }
        
        if (this.scrollTrigger) {
            this.scrollTrigger.remove();
        }
        
        // Remove event listeners
        document.removeEventListener('click', this.handleGlobalClick);
        document.removeEventListener('touchstart', this.handleGlobalTouch);
        window.removeEventListener('resize', this.handleResize);
        
        // Clear caches
        this.quickViewCache.clear();
    }
}

// Initialize mobile enhancements when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (typeof turnkeydir_ajax !== 'undefined') {
        window.turnkeydirMobileEnhancements = new TURNKEYDIRMobileEnhancements();
    }
});
