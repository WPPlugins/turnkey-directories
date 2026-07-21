/**
 * TurnKey Directories - niche page visual enforcement extras (grid/layout,
 * accent-color forcing, shadow fixes). Three self-contained IIFEs extracted
 * verbatim from inline script blocks in modern-niche.php. Depends on
 * turnkeydir-niche-page so the shared turnkeydirColors global is already defined.
 *
 * @package TURNKEYDIR
 */
(function() {
    'use strict';
    
    function initStickySearchBar() {
        var searchWidget = document.querySelector('.tkd-search-widget');
        var heroSection = document.querySelector('.tkd-hero-section');
        var container = document.querySelector('.tkd-modern-niche-container');
        
        if (!searchWidget || !heroSection) {
            return;
        }
        
        // DISABLE STICKY SEARCH BAR ON MOBILE
        function isMobile() {
            return window.innerWidth <= 768;
        }
        
        // If mobile, remove any existing sticky class and exit
        if (isMobile()) {
            searchWidget.classList.remove('tkd-sticky-search');
            if (heroSection) heroSection.classList.remove('tkd-search-sticky-active');
            if (container) container.classList.remove('tkd-search-sticky-active');
            return; // Exit early on mobile - no sticky behavior
        }
        
        var ticking = false;
        var isSticky = false;
        var scrollThreshold = 0;
        
        function calculateThreshold() {
            // Only calculate on desktop
            if (isMobile()) return;
            var heroRect = heroSection.getBoundingClientRect();
            var heroHeight = heroSection.offsetHeight;
            // Start sticking when we've scrolled past 70% of the hero section
            scrollThreshold = heroRect.top + window.pageYOffset + (heroHeight * 0.7);
        }
        
        function updateStickyState() {
            // Only update on desktop
            if (isMobile()) {
                searchWidget.classList.remove('tkd-sticky-search');
                if (heroSection) heroSection.classList.remove('tkd-search-sticky-active');
                if (container) container.classList.remove('tkd-search-sticky-active');
                ticking = false;
                return;
            }
            
            var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
            var shouldBeSticky = scrollTop > scrollThreshold && scrollThreshold > 0;
            
            if (shouldBeSticky !== isSticky) {
                isSticky = shouldBeSticky;
                
                if (isSticky) {
                    searchWidget.classList.add('tkd-sticky-search');
                    if (heroSection) heroSection.classList.add('tkd-search-sticky-active');
                    if (container) container.classList.add('tkd-search-sticky-active');
                } else {
                    searchWidget.classList.remove('tkd-sticky-search');
                    if (heroSection) heroSection.classList.remove('tkd-search-sticky-active');
                    if (container) container.classList.remove('tkd-search-sticky-active');
                }
            }
            
            ticking = false;
        }
        
        function handleScroll() {
            // Only handle scroll on desktop
            if (isMobile()) return;
            
            if (!ticking) {
                window.requestAnimationFrame(updateStickyState);
                ticking = true;
            }
        }
        
        function init() {
            // Only init on desktop
            if (isMobile()) return;
            calculateThreshold();
            updateStickyState();
        }
        
        // Initialize after page loads (desktop only)
        if (document.readyState === 'complete') {
            setTimeout(init, 100);
        } else {
            window.addEventListener('load', function() {
                setTimeout(init, 100);
            });
        }
        
        // Also try immediately (desktop only)
        setTimeout(init, 500);
        
        // Handle scroll (desktop only)
        window.addEventListener('scroll', handleScroll, { passive: true });
        
        // Handle resize - check if switched between mobile/desktop
        var resizeTimeout;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function() {
                if (isMobile()) {
                    // Mobile: remove sticky class
                    searchWidget.classList.remove('tkd-sticky-search');
                    if (heroSection) heroSection.classList.remove('tkd-search-sticky-active');
                    if (container) container.classList.remove('tkd-search-sticky-active');
                } else {
                    // Desktop: recalculate and update
                    calculateThreshold();
                    updateStickyState();
                }
            }, 150);
        });
    }
    
    // Run when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStickySearchBar);
    } else {
        initStickySearchBar();
    }
})();

