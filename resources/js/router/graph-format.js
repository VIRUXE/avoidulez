// The road graph file: written by tools/graph/build.js, read in the browser.
// This module is the only place that knows the binary layout.
//
// Layout (little-endian):
//   bytes 0-3   magic "AUG1"
//   bytes 4-7   length of the JSON header in bytes
//   then        JSON header: counts, meta, street names, and for each section
//               its byte offset (from the start of the data area) and length
//   then        zero padding to an 8-byte boundary, then the data area
//
// Sections are plain typed arrays, each starting on a 4-byte boundary, so the
// browser reads them in place with no parsing.
//
// To keep the file small:
//   - an edge's length is not stored; it is recomputed from its shape
//   - the shape of a two-way street is stored once and shared by both directions
//   - shapes are stored as small steps (int16, in millionths of a degree) from
//     the previous point rather than as full coordinates

import { haversineM } from './geo.js';

const MAGIC = 'AUG1';
const SCALE = 1e6;
const MAX_STEP = 32767;
const REVERSED = 1;

const toInt = (deg) => Math.round(deg * SCALE);

/**
 * @param raw {{nodes:{lng:number,lat:number}[],
 *              edges:{from:number,to:number,lengthM:number,speedKph:number,cls:number,name:string,geom:number[][]}[],
 *              restrictions:{fromEdge:number,viaNode:number,toEdge:number,only:boolean}[],
 *              meta:object}}
 * @returns {Uint8Array}
 */
export function encodeGraph(raw) {
    const N = raw.nodes.length;
    const E = raw.edges.length;

    const nodeLng = new Int32Array(N);
    const nodeLat = new Int32Array(N);
    raw.nodes.forEach((n, i) => {
        nodeLng[i] = toInt(n.lng);
        nodeLat[i] = toInt(n.lat);
    });

    // Edges are stored grouped by source node, so a node's out-edges are a range.
    const order = raw.edges.map((_, i) => i).sort((a, b) => raw.edges[a].from - raw.edges[b].from || a - b);
    const newIndex = new Uint32Array(E);
    order.forEach((oldIndex, i) => { newIndex[oldIndex] = i; });

    const edgeOffset = new Uint32Array(N + 1);
    const edgeTarget = new Uint32Array(E);
    const edgeSpeed = new Uint8Array(E);
    const edgeClass = new Uint8Array(E);
    const edgeNameIndex = new Uint32Array(E);
    const edgeShapeStart = new Uint32Array(E);
    const edgeShapeSteps = new Uint32Array(E);
    const edgeFlags = new Uint8Array(E);

    const names = [''];
    const nameIndex = new Map([['', 0]]);
    const steps = [];          // dLng, dLat, dLng, dLat ...
    const sharedShapes = new Map();

    order.forEach((oldIndex, i) => {
        const edge = raw.edges[oldIndex];
        edgeOffset[edge.from + 1]++;
        edgeTarget[i] = edge.to;
        edgeSpeed[i] = Math.max(1, Math.min(255, Math.round(edge.speedKph)));
        edgeClass[i] = edge.cls;

        const name = edge.name ?? '';
        if (!nameIndex.has(name)) {
            nameIndex.set(name, names.length);
            names.push(name);
        }
        edgeNameIndex[i] = nameIndex.get(name);

        // The whole shape as integer points, end nodes included.
        const points = [[nodeLng[edge.from], nodeLat[edge.from]]];
        for (const p of edge.geom ?? []) points.push([toInt(p[0]), toInt(p[1])]);
        points.push([nodeLng[edge.to], nodeLat[edge.to]]);

        // If the opposite direction of this street is already stored, share it.
        const twin = sharedShapes.get(points.slice().reverse().join(';'));
        if (twin) {
            edgeShapeStart[i] = twin.start;
            edgeShapeSteps[i] = twin.count;
            edgeFlags[i] = REVERSED;

            return;
        }

        const start = steps.length / 2;
        for (let p = 1; p < points.length; p++) {
            let dx = points[p][0] - points[p - 1][0];
            let dy = points[p][1] - points[p - 1][1];
            // A step too long for int16 is cut into equal shorter ones.
            const parts = Math.ceil(Math.max(Math.abs(dx), Math.abs(dy)) / MAX_STEP) || 1;
            for (let k = 1; k <= parts; k++) {
                const sx = Math.round((dx * k) / parts) - Math.round((dx * (k - 1)) / parts);
                const sy = Math.round((dy * k) / parts) - Math.round((dy * (k - 1)) / parts);
                steps.push(sx, sy);
            }
        }
        const count = steps.length / 2 - start;
        edgeShapeStart[i] = start;
        edgeShapeSteps[i] = count;
        sharedShapes.set(points.join(';'), { start, count });
    });

    for (let n = 0; n < N; n++) edgeOffset[n + 1] += edgeOffset[n];

    const restrictions = new Uint32Array(raw.restrictions.length * 4);
    raw.restrictions.forEach((r, i) => {
        restrictions.set([newIndex[r.fromEdge], r.viaNode, newIndex[r.toEdge], r.only ? 1 : 0], i * 4);
    });

    const sections = {
        nodeLng, nodeLat, edgeOffset, edgeTarget, edgeNameIndex, edgeShapeStart, edgeShapeSteps,
        restrictions, shapeSteps: Int16Array.from(steps), edgeSpeed, edgeClass, edgeFlags,
    };

    const layout = {};
    let size = 0;
    for (const [name, array] of Object.entries(sections)) {
        layout[name] = { offset: size, length: array.length };
        size += Math.ceil(array.byteLength / 4) * 4;
    }

    const header = new TextEncoder().encode(JSON.stringify({
        nodeCount: N, edgeCount: E, meta: raw.meta ?? {}, names, sections: layout,
    }));
    const dataStart = Math.ceil((8 + header.length) / 8) * 8;

    const out = new Uint8Array(dataStart + size);
    out.set(new TextEncoder().encode(MAGIC), 0);
    new DataView(out.buffer).setUint32(4, header.length, true);
    out.set(header, 8);
    for (const [name, array] of Object.entries(sections)) {
        out.set(new Uint8Array(array.buffer, array.byteOffset, array.byteLength), dataStart + layout[name].offset);
    }

    return out;
}

