import test from 'node:test';
import assert from 'node:assert/strict';
import { encodeGraph, decodeGraph } from '../../resources/js/router/graph-format.js';
import { haversineM } from '../../resources/js/router/geo.js';

function raw() {
    return {
        nodes: [
            { lng: -0.1, lat: 51.5 },
            { lng: -0.099, lat: 51.5 },
            { lng: -0.099, lat: 51.501 },
            { lng: -0.1, lat: 51.501 },
        ],
        // Deliberately not sorted by source node.
        edges: [
            { from: 2, to: 3, lengthM: 69.3, speedKph: 32, cls: 4, name: 'North Road', geom: [] },
            { from: 0, to: 1, lengthM: 69.3, speedKph: 48, cls: 2, name: 'High Street', geom: [] },
            { from: 1, to: 0, lengthM: 69.3, speedKph: 48, cls: 2, name: 'High Street', geom: [] },
            { from: 1, to: 2, lengthM: 130, speedKph: 24, cls: 6, name: '', geom: [[-0.0985, 51.5003], [-0.0985, 51.5007]] },
            { from: 2, to: 1, lengthM: 130, speedKph: 24, cls: 6, name: '', geom: [[-0.0985, 51.5007], [-0.0985, 51.5003]] },
            { from: 3, to: 0, lengthM: 111.2, speedKph: 16, cls: 8, name: 'Back Lane', geom: [] },
        ],
        // "From High Street (0→1) you may not turn onto the unnamed road (1→2)."
        restrictions: [{ fromEdge: 1, viaNode: 1, toEdge: 3, only: false }],
        meta: { version: 1, builtAt: '2026-12-18T12:00:00Z', osmDate: '2026-12-15T21:20:00Z', bbox: [-0.52, 51.28, 0.34, 51.7] },
    };
}

function decoded() {
    return decodeGraph(encodeGraph(raw()).buffer);
}

/** Find the directed edge from → to in a decoded graph. */
function edge(g, from, to) {
    for (let e = g.edgeOffset[from]; e < g.edgeOffset[from + 1]; e++) {
        if (g.edgeTarget[e] === to) return e;
    }
    throw new Error(`no edge ${from}→${to}`);
}

test('round trip keeps counts, coordinates and meta', () => {
    const g = decoded();

    assert.equal(g.nodeCount, 4);
    assert.equal(g.edgeCount, 6);
    assert.deepEqual(g.meta, raw().meta);
    raw().nodes.forEach((n, i) => {
        assert.ok(Math.abs(g.nodeLng[i] - n.lng) < 1e-6);
        assert.ok(Math.abs(g.nodeLat[i] - n.lat) < 1e-6);
    });
});

test('out-edges of a node are a contiguous range and know their source', () => {
    const g = decoded();

    assert.equal(g.edgeOffset.length, 5);
    assert.equal(g.edgeOffset[4], 6);
    const targetsOf1 = [];
    for (let e = g.edgeOffset[1]; e < g.edgeOffset[2]; e++) {
        targetsOf1.push(g.edgeTarget[e]);
        assert.equal(g.edgeSource[e], 1);
    }
    assert.deepEqual(targetsOf1.sort(), [0, 2]);
});

test('edge attributes survive', () => {
    const g = decoded();
    const high = edge(g, 0, 1);
    const unnamed = edge(g, 1, 2);

    assert.equal(g.edgeName(high), 'High Street');
    assert.equal(g.edgeSpeedKph[high], 48);
    assert.equal(g.edgeClass[high], 2);
    assert.equal(g.edgeName(unnamed), '');
    assert.equal(g.edgeSpeedKph[unnamed], 24);
    assert.equal(g.edgeName(edge(g, 3, 0)), 'Back Lane');
});

test('edge length matches the length of its shape', () => {
    const g = decoded();
    const straight = edge(g, 0, 1);
    const bent = edge(g, 1, 2);

    assert.ok(Math.abs(g.edgeLengthM[straight] - haversineM(-0.1, 51.5, -0.099, 51.5)) < 0.5);
    const shape = [[-0.099, 51.5], [-0.0985, 51.5003], [-0.0985, 51.5007], [-0.099, 51.501]];
    let want = 0;
    for (let i = 1; i < shape.length; i++) want += haversineM(...shape[i - 1], ...shape[i]);
    assert.ok(Math.abs(g.edgeLengthM[bent] - want) < 0.5, `${g.edgeLengthM[bent]} vs ${want}`);
});

test('edgeGeom returns both end nodes with the intermediates in travel order', () => {
    const g = decoded();
    const close = (a, b) => a.length === b.length && a.every((p, i) => Math.abs(p[0] - b[i][0]) < 2e-6 && Math.abs(p[1] - b[i][1]) < 2e-6);

    assert.ok(close(g.edgeGeom(edge(g, 0, 1)), [[-0.1, 51.5], [-0.099, 51.5]]));
    assert.ok(close(g.edgeGeom(edge(g, 1, 2)), [[-0.099, 51.5], [-0.0985, 51.5003], [-0.0985, 51.5007], [-0.099, 51.501]]));
    assert.ok(close(g.edgeGeom(edge(g, 2, 1)), [[-0.099, 51.501], [-0.0985, 51.5007], [-0.0985, 51.5003], [-0.099, 51.5]]));
});

test('restrictions follow their edges through the re-ordering', () => {
    const g = decoded();

    assert.deepEqual(g.restrictions, [{ fromEdge: edge(g, 0, 1), viaNode: 1, toEdge: edge(g, 1, 2), only: false }]);
});

test('a very long straight segment still decodes to the right place', () => {
    const r = raw();
    r.nodes.push({ lng: 0.3, lat: 51.65 }); // about 30 km away
    r.edges.push({ from: 0, to: 4, lengthM: 32000, speedKph: 97, cls: 0, name: 'M99', geom: [[0.1, 51.58]] });
    const g = decodeGraph(encodeGraph(r).buffer);
    const shape = g.edgeGeom(edge(g, 0, 4));

    assert.ok(Math.abs(shape.at(-1)[0] - 0.3) < 2e-6 && Math.abs(shape.at(-1)[1] - 51.65) < 2e-6);
    assert.ok(shape.some((p) => Math.abs(p[0] - 0.1) < 2e-6 && Math.abs(p[1] - 51.58) < 2e-6));
    const want = haversineM(-0.1, 51.5, 0.1, 51.58) + haversineM(0.1, 51.58, 0.3, 51.65);
    assert.ok(Math.abs(g.edgeLengthM[edge(g, 0, 4)] - want) < 5);
});

test('an empty graph round-trips', () => {
    const g = decodeGraph(encodeGraph({ nodes: [], edges: [], restrictions: [], meta: { version: 1 } }).buffer);

    assert.equal(g.nodeCount, 0);
    assert.equal(g.edgeCount, 0);
});

test('anything that is not a graph file is refused', () => {
    assert.throws(() => decodeGraph(new TextEncoder().encode('<html>Not found</html>').buffer), /Not a graph file/);
    assert.throws(() => decodeGraph(new ArrayBuffer(2)), /Not a graph file/);
});
