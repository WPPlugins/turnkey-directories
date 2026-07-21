/**
 * TurnKey Directories 2.0 - Mobile Layout Fix
 * 
 * This script handles mobile-specific layout adjustments.
 * IMPORTANT: Only runs on actual mobile devices (width <= 768px)
 * 
 * NO jQuery dependency - pure JavaScript for faster execution
 */

(function() {
    'use strict';
    
    // Track if we've already run to prevent multiple executions
    var hasRun = false;
    
    // Check if mobile
    function isMobile() {
        return window.innerWidth <= 768;
    }
    
    // Main fix function - runs ONCE per page load on mobile only
    function applyMobileLayout() {
        // CRITICAL: Only run on mobile devices
        if (!isMobile()) {
            return;
        }
        
        // CRITICAL: Only run once per page load
        if (hasRun) {
            return;
        }
        hasRun = true;
        
        // Use CSS classes instead of removing elements
        document.body.classList.add('tkd-mobile-active');
        
        // Hide sidebars via CSS class (don't remove them!)
        var sidebarSelectors = [
            '.glass-ad-sidebar-left',
            '.glass-ad-sidebar-right'
        ];
        
        sidebarSelectors.forEach(function(selector) {
            var elements = document.querySelectorAll(selector);
            elements.forEach(function(el) {
                el.classList.add('tkd-mobile-hidden');
            });
        });
        
        // Add mobile class to containers (CSS will handle the rest)
        var containers = document.querySelectorAll('.glass-business-container');
        containers.forEach(function(container) {
            container.classList.add('tkd-mobile-container');
        });
        
        // Add mobile class to main cards
        var mainCards = document.querySelectorAll('.glass-main-card');
        mainCards.forEach(function(card) {
            card.classList.add('tkd-mobile-main-card');
        });
    }
    
    // Add the required CSS for mobile classes
    function addMobileCSS() {
        if (document.getElementById('tkd-mobile-critical-css')) {
            return; // Already added
        }
        
        var css = document.createElement('style');
        css.id = 'tkd-mobile-critical-css';
        css.textContent = [
            '.tkd-mobile-hidden { display: none !important; visibility: hidden !important; }',
            '.tkd-mobile-active { width: 100vw !important; max-width: 100vw !important; overflow-x: hidden !important; }',
            '.tkd-mobile-container { display: block !important; width: 100% !important; max-width: 100% !important; padding: 0 !important; margin: 0 !important; grid-template-columns: none !important; }',
            '.tkd-mobile-main-card { width: 100% !important; max-width: 100% !important; padding: 0 8px !important; margin: 0 !important; box-sizing: border-box !important; }'
        ].join('\n');
        
        document.head.appendChild(css);
    }
    
    // Initialize - run once when DOM is ready
    function init() {
        addMobileCSS();
        applyMobileLayout();
    }
    
    // Run when DOM is ready (ONCE)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
    // Handle orientation change - but reset the hasRun flag first
    window.addEventListener('orientationchange', function() {
        hasRun = false; // Allow re-run after orientation change
        setTimeout(applyMobileLayout, 100);
    });
    
})();