/**
 * @param {ArrayBuffer} buffer
 * @returns the graph described in docs: typed arrays plus edgeName(e) and edgeGeom(e)
 */
export function decodeGraph(buffer) {
    const bytes = new Uint8Array(buffer);
    if (bytes.length < 8 || new TextDecoder().decode(bytes.subarray(0, 4)) !== MAGIC) {
        throw new Error('Not a graph file');
    }

    const headerLength = new DataView(buffer).getUint32(4, true);
    let header;
    try {
        header = JSON.parse(new TextDecoder().decode(bytes.subarray(8, 8 + headerLength)));
    } catch {
        throw new Error('Not a graph file');
    }
    const dataStart = Math.ceil((8 + headerLength) / 8) * 8;
    const section = (name, Type) => new Type(buffer, dataStart + header.sections[name].offset, header.sections[name].length);

    const { nodeCount, edgeCount, names, meta } = header;
    const lngInt = section('nodeLng', Int32Array);
    const latInt = section('nodeLat', Int32Array);
    const edgeOffset = section('edgeOffset', Uint32Array);
    const edgeTarget = section('edgeTarget', Uint32Array);
    const edgeNameIndex = section('edgeNameIndex', Uint32Array);
    const edgeShapeStart = section('edgeShapeStart', Uint32Array);
    const edgeShapeSteps = section('edgeShapeSteps', Uint32Array);
    const edgeSpeedKph = section('edgeSpeed', Uint8Array);
    const edgeClass = section('edgeClass', Uint8Array);
    const edgeFlags = section('edgeFlags', Uint8Array);
    const shapeSteps = section('shapeSteps', Int16Array);
    const packedRestrictions = section('restrictions', Uint32Array);

    const nodeLng = new Float64Array(nodeCount);
    const nodeLat = new Float64Array(nodeCount);
    for (let n = 0; n < nodeCount; n++) {
        nodeLng[n] = lngInt[n] / SCALE;
        nodeLat[n] = latInt[n] / SCALE;
    }

    const edgeSource = new Uint32Array(edgeCount);
    for (let n = 0; n < nodeCount; n++) {
        for (let e = edgeOffset[n]; e < edgeOffset[n + 1]; e++) edgeSource[e] = n;
    }

    /** The edge's shape in travel order, both end nodes included. */
    function edgeGeom(e) {
        const reversed = (edgeFlags[e] & REVERSED) !== 0;
        // Shapes are stored walking away from the node the stored direction starts at.
        const origin = reversed ? edgeTarget[e] : edgeSource[e];
        let x = lngInt[origin];
        let y = latInt[origin];
        const points = [[x / SCALE, y / SCALE]];
        const start = edgeShapeStart[e] * 2;
        const end = start + edgeShapeSteps[e] * 2;
        for (let i = start; i < end; i += 2) {
            x += shapeSteps[i];
            y += shapeSteps[i + 1];
            points.push([x / SCALE, y / SCALE]);
        }

        return reversed ? points.reverse() : points;
    }

    const edgeLengthM = new Float32Array(edgeCount);
    for (let e = 0; e < edgeCount; e++) {
        const origin = (edgeFlags[e] & REVERSED) !== 0 ? edgeTarget[e] : edgeSource[e];
        let x = lngInt[origin];
        let y = latInt[origin];
        let length = 0;
        const start = edgeShapeStart[e] * 2;
        const end = start + edgeShapeSteps[e] * 2;
        for (let i = start; i < end; i += 2) {
            const nx = x + shapeSteps[i];
            const ny = y + shapeSteps[i + 1];
            length += haversineM(x / SCALE, y / SCALE, nx / SCALE, ny / SCALE);
            x = nx;
            y = ny;
        }
        edgeLengthM[e] = length;
    }

    const restrictions = [];
    for (let i = 0; i < packedRestrictions.length; i += 4) {
        restrictions.push({
            fromEdge: packedRestrictions[i],
            viaNode: packedRestrictions[i + 1],
            toEdge: packedRestrictions[i + 2],
            only: packedRestrictions[i + 3] === 1,
        });
    }

    return {
        nodeCount, edgeCount, nodeLng, nodeLat, edgeOffset, edgeSource, edgeTarget,
        edgeLengthM, edgeSpeedKph, edgeClass,
        edgeName: (e) => names[edgeNameIndex[e]],
        edgeGeom,
        restrictions, meta,
    };
}
