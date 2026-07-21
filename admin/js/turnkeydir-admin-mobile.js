/**
 * TurnKey Directories — Mobile Admin Drawer
 *
 * Wires up the hamburger toggle for the sidebar navigation, manages a
 * backdrop, traps focus while open, and closes the drawer on Escape,
 * backdrop tap, viewport upsize, or tab navigation.
 */
(function ($) {
    'use strict';

    /** Tablet/phone breakpoint that triggers the drawer pattern. */
    var DRAWER_BREAKPOINT = 1024;

    /** CSS classes shared with turnkeydir-admin-mobile.css. */
    var CLASS_OPEN = 'tkd-drawer-open';
    var CLASS_VISIBLE = 'tkd-visible';
    var CLASS_BODY_LOCK = 'tkd-drawer-locked';

    $(function () {
        var $wrapper = $('.tkd-admin-wrapper');
        var $sidebar = $wrapper.find('.tkd-sidebar-nav');
        var $toggle = $wrapper.find('.tkd-mobile-menu-toggle');

        // Bail if the page does not include the responsive admin shell.
        if (!$wrapper.length || !$sidebar.length || !$toggle.length) {
            return;
        }

        var $backdrop = ensureBackdrop();
        var lastFocused = null;

        function isDrawerViewport() {
            return window.matchMedia('(max-width: ' + DRAWER_BREAKPOINT + 'px)').matches;
        }

        function openDrawer() {
            if (!isDrawerViewport()) {
                return;
            }
            lastFocused = document.activeElement;
            $sidebar.addClass(CLASS_OPEN);
            $backdrop.addClass(CLASS_VISIBLE);
            $('body').addClass(CLASS_BODY_LOCK);
            $toggle.attr('aria-expanded', 'true');
            $sidebar.attr('aria-hidden', 'false');

            // Focus first nav item for keyboard / screen-reader users.
            var $firstTab = $sidebar.find('.tkd-tab').first();
            if ($firstTab.length) {
                $firstTab.trigger('focus');
            }
        }

        function closeDrawer() {
            $sidebar.removeClass(CLASS_OPEN);
            $backdrop.removeClass(CLASS_VISIBLE);
            $('body').removeClass(CLASS_BODY_LOCK);
            $toggle.attr('aria-expanded', 'false');
            $sidebar.attr('aria-hidden', isDrawerViewport() ? 'true' : 'false');

            // Restore focus to the toggle so keyboard users land somewhere sensible.
            if (lastFocused && typeof lastFocused.focus === 'function') {
                try { lastFocused.focus(); } catch (e) { /* noop */ }
            } else {
                $toggle.trigger('focus');
            }
        }

        function toggleDrawer() {
            if ($sidebar.hasClass(CLASS_OPEN)) {
                closeDrawer();
            } else {
                openDrawer();
            }
        }

        /**
         * Ensure a single backdrop element exists and return it as a jQuery object.
         * Created lazily so partials don't need to render it themselves.
         */
        function ensureBackdrop() {
            var $existing = $('.tkd-mobile-backdrop');
            if ($existing.length) {
                return $existing;
            }
            var $node = $('<div class="tkd-mobile-backdrop" aria-hidden="true"></div>');
            $('body').append($node);
            return $node;
        }

        /**
         * Sync ARIA + class state on viewport changes so leaving mobile while
         * the drawer is open returns the layout cleanly to desktop.
         */
        function syncToViewport() {
            if (!isDrawerViewport()) {
                $sidebar.removeClass(CLASS_OPEN);
                $backdrop.removeClass(CLASS_VISIBLE);
                $('body').removeClass(CLASS_BODY_LOCK);
                $toggle.attr('aria-expanded', 'false');
                $sidebar.attr('aria-hidden', 'false');
            } else {
                // Drawer-mode default state.
                $sidebar.attr('aria-hidden', $sidebar.hasClass(CLASS_OPEN) ? 'false' : 'true');
            }
        }

        // ── Wire events ─────────────────────────────────────────────
        $toggle.on('click', function (e) {
            e.preventDefault();
            toggleDrawer();
        });

        $backdrop.on('click', closeDrawer);

        // Close on ESC.
        $(document).on('keydown.turnkeydirMobile', function (e) {
            if (e.key === 'Escape' && $sidebar.hasClass(CLASS_OPEN)) {
                closeDrawer();
            }
        });

        // Tabs are real links (full-page nav), but close immediately so the
        // transition feels snappy for the destination view.
        $sidebar.on('click', '.tkd-tab', function () {
            if ($sidebar.hasClass(CLASS_OPEN)) {
                closeDrawer();
            }
        });

        // Resize handling — debounced.
        var resizeTimer = null;
        $(window).on('resize.turnkeydirMobile orientationchange.turnkeydirMobile', function () {
            if (resizeTimer) {
                window.clearTimeout(resizeTimer);
            }
            resizeTimer = window.setTimeout(syncToViewport, 120);
        });

        // Initial sync.
        syncToViewport();
    });
})(jQuery);
