import test from 'node:test';
import assert from 'node:assert/strict';
import { parsePoly, findEntries } from '../../tools/graph/boundary.js';
import { pointInRing } from '../../resources/js/router/geo.js';
import { tinyGraph, at } from './helpers/tiny-graph.js';

const POLY = `none
1
   -1.0E-01   5.1E+01
   -1.0E-01   5.2E+01
    1.0E-01   5.2E+01
    1.0E-01   5.1E+01
END
END
`;

test('a .poly file gives its first ring', () => {
    assert.deepEqual(parsePoly(POLY), [[-0.1, 51], [-0.1, 52], [0.1, 52], [0.1, 51]]);
});

test('a .poly file with no points is an error', () => {
    assert.throws(() => parsePoly('none\n1\nEND\nEND\n'), /No polygon/);
});

test('points inside and outside a ring', () => {
    const ring = parsePoly(POLY);

    assert.equal(pointInRing(0, 51.5, ring), true);
    assert.equal(pointInRing(0.2, 51.5, ring), false);
    assert.equal(pointInRing(0, 52.5, ring), false);
});

/*
 * Boundary at x = 1050 m. Two roads cross it, and a dual carriageway
 * (a one-way each way) crosses 20 m apart.
 */
function crossings() {
    const t = tinyGraph({
        nodes: {
            I: [0, 0], A: [1000, 0], OA: [1100, 0],
            B: [1000, 300], OB: [1100, 300],
            C: [1000, 600], OC: [1100, 600], D: [1000, 620], OD: [1100, 620],
        },
        roads: [
            { path: ['I', 'A'], name: 'Alpha' }, { path: ['A', 'OA'], name: 'Alpha Road' },
            { path: ['I', 'B'], name: 'Beta' }, { path: ['B', 'OB'], oneway: true, name: 'Beta Road' },
            { path: ['I', 'C'] }, { path: ['OC', 'C'], oneway: true, name: 'Gamma Road' },
            { path: ['I', 'D'] }, { path: ['OD', 'D'], oneway: true, name: 'Gamma Road' },
        ],
    });
    const ring = [at(-1000, -1000), at(1050, -1000), at(1050, 1000), at(-1000, 1000)].map((p) => [p.lng, p.lat]);

    return { ...t, ring };
}

test('each road across the boundary gives a way in, a way out, or both', () => {
    const t = crossings();
    const entries = findEntries(t.graph, t.ring);
    const byName = Object.fromEntries(entries.map((e) => [e.name, e]));

    assert.equal(byName['Alpha Road'].in, true);
    assert.equal(byName['Alpha Road'].out, true);
    assert.equal(byName['Beta Road'].in, false, 'one-way out only');
    assert.equal(byName['Beta Road'].out, true);
    assert.equal(byName['Gamma Road'].in, true, 'one-way in only');
    assert.equal(byName['Gamma Road'].out, false);
});

test('entries are the last junction inside, and twins 20 m apart are merged', () => {
    const t = crossings();
    const entries = findEntries(t.graph, t.ring);

    assert.equal(entries.length, 3, 'C and D are one way in');
    for (const e of entries) assert.ok(pointInRing(e.lng, e.lat, t.ring));
});
