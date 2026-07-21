(function () {
    'use strict';

    var gallery = document.getElementById('tkd-listing-gallery');
    if (!gallery) return;

    var thumbs = gallery.querySelectorAll('.tkd-gallery-thumb');
    var mainImg = gallery.querySelector('.tkd-gallery-active-img');
    if (!mainImg) return;

    var images = [];
    if (thumbs.length > 0) {
        thumbs.forEach(function (t) { images.push(t.dataset.full || t.src); });
    } else {
        images.push(mainImg.src);
    }

    if (images.length < 2) return;

    var inlineApi = window.__turnkeydirGallery;
    var current = inlineApi ? inlineApi.cur() : 0;

    function goTo(index) {
        current = ((index % images.length) + images.length) % images.length;
        if (inlineApi) {
            inlineApi.go(current);
        } else {
            mainImg.classList.add('fade-out');
            setTimeout(function () {
                mainImg.src = images[current];
                mainImg.classList.remove('fade-out');
            }, 180);
            thumbs.forEach(function (t, i) {
                t.classList.toggle('active', i === current);
            });
        }
    }

    /* ══════════════════════════════════
       LIGHTBOX (full-screen on click)
       ══════════════════════════════════ */

    var lbActive = false;

    var overlay = document.createElement('div');
    overlay.className = 'tkd-lightbox-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,0.92);'
        + 'display:flex;align-items:center;justify-content:center;'
        + 'opacity:0;visibility:hidden;transition:opacity 0.3s ease,visibility 0.3s ease;';
    overlay.innerHTML =
        '<div class="tkd-lightbox-wrap">' +
            '<button class="tkd-lb-close" aria-label="Close">&times;</button>' +
            '<button class="tkd-lb-prev" aria-label="Previous">&lsaquo;</button>' +
            '<div class="tkd-lb-stage"><img class="tkd-lb-img" src="" alt=""></div>' +
            '<button class="tkd-lb-next" aria-label="Next">&rsaquo;</button>' +
            '<div class="tkd-lb-counter"></div>' +
            '<div class="tkd-lb-thumbs"></div>' +
        '</div>';
    document.body.appendChild(overlay);

    var lbImg = overlay.querySelector('.tkd-lb-img');
    var lbCounter = overlay.querySelector('.tkd-lb-counter');
    var lbThumbs = overlay.querySelector('.tkd-lb-thumbs');
    var lbAutoTimer = null;
    var SLIDE_INTERVAL = 5000;

    images.forEach(function (src, i) {
        var t = document.createElement('img');
        t.src = src;
        t.className = 'tkd-lb-thumb';
        t.dataset.index = i;
        lbThumbs.appendChild(t);
    });

    function lbShow(index) {
        current = ((index % images.length) + images.length) % images.length;
        lbImg.src = images[current];
        lbCounter.textContent = (current + 1) + ' / ' + images.length;

        lbThumbs.querySelectorAll('.tkd-lb-thumb').forEach(function (t, i) {
            t.classList.toggle('active', i === current);
        });

        goTo(current);
    }

    function lbOpen(index) {
        lbShow(index);
        overlay.style.opacity = '1';
        overlay.style.visibility = 'visible';
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        lbActive = true;
        if (inlineApi) inlineApi.stop();
        lbStartAuto();
    }

    function lbClose() {
        overlay.style.opacity = '0';
        overlay.style.visibility = 'hidden';
        overlay.classList.remove('active');
        document.body.style.overflow = '';
        lbActive = false;
        lbStopAuto();
        if (inlineApi) inlineApi.start();
    }

    function lbNext() { lbShow(current + 1); lbResetAuto(); }
    function lbPrev() { lbShow(current - 1); lbResetAuto(); }

    function lbStartAuto() { lbAutoTimer = setInterval(function () { lbShow(current + 1); }, SLIDE_INTERVAL); }
    function lbStopAuto() { clearInterval(lbAutoTimer); }
    function lbResetAuto() { lbStopAuto(); lbStartAuto(); }

    mainImg.style.cursor = 'pointer';
    mainImg.addEventListener('click', function () { lbOpen(current); });

    overlay.querySelector('.tkd-lb-close').addEventListener('click', lbClose);
    overlay.querySelector('.tkd-lb-prev').addEventListener('click', lbPrev);
    overlay.querySelector('.tkd-lb-next').addEventListener('click', lbNext);

    overlay.addEventListener('click', function (e) {
        if (e.target === overlay || e.target.classList.contains('tkd-lightbox-wrap')) lbClose();
    });

    lbThumbs.addEventListener('click', function (e) {
        if (e.target.classList.contains('tkd-lb-thumb')) {
            lbShow(parseInt(e.target.dataset.index, 10));
            lbResetAuto();
        }
    });

    overlay.addEventListener('mouseenter', lbStopAuto);
    overlay.addEventListener('mouseleave', function () { if (lbActive) lbStartAuto(); });

    document.addEventListener('keydown', function (e) {
        if (!lbActive) return;
        if (e.key === 'Escape') lbClose();
        if (e.key === 'ArrowRight') lbNext();
        if (e.key === 'ArrowLeft') lbPrev();
    });

    var lbStage = overlay.querySelector('.tkd-lb-stage');
    var lbTouchStartX = 0;

    lbStage.addEventListener('touchstart', function (e) {
        lbTouchStartX = e.changedTouches[0].screenX;
    }, { passive: true });

    lbStage.addEventListener('touchend', function (e) {
        var diff = lbTouchStartX - e.changedTouches[0].screenX;
        if (Math.abs(diff) > 50) {
            diff > 0 ? lbNext() : lbPrev();
        }
    }, { passive: true });

})();
