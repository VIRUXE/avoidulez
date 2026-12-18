import test from 'node:test';
import assert from 'node:assert/strict';
import { keepMainNetwork } from '../../tools/graph/main-network.js';

const node = (i) => ({ lng: -0.1 + i * 0.001, lat: 51.5 });
const edge = (from, to, name = '') => ({ from, to, lengthM: 70, speedKph: 48, cls: 2, name, geom: [] });
const twoWay = (a, b, name) => [edge(a, b, name), edge(b, a, name)];
const meta = { version: 1 };

/** Edges as "lng>lng" strings, so tests do not depend on renumbering. */
const keys = (g) => g.edges.map((e) => `${g.nodes[e.from].lng.toFixed(3)}>${g.nodes[e.to].lng.toFixed(3)}`).sort();
const key = (a, b) => `${node(a).lng.toFixed(3)}>${node(b).lng.toFixed(3)}`;

test('a connected two-way network is kept whole', () => {
    const raw = { nodes: [0, 1, 2].map(node), edges: [...twoWay(0, 1), ...twoWay(1, 2)], restrictions: [], meta };
    const g = keepMainNetwork(raw);

    assert.equal(g.nodes.length, 3);
    assert.equal(g.edges.length, 4);
    assert.deepEqual(g.meta, meta);
});

test('an island cut off from the main network is dropped', () => {
    // 0-1-2-3 is the town; 4-5 is a car park road joined to nothing.
    const raw = {
        nodes: [0, 1, 2, 3, 4, 5].map(node),
        edges: [...twoWay(0, 1), ...twoWay(4, 5, 'Car park'), ...twoWay(1, 2), ...twoWay(2, 3)],
        restrictions: [], meta,
    };
    const g = keepMainNetwork(raw);

    assert.equal(g.nodes.length, 4);
    assert.deepEqual(keys(g), [key(0, 1), key(1, 0), key(1, 2), key(2, 1), key(2, 3), key(3, 2)].sort());
    assert.ok(g.edges.every((e) => e.name !== 'Car park'));
    assert.ok(g.edges.every((e) => e.from < g.nodes.length && e.to < g.nodes.length));
});

test('a road you can enter but never leave, or leave but never enter, is dropped', () => {
    // 0-1-2 two-way. 2→3 one-way in with no way back. 4→0 one-way out of a place nothing reaches.
    const raw = {
        nodes: [0, 1, 2, 3, 4].map(node),
        edges: [...twoWay(0, 1), ...twoWay(1, 2), edge(2, 3, 'Trap'), edge(4, 0, 'Source')],
        restrictions: [], meta,
    };
    const g = keepMainNetwork(raw);

    assert.equal(g.nodes.length, 3);
    assert.deepEqual(g.edges.map((e) => e.name).filter(Boolean), []);
});

test('a one-way loop is part of the network', () => {
    const raw = { nodes: [0, 1, 2].map(node), edges: [edge(0, 1), edge(1, 2), edge(2, 0)], restrictions: [], meta };

    assert.equal(keepMainNetwork(raw).edges.length, 3);
});

test('turn restrictions follow their edges to the new numbering, or go with them', () => {
    const raw = {
        nodes: [0, 1, 2, 3, 4, 5].map(node),
        // edges 0,1: island. edges 2-5: town. edge 6: a trap road.
        edges: [...twoWay(4, 5), ...twoWay(0, 1, 'A'), ...twoWay(1, 2, 'B'), edge(2, 3, 'Trap')],
        restrictions: [
            { fromEdge: 2, viaNode: 1, toEdge: 4, only: false },   // A (0→1) then B (1→2): kept
            { fromEdge: 4, viaNode: 2, toEdge: 6, only: true },    // into the trap road: dropped
        ],
        meta,
    };
    const g = keepMainNetwork(raw);

    assert.equal(g.restrictions.length, 1);
    const [r] = g.restrictions;
    assert.equal(g.edges[r.fromEdge].name, 'A');
    assert.equal(g.edges[r.toEdge].name, 'B');
    assert.equal(g.edges[r.fromEdge].to, r.viaNode);
    assert.equal(g.edges[r.toEdge].from, r.viaNode);
    assert.equal(r.only, false);
});

test('a long chain does not overflow the stack', () => {
    const n = 200000;
    const nodes = Array.from({ length: n }, (_, i) => ({ lng: i * 1e-6, lat: 51.5 }));
    const edges = [];
    for (let i = 1; i < n; i++) edges.push(edge(i - 1, i), edge(i, i - 1));

    assert.equal(keepMainNetwork({ nodes, edges, restrictions: [], meta }).nodes.length, n);
});
