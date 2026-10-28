/**
 * TurnKey Directories - city directory page maps (per-card Leaflet/OSM).
 *
 * Extracted from the inline script block formerly in dynamic-city.php. Leaflet
 * is bundled locally; its URLs arrive via wp_add_inline_script as window.turnkeydirCityMapAssets.
 *
 * @package TURNKEYDIR
 */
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

    function turnkeydirInitCityCardMaps() {
        var mapElements = document.querySelectorAll('.tkd-city-card-map');
        if (!mapElements.length) return;

        function loadLeaflet() {
            return new Promise(function(resolve, reject) {
                if (typeof L !== 'undefined') return resolve();
                // Leaflet bundled locally under public/vendor/leaflet/ so the
                // WP.org build never contacts any external host (Plugin Check
                // OffloadedContent). Lazy-loaded per card on scroll.
                if (!document.getElementById('leaflet-css')) {
                    var link = document.createElement('link');
                    link.id = 'leaflet-css';
                    link.rel = 'stylesheet';
                    link.href = (window.turnkeydirCityMapAssets && window.turnkeydirCityMapAssets.leafletCss) || '';
                    document.head.appendChild(link);
                }
                var existingScript = document.getElementById('leaflet-js');
                if (existingScript) {
                    existingScript.addEventListener('load', resolve);
                    existingScript.addEventListener('error', reject);
                    return;
                }
                var script = document.createElement('script');
                script.id = 'leaflet-js';
                script.src = (window.turnkeydirCityMapAssets && window.turnkeydirCityMapAssets.leafletJs) || '';
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        }

        function initMap(element) {
            var lat = parseFloat(element.dataset.lat);
            var lng = parseFloat(element.dataset.lng);
            var title = element.dataset.title || '';
            if (!lat || !lng || isNaN(lat) || isNaN(lng)) {
                element.innerHTML = '<div style="padding: 1rem; color: rgba(0,0,0,0.5); font-size: 0.85rem; text-align: center;">' + tkdT('Location unavailable') + '</div>';
                return;
            }
            try {
                var loading = element.querySelector('.tkd-city-card-map-loading');
                if (loading) loading.remove();
                var map = L.map(element, {
                    center: [lat, lng],
                    zoom: 15,
                    zoomControl: false,
                    scrollWheelZoom: false,
                    dragging: false,
                    doubleClickZoom: false,
                    boxZoom: false,
                    keyboard: false,
                    tap: false
                });
                map.attributionControl.setPrefix(false);
                var tiles = (window.turnkeydirMapTiles || { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors', maxZoom: 19 });
                L.tileLayer(tiles.url, {
                    attribution: tiles.attribution,
                    maxZoom: tiles.maxZoom
                }).addTo(map);
                // bindPopup() interprets strings as HTML — pass a DOM node so
                // the stored business name is always rendered as plain text.
                var popupContent = document.createElement('span');
                popupContent.textContent = title;
                L.marker([lat, lng]).addTo(map).bindPopup(popupContent);
            } catch (e) {
                element.innerHTML = '<div style="padding: 1rem; color: rgba(0,0,0,0.5); font-size: 0.85rem; text-align: center;">' + tkdT('Map error') + '</div>';
            }
        }

        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        observer.unobserve(entry.target);
                        var target = entry.target;
                        loadLeaflet().then(function() {
                            initMap(target);
                        }).catch(function() {
                            target.innerHTML = '<div style="padding: 1rem; color: rgba(0,0,0,0.5); font-size: 0.85rem; text-align: center;">' + tkdT('Map failed to load') + '</div>';
                        });
                    }
                });
            }, { rootMargin: '100px' });
            mapElements.forEach(function(el) { observer.observe(el); });
        } else {
            loadLeaflet().then(function() {
                mapElements.forEach(initMap);
            }).catch(function() {
                mapElements.forEach(function(el) {
                    el.innerHTML = '<div style="padding: 1rem; color: rgba(0,0,0,0.5); font-size: 0.85rem; text-align: center;">' + tkdT('Map failed to load') + '</div>';
                });
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', turnkeydirInitCityCardMaps);
    } else {
        turnkeydirInitCityCardMaps();
    }
})();
