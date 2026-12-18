import test from 'node:test';
import assert from 'node:assert/strict';
import { buildGraph } from '../../tools/graph/build-graph.js';
import { ROAD_CLASSES } from '../../tools/graph/osm-filter.js';
import { haversineM } from '../../resources/js/router/geo.js';

/*
 * A small town. Node ids are OSM-style and arbitrary.
 *
 *            13
 *            |            (High St: 10 - 11 - 12, two-way, node 15 is a bend between 11 and 12)
 *   10 ---- 11 --15-- 12
 *            |
 *            14           (Cross St: 13 - 11 - 14, one-way southbound)
 *
 *   20 - 21 is a footway touching 12.  30 - 11 is a private road.
 */
function osm(extra = {}) {
    const nodes = new Map([
        [10, { lng: -0.102, lat: 51.5 }],
        [11, { lng: -0.1, lat: 51.5 }],
        [12, { lng: -0.098, lat: 51.5 }],
        [13, { lng: -0.1, lat: 51.501 }],
        [14, { lng: -0.1, lat: 51.499 }],
        [15, { lng: -0.099, lat: 51.5002 }],
        [20, { lng: -0.098, lat: 51.501 }],
        [30, { lng: -0.103, lat: 51.502 }],
        ...(extra.nodes ?? []),
    ]);
    const ways = [
        { id: 100, nodes: [10, 11, 15, 12], tags: { highway: 'primary', name: 'High Street', maxspeed: '30 mph' } },
        { id: 101, nodes: [13, 11, 14], tags: { highway: 'residential', name: 'Cross Street', oneway: 'yes' } },
        { id: 102, nodes: [12, 20], tags: { highway: 'footway' } },
        { id: 103, nodes: [30, 11], tags: { highway: 'service', access: 'private' } },
        ...(extra.ways ?? []),
    ];

    return { nodes, ways, relations: extra.relations ?? [] };
}

const meta = { version: 1, builtAt: 'now', osmDate: 'then', bbox: [-1, 51, 1, 52] };

/** Describe each edge as "lng,lat>lng,lat" so tests do not depend on node numbering. */
function describe(g) {
    const at = (i) => `${g.nodes[i].lng},${g.nodes[i].lat}`;

    return g.edges.map((e) => ({ ...e, key: `${at(e.from)}>${at(e.to)}` }));
}
const P = { 10: '-0.102,51.5', 11: '-0.1,51.5', 12: '-0.098,51.5', 13: '-0.1,51.501', 14: '-0.1,51.499' };
const find = (edges, a, b) => edges.find((e) => e.key === `${P[a]}>${P[b]}`);

test('only junctions and way ends become graph nodes', () => {
    const g = buildGraph(osm(), meta);

    // 10, 11, 12, 13, 14. Not 15 (a bend), 20 (footway only) or 30 (private road only).
    assert.equal(g.nodes.length, 5);
    assert.deepEqual(g.meta, meta);
});

test('a two-way street gives an edge each way; a one-way street gives one', () => {
    const edges = describe(buildGraph(osm(), meta));

    assert.equal(edges.length, 6);
    assert.ok(find(edges, 10, 11) && find(edges, 11, 10));
    assert.ok(find(edges, 11, 12) && find(edges, 12, 11));
    assert.ok(find(edges, 13, 11) && find(edges, 11, 14));
    assert.equal(find(edges, 11, 13), undefined);
    assert.equal(find(edges, 14, 11), undefined);
});

test('bends are folded into the edge shape, in travel order', () => {
    const edges = describe(buildGraph(osm(), meta));

    assert.deepEqual(find(edges, 11, 12).geom, [[-0.099, 51.5002]]);
    assert.deepEqual(find(edges, 12, 11).geom, [[-0.099, 51.5002]]);
    assert.deepEqual(find(edges, 10, 11).geom, []);
});

test('length is the length of the shape; tags become name, speed and class', () => {
    const e = find(describe(buildGraph(osm(), meta)), 11, 12);
    const want = haversineM(-0.1, 51.5, -0.099, 51.5002) + haversineM(-0.099, 51.5002, -0.098, 51.5);

    assert.ok(Math.abs(e.lengthM - want) < 0.01);
    assert.equal(e.name, 'High Street');
    assert.equal(e.speedKph, 48);
    assert.equal(e.cls, ROAD_CLASSES.indexOf('primary'));
});

test('a one-way street drawn against its direction is reversed', () => {
    const g = buildGraph(osm({ ways: [{ id: 104, nodes: [12, 14], tags: { highway: 'residential', oneway: '-1' } }] }), meta);
    const edges = describe(g);

    assert.ok(find(edges, 14, 12));
    assert.equal(find(edges, 12, 14), undefined);
});

test('a way that only touches another mid-way still splits there', () => {
    // A new street that ends at the bend, which makes the bend a junction.
    const g = buildGraph(osm({
        nodes: [[40, { lng: -0.099, lat: 51.501 }]],
        ways: [{ id: 105, nodes: [40, 15], tags: { highway: 'residential' } }],
    }), meta);

    assert.equal(g.nodes.length, 7);
    assert.equal(g.edges.length, 10);
    assert.ok(g.edges.every((e) => e.geom.length === 0));
});

