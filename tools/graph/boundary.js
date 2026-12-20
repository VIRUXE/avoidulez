// The Greater London boundary, and the roads that cross it.
//
// Geofabrik clips its London extract with a .poly file. Using the same polygon
// means "inside" here is "inside the area the road graph covers". The graph
// still holds a few roads just outside it (ways that cross the line are kept
// whole), and each directed edge that crosses is a way in or a way out.

import { haversineM, pointInRing } from '../../resources/js/router/geo.js';

const DEDUPE_M = 50;

/** The first ring of an osmosis .poly file: a name line, a section id, points, END. */
export function parsePoly(text) {
    const lines = text.split(/\r?\n/).map((l) => l.trim());
    const ring = [];
    for (const line of lines.slice(2)) {
        if (/^END/i.test(line)) break;
        const [lng, lat] = line.split(/\s+/).map(Number);
        if (Number.isFinite(lng) && Number.isFinite(lat)) ring.push([lng, lat]);
    }
    if (ring.length < 3) throw new Error('No polygon found in the .poly file');

    return ring;
}

const round5 = (v) => Math.round(v * 1e5) / 1e5;

/**
 * Ways into and out of the area, one per road crossing.
 *
 * @param graph a decoded graph (see decodeGraph)
 * @param ring  the boundary
 * @returns {{node:number,lng:number,lat:number,name:string,in:boolean,out:boolean}[]}
 *          node is the last junction inside the boundary; in means you can drive
 *          in through it, out means you can drive out through it
 */
export function findEntries(graph, ring) {
    const inside = new Uint8Array(graph.nodeCount);
    for (let i = 0; i < graph.nodeCount; i++) inside[i] = pointInRing(graph.nodeLng[i], graph.nodeLat[i], ring) ? 1 : 0;

    const byNode = new Map();
    for (let e = 0; e < graph.edgeCount; e++) {
        const a = graph.edgeSource[e];
        const b = graph.edgeTarget[e];
        if (inside[a] === inside[b]) continue;

        const node = inside[a] ? a : b;
        const entry = byNode.get(node) ?? { node, lng: graph.nodeLng[node], lat: graph.nodeLat[node], name: '', in: false, out: false };
        if (inside[a]) entry.out = true;
        else entry.in = true;
        entry.name ||= graph.edgeName(e) || '';
        byNode.set(node, entry);
    }

    // Twin junctions a few metres apart (the two sides of a dual carriageway
    // join and leave separately, so only merge entries that do the same job).
    const kept = [];
    for (const entry of [...byNode.values()].sort((x, y) => x.node - y.node)) {
        const twin = kept.find((k) => k.in === entry.in && k.out === entry.out
            && haversineM(k.lng, k.lat, entry.lng, entry.lat) < DEDUPE_M);
        if (twin) twin.name ||= entry.name;
        else kept.push(entry);
    }

    return kept.map((e) => ({ ...e, lng: round5(e.lng), lat: round5(e.lat) }));
}

/** What the planner downloads: the boundary and the entries, tied to one graph file. */
export function buildZone(graph, ring, graphFile) {
    return {
        graph: graphFile,
        boundary: ring.map(([lng, lat]) => [round5(lng), round5(lat)]),
        entries: findEntries(graph, ring),
    };
}
