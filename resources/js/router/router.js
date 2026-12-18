// Finds the fastest driving route that passes the fewest cameras.
//
// No DOM and no network: give it a decoded graph and the camera list, ask for
// routes. Runs in a Web Worker in the browser and directly under Node in tests.

import { haversineM, pointToSegmentM, makeGrid } from './geo.js';

export const CAMERA_RADIUS_M = 20;
export const SNAP_MAX_M = 300;
export const CAMERA_PENALTY_S = 3600;

const GRID_CELL_DEG = 0.002;

// Camera classes, as bits so an edge can carry both.
const AVOID = 1;      // live and unknown: always avoided
const DISABLED = 2;   // obscured and destroyed: avoided only on request
const CLASS_OF = { live: AVOID, unknown: AVOID, obscured: DISABLED, destroyed: DISABLED };

/** A binary min-heap of (key, value) pairs. */
class Heap {
    constructor() {
        this.keys = [];
        this.values = [];
    }

    get size() {
        return this.keys.length;
    }

    push(key, value) {
        const { keys, values } = this;
        let i = keys.length;
        keys.push(key);
        values.push(value);
        while (i > 0) {
            const parent = (i - 1) >> 1;
            if (keys[parent] <= key) break;
            keys[i] = keys[parent];
            values[i] = values[parent];
            i = parent;
        }
        keys[i] = key;
        values[i] = value;
    }

    /** Removes the smallest entry; read it first with peekKey / peekValue. */
    pop() {
        const { keys, values } = this;
        const key = keys.pop();
        const value = values.pop();
        const n = keys.length;
        if (n === 0) return;
        let i = 0;
        for (;;) {
            let child = 2 * i + 1;
            if (child >= n) break;
            if (child + 1 < n && keys[child + 1] < keys[child]) child++;
            if (keys[child] >= key) break;
            keys[i] = keys[child];
            values[i] = values[child];
            i = child;
        }
        keys[i] = key;
        values[i] = value;
    }
}

/** Distance from a point to a line of [lng, lat] points, in metres. */
function distanceToLine(point, line) {
    let best = Infinity;
    for (let i = 1; i < line.length; i++) {
        const d = pointToSegmentM(point, line[i - 1], line[i]).distM;
        if (d < best) best = d;
    }

    return line.length === 1 ? haversineM(point[0], point[1], line[0][0], line[0][1]) : best;
}

function lineLength(line) {
    let length = 0;
    for (let i = 1; i < line.length; i++) length += haversineM(line[i - 1][0], line[i - 1][1], line[i][0], line[i][1]);

    return length;
}

/** The part of a line between two fractions of its length (0 to 1). */
function sliceLine(line, fromFraction, toFraction) {
    const total = lineLength(line);
    if (total === 0) return [line[0], line[line.length - 1]];
    const startAt = fromFraction * total;
    const endAt = toFraction * total;
    const pointAt = (a, b, t) => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t];

    const out = [];
    let walked = 0;
    for (let i = 1; i < line.length; i++) {
        const a = line[i - 1];
        const b = line[i];
        const length = haversineM(a[0], a[1], b[0], b[1]);
        const next = walked + length;
        if (next >= startAt && walked <= endAt && length > 0) {
            if (out.length === 0) out.push(pointAt(a, b, Math.max(0, (startAt - walked) / length)));
            out.push(pointAt(a, b, Math.min(1, (endAt - walked) / length)));
        }
        walked = next;
    }

    return out.length ? out : [line[0], line[0]];
}