(function() {
    'use strict';
    var ACCENT_COLOR = turnkeydirColors.accentColor;
    var ACCENT_RGB = turnkeydirColors.accentR + ', ' + turnkeydirColors.accentG + ', ' + turnkeydirColors.accentB;
    var TEXT_COLOR_LIGHT = 'rgba(' + turnkeydirColors.textR + ', ' + turnkeydirColors.textG + ', ' + turnkeydirColors.textB + ', 0.3)';
    var TEXT_COLOR = turnkeydirColors.textColor;
    // V54: Inject ultra-high specificity CSS for Street View badge and card borders
    // This creates a style element with rules that are almost impossible to override
    (function injectNuclearCSS() {
        var styleId = 'tkd-nuclear-streetview-v54';
        if (!document.getElementById(styleId)) {
            var style = document.createElement('style');
            style.id = styleId;
            style.textContent = 
                '/* V54 Nuclear Street View - Injected */\n' +
                'html body div.tkd-mapillary-badge:not(#fake):not(#fake2) { color: white !important; -webkit-text-fill-color: white !important; background: rgba(0,0,0,0.85) !important; }\n' +
                'html body div.tkd-mapillary-badge:not(#fake):not(#fake2) * { color: white !important; -webkit-text-fill-color: white !important; fill: white !important; }\n' +
                'html body div.tkd-mapillary-badge:not(#fake):not(#fake2) i { color: white !important; -webkit-text-fill-color: white !important; }\n' +
                'html body div.tkd-mapillary-badge:not(#fake):not(#fake2) span { color: white !important; -webkit-text-fill-color: white !important; }\n' +
                'html body div.tkd-mapillary-badge:not(#fake):not(#fake2) i.fa-street-view { color: white !important; -webkit-text-fill-color: white !important; }\n' +
                '/* V54 Nuclear Card Border */\n' +
                'html body .glass-card-top:not(.banner-card *):not(#fake):not(#fake2) { border: 1px solid rgba(' + ACCENT_RGB + ', 0.35) !important; border-radius: 16px !important; }';
            document.head.appendChild(style);
        }
    })();
    
    function forceAllStyles() {
        try {
            // V52: STARS CONTAINER - Force font-size on parent first
            document.querySelectorAll('.tkd-stars').forEach(function(el) {
                el.style.setProperty('font-size', '13px', 'important');
                el.style.setProperty('gap', '2px', 'important');
                el.style.setProperty('display', 'flex', 'important');
                el.style.setProperty('align-items', 'center', 'important');
            });
            
            // V52: UNICODE STARS - JavaScript cards use span elements with ★☆ characters
            // The first span contains filled stars, the second contains empty stars
            document.querySelectorAll('.tkd-stars').forEach(function(container) {
                var spans = container.querySelectorAll('span');
                if (spans.length >= 1) {
                    // First span = filled stars (★)
                    spans[0].style.setProperty('color', ACCENT_COLOR, 'important');
                    spans[0].style.setProperty('-webkit-text-fill-color', ACCENT_COLOR, 'important');
                    spans[0].style.setProperty('font-size', '13px', 'important');
                }
                if (spans.length >= 2) {
                    // Second span = empty stars (☆)
                    spans[1].style.setProperty('color', TEXT_COLOR_LIGHT, 'important');
                    spans[1].style.setProperty('-webkit-text-fill-color', TEXT_COLOR_LIGHT, 'important');
                    spans[1].style.setProperty('font-size', '13px', 'important');
                }
            });
            
            // V52: FONT AWESOME STARS - PHP cards use i elements with .filled class
            document.querySelectorAll('.tkd-stars i.filled, .tkd-stars .fa-star.filled, .tkd-stars .fa-star-half-alt.filled, .fas.fa-star.filled, .fas.fa-star-half-alt.filled').forEach(function(el) {
                el.style.setProperty('color', ACCENT_COLOR, 'important');
                el.style.setProperty('-webkit-text-fill-color', ACCENT_COLOR, 'important');
                el.style.setProperty('font-size', '13px', 'important');
            });
            
            // V52: FONT AWESOME EMPTY STARS
            document.querySelectorAll('.tkd-stars i.far, .tkd-stars .far.fa-star, .far.fa-star').forEach(function(el) {
                el.style.setProperty('color', TEXT_COLOR_LIGHT, 'important');
                el.style.setProperty('-webkit-text-fill-color', TEXT_COLOR_LIGHT, 'important');
                el.style.setProperty('font-size', '13px', 'important');
            });
            
            // V52: Rating text - explicit styling
            document.querySelectorAll('.tkd-rating-text').forEach(function(el) {
                el.style.setProperty('color', TEXT_COLOR, 'important');
                el.style.setProperty('-webkit-text-fill-color', TEXT_COLOR, 'important');
                el.style.setProperty('font-size', '13px', 'important');
                el.style.setProperty('font-weight', '500', 'important');
            });
            
            // V52: Rating info container
            // v2.14.35: was overriding align-items back to center after every
            // page render via this nuclear JS loop — beat ALL the CSS-file +
            // inline-style fixes I shipped in v2.14.31-34. Flipped to column
            // flex with align-items: flex-start so stars + "(N reviews)"
            // line both hug the left edge.
            document.querySelectorAll('.tkd-rating-info').forEach(function(el) {
                el.style.setProperty('display', 'flex', 'important');
                el.style.setProperty('flex-direction', 'column', 'important');
                el.style.setProperty('align-items', 'flex-start', 'important');
                el.style.setProperty('gap', '6px', 'important');
                el.style.setProperty('margin', '6px 0', 'important');
            });
            
            // V54: STREET VIEW BADGE - ULTRA NUCLEAR approach
            // 1. Inject a high-specificity stylesheet
            // 2. setAttribute on all elements
            // 3. Repeat every iteration
            var streetViewBadges = document.querySelectorAll('.tkd-mapillary-badge');
            streetViewBadges.forEach(function(badge) {
                // Base positioning + color (all !important)
                var fullStyle = 'position: absolute !important; bottom: 12px !important; left: 12px !important; padding: 6px 10px !important; border-radius: 16px !important; font-size: 12px !important; font-weight: 600 !important; z-index: 50 !important; display: flex !important; align-items: center !important; gap: 4px !important; color: white !important; -webkit-text-fill-color: white !important; background: rgba(0,0,0,0.85) !important; background-color: rgba(0,0,0,0.85) !important;';
                badge.setAttribute('style', fullStyle);
                
                // Force ALL children - icons and text
                var children = badge.querySelectorAll('*');
                children.forEach(function(child) {
                    child.setAttribute('style', 'color: white !important; -webkit-text-fill-color: white !important; fill: white !important;');
                });
            });
            
            // V54: Also find and force any fa-street-view icons anywhere
            document.querySelectorAll('.fa-street-view, i[class*="street-view"]').forEach(function(el) {
                var parent = el.closest('.tkd-mapillary-badge');
                if (parent) {
                    el.setAttribute('style', 'color: white !important; -webkit-text-fill-color: white !important; fill: white !important;');
                }
            });
            
            // V54: CARD BORDER - Force accent color border on all cards
            var accentBorder = '1px solid rgba(' + ACCENT_RGB + ', 0.35)';
            document.querySelectorAll('.glass-card-top').forEach(function(card) {
                // Skip banner cards
                if (card.closest('.banner-card')) return;
                card.style.setProperty('border', accentBorder, 'important');
                card.style.setProperty('border-radius', '16px', 'important');
            });
            
            // V51: Icon colors (location, phone, clock)
            document.querySelectorAll('.fa-map-marker-alt, .fa-phone, .fa-clock').forEach(function(el) {
                // Skip icons inside Street View badge
                if (!el.closest('.tkd-mapillary-badge')) {
                    el.style.setProperty('color', ACCENT_COLOR, 'important');
                    el.style.setProperty('-webkit-text-fill-color', ACCENT_COLOR, 'important');
                }
            });
            
            // V51: Hours text
            document.querySelectorAll('.tkd-hours-info-inline, .tkd-hours-info-inline span').forEach(function(el) {
                el.style.setProperty('color', ACCENT_COLOR, 'important');
                el.style.setProperty('-webkit-text-fill-color', ACCENT_COLOR, 'important');
            });
            
            // V51: Phone link
            document.querySelectorAll('.tkd-phone-link-inline').forEach(function(el) {
                el.style.setProperty('color', ACCENT_COLOR, 'important');
                el.style.setProperty('-webkit-text-fill-color', ACCENT_COLOR, 'important');
            });
            
            // V51: Description - force -webkit-box display and 2-line truncation (DESKTOP ONLY)
            if (window.innerWidth >= 769) {
                document.querySelectorAll('.tkd-business-description').forEach(function(el) {
                    // Force -webkit-box (required for line-clamp to work)
                    el.style.setProperty('display', '-webkit-box', 'important');
                    el.style.setProperty('-webkit-box-orient', 'vertical', 'important');
                    el.style.setProperty('-webkit-line-clamp', '2', 'important');
                    el.style.setProperty('overflow', 'hidden', 'important');
                    el.style.setProperty('text-overflow', 'ellipsis', 'important');
                    // Set height to allow 2 lines (13px font * 1.5 line-height * 2 lines = 39px)
                    el.style.setProperty('min-height', '39px', 'important');
                    el.style.setProperty('max-height', '39px', 'important');
                    el.style.setProperty('height', '39px', 'important');
                    // Ensure visibility
                    el.style.setProperty('visibility', 'visible', 'important');
                    el.style.setProperty('opacity', '1', 'important');
                    el.style.setProperty('white-space', 'normal', 'important');
                    el.style.setProperty('word-wrap', 'break-word', 'important');
                    el.style.setProperty('margin-bottom', '20px', 'important');
                });
            } else {
                // MOBILE: Allow full text
                document.querySelectorAll('.tkd-business-description').forEach(function(el) {
                    el.style.setProperty('display', 'block', 'important');
                    el.style.setProperty('-webkit-line-clamp', 'none', 'important');
                    el.style.setProperty('overflow', 'visible', 'important');
                    el.style.setProperty('max-height', 'none', 'important');
                    el.style.setProperty('height', 'auto', 'important');
                });
            }
            
        } catch(e) { /* Silent fail */ }
    }
    
    // Run on DOMContentLoaded and window load only
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', forceAllStyles);
    } else {
        forceAllStyles();
    }
    window.addEventListener('load', forceAllStyles);
    setTimeout(forceAllStyles, 500);
    setTimeout(forceAllStyles, 2000);
})();

