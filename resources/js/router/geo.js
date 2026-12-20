// Small geometry helpers shared by the graph builder and the route-finder.
// Points are [lng, lat] in degrees; distances are metres.

const EARTH_RADIUS_M = 6371008.8;
const RAD = Math.PI / 180;
const M_PER_DEG_LAT = EARTH_RADIUS_M * RAD;

export function haversineM(lng1, lat1, lng2, lat2) {
    const dLat = (lat2 - lat1) * RAD;
    const dLng = (lng2 - lng1) * RAD;
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * RAD) * Math.cos(lat2 * RAD) * Math.sin(dLng / 2) ** 2;

    return 2 * EARTH_RADIUS_M * Math.asin(Math.min(1, Math.sqrt(a)));
}

/**
 * Distance from point p to the segment a-b, and how far along the segment
 * (t, from 0 at a to 1 at b) the nearest point lies. Uses a flat projection
 * around p, which is accurate to centimetres at city scale.
 */
export function pointToSegmentM(p, a, b) {
    const kx = Math.cos(p[1] * RAD) * M_PER_DEG_LAT;
    const ax = (a[0] - p[0]) * kx;
    const ay = (a[1] - p[1]) * M_PER_DEG_LAT;
    const bx = (b[0] - p[0]) * kx;
    const by = (b[1] - p[1]) * M_PER_DEG_LAT;
    const dx = bx - ax;
    const dy = by - ay;
    const lengthSq = dx * dx + dy * dy;

    let t = lengthSq === 0 ? 0 : -(ax * dx + ay * dy) / lengthSq;
    t = t < 0 ? 0 : t > 1 ? 1 : t;

    return { distM: Math.hypot(ax + t * dx, ay + t * dy), t };
}

/**
 * A uniform grid for "what is near this point?" lookups. Items are inserted
 * by bounding box; a query returns the ids of every item whose box shares a
 * cell with the circle's bounding box, so callers still measure the real
 * distance themselves.
 */
export function makeGrid(cellDeg) {
    const cells = new Map();
    const cell = (v) => Math.floor(v / cellDeg);
    const key = (cx, cy) => cx * 100003 + cy;

    return {
        insert(id, minLng, minLat, maxLng, maxLat) {
            for (let cx = cell(minLng); cx <= cell(maxLng); cx++) {
                for (let cy = cell(minLat); cy <= cell(maxLat); cy++) {
                    const k = key(cx, cy);
                    const list = cells.get(k);
                    if (list) list.push(id);
                    else cells.set(k, [id]);
                }
            }
        },

        query(lng, lat, radiusM) {
            const dLat = radiusM / M_PER_DEG_LAT;
            const dLng = radiusM / (M_PER_DEG_LAT * Math.cos(lat * RAD));
            const found = new Set();
            for (let cx = cell(lng - dLng); cx <= cell(lng + dLng); cx++) {
                for (let cy = cell(lat - dLat); cy <= cell(lat + dLat); cy++) {
                    const list = cells.get(key(cx, cy));
                    if (list) for (const id of list) found.add(id);
                }
            }

            return found;
        },
    };
}

/** True if the point lies inside a ring of [lng, lat] points (even-odd rule). */
export function pointInRing(lng, lat, ring) {
    let inside = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const [xi, yi] = ring[i];
        const [xj, yj] = ring[j];
        if ((yi > lat) !== (yj > lat) && lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) inside = !inside;
    }

    return inside;
}
