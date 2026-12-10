import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

// Small helpers around Leaflet with OpenStreetMap tiles. Circle markers are
// used throughout so no marker images are needed.
const tiles = () => L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors',
});

export default {
    map(el, center = [9.0765, 7.3986], zoom = 13) {
        const m = L.map(el, { scrollWheelZoom: false }).setView(center, zoom);
        tiles().addTo(m);
        return m;
    },
    stop(m, lat, lng, label) {
        return L.circleMarker([lat, lng], { radius: 7, color: '#374151', weight: 2, fillColor: '#fff', fillOpacity: 1 })
            .bindTooltip(label).addTo(m);
    },
    bus(m, lat, lng, label) {
        return L.circleMarker([lat, lng], { radius: 11, color: '#fff', weight: 3, fillColor: '#dc2626', fillOpacity: 1 })
            .bindTooltip(label, { permanent: true, direction: 'top', offset: [0, -10] }).addTo(m);
    },
    line(m, points) {
        return L.polyline(points, { color: '#6b7280', weight: 3, dashArray: '6 6' }).addTo(m);
    },
    fit(m, points) {
        if (points.length) m.fitBounds(L.latLngBounds(points).pad(0.2), { maxZoom: 16 });
    },
};