test('a closed loop keeps working', () => {
    const g = buildGraph(osm({
        nodes: [[50, { lng: -0.104, lat: 51.5 }], [51, { lng: -0.104, lat: 51.501 }]],
        ways: [{ id: 106, nodes: [10, 50, 51, 10], tags: { highway: 'residential' } }],
    }), meta);
    const loops = g.edges.filter((e) => e.from === e.to);

    assert.equal(loops.length, 2);
    assert.equal(loops[0].geom.length, 2);
});

test('ways with missing nodes are skipped, not fatal', () => {
    const g = buildGraph(osm({ ways: [{ id: 107, nodes: [10, 999], tags: { highway: 'residential' } }] }), meta);

    assert.equal(g.edges.length, 6);
});

test('a no-turn restriction with a via node is kept with the right edges', () => {
    const g = buildGraph(osm({
        relations: [{
            tags: { type: 'restriction', restriction: 'no_left_turn' },
            members: [{ type: 'way', ref: 106, role: 'from' }, { type: 'node', ref: 10, role: 'via' }, { type: 'way', ref: 100, role: 'to' }],
        }],
        nodes: [[50, { lng: -0.104, lat: 51.5 }]],
        ways: [{ id: 106, nodes: [50, 10], tags: { highway: 'residential' } }],
    }), meta);
    const edges = describe(g);
    const at = (i) => `${g.nodes[i].lng},${g.nodes[i].lat}`;

    assert.equal(g.restrictions.length, 1);
    const r = g.restrictions[0];
    assert.equal(r.only, false);
    assert.equal(at(r.viaNode), P[10]);
    assert.equal(edges[r.fromEdge].key, `-0.104,51.5>${P[10]}`);
    assert.equal(edges[r.toEdge].key, `${P[10]}>${P[11]}`);
});

test('only-restrictions are marked; via-way and non-car ones are dropped', () => {
    const base = { nodes: [[50, { lng: -0.104, lat: 51.5 }]], ways: [{ id: 106, nodes: [50, 10], tags: { highway: 'residential' } }] };
    const members = [{ type: 'way', ref: 106, role: 'from' }, { type: 'node', ref: 10, role: 'via' }, { type: 'way', ref: 100, role: 'to' }];
    const relations = [
        { tags: { type: 'restriction', restriction: 'only_straight_on' }, members },
        { tags: { type: 'restriction', restriction: 'no_left_turn' }, members: [members[0], { type: 'way', ref: 101, role: 'via' }, members[2]] },
        { tags: { type: 'restriction', restriction: 'no_left_turn', except: 'bicycle;motorcar' }, members },
        { tags: { type: 'restriction', 'restriction:hgv': 'no_left_turn' }, members },
        { tags: { type: 'restriction', restriction: 'no_left_turn' }, members: [{ type: 'way', ref: 999, role: 'from' }, members[1], members[2]] },
        { tags: { type: 'multipolygon' }, members },
    ];
    const g = buildGraph(osm({ ...base, relations }), meta);

    assert.equal(g.restrictions.length, 1);
    assert.equal(g.restrictions[0].only, true);
});

test('a bollard in the middle of a street cuts it in two', () => {
    // 40 - 41 - 42 with a bollard at 41: you can drive up to it from either side, not through.
    const g = buildGraph(osm({
        nodes: [[40, { lng: -0.11, lat: 51.51 }], [41, { lng: -0.109, lat: 51.51, blocked: true }], [42, { lng: -0.108, lat: 51.51 }]],
        ways: [{ id: 200, nodes: [40, 41, 42], tags: { highway: 'residential', name: 'Filter Road' } }],
    }), meta);
    const filter = g.edges.filter((e) => e.name === 'Filter Road');

    assert.equal(filter.length, 4, 'two stubs, each two-way');
    // No edge that arrives at the bollard shares its end node with one that leaves it on the other side.
    const west = filter.filter((e) => [e.from, e.to].some((n) => g.nodes[n].lng === -0.11));
    const east = filter.filter((e) => [e.from, e.to].some((n) => g.nodes[n].lng === -0.108));
    const nodesOf = (edges) => new Set(edges.flatMap((e) => [e.from, e.to]));
    assert.equal([...nodesOf(west)].filter((n) => nodesOf(east).has(n)).length, 0);
});

test('a bollard where two streets meet stops driving from one into the other', () => {
    const g = buildGraph(osm({
        nodes: [[40, { lng: -0.11, lat: 51.51 }], [41, { lng: -0.109, lat: 51.51, blocked: true }], [42, { lng: -0.108, lat: 51.51 }]],
        ways: [
            { id: 200, nodes: [40, 41], tags: { highway: 'residential', name: 'West' } },
            { id: 201, nodes: [41, 42], tags: { highway: 'residential', name: 'East' } },
        ],
    }), meta);
    const end = (name) => new Set(g.edges.filter((e) => e.name === name).flatMap((e) => [e.from, e.to]));

    assert.equal([...end('West')].filter((n) => end('East').has(n)).length, 0);
});
