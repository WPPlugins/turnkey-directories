/**
 * Mapillary Image Lazy Loader
 * 
 * Optimizes Mapillary image and iframe loading for better performance
 * - Uses Intersection Observer API for efficient lazy loading
 * - Preloads images when near viewport
 * - Shows loading placeholders
 * - Handles both thumbnails and iframe embeds
 * 
 * @package TURNKEYDIR
 * @since 2.1.0
 */

(function() {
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

    /**
     * Configuration
     */
    const config = {
        // Start loading when element is 200px from viewport
        rootMargin: '200px',
        // Minimum load time for smooth transition
        minLoadTime: 300
    };

    /**
     * Lazy load Mapillary iframes
     * Uses data-src attribute and loads when element comes into view
     */
    function initIframeLazyLoading() {
        const iframes = document.querySelectorAll('iframe[data-src].mapillary-iframe-lazy');
        
        if (iframes.length === 0) {
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const iframe = entry.target;
                    const container = iframe.closest('.mapillary-iframe-container');
                    const loader = container ? container.querySelector('.mapillary-loading') : null;
                    
                    // Track load start time for minimum display duration
                    const loadStartTime = Date.now();
                    
                    // Set the src to trigger loading
                    iframe.src = iframe.dataset.src;
                    iframe.removeAttribute('data-src');
                    
                    // Handle load event
                    iframe.addEventListener('load', function() {
                        const loadDuration = Date.now() - loadStartTime;
                        const remainingTime = Math.max(0, config.minLoadTime - loadDuration);
                        
                        // Ensure smooth transition by respecting minimum load time
                        setTimeout(() => {
                            iframe.style.opacity = '1';
                            if (loader) {
                                loader.style.opacity = '0';
                                setTimeout(() => {
                                    loader.style.display = 'none';
                                }, 300);
                            }
                        }, remainingTime);
                    });
                    
                    // Handle errors
                    iframe.addEventListener('error', function() {
                        if (loader) {
                            loader.innerHTML = '<div style="color: rgba(255,255,255,0.7); text-align: center;"><i class="fas fa-exclamation-triangle"></i><p>' + tkdT('Street view temporarily unavailable') + '</p></div>';
                        }
                    });
                    
                    // Stop observing this iframe
                    observer.unobserve(iframe);
                }
            });
        }, {
            rootMargin: config.rootMargin,
            threshold: 0.01
        });

        // Observe all lazy iframes
        iframes.forEach(iframe => observer.observe(iframe));
    }

    /**
     * Optimize Mapillary thumbnail loading
     * Adds better error handling and loading states
     */
    function initThumbnailOptimization() {
        const thumbnails = document.querySelectorAll('img.mapillary-thumbnail');
        
        if (thumbnails.length === 0) {
            return;
        }

        thumbnails.forEach(img => {
            // Add loading class
            img.classList.add('loading');
            
            // Handle successful load
            img.addEventListener('load', function() {
                img.classList.remove('loading');
                img.classList.add('loaded');
            });
            
            // Handle errors with fallback
            img.addEventListener('error', function() {
                img.classList.remove('loading');
                img.classList.add('error');
                
                // Try to show a placeholder or fallback
                const container = img.closest('.enhanced-image-container, .glass-featured-image');
                if (container) {
                    const fallback = container.querySelector('.mapillary-fallback, .image-fallback');
                    if (fallback) {
                        img.style.display = 'none';
                        fallback.style.display = 'flex';
                    }
                }
            });
        });
    }

    /**
     * Preload critical Mapillary images
     * For single listing pages, preload the featured image immediately
     */
    function preloadCriticalImages() {
        // Check if we're on a single listing page
        const isSingleListing = document.body.classList.contains('single-listing') || 
                                 document.querySelector('.glass-single-listing-container');
        
        if (!isSingleListing) {
            return;
        }

        // Find the main featured image
        const featuredImg = document.querySelector('.glass-featured-image img.mapillary-thumbnail');
        
        if (featuredImg && featuredImg.dataset.src) {
            const preloader = new Image();
            preloader.src = featuredImg.dataset.src;
            preloader.onload = function() {
                featuredImg.src = featuredImg.dataset.src;
                featuredImg.removeAttribute('data-src');
            };
        }
    }

    /**
     * Add performance monitoring
     * Track Mapillary image load times for optimization
     */
    function monitorPerformance() {
        if (!config.debug || !window.performance || !window.performance.getEntriesByType) {
            return;
        }

        // Monitor resource timing for Mapillary resources
        const observer = new PerformanceObserver((list) => {
            list.getEntries().forEach((entry) => {
                if (entry.name.includes('mapillary') || entry.name.includes('scontent')) {
                    const duration = Math.round(entry.duration);
                    // Resource timing tracked silently
                }
            });
        });

        observer.observe({ entryTypes: ['resource'] });
    }

    /**
     * Initialize all optimizations
     */
    function init() {
        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
            return;
        }

        // Initialize lazy loading for iframes
        initIframeLazyLoading();
        
        // Optimize thumbnail loading
        initThumbnailOptimization();
        
        // Preload critical images on single listings
        preloadCriticalImages();
        
        // Monitor performance in debug mode
        monitorPerformance();
    }

    // Auto-initialize
    init();

    // Expose API for manual initialization if needed
    window.TURNKEYDIR_Mapillary = {
        init: init,
        config: config
    };

})();
