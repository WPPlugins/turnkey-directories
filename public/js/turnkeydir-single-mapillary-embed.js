/**
 * TurnKey Directories - single-listing Mapillary embed progressive loader.
 *
 * Extracted from the conditional inline script formerly in single-listing.php
 * (rendered only when a Mapillary embed is present). Enqueued under the same
 * condition. No per-page PHP data.
 *
 * @package TURNKEYDIR
 */
                        // Progressive loading: show thumbnail first, load embed on click
                        (function() {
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
                            
                            const container = document.querySelector('.mapillary-progressive-container');
                            if (!container) return;
                            
                            const embedUrl = container.dataset.embedUrl;
                            const clickOverlay = container.querySelector('.mapillary-click-overlay');
                            const iframeWrapper = container.querySelector('.mapillary-iframe-wrapper');
                            const iframe = container.querySelector('.mapillary-embed-iframe');
                            const spinner = container.querySelector('.mapillary-loading-spinner');
                            const previewThumb = container.querySelector('.mapillary-preview-thumb');

                            // The server aims ordinary (not 360°) photos at the street with
                            // &x=..&y=.. (the viewer's starting centre, 0-1 across and down the
                            // photo). Mapillary fills the box with the photo, so how far the
                            // centre can move depends on the box: in a wide box only part of the
                            // photo's height shows, in a squarer or tall one (phone held upright)
                            // all of it does, and a centre past that range would leave a black
                            // band beside the photo. Keep x and y inside the range the box
                            // allows (the middle, 0.5, when the whole width or height shows).
                            function fitCamera(url, boxWidth, boxHeight) {
                                var xMatch = /[?&]x=([0-9.]+)/.exec(url);
                                var yMatch = /[?&]y=([0-9.]+)/.exec(url);
                                if (!xMatch || !yMatch || !previewThumb) return url;
                                var photoWidth = parseFloat(previewThumb.getAttribute('width'));
                                var photoHeight = parseFloat(previewThumb.getAttribute('height'));
                                if (!(photoWidth > 0 && photoHeight > 0 && boxWidth > 0 && boxHeight > 0)) return url;
                                var photoRatio = photoWidth / photoHeight;
                                var boxRatio = boxWidth / boxHeight;
                                var shownHeight = Math.min(1, photoRatio / boxRatio); // share of the photo's height in view
                                var shownWidth = Math.min(1, boxRatio / photoRatio);  // share of its width in view
                                var fit = function (value, shown) {
                                    var v = Math.max(shown / 2, Math.min(1 - shown / 2, parseFloat(value)));
                                    // Round towards the middle so rounding never crosses the edge.
                                    return String(v > 0.5 ? Math.floor(v * 1000) / 1000 : Math.ceil(v * 1000) / 1000);
                                };
                                return url.replace(/([?&])x=[0-9.]+/, '$1x=' + fit(xMatch[1], shownWidth))
                                          .replace(/([?&])y=[0-9.]+/, '$1y=' + fit(yMatch[1], shownHeight));
                            }
                            let modalFitLandscape = null; // orientation the full-screen viewer was fitted for

                            if (!embedUrl) return;
                            
                            // Mobile detection: screen width <= 768px or touch device
                            function isMobileDevice() {
                                return window.innerWidth <= 768 || ('ontouchstart' in window || navigator.maxTouchPoints > 0);
                            }
                            
                            // CRITICAL: On mobile, completely remove inline iframe from DOM to prevent any possibility of it showing
                            let inlineIframeRemoved = false;
                            if (isMobileDevice()) {
                                // Check if modal exists - if it does, remove inline iframe completely
                                const modalCheck = document.getElementById('mapillary-fullscreen-modal');
                                if (modalCheck && modalCheck.querySelector('.mapillary-modal-iframe')) {
                                    // Modal exists, so remove inline iframe wrapper entirely
                                    if (iframeWrapper) {
                                        iframeWrapper.remove(); // Remove from DOM completely
                                        inlineIframeRemoved = true;
                                    }
                                    if (iframe) {
                                        iframe.remove(); // Remove from DOM completely
                                    }
                                    if (spinner) {
                                        spinner.remove(); // Remove from DOM completely
                                    }
                                } else {
                                    // Modal doesn't exist, just hide inline (fallback mode)
                                    if (iframeWrapper) {
                                        iframeWrapper.style.display = 'none';
                                        iframeWrapper.style.visibility = 'hidden';
                                        iframeWrapper.style.opacity = '0';
                                        iframeWrapper.style.pointerEvents = 'none';
                                    }
                                    if (iframe) {
                                        iframe.style.display = 'none';
                                        iframe.style.visibility = 'hidden';
                                        iframe.style.opacity = '0';
                                        iframe.style.pointerEvents = 'none';
                                    }
                                    if (spinner) {
                                        spinner.style.display = 'none';
                                    }
                                }
                                // Prevent container from expanding
                                container.classList.remove('mapillary-interactive-active');
                            }
                            
                            // Function to get modal elements (lookup on demand)
                            function getModalElements() {
                                const modal = document.getElementById('mapillary-fullscreen-modal');
                                if (!modal) return null;
                                return {
                                    modal: modal,
                                    iframe: modal.querySelector('.mapillary-modal-iframe'),
                                    spinner: modal.querySelector('.mapillary-modal-loading-spinner'),
                                    closeBtn: modal.querySelector('.mapillary-modal-close'),
                                    backdrop: modal.querySelector('.mapillary-modal-backdrop')
                                };
                            }
                            
                            let isLoaded = false;
                            let modalIsLoaded = false;
                            let usingModalMode = false; // Flag to prevent inline loading when modal is used
                            
                            // Function to open fullscreen modal (mobile only)
                            function openFullscreenModal() {
                                const modalElements = getModalElements();
                                if (!modalElements || !modalElements.modal || !modalElements.iframe) {
                                    return false;
                                }
                                
                                // CRITICAL: Prevent inline view from loading/displaying on mobile
                                // Hide inline iframe wrapper immediately and prevent any loading
                                if (iframeWrapper) {
                                    iframeWrapper.style.display = 'none';
                                    iframeWrapper.style.visibility = 'hidden';
                                    iframeWrapper.style.opacity = '0';
                                    iframeWrapper.style.pointerEvents = 'none';
                                    iframeWrapper.style.height = '0';
                                    iframeWrapper.style.width = '0';
                                }
                                // Remove interactive class to prevent height changes
                                if (container) {
                                    container.classList.remove('mapillary-interactive-active');
                                    container.style.height = '';
                                    container.style.minHeight = '';
                                }
                                // Hide and disable inline iframe completely
                                if (iframe) {
                                    iframe.style.display = 'none';
                                    iframe.style.visibility = 'hidden';
                                    iframe.style.opacity = '0';
                                    iframe.style.pointerEvents = 'none';
                                    iframe.style.width = '0';
                                    iframe.style.height = '0';
                                    // Clear src to stop any loading
                                    if (iframe.src) {
                                        iframe.src = '';
                                    }
                                }
                                // Hide spinner
                                if (spinner) {
                                    spinner.style.display = 'none';
                                    spinner.style.visibility = 'hidden';
                                }
                                
                                // Mark that we're using modal, not inline
                                isLoaded = false; // Reset flag to prevent inline from loading
                                usingModalMode = true; // Set flag to prevent any inline loading
                                
                                // Force inline to stay hidden with CSS
                                if (iframeWrapper) {
                                    iframeWrapper.setAttribute('data-mobile-hidden', 'true');
                                }
                                
                                // CRITICAL: Hide the static featured image container so only modal shows
                                const featuredImageContainer = container.closest('.glass-featured-image-container');
                                if (featuredImageContainer) {
                                    featuredImageContainer.style.display = 'none';
                                    featuredImageContainer.setAttribute('data-hidden-by-modal', 'true');
                                }
                                
                                // CRITICAL: Move modal to body level to escape any parent constraints
                                if (modalElements.modal.parentElement !== document.body) {
                                    document.body.appendChild(modalElements.modal);
                                }
                                
                                // CRITICAL: Prevent body/html scrolling
                                const scrollY = window.scrollY;
                                document.body.style.position = 'fixed';
                                document.body.style.top = `-${scrollY}px`;
                                document.body.style.left = '0';
                                document.body.style.right = '0';
                                document.body.style.width = '100%';
                                document.body.style.overflow = 'hidden';
                                document.documentElement.style.overflow = 'hidden';
                                
                                // Force modal to be truly fullscreen - use 100% and viewport units
                                const vw = window.innerWidth;
                                const vh = window.innerHeight;
                                modalElements.modal.style.position = 'fixed';
                                modalElements.modal.style.top = '0';
                                modalElements.modal.style.left = '0';
                                modalElements.modal.style.right = '0';
                                modalElements.modal.style.bottom = '0';
                                modalElements.modal.style.width = vw + 'px';
                                modalElements.modal.style.height = vh + 'px';
                                modalElements.modal.style.maxWidth = 'none';
                                modalElements.modal.style.maxHeight = 'none';
                                modalElements.modal.style.minWidth = vw + 'px';
                                modalElements.modal.style.minHeight = vh + 'px';
                                modalElements.modal.style.margin = '0';
                                modalElements.modal.style.padding = '0';
                                modalElements.modal.style.display = 'block';
                                modalElements.modal.style.visibility = 'visible';
                                modalElements.modal.style.opacity = '1';
                                modalElements.modal.style.zIndex = '99999';
                                modalElements.modal.style.boxSizing = 'border-box';
                                modalElements.modal.classList.add('mapillary-modal-open');
                                
                                // Ensure modal content and iframe are fullscreen too
                                if (modalElements.modal.querySelector('.mapillary-modal-content')) {
                                    const modalContent = modalElements.modal.querySelector('.mapillary-modal-content');
                                    modalContent.style.width = '100%';
                                    modalContent.style.height = '100%';
                                    modalContent.style.maxWidth = 'none';
                                    modalContent.style.maxHeight = 'none';
                                }
                                if (modalElements.modal.querySelector('.mapillary-modal-iframe-wrapper')) {
                                    const iframeWrapper = modalElements.modal.querySelector('.mapillary-modal-iframe-wrapper');
                                    iframeWrapper.style.width = '100%';
                                    iframeWrapper.style.height = '100%';
                                }
                                if (modalElements.iframe) {
                                    modalElements.iframe.style.width = '100%';
                                    modalElements.iframe.style.height = '100%';
                                    modalElements.iframe.style.minWidth = vw + 'px';
                                    modalElements.iframe.style.minHeight = vh + 'px';
                                }
                                
                                // CRITICAL: Hide loading spinner immediately and completely
                                if (modalElements.spinner) {
                                    modalElements.spinner.style.display = 'none';
                                    modalElements.spinner.style.visibility = 'hidden';
                                    modalElements.spinner.style.opacity = '0';
                                    modalElements.spinner.style.pointerEvents = 'none';
                                    modalElements.spinner.style.zIndex = '-1';
                                    modalElements.spinner.style.height = '0';
                                    modalElements.spinner.style.width = '0';
                                    // Don't remove from DOM - just hide it completely to avoid errors
                                }
                                
                                // CRITICAL: Ensure close button is always visible and on top
                                // Positioned in top-right, below the Mapillary author icon
                                // Subtle, tasteful design - smaller and less prominent
                                if (modalElements.closeBtn) {
                                    modalElements.closeBtn.style.display = 'flex';
                                    modalElements.closeBtn.style.visibility = 'visible';
                                    modalElements.closeBtn.style.opacity = '1';
                                    modalElements.closeBtn.style.zIndex = '999999';
                                    modalElements.closeBtn.style.pointerEvents = 'auto';
                                    modalElements.closeBtn.style.position = 'fixed';
                                    modalElements.closeBtn.style.top = '70px'; // Below author icon (which is around top: 16px)
                                    modalElements.closeBtn.style.right = '16px';
                                    modalElements.closeBtn.style.bottom = 'auto';
                                    modalElements.closeBtn.style.left = 'auto';
                                    modalElements.closeBtn.style.transform = 'none';
                                    modalElements.closeBtn.style.width = '36px';
                                    modalElements.closeBtn.style.height = '36px';
                                    modalElements.closeBtn.style.background = 'rgba(0, 0, 0, 0.4)';
                                    modalElements.closeBtn.style.border = 'none';
                                    modalElements.closeBtn.style.borderRadius = '50%';
                                    modalElements.closeBtn.style.backdropFilter = 'blur(4px)';
                                    modalElements.closeBtn.style.webkitBackdropFilter = 'blur(4px)';
                                    // Ensure X icon is visible and white (CSS-based X, not Font Awesome)
                                    const closeX = modalElements.closeBtn.querySelector('.mapillary-close-x');
                                    if (closeX) {
                                        closeX.style.display = 'block';
                                        closeX.style.visibility = 'visible';
                                        closeX.style.opacity = '1';
                                        const xLines = closeX.querySelectorAll('span');
                                        xLines.forEach(line => {
                                            line.style.background = '#ffffff';
                                            line.style.display = 'block';
                                            line.style.visibility = 'visible';
                                            line.style.opacity = '1';
                                        });
                                    }
                                }
                                
                                // Hide any progress bars or loading indicators in modal and iframe
                                const progressBars = modalElements.modal.querySelectorAll('progress, .progress, [class*="progress"], [class*="loading-bar"], [class*="loading"]');
                                progressBars.forEach(function(bar) {
                                    bar.style.display = 'none';
                                    bar.style.visibility = 'hidden';
                                    bar.style.height = '0';
                                    bar.style.width = '0';
                                    bar.style.opacity = '0';
                                });
                                
                                // Also hide any progress bars that might be in the iframe (after it loads)
                                setTimeout(function() {
                                    try {
                                        const iframeDoc = modalElements.iframe.contentDocument || modalElements.iframe.contentWindow.document;
                                        if (iframeDoc) {
                                            const iframeProgress = iframeDoc.querySelectorAll('progress, .progress, [class*="progress"], [class*="loading-bar"]');
                                            iframeProgress.forEach(function(bar) {
                                                bar.style.display = 'none';
                                                bar.style.visibility = 'hidden';
                                                bar.style.height = '0';
                                            });
                                        }
                                    } catch(e) {
                                        // Cross-origin, can't access iframe content
                                    }
                                }, 1000);
                                
                                // If not already loaded, set src and load in background
                                if (!modalIsLoaded) {
                                    modalIsLoaded = true;

                                    // CSS sets `opacity: 0 !important` on .mapillary-modal-iframe;
                                    // a non-!important inline style is ignored, so use setProperty
                                    // with priority='important' to force the iframe visible.
                                    modalElements.iframe.style.setProperty('opacity', '1', 'important');

                                    // Set iframe src to start loading in background
                                    modalFitLandscape = window.innerWidth > window.innerHeight;
                                    modalElements.iframe.src = fitCamera(embedUrl, window.innerWidth, window.innerHeight);

                                    modalElements.iframe.addEventListener('error', function () {
                                        console.error('[TURNKEYDIR] Mapillary modal iframe failed:', modalElements.iframe.src);
                                    }, { once: true });
                                } else {
                                    // Already loaded, just show it (same !important reason as above)
                                    modalElements.iframe.style.setProperty('opacity', '1', 'important');
                                }
                                
                                // Lock orientation to landscape if supported
                                if (screen.orientation && screen.orientation.lock) {
                                    screen.orientation.lock('landscape').catch(function(err) {
                                        // Orientation lock not supported or denied
                                    });
                                }
                                
                                // Handle orientation changes
                                function handleOrientationChange() {
                                    const vw = window.innerWidth;
                                    const vh = window.innerHeight;
                                    modalElements.modal.style.width = vw + 'px';
                                    modalElements.modal.style.height = vh + 'px';
                                    modalElements.modal.style.minWidth = vw + 'px';
                                    modalElements.modal.style.minHeight = vh + 'px';
                                    if (modalElements.iframe) {
                                        modalElements.iframe.style.minWidth = vw + 'px';
                                        modalElements.iframe.style.minHeight = vh + 'px';
                                        // Turned between portrait and landscape: the viewer was aimed
                                        // for the other shape, so reopen it aimed for this one. Only
                                        // on a real turn, not on every resize (a phone's address bar
                                        // changes the height while scrolling).
                                        const landscape = vw > vh;
                                        if (modalIsLoaded && null !== modalFitLandscape && landscape !== modalFitLandscape
                                            && modalElements.modal.classList.contains('mapillary-modal-open')) {
                                            const refit = fitCamera(embedUrl, vw, vh);
                                            modalFitLandscape = landscape;
                                            if (refit !== modalElements.iframe.src) {
                                                modalElements.iframe.src = refit;
                                            }
                                        }
                                    }
                                }
                                
                                window.addEventListener('orientationchange', handleOrientationChange);
                                window.addEventListener('resize', handleOrientationChange);
                                
                                // Setup close handlers
                                setupCloseHandlers();
                                
                                // Also attach direct handler to close button for extra reliability
                                if (modalElements.closeBtn) {
                                    modalElements.closeBtn.onclick = function(e) {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        e.stopImmediatePropagation();
                                        closeFullscreenModal();
                                        return false;
                                    };
                                }
                                
                                return true;
                            }
                            
                            // Function to close fullscreen modal
                            function closeFullscreenModal() {
                                const modalElements = getModalElements();
                                if (!modalElements || !modalElements.modal) return;
                                
                                // Unlock orientation
                                if (screen.orientation && screen.orientation.unlock) {
                                    screen.orientation.unlock();
                                }
                                
                                // Hide modal
                                modalElements.modal.style.display = 'none';
                                modalElements.modal.style.visibility = 'hidden';
                                modalElements.modal.classList.remove('mapillary-modal-open');
                                
                                // Restore body scrolling
                                const scrollY = document.body.style.top;
                                document.body.style.position = '';
                                document.body.style.top = '';
                                document.body.style.left = '';
                                document.body.style.right = '';
                                document.body.style.width = '';
                                document.body.style.overflow = '';
                                document.documentElement.style.overflow = '';
                                if (scrollY) {
                                    window.scrollTo(0, parseInt(scrollY || '0') * -1);
                                }
                                
                                // Show the static featured image container again
                                const featuredImageContainer = document.querySelector('.glass-featured-image-container[data-hidden-by-modal="true"]');
                                if (featuredImageContainer) {
                                    featuredImageContainer.style.display = '';
                                    featuredImageContainer.removeAttribute('data-hidden-by-modal');
                                }
                                
                                modalIsLoaded = false;
                                modalFitLandscape = null;
                            }
                            
                            // Setup close modal event handlers - use direct handlers for reliability
                            let closeHandlersSetup = false;
                            function setupCloseHandlers() {
                                if (closeHandlersSetup) return;
                                closeHandlersSetup = true;
                                
                                // Close button - use direct handler
                                document.addEventListener('click', function(e) {
                                    const closeBtn = e.target.closest('.mapillary-modal-close');
                                    if (closeBtn) {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        e.stopImmediatePropagation();
                                        closeFullscreenModal();
                                        return false;
                                    }
                                    
                                    // Backdrop click
                                    if (e.target.classList.contains('mapillary-modal-backdrop')) {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        closeFullscreenModal();
                                        return false;
                                    }
                                }, true); // Use capture phase
                                
                                // Close on Escape key
                                document.addEventListener('keydown', function(e) {
                                    if (e.key === 'Escape' || e.keyCode === 27) {
                                        const modalElements = getModalElements();
                                        if (modalElements && modalElements.modal && 
                                            (modalElements.modal.style.display === 'block' || 
                                             modalElements.modal.classList.contains('mapillary-modal-open'))) {
                                            e.preventDefault();
                                            e.stopPropagation();
                                            closeFullscreenModal();
                                            return false;
                                        }
                                    }
                                }, true);
                            }
                            
                            // Setup handlers when modal opens
                            setupCloseHandlers();
                            
                            // Function to load inline embed (desktop only - mobile uses modal)
                            function loadEmbed() {
                                // CRITICAL: NEVER load inline on mobile - always return early
                                // Check this FIRST before anything else
                                const isMobile = window.innerWidth <= 768 || ('ontouchstart' in window || navigator.maxTouchPoints > 0);
                                if (isMobile) {
                                    usingModalMode = true;
                                    // Force hide everything
                                    if (iframeWrapper) {
                                        iframeWrapper.style.display = 'none';
                                        iframeWrapper.style.visibility = 'hidden';
                                    }
                                    if (iframe) {
                                        iframe.style.display = 'none';
                                        iframe.src = '';
                                    }
                                    if (container) {
                                        container.classList.remove('mapillary-interactive-active');
                                    }
                                    return;
                                }
                                
                                // CRITICAL: Never load inline if inline iframe was removed or modal mode is active
                                if (usingModalMode || inlineIframeRemoved) {
                                    return;
                                }
                                
                                // Check if iframe still exists (might have been removed)
                                if (!iframe || !iframeWrapper) {
                                    return;
                                }
                                
                                if (isLoaded || usingModalMode) return;
                                isLoaded = true;
                                
                                // Add class to container to trigger mobile height increase and overlay hiding
                                container.classList.add('mapillary-interactive-active');
                                
                                // Hide image controls (photo author info) on mobile
                                const imageControls = container.closest('.glass-featured-image-container')?.querySelector('.glass-image-controls');
                                if (imageControls) {
                                    imageControls.style.display = 'none';
                                }
                                
                                // Hide click overlay, show iframe wrapper
                                if (clickOverlay) clickOverlay.style.display = 'none';
                                // CRITICAL: Only show iframe wrapper if it still exists (not removed on mobile)
                                if (iframeWrapper && iframe) {
                                    iframeWrapper.style.display = 'block';
                                // Set iframe src to start loading
                                var box = container.getBoundingClientRect();
                                iframe.src = fitCamera(embedUrl, box.width, box.height);
                                } else {
                                    return;
                                }
                                
                                // Show iframe and hide spinner when loaded
                                iframe.addEventListener('load', function() {
                                    iframe.style.opacity = '1';
                                    if (spinner) spinner.style.display = 'none';
                                    if (previewThumb) previewThumb.style.display = 'none';
                                    container.style.cursor = 'default';
                                }, { once: true });
                                
                                // Handle iframe errors
                                iframe.addEventListener('error', function() {
                                    if (spinner) {
                                        spinner.innerHTML = '<p style="color: rgba(255,255,255,0.9); font-size: 0.9rem;">' + tkdT('360° view unavailable') + '</p>';
                                    }
                                    // Remove active class on error
                                    container.classList.remove('mapillary-interactive-active');
                                    // Show image controls again on error
                                    if (imageControls) {
                                        imageControls.style.display = '';
                                    }
                                }, { once: true });
                            }
                            
                            // Load on click - mobile opens modal, desktop loads inline
                            function handleMapillaryClick(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                e.stopImmediatePropagation(); // Prevent any other handlers
                                
                                const isMobile = isMobileDevice();
                                
                                if (isMobile) {
                                    // CRITICAL: Immediately prevent inline from showing
                                    if (iframeWrapper) {
                                        iframeWrapper.style.display = 'none';
                                        iframeWrapper.style.visibility = 'hidden';
                                        iframeWrapper.style.opacity = '0';
                                        iframeWrapper.style.pointerEvents = 'none';
                                    }
                                    if (iframe) {
                                        iframe.style.display = 'none';
                                        iframe.style.visibility = 'hidden';
                                        iframe.style.opacity = '0';
                                        iframe.style.pointerEvents = 'none';
                                        iframe.src = ''; // Clear src immediately
                                    }
                                    if (spinner) {
                                        spinner.style.display = 'none';
                                    }
                                    container.classList.remove('mapillary-interactive-active');
                                    
                                    // Set flag immediately to prevent any inline loading
                                    usingModalMode = true;
                                    
                                    // On mobile, ONLY open modal - NEVER load inline
                                    const modalElements = getModalElements();
                                    if (modalElements && modalElements.modal && modalElements.iframe) {
                                        openFullscreenModal();
                                    } else {
                                        // Don't fallback to inline on mobile - just show error
                                        alert(tkdT('Street view is not available on mobile. Please use desktop view.'));
                                    }
                                } else {
                                    // Desktop: load inline
                                    loadEmbed();
                                }
                            }
                            
                            // Add click handler to container and click overlay
                            // Use capture phase to ensure we handle it first
                            container.addEventListener('click', handleMapillaryClick, true);
                            if (clickOverlay) {
                                clickOverlay.addEventListener('click', handleMapillaryClick, true);
                                // Ensure click overlay is clickable
                                clickOverlay.style.pointerEvents = 'auto';
                            }
                            
                            // CRITICAL: On mobile, completely disable inline loading by overriding container behavior
                            if (isMobileDevice()) {
                                // Remove any possibility of inline loading
                                container.addEventListener('click', function(e) {
                                    // This runs after handleMapillaryClick, so if modal didn't open, prevent default
                                    if (usingModalMode && !document.getElementById('mapillary-fullscreen-modal')?.style.display === 'block') {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        e.stopImmediatePropagation();
                                    }
                                }, false);
                            }
                            
                            // Handle window resize - if user resizes from mobile to desktop, reset states
                            let resizeTimer;
                            window.addEventListener('resize', function() {
                                clearTimeout(resizeTimer);
                                resizeTimer = setTimeout(function() {
                                    const modalElements = getModalElements();
                                    // If modal is open and user resized to desktop, close modal and load inline
                                    if (modalElements && modalElements.modal && modalElements.modal.style.display === 'block' && !isMobileDevice()) {
                                        closeFullscreenModal();
                                        if (!isLoaded) {
                                            loadEmbed();
                                        }
                                    }
                                }, 250);
                            });
                        })();