/**
 * TurnKey Directories 2.0 - Mobile Interactions for Business Listings
 * 
 * Handles mobile-specific interactions for single business listing pages
 * including expandable sections, image galleries, and touch gestures
 */

(function($) {
    'use strict';
    
    // Wait for DOM to be ready
    $(document).ready(function() {
        
        // ============================================
        // FORCE REMOVE SIDEBARS ON MOBILE (CRITICAL)
        // ============================================
        
        function forceRemoveSidebars() {
            if (window.innerWidth <= 768) {
                // Remove sidebar elements completely from DOM
                $('.glass-ad-sidebar-left, .glass-ad-sidebar-right, [class*="glass-ad-sidebar"], [class*="ad-sidebar"]').remove();
                
                // Also remove any divs that look like sidebars by inline styles
                $('.glass-business-container > div').each(function() {
                    const $div = $(this);
                    const style = $div.attr('style') || '';
                    
                    // If it has width 300px or 160px, it's probably a sidebar
                    if (style.includes('width: 300px') || 
                        style.includes('width:300px') || 
                        style.includes('width: 160px') || 
                        style.includes('width:160px') ||
                        style.includes('min-height: 600px')) {
                        // Don't remove if it's the main card
                        if (!$div.hasClass('glass-main-card')) {
                            $div.remove();
                        }
                    }
                });
                
                // Force container to full width using percentage (avoids horizontal scroll)
                $('.glass-business-container').css({
                    'width': '100%',
                    'max-width': '100%',
                    'min-width': '100%',
                    'padding': '8px 0 16px 0',
                    'margin': '0',
                    'display': 'block',
                    'position': 'relative',
                    'left': '0',
                    'right': '0',
                    'grid-template-columns': 'none'
                });
                
                // Force main card to full width with minimal side padding
                $('.glass-main-card').css({
                    'width': '100%',
                    'max-width': '100%',
                    'min-width': '100%',
                    'padding': '0 6px',
                    'margin': '0',
                    'position': 'relative',
                    'left': '0',
                    'right': '0',
                    'background': 'transparent',
                    'box-shadow': 'none',
                    'border-radius': '0'
                });
                
                // Force card wrappers to full width
                $('.glass-card-wrapper').css({
                    'width': '100%',
                    'max-width': '100%',
                    'min-height': 'auto',
                    'margin': '0 0 10px 0'
                });
                
                // Force two-column container to stack vertically
                $('.glass-two-column-container').css({
                    'display': 'flex',
                    'flex-direction': 'column',
                    'gap': '0'
                });
                
                $('.glass-column, .glass-column-left, .glass-column-right').css({
                    'flex': 'none',
                    'width': '100%',
                    'max-width': '100%'
                });
                
                // Also force body to prevent overflow
                $('body').css({
                    'overflow-x': 'hidden',
                    'width': '100%',
                    'max-width': '100%'
                });
            }
        }
        
        // Run immediately on page load
        forceRemoveSidebars();
        
        // Run after a short delay to catch any dynamically loaded elements
        setTimeout(forceRemoveSidebars, 100);
        setTimeout(forceRemoveSidebars, 500);
        
        // ============================================
        // EXPANDABLE BUSINESS HOURS
        // ============================================
        
        // Initialize business hours toggle
        function initBusinessHoursToggle() {
            // Check if we already have a toggle (if not, create one)
            if ($('.glass-hours-toggle').length === 0 && $('.glass-hours-table, .glass-hours-list').length > 0) {
                const $hoursTable = $('.glass-hours-table, .glass-hours-list').first();
                const $todayRow = $hoursTable.find('.glass-hours-today');
                
                // Show only today's hours initially on mobile
                if (window.innerWidth <= 768) {
                    // Clone today's hours
                    if ($todayRow.length > 0) {
                        const todayText = $todayRow.text().trim();
                        const $hoursSection = $hoursTable.closest('.glass-hours-section');
                        
                        // Create compact view
                        const $compactView = $('<div class="glass-hours-compact"></div>').html(todayText);
                        
                        // Create toggle button
                        const $toggleBtn = $('<div class="glass-hours-toggle">' +
                            '<span class="glass-hours-toggle-text">See All Hours</span>' +
                            '<span class="glass-hours-toggle-icon">▼</span>' +
                            '</div>');
                        
                        // Wrap table and make it expandable
                        $hoursTable.wrap('<div class="glass-hours-expanded"></div>');
                        
                        // Insert compact view and toggle button
                        $hoursSection.prepend($toggleBtn).prepend($compactView);
                    }
                }
            }
            
            // Handle toggle click
            $(document).on('click', '.glass-hours-toggle', function(e) {
                e.preventDefault();
                const $toggle = $(this);
                const $expanded = $toggle.siblings('.glass-hours-expanded');
                const $compact = $toggle.siblings('.glass-hours-compact');
                
                $toggle.toggleClass('expanded');
                $expanded.toggleClass('show');
                $compact.toggle();
                
                // Update text
                if ($toggle.hasClass('expanded')) {
                    $toggle.find('.glass-hours-toggle-text').text('Show Less');
                } else {
                    $toggle.find('.glass-hours-toggle-text').text('See All Hours');
                }
            });
        }
        
        // ============================================
        // IMAGE GALLERY LIGHTBOX
        // ============================================
        
        function initImageGallery() {
            // Create lightbox element if it doesn't exist
            if ($('.glass-lightbox').length === 0) {
                const $lightbox = $('<div class="glass-lightbox" style="display: none;">' +
                    '<div class="glass-lightbox-close">✕</div>' +
                    '<img class="glass-lightbox-image" src="" alt="Business Image">' +
                    '</div>');
                $('body').append($lightbox);
            }
            
            // Handle image clicks
            $(document).on('click', '.glass-gallery-image, .glass-image-item, .glass-featured-image, .glass-main-image', function(e) {
                if (window.innerWidth <= 768) {
                    e.preventDefault();
                    const imageSrc = $(this).attr('src');
                    if (imageSrc) {
                        $('.glass-lightbox-image').attr('src', imageSrc);
                        $('.glass-lightbox').fadeIn(200);
                        $('body').css('overflow', 'hidden'); // Prevent scrolling
                    }
                }
            });
            
            // Close lightbox
            $(document).on('click', '.glass-lightbox-close, .glass-lightbox', function(e) {
                if (e.target === this) {
                    $('.glass-lightbox').fadeOut(200);
                    $('body').css('overflow', ''); // Restore scrolling
                }
            });
            
            // Close lightbox with escape key
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && $('.glass-lightbox').is(':visible')) {
                    $('.glass-lightbox').fadeOut(200);
                    $('body').css('overflow', '');
                }
            });
            
            // Swipe gestures for image navigation
            let touchStartX = 0;
            let touchEndX = 0;
            
            $('.glass-lightbox').on('touchstart', function(e) {
                touchStartX = e.changedTouches[0].screenX;
            });
            
            $('.glass-lightbox').on('touchend', function(e) {
                touchEndX = e.changedTouches[0].screenX;
                handleSwipe();
            });
            
            function handleSwipe() {
                // Swipe left/right to navigate images (future enhancement)
                if (touchEndX < touchStartX - 50) {
                    // Swiped left - next image
                }
                if (touchEndX > touchStartX + 50) {
                    // Swiped right - previous image
                }
            }
        }
        
        // ============================================
        // EXPANDABLE DESCRIPTION
        // ============================================
        
        function initExpandableDescription() {
            const $description = $('.glass-about-content, .glass-description-content');
            
            if ($description.length > 0 && window.innerWidth <= 768) {
                $description.each(function() {
                    const $desc = $(this);
                    const text = $desc.text().trim();
                    
                    // If description is longer than 300 characters, truncate it
                    if (text.length > 300 && !$desc.hasClass('expanded')) {
                        const shortText = text.substring(0, 300) + '...';
                        const fullText = text;
                        
                        $desc.data('full-text', fullText);
                        $desc.data('short-text', shortText);
                        $desc.text(shortText);
                        
                        // Add "Read More" button if it doesn't exist
                        if ($desc.siblings('.glass-read-more-btn').length === 0) {
                            const $readMore = $('<button class="glass-read-more-btn">Read More</button>');
                            $desc.after($readMore);
                        }
                    }
                });
            }
            
            // Handle "Read More" click
            $(document).on('click', '.glass-read-more-btn', function(e) {
                e.preventDefault();
                const $btn = $(this);
                const $desc = $btn.siblings('.glass-about-content, .glass-description-content');
                
                if ($desc.hasClass('expanded')) {
                    $desc.text($desc.data('short-text'));
                    $desc.removeClass('expanded');
                    $btn.text('Read More');
                } else {
                    $desc.text($desc.data('full-text'));
                    $desc.addClass('expanded');
                    $btn.text('Show Less');
                }
            });
        }
        
        // ============================================
        // SMOOTH SCROLL TO SECTIONS
        // ============================================
        
        function initSmoothScroll() {
            // Smooth scroll for anchor links
            $('a[href^="#"]').on('click', function(e) {
                const target = $(this.getAttribute('href'));
                if (target.length) {
                    e.preventDefault();
                    $('html, body').stop().animate({
                        scrollTop: target.offset().top - 80
                    }, 300);
                }
            });
        }
        
        // ============================================
        // CLICK TO CALL
        // ============================================
        
        function initClickToCall() {
            // Make phone numbers clickable on mobile
            $('.glass-contact-phone').each(function() {
                const $phoneContainer = $(this);
                const phoneText = $phoneContainer.find('.glass-contact-value').text().trim();
                
                if (phoneText && !$phoneContainer.find('a').length) {
                    // Extract just the numbers
                    const phoneNumber = phoneText.replace(/\D/g, '');
                    if (phoneNumber.length >= 10) {
                        const $phoneLink = $('<a href="tel:+1' + phoneNumber + '">' + phoneText + '</a>');
                        $phoneContainer.find('.glass-contact-value').html($phoneLink);
                    }
                }
            });
        }
        
        // ============================================
        // LAZY LOAD IMAGES
        // ============================================
        
        function initLazyLoadImages() {
            // Add loading="lazy" to images that don't have it
            $('img:not([loading])').attr('loading', 'lazy');
            
            // Intersection Observer for progressive image loading
            if ('IntersectionObserver' in window) {
                const imageObserver = new IntersectionObserver(function(entries, observer) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            const img = entry.target;
                            if (img.dataset.src) {
                                img.src = img.dataset.src;
                                img.removeAttribute('data-src');
                            }
                            observer.unobserve(img);
                        }
                    });
                });
                
                // Observe all images with data-src
                document.querySelectorAll('img[data-src]').forEach(function(img) {
                    imageObserver.observe(img);
                });
            }
        }
        
        // ============================================
        // STICKY QUICK ACTIONS BAR
        // ============================================
        
        function initStickyQuickActions() {
            if (window.innerWidth <= 768) {
                const $quickActions = $('.glass-quick-actions, .glass-contact-buttons').first();
                
                if ($quickActions.length > 0 && !$quickActions.hasClass('sticky-initialized')) {
                    $quickActions.addClass('sticky-initialized');
                    
                    // Clone and make sticky
                    const $stickyActions = $quickActions.clone();
                    $stickyActions.addClass('glass-quick-actions-sticky');
                    $stickyActions.css({
                        'position': 'fixed',
                        'bottom': '0',
                        'left': '0',
                        'right': '0',
                        'z-index': '1000',
                        'background': 'rgba(26, 26, 26, 0.95)',
                        'backdrop-filter': 'blur(10px)',
                        'box-shadow': '0 -4px 12px rgba(0, 0, 0, 0.2)',
                        'display': 'none',
                        'padding': '12px 10px 16px',
                        'margin': '0'
                    });
                    
                    $('body').append($stickyActions);
                    
                    // Show/hide sticky bar based on scroll
                    let lastScrollTop = 0;
                    $(window).on('scroll', function() {
                        const scrollTop = $(this).scrollTop();
                        const quickActionsOffset = $quickActions.offset().top;
                        const quickActionsHeight = $quickActions.outerHeight();
                        
                        // Show sticky bar when original is out of view and scrolling down
                        if (scrollTop > quickActionsOffset + quickActionsHeight && scrollTop > lastScrollTop) {
                            $stickyActions.slideDown(200);
                        } else {
                            $stickyActions.slideUp(200);
                        }
                        
                        lastScrollTop = scrollTop;
                    });
                }
            }
        }
        
        // ============================================
        // REVIEWS LOAD MORE
        // ============================================
        
        function initReviewsLoadMore() {
            const $reviews = $('.glass-review, .glass-review-card');
            
            if ($reviews.length > 3 && window.innerWidth <= 768) {
                // Hide reviews after the 3rd one
                $reviews.slice(3).hide().addClass('hidden-review');
                
                // Add "Load More" button if it doesn't exist
                if ($('.glass-reviews-load-more').length === 0) {
                    const $loadMoreBtn = $('<button class="glass-reviews-load-more" style="' +
                        'display: flex; align-items: center; justify-content: center; ' +
                        'width: calc(100% - 20px); padding: 14px 20px; margin: 16px 10px; ' +
                        'background: rgba(59, 130, 246, 0.15); color: #3b82f6; ' +
                        'border: none; border-radius: 12px; font-size: 15px; ' +
                        'font-weight: 600; cursor: pointer;' +
                        '">Load More Reviews</button>');
                    
                    $('.glass-reviews-section').append($loadMoreBtn);
                }
            }
            
            // Handle "Load More" click
            $(document).on('click', '.glass-reviews-load-more', function(e) {
                e.preventDefault();
                const $btn = $(this);
                const $hiddenReviews = $('.hidden-review');
                
                // Show next 3 reviews
                $hiddenReviews.slice(0, 3).slideDown(300).removeClass('hidden-review');
                
                // Hide button if no more reviews
                if ($('.hidden-review').length === 0) {
                    $btn.slideUp(300);
                }
            });
        }
        
        // ============================================
        // VIEWPORT HEIGHT FIX FOR MOBILE BROWSERS
        // ============================================
        
        function setViewportHeight() {
            // Fix for mobile browsers that hide/show URL bar
            const vh = window.innerHeight * 0.01;
            document.documentElement.style.setProperty('--vh', vh + 'px');
        }
        
        // ============================================
        // PREVENT ZOOM ON INPUT FOCUS (iOS)
        // ============================================
        
        function preventZoomOnInput() {
            if (window.innerWidth <= 768) {
                // Ensure all inputs have font-size >= 16px to prevent zoom
                $('input, select, textarea').each(function() {
                    const fontSize = parseInt($(this).css('font-size'));
                    if (fontSize < 16) {
                        $(this).css('font-size', '16px');
                    }
                });
            }
        }
        
        // ============================================
        // INITIALIZE ALL FEATURES
        // ============================================
        
        function init() {
            initBusinessHoursToggle();
            initImageGallery();
            initExpandableDescription();
            initSmoothScroll();
            initClickToCall();
            initLazyLoadImages();
            initStickyQuickActions();
            initReviewsLoadMore();
            setViewportHeight();
            preventZoomOnInput();
        }
        
        // Initialize on page load
        init();
        
        // Re-initialize on window resize
        let resizeTimer;
        $(window).on('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                setViewportHeight();
                forceRemoveSidebars(); // Re-run sidebar removal
                
                // Re-initialize features that depend on screen size
                if (window.innerWidth <= 768) {
                    initBusinessHoursToggle();
                    initStickyQuickActions();
                }
            }, 250);
        });
        
        // Re-calculate viewport height on orientation change
        window.addEventListener('orientationchange', function() {
            setTimeout(function() {
                setViewportHeight();
                forceRemoveSidebars(); // Re-run sidebar removal
            }, 100);
        });
    });
    
})(jQuery);

