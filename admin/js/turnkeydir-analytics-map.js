/**
 * Analytics Dashboard - World Traffic Map
 *
 * Initializes a jsvectormap choropleth showing visitor
 * distribution by country. Relies on turnkeydirCountryToISO2()
 * exposed by turnkeydir-analytics-dashboard.js.
 *
 * @package TurnKey_Directories
 * @since 2.0.5
 */

(function () {
    'use strict';

    var mapInstance = null;

    window.turnkeydirRenderMap = function (countries) {
        var container = document.getElementById('tkd-world-map');
        if (!container) return;

        // The bundled jsVectorMap script may not have executed yet
        if (typeof jsVectorMap === 'undefined') {
            setTimeout(function () { window.turnkeydirRenderMap(countries); }, 500);
            return;
        }

        // Container must have dimensions for the map to render
        if (container.offsetWidth === 0 || container.offsetHeight === 0) {
            setTimeout(function () { window.turnkeydirRenderMap(countries); }, 300);
            return;
        }

        var values = {};
        var tooltipData = {};

        if (countries && countries.length) {
            countries.forEach(function (row) {
                var iso = window.turnkeydirCountryToISO2 ? window.turnkeydirCountryToISO2(row.country) : '';
                if (!iso || iso === 'XX') return;

                var users = parseInt(row.ga4_users) || 0;
                var sessions = parseInt(row.ga4_sessions) || 0;
                var clicks = parseInt(row.gsc_clicks) || 0;

                values[iso] = users;
                tooltipData[iso] = { users: users, sessions: sessions, clicks: clicks };
            });
        }

        if (mapInstance) {
            try { mapInstance.destroy(); } catch (e) {}
            mapInstance = null;
            container.innerHTML = '';
        }

        try {
            mapInstance = new jsVectorMap({
                selector: '#tkd-world-map',
                map: 'world',
                backgroundColor: 'transparent',
                zoomOnScroll: false,
                zoomButtons: false,
                showTooltip: true,

                regionStyle: {
                    initial: {
                        fill: '#e2e8f0',
                        'fill-opacity': 1,
                        stroke: '#fff',
                        'stroke-width': 0.5,
                        'stroke-opacity': 1
                    },
                    hover: {
                        'fill-opacity': 0.85,
                        cursor: 'pointer'
                    }
                },

                series: {
                    regions: [{
                        attribute: 'fill',
                        scale: { low: '#bfdbfe', high: '#1e40af' },
                        values: values,
                        normalizeFunction: 'polynomial'
                    }]
                },

                onRegionTooltipShow: function (event, tooltip, code) {
                    var d = tooltipData[code];
                    if (!d) {
                        tooltip.css({ display: 'none' });
                        return;
                    }
                    var name = tooltip.text();
                    tooltip.text('');
                    tooltip.html(
                        '<div style="padding:6px 10px;font-size:12px;line-height:1.5">' +
                            '<strong style="font-size:13px">' + name + '</strong><br>' +
                            '<span style="color:#93c5fd">Users:</span> ' + d.users.toLocaleString() + '<br>' +
                            '<span style="color:#93c5fd">Sessions:</span> ' + d.sessions.toLocaleString() + '<br>' +
                            '<span style="color:#93c5fd">Clicks:</span> ' + d.clicks.toLocaleString() +
                        '</div>'
                    );
                }
            });
        } catch (e) {
            // Map file may not have loaded; log for debugging
            if (window.console) console.warn('TURNKEYDIR: Map init failed:', e.message);
        }
    };

})();
