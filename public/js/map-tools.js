/*
 * Shared Leaflet extras for every AgriLens map:
 *   - base layers: Street (OpenStreetMap), Satellite and Satellite + labels (Esri, no API key)
 *   - a "full map" button that fills the whole screen (Esc or the button again to leave)
 * The chosen base layer is remembered per browser.
 *
 * Usage: const map = L.map('id'); AgriMap.enhance(map);
 */
(function () {
    const STORE_KEY = 'agrilens.mapBase';
    const ESRI = 'https://server.arcgisonline.com/ArcGIS/rest/services/';
    const ESRI_ATTR = 'Imagery &copy; Esri, Maxar, Earthstar Geographics';

    function readChoice() { try { return localStorage.getItem(STORE_KEY); } catch (e) { return null; } }
    function saveChoice(v) { try { localStorage.setItem(STORE_KEY, v); } catch (e) { /* private mode */ } }

    function baseLayers() {
        const imagery = () => L.tileLayer(ESRI + 'World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: ESRI_ATTR, maxZoom: 20, maxNativeZoom: 19,
        });
        return {
            'Street': L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors', maxZoom: 20, maxNativeZoom: 19,
            }),
            'Satellite': imagery(),
            'Satellite + labels': L.layerGroup([
                imagery(),
                L.tileLayer(ESRI + 'Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}', { maxZoom: 20, maxNativeZoom: 19 }),
                L.tileLayer(ESRI + 'Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', { maxZoom: 20, maxNativeZoom: 19 }),
            ]),
        };
    }

    function injectCss() {
        if (document.getElementById('agrimap-css')) return;
        const s = document.createElement('style');
        s.id = 'agrimap-css';
        s.textContent =
            '.agrimap-full{position:fixed!important;inset:0!important;width:100vw!important;height:100vh!important;height:100dvh!important;' +
            'z-index:2000!important;border-radius:0!important;margin:0!important}' +
            'body.agrimap-lock{overflow:hidden}' +
            '.agrimap-fs a{display:flex!important;align-items:center;justify-content:center;font-size:15px;color:#333;cursor:pointer}';
        document.head.appendChild(s);
    }

    function fullscreenControl(map) {
        const el = map.getContainer();
        let link;

        function set(on) {
            el.classList.toggle('agrimap-full', on);
            document.body.classList.toggle('agrimap-lock', on);
            link.innerHTML = on ? '<i class="fas fa-compress"></i>' : '<i class="fas fa-expand"></i>';
            link.title = on ? 'Exit full map' : 'Full map';
            link.setAttribute('aria-label', link.title);
            setTimeout(() => map.invalidateSize(), 50);
        }

        const Ctl = L.Control.extend({
            options: { position: 'topleft' },
            onAdd: function () {
                const box = L.DomUtil.create('div', 'leaflet-bar agrimap-fs');
                link = L.DomUtil.create('a', '', box);
                link.href = '#';
                link.setAttribute('role', 'button');
                L.DomEvent.disableClickPropagation(box);
                L.DomEvent.on(link, 'click', function (e) {
                    L.DomEvent.preventDefault(e);
                    set(!el.classList.contains('agrimap-full'));
                });
                return box;
            },
        });
        map.addControl(new Ctl());
        set(false);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && el.classList.contains('agrimap-full')) set(false);
        });
    }

    window.AgriMap = {
        enhance: function (map, opts) {
            opts = opts || {};
            injectCss();
            const layers = baseLayers();
            const pick = readChoice();
            const start = layers[pick] ? pick : (opts.base || 'Street');
            layers[start].addTo(map);
            L.control.layers(layers, null, { position: 'topright', collapsed: true }).addTo(map);
            map.on('baselayerchange', e => saveChoice(e.name));
            fullscreenControl(map);
            return map;
        },
    };
})();