export function createRouter(graph, cameras) {
    const { nodeCount, edgeCount, edgeOffset, edgeSource, edgeTarget, edgeLengthM, edgeSpeedKph, nodeLng, nodeLat } = graph;

    const edgeSeconds = new Float32Array(edgeCount);
    // The fastest road in the graph: the time estimate to the destination must never be too high.
    let fastestKph = 1;
    for (let e = 0; e < edgeCount; e++) {
        edgeSeconds[e] = edgeLengthM[e] / (edgeSpeedKph[e] / 3.6);
        if (edgeSpeedKph[e] > fastestKph) fastestKph = edgeSpeedKph[e];
    }

    // Where every road is, for finding the roads near a point.
    const grid = makeGrid(GRID_CELL_DEG);
    for (let e = 0; e < edgeCount; e++) {
        let minLng = Infinity, minLat = Infinity, maxLng = -Infinity, maxLat = -Infinity;
        for (const [lng, lat] of graph.edgeGeom(e)) {
            if (lng < minLng) minLng = lng;
            if (lng > maxLng) maxLng = lng;
            if (lat < minLat) minLat = lat;
            if (lat > maxLat) maxLat = lat;
        }
        grid.insert(e, minLng, minLat, maxLng, maxLat);
    }

    // Which roads pass each camera. edgeClasses says what kinds of camera an
    // edge passes; edgeCameras lists them.
    const edgeClasses = new Uint8Array(edgeCount);
    const edgeCameras = new Map();
    for (const camera of cameras) {
        const cls = CLASS_OF[camera.status];
        if (!cls) continue;
        const point = [camera.lng, camera.lat];
        for (const e of grid.query(camera.lng, camera.lat, CAMERA_RADIUS_M)) {
            if (distanceToLine(point, graph.edgeGeom(e)) > CAMERA_RADIUS_M) continue;
            edgeClasses[e] |= cls;
            if (edgeCameras.has(e)) edgeCameras.get(e).push(camera);
            else edgeCameras.set(e, [camera]);
        }
    }

    // Turn restrictions, by the edge you arrive on.
    const banned = new Map();   // fromEdge -> Set of edges you may not take next
    const forced = new Map();   // fromEdge -> Set of the only edges you may take next
    for (const r of graph.restrictions) {
        const map = r.only ? forced : banned;
        if (!map.has(r.fromEdge)) map.set(r.fromEdge, new Set());
        map.get(r.fromEdge).add(r.toEdge);
    }
    const mayTurn = (from, to) => {
        if (banned.get(from)?.has(to)) return false;
        const only = forced.get(from);

        return !only || only.has(to);
    };

    /** Every road position tied for nearest to the point (a two-way street gives two). */
    function snap(point) {
        const p = [point.lng, point.lat];
        const candidates = [];
        let nearest = Infinity;
        for (const e of grid.query(point.lng, point.lat, SNAP_MAX_M)) {
            const line = graph.edgeGeom(e);
            let walked = 0;
            let best = null;
            for (let i = 1; i < line.length; i++) {
                const length = haversineM(line[i - 1][0], line[i - 1][1], line[i][0], line[i][1]);
                const { distM, t } = pointToSegmentM(p, line[i - 1], line[i]);
                if (!best || distM < best.distM) best = { distM, along: walked + t * length };
                walked += length;
            }
            if (!best || best.distM > SNAP_MAX_M) continue;
            candidates.push({ edge: e, fraction: walked > 0 ? Math.min(1, best.along / walked) : 0, distM: best.distM });
            if (best.distM < nearest) nearest = best.distM;
        }

        return candidates.filter((c) => c.distM < nearest + 0.5);
    }

    /** Cameras of the given classes within the radius of part of an edge. */
    function camerasAlong(edge, fromFraction, toFraction, classes) {
        const list = edgeCameras.get(edge);
        if (!list || !(edgeClasses[edge] & classes)) return [];
        const part = sliceLine(graph.edgeGeom(edge), fromFraction, toFraction);

        return list.filter((c) => (CLASS_OF[c.status] & classes) && distanceToLine([c.lng, c.lat], part) <= CAMERA_RADIUS_M);
    }

    /**
     * A* over directed edges. A state is "having just driven edge e", which
     * lets turn restrictions depend on the edge you arrived by.
     * Returns the chain of edges and the start and end positions used, or null.
     */
    function search(starts, ends, avoidClasses, destination) {
        // The penalty is per camera, so a road with one camera beats a road with
        // two. A camera often sits within reach of several consecutive stretches
        // (at a junction, say); it is charged once, on the stretch where it is
        // first met, by not counting cameras already met on the stretch before.
        const startSeen = new Map();   // start edge -> cameras met on the part of it that is driven
        const seenOn = (e) => (startOf.has(e) ? startSeen.get(e) : edgeCameras.get(e));
        const fresh = (found, before) => {
            let count = 0;
            for (const camera of found) {
                if ((CLASS_OF[camera.status] & avoidClasses) && !(before && before.includes(camera))) count++;
            }

            return CAMERA_PENALTY_S * count;
        };
        const penalty = (from, next) => (edgeClasses[next] & avoidClasses ? fresh(edgeCameras.get(next), seenOn(from)) : 0);
        const partPenalty = (from, edge, to) => (edgeClasses[edge] & avoidClasses
            ? fresh(camerasAlong(edge, 0, to, avoidClasses), seenOn(from))
            : 0);
        // Never more than the real remaining time: straight-line distance to the
        // nearest point the destination snapped to, at the fastest speed there is.
        const targets = ends.map((end) => {
            const line = sliceLine(graph.edgeGeom(end.edge), end.fraction, end.fraction);

            return line[0];
        });
        const heuristic = (e) => {
            const lng = nodeLng[edgeTarget[e]];
            const lat = nodeLat[edgeTarget[e]];
            let nearest = Infinity;
            for (const target of targets) {
                const d = haversineM(lng, lat, target[0], target[1]);
                if (d < nearest) nearest = d;
            }

            return nearest / (fastestKph / 3.6);
        };

        const cost = new Float64Array(edgeCount).fill(Infinity);
        const previous = new Int32Array(edgeCount).fill(-1);
        const startOf = new Map();
        const endsByEdge = new Map();
        for (const end of ends) endsByEdge.set(end.edge, end);

        let best = null;
        const offer = (total, chainEnd, start, end) => {
            if (!best || total < best.total) best = { total, chainEnd, start, end };
        };

        const heap = new Heap();
        for (const start of starts) {
            // Both points on the same stretch of road, destination ahead: drive straight there.
            const end = endsByEdge.get(start.edge);
            if (end && end.fraction >= start.fraction) {
                const seconds = (end.fraction - start.fraction) * edgeSeconds[start.edge];
                const met = camerasAlong(start.edge, start.fraction, end.fraction, avoidClasses);
                offer(seconds + CAMERA_PENALTY_S * met.length, -1, start, end);
            }

            const met = camerasAlong(start.edge, start.fraction, 1, avoidClasses);
            const remaining = (1 - start.fraction) * edgeSeconds[start.edge] + CAMERA_PENALTY_S * met.length;
            if (remaining < cost[start.edge]) {
                cost[start.edge] = remaining;
                startOf.set(start.edge, start);
                startSeen.set(start.edge, met);
                heap.push(remaining + heuristic(start.edge), start.edge);
            }
        }

        while (heap.size) {
            const key = heap.keys[0];
            const e = heap.values[0];
            heap.pop();
            if (best && key >= best.total) break;
            if (key > cost[e] + heuristic(e) + 1e-9) continue; // an out-of-date entry

            const node = edgeTarget[e];
            for (let next = edgeOffset[node]; next < edgeOffset[node + 1]; next++) {
                if (!mayTurn(e, next)) continue;

                const end = endsByEdge.get(next);
                if (end) {
                    offer(cost[e] + end.fraction * edgeSeconds[next] + partPenalty(e, next, end.fraction), e, null, end);
                }

                const total = cost[e] + edgeSeconds[next] + penalty(e, next);
                if (total < cost[next]) {
                    cost[next] = total;
                    previous[next] = e;
                    startOf.delete(next);
                    heap.push(total + heuristic(next), next);
                }
            }
        }

        if (!best) return null;

        const chain = [];
        for (let e = best.chainEnd; e !== -1; e = previous[e]) chain.push(e);
        chain.reverse();

        return { chain, start: best.start ?? startOf.get(chain[0]), end: best.end };
    }

    /** Turn a search result into the line, distance, time and directions. */
    function describe(found) {
        // Each piece is an edge and the part of it that is driven.
        const pieces = [];
        if (found.chain.length === 0) {
            pieces.push({ edge: found.start.edge, from: found.start.fraction, to: found.end.fraction });
        } else {
            pieces.push({ edge: found.chain[0], from: found.start.fraction, to: 1 });
            for (let i = 1; i < found.chain.length; i++) pieces.push({ edge: found.chain[i], from: 0, to: 1 });
            pieces.push({ edge: found.end.edge, from: 0, to: found.end.fraction });
        }

        const geometry = [];
        const steps = [];
        let distanceM = 0;
        let durationS = 0;
        for (const piece of pieces) {
            const whole = piece.from === 0 && piece.to === 1;
            const line = whole ? graph.edgeGeom(piece.edge) : sliceLine(graph.edgeGeom(piece.edge), piece.from, piece.to);
            for (const point of line) {
                const last = geometry[geometry.length - 1];
                if (!last || last[0] !== point[0] || last[1] !== point[1]) geometry.push(point);
            }

            const length = edgeLengthM[piece.edge] * (piece.to - piece.from);
            distanceM += length;
            durationS += edgeSeconds[piece.edge] * (piece.to - piece.from);

            const name = graph.edgeName(piece.edge) || 'Unnamed road';
            const lastStep = steps[steps.length - 1];
            if (lastStep && lastStep.name === name) lastStep.distanceM += length;
            else if (length > 0 || steps.length === 0) steps.push({ name, distanceM: length });
        }
        if (geometry.length === 1) geometry.push(geometry[0]);

        return { pieces, geometry, steps, distanceM, durationS };
    }

    /** The cameras of the given classes that the driven pieces pass, each once. */
    function camerasPassedBy(pieces, classes) {
        const seen = new Map();
        for (const piece of pieces) {
            for (const camera of camerasAlong(piece.edge, piece.from, piece.to, classes)) seen.set(camera.id, camera);
        }

        return [...seen.values()];
    }

    function nearCamera(point, classes) {
        return cameras.some((c) => (CLASS_OF[c.status] & classes) && haversineM(point.lng, point.lat, c.lng, c.lat) <= CAMERA_RADIUS_M);
    }

    return {
        route(from, to, { avoidDisabled = false } = {}) {
            const starts = snap(from);
            if (starts.length === 0) return { ok: false, error: 'from_too_far' };
            const ends = snap(to);
            if (ends.length === 0) return { ok: false, error: 'to_too_far' };

            const avoidClasses = avoidDisabled ? AVOID | DISABLED : AVOID;
            const found = search(starts, ends, avoidClasses, to);
            if (!found) return { ok: false, error: 'no_route' };

            const chosen = describe(found);
            const direct = describe(search(starts, ends, 0, to));

            // Where the route actually begins and ends: on the road, not at the typed point.
            const first = { lng: chosen.geometry[0][0], lat: chosen.geometry[0][1] };
            const last = { lng: chosen.geometry.at(-1)[0], lat: chosen.geometry.at(-1)[1] };

            return {
                ok: true,
                geometry: chosen.geometry,
                distanceM: chosen.distanceM,
                durationS: chosen.durationS,
                steps: chosen.steps,
                camerasPassed: camerasPassedBy(chosen.pieces, avoidClasses),
                disabledPassed: avoidDisabled ? [] : camerasPassedBy(chosen.pieces, DISABLED),
                startOnCamera: nearCamera(first, avoidClasses),
                endOnCamera: nearCamera(last, avoidClasses),
                direct: {
                    distanceM: direct.distanceM,
                    durationS: direct.durationS,
                    cameraCount: camerasPassedBy(direct.pieces, AVOID).length,
                },
            };
        },
    };
}
