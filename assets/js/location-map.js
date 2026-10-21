/**
 * Location map, the Balibago boundary, a pin and the accuracy circle.
 * Used on the registration form (resident checks their pin before
 * submitting) and the staff Review Registration page. Needs Leaflet
 * (assets/vendor/leaflet/, loaded first by location_map_assets()).
 *
 * Markup: <div data-location-map data-boundary-url="..."
 *              [data-lat data-lng data-accuracy]></div>
 * A map with coordinates renders on load; the registration form calls
 * LocationMap.show(el, lat, lng, accuracy) once it has a fix.
 *
 * Map tiles come from OpenStreetMap's tile servers, which see which area
 * is being viewed (not the exact pin). See includes/location-check.php.
 */
(function () {
    'use strict';

    var boundaryCache = {};

    function loadBoundary(url) {
        if (!boundaryCache[url]) {
            boundaryCache[url] = fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .catch(function () { return null; });
        }
        return boundaryCache[url];
    }

    function show(el, lat, lng, accuracy) {
        if (typeof L === 'undefined' || !el) {
            return;
        }
        el.hidden = false;

        if (el._locationMap) {
            el._locationMap.remove();
        }
        var map = L.map(el, { scrollWheelZoom: false });
        el._locationMap = map;

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
        }).addTo(map);

        var point = L.latLng(lat, lng);
        var layers = [];

        if (accuracy > 0) {
            layers.push(L.circle(point, {
                radius: accuracy, color: '#2563eb', weight: 1, fillColor: '#3b82f6', fillOpacity: 0.12
            }).addTo(map));
        }
        L.circleMarker(point, {
            radius: 8, color: '#ffffff', weight: 3, fillColor: '#1e3a8a', fillOpacity: 1
        }).addTo(map).bindTooltip('Reported location');

        map.setView(point, 16);

        loadBoundary(el.dataset.boundaryUrl).then(function (geo) {
            if (!geo || !el._locationMap || el._locationMap !== map) {
                return;
            }
            var outline = L.geoJSON(geo, {
                style: { color: '#16a34a', weight: 3, fillColor: '#22c55e', fillOpacity: 0.06, dashArray: '6 4' }
            }).addTo(map);
            outline.bindTooltip('Barangay Balibago, Lian boundary', { sticky: true });
            // Fit the boundary and the pin (and its circle) together.
            var bounds = outline.getBounds().extend(point);
            layers.forEach(function (l) { bounds.extend(l.getBounds()); });
            map.fitBounds(bounds, { padding: [20, 20], maxZoom: 17 });
        });

        // A map created inside a just-revealed container needs its size re-read.
        setTimeout(function () { map.invalidateSize(); }, 50);
    }

    function init() {
        document.querySelectorAll('[data-location-map]').forEach(function (el) {
            var lat = parseFloat(el.dataset.lat);
            var lng = parseFloat(el.dataset.lng);
            if (!isNaN(lat) && !isNaN(lng)) {
                show(el, lat, lng, parseFloat(el.dataset.accuracy) || 0);
            }
        });
    }

    window.LocationMap = { show: show };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