(function() {
    'use strict';
    
    var ACCENT_RGB = turnkeydirColors.accentR + ', ' + turnkeydirColors.accentG + ', ' + turnkeydirColors.accentB;

    function addHoverEffects() {
        var cards = document.querySelectorAll('.tkd-listing-card, .glass-card-wrapper');
        
        cards.forEach(function(card) {
            // Skip if already has hover listeners (use V63 flag)
            if (card.dataset.hoverInitV63) return;
            card.dataset.hoverInitV63 = 'true';
            
            // V63: Set transition on outer wrapper for smooth lift animation
            card.style.transition = 'transform 0.35s cubic-bezier(0.4, 0, 0.2, 1)';
            // V63: ALWAYS remove shadow from outer wrapper (has no border-radius)
            card.style.setProperty('box-shadow', 'none', 'important');
            
            // V74: NO shadows anywhere
            card.style.setProperty('overflow', 'visible', 'important');
            card.style.setProperty('box-shadow', 'none', 'important');
            card.style.setProperty('background', 'transparent', 'important');
            
            var glassTop = card.querySelector('.glass-card-top');
            if (glassTop) {
                glassTop.style.setProperty('box-shadow', 'none', 'important');
                glassTop.style.setProperty('border-radius', '16px', 'important');
                glassTop.style.setProperty('border', '1px solid rgba(' + ACCENT_RGB + ', 0.3)', 'important');
            }
            
            card.addEventListener('mouseenter', function() {
                // V74: Outer wrapper lifts, NO shadows anywhere
                this.style.setProperty('z-index', '20', 'important');
                this.style.setProperty('box-shadow', 'none', 'important');
                
                var innerTop = this.querySelector('.glass-card-top');
                if (innerTop) {
                    // V74: NO shadow on hover
                    innerTop.style.setProperty('box-shadow', 'none', 'important');
                    innerTop.style.setProperty('border', '1px solid rgba(' + ACCENT_RGB + ', 0.5)', 'important');
                }
            });
            
            card.addEventListener('mouseleave', function() {
                // V74: Reset - NO shadows
                this.style.removeProperty('z-index');
                this.style.setProperty('box-shadow', 'none', 'important');
                
                var innerTop = this.querySelector('.glass-card-top');
                if (innerTop) {
                    // V74: NO shadow
                    innerTop.style.setProperty('box-shadow', 'none', 'important');
                    innerTop.style.setProperty('border', '1px solid rgba(' + ACCENT_RGB + ', 0.3)', 'important');
                }
            });
        });
    }
    
    // Run on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', addHoverEffects);
    } else {
        addHoverEffects();
    }
    
    // Run after short delays to catch late-loading elements
    setTimeout(addHoverEffects, 500);
    setTimeout(addHoverEffects, 2000);
})();