// A Google Maps directions link that follows a planned route as closely as a
// link can: Google allows a handful of waypoints and plans its own way between
// them, so the result may differ from ours.

import { haversineM } from '../router/geo.js';

const MAX_WAYPOINTS = 9;
const pair = (point) => `${point[1].toFixed(5)},${point[0].toFixed(5)}`;

export function googleMapsUrl(result) {
    const line = result.geometry;
    const params = new URLSearchParams({ api: '1', travelmode: 'driving', origin: pair(line[0]), destination: pair(line[line.length - 1]) });

    const inner = line.length - 2;
    if (inner > 0) {
        const count = Math.min(MAX_WAYPOINTS, inner);

        // Distance along the route at each point.
        const along = [0];
        for (let i = 1; i < line.length; i++) {
            along.push(along[i - 1] + haversineM(line[i - 1][0], line[i - 1][1], line[i][0], line[i][1]));
        }
        const total = along[along.length - 1];

        // The existing route point nearest each even division, never the ends, never twice.
        const chosen = [];
        let from = 1;
        for (let k = 1; k <= count; k++) {
            const target = (total * k) / (count + 1);
            let best = from;
            for (let i = from; i <= line.length - 2 - (count - k); i++) {
                if (Math.abs(along[i] - target) < Math.abs(along[best] - target)) best = i;
            }
            chosen.push(line[best]);
            from = best + 1;
        }
        params.set('waypoints', chosen.map(pair).join('|'));
    }

    return `https://www.google.com/maps/dir/?${params}`;
}

/** Google Maps opened in Street View at a point. A link only: nothing of Google's is shown on this site. */
export function streetViewUrl(point) {
    return `https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=${point.lat},${point.lng}`;
}
