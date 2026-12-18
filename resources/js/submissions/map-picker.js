// The map on the "report a camera" and "suggest an update" forms. Clicking
// sets the latitude and longitude boxes; typing in the boxes moves the pin.
// Without JavaScript the boxes still work on their own.

import { createMap } from '../planner/map.js';

for (const container of document.querySelectorAll('[data-map-picker]')) {
    const latInput = document.getElementById(container.dataset.latInput);
    const lngInput = document.getElementById(container.dataset.lngInput);

    const read = () => {
        const lat = Number.parseFloat(latInput.value);
        const lng = Number.parseFloat(lngInput.value);

        return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
    };

    const start = read();
    const picker = createMap(container, {
        bbox: start ? [start.lng - 0.003, start.lat - 0.002, start.lng + 0.003, start.lat + 0.002] : null,
        onMapClick: (point) => {
            latInput.value = point.lat.toFixed(6);
            lngInput.value = point.lng.toFixed(6);
            picker.setMarker('to', point);
        },
    });
    if (start) picker.setMarker('to', start);

    for (const input of [latInput, lngInput]) {
        input.addEventListener('change', () => {
            const point = read();
            picker.setMarker('to', point);
            if (point) picker.flyTo(point);
        });
    }

    // Show the cameras already known, so the same one is not reported twice.
    const base = document.querySelector('meta[name="base-url"]').content;
    fetch(`${base}/api/cameras`)
        .then((response) => (response.ok ? response.json() : null))
        .then((data) => data && picker.setCameras(data.cameras))
        .catch(() => {});
}
