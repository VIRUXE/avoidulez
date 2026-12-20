// A Google Maps directions link that follows a planned route as closely as a
// link can: Google allows a handful of waypoints and plans its own way between
// them, so the result may differ from ours. Waypoints are put where Google is
// most likely to go wrong: beside cameras the route only just misses.

import { haversineM } from '../router/geo.js';

const MAX_WAYPOINTS = 9;
const pair = (point) => `${point[1].toFixed(5)},${point[0].toFixed(5)}`;

/**
 * @param result a planned route
 * @param places the places the person typed, {from, to} as {lng, lat}. Where the
 *               route joins or leaves London at an entry point, the link starts
 *               or ends at the real place and passes through the entry point.
 */
export function googleMapsUrl(result, places = {}) {
    const line = result.geometry;
    const first = line[0];
    const last = line[line.length - 1];
    const start = result.entry && places.from ? [places.from.lng, places.from.lat] : first;
    const finish = result.exit && places.to ? [places.to.lng, places.to.lat] : last;
    const params = new URLSearchParams({ api: '1', travelmode: 'driving', origin: pair(start), destination: pair(finish) });

    // Joining or leaving London is a place Google must be sent through.
    const before = start === first ? [] : [first];
    const after = finish === last ? [] : [last];
    const budget = MAX_WAYPOINTS - before.length - after.length;

    // Distance along the route at each point.
    const along = [0];
    for (let i = 1; i < line.length; i++) {
        along.push(along[i - 1] + haversineM(line[i - 1][0], line[i - 1][1], line[i][0], line[i][1]));
    }
    const total = along[along.length - 1];

    const chosen = new Set();
    const room = () => Math.min(budget, line.length - 2) - chosen.size;
    const nearestTo = (lng, lat, taken) => {
        let best = -1;
        let bestM = Infinity;
        for (let i = 1; i < line.length - 1; i++) {
            if (taken.has(i)) continue;
            const d = haversineM(lng, lat, line[i][0], line[i][1]);
            if (d < bestM) {
                bestM = d;
                best = i;
            }
        }

        return best;
    };

    // First, beside cameras the route misses by a short way, spread along the route if there are many.
    const near = (result.camerasNear ?? []).filter((c) => c.lng !== undefined);
    if (near.length && room() > 0) {
        const pins = near.map((c) => nearestTo(c.lng, c.lat, new Set())).filter((i) => i > 0)
            .sort((a, b) => a - b).filter((i, k, all) => k === 0 || i !== all[k - 1]);
        const take = Math.min(pins.length, room());
        for (let k = 0; k < take; k++) chosen.add(pins[take === pins.length ? k : Math.floor(((k + 0.5) * pins.length) / take)]);
    }

    // Then even spacing with whatever is left.
    const spare = room();
    for (let k = 1; k <= spare; k++) {
        const target = (total * k) / (spare + 1);
        let best = -1;
        for (let i = 1; i < line.length - 1; i++) {
            if (chosen.has(i)) continue;
            if (best === -1 || Math.abs(along[i] - target) < Math.abs(along[best] - target)) best = i;
        }
        if (best !== -1) chosen.add(best);
    }

    const waypoints = [...before, ...[...chosen].sort((a, b) => a - b).map((i) => line[i]), ...after];
    if (waypoints.length) params.set('waypoints', waypoints.map(pair).join('|'));

    return `https://www.google.com/maps/dir/?${params}`;
}

/** Google Maps opened in Street View at a point. A link only: nothing of Google's is shown on this site. */
export function streetViewUrl(point) {
    return `https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=${point.lat},${point.lng}`;
}
