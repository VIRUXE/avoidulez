// Builds small road graphs for router tests from a readable description.
// Positions are given in metres east and north of a point in central London.

import { encodeGraph, decodeGraph } from '../../../resources/js/router/graph-format.js';
import { haversineM } from '../../../resources/js/router/geo.js';

const ORIGIN = { lng: -0.1, lat: 51.5 };
const M_PER_DEG_LAT = 111195;
const M_PER_DEG_LNG = M_PER_DEG_LAT * Math.cos((ORIGIN.lat * Math.PI) / 180);

/** A point x metres east and y metres north of the origin. */
export function at(x, y) {
    return { lng: ORIGIN.lng + x / M_PER_DEG_LNG, lat: ORIGIN.lat + y / M_PER_DEG_LAT };
}

/**
 * @param nodes        { A: [xMetres, yMetres], ... }
 * @param roads        [{ path: ['A', 'B', 'C'], kph?: 48, oneway?: false, name?: 'High St' }]
 *                     every consecutive pair in a path becomes an edge (both ways unless oneway)
 * @param restrictions [{ from: ['A', 'B'], to: ['B', 'C'], only?: false }]
 */
export function tinyGraph({ nodes, roads, restrictions = [] }) {
    const names = Object.keys(nodes);
    const index = Object.fromEntries(names.map((name, i) => [name, i]));
    const rawNodes = names.map((name) => at(...nodes[name]));

    const edges = [];
    const rawEdge = new Map();
    const add = (a, b, road) => {
        const p = rawNodes[index[a]];
        const q = rawNodes[index[b]];
        rawEdge.set(`${a}>${b}`, edges.length);
        edges.push({
            from: index[a], to: index[b],
            lengthM: haversineM(p.lng, p.lat, q.lng, q.lat),
            speedKph: road.kph ?? 48, cls: 2, name: road.name ?? '', geom: [],
        });
    };
    for (const road of roads) {
        for (let i = 1; i < road.path.length; i++) {
            add(road.path[i - 1], road.path[i], road);
            if (!road.oneway) add(road.path[i], road.path[i - 1], road);
        }
    }

    const graph = decodeGraph(encodeGraph({
        nodes: rawNodes,
        edges,
        restrictions: restrictions.map((r) => ({
            fromEdge: rawEdge.get(r.from.join('>')),
            viaNode: index[r.from[1]],
            toEdge: rawEdge.get(r.to.join('>')),
            only: r.only ?? false,
        })),
        meta: { version: 1 },
    }).buffer);

    return {
        graph,
        /** The position of a named node, as {lng, lat}. */
        pos: (name) => rawNodes[index[name]],
        /** True if the route's line goes through the named node. */
        visits: (result, name) => result.geometry.some(
            (p) => haversineM(p[0], p[1], rawNodes[index[name]].lng, rawNodes[index[name]].lat) < 1,
        ),
    };
}

/** A camera for tests, at x metres east and y metres north. */
export function camera(id, x, y, status = 'live') {
    return { id, ...at(x, y), status, raw_status: status.toUpperCase(), last_observed_at: '2024-03-28T00:21:00Z', source_ref: id };
}

/** A square grid of two-way streets, `size` junctions on each side, 100 m apart. */
export function gridGraph(size) {
    const nodes = {};
    const roads = [];
    for (let x = 0; x < size; x++) {
        for (let y = 0; y < size; y++) nodes[`${x},${y}`] = [x * 100, y * 100];
    }
    for (let i = 0; i < size; i++) {
        roads.push({ path: Array.from({ length: size }, (_, k) => `${k},${i}`) });
        roads.push({ path: Array.from({ length: size }, (_, k) => `${i},${k}`) });
    }

    return tinyGraph({ nodes, roads });
}
