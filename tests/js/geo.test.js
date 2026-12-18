import test from 'node:test';
import assert from 'node:assert/strict';
import { haversineM, pointToSegmentM, makeGrid } from '../../resources/js/router/geo.js';

test('haversine: Trafalgar Square to Buckingham Palace is about 1.25 km', () => {
    const d = haversineM(-0.1276, 51.5072, -0.1426, 51.501);
    assert.ok(Math.abs(d - 1245) < 15, `got ${d}`);
});

test('haversine: same point is zero', () => {
    assert.equal(haversineM(-0.1, 51.5, -0.1, 51.5), 0);
});

test('pointToSegment: a point on the middle of a segment', () => {
    const r = pointToSegmentM([-0.1, 51.5], [-0.101, 51.5], [-0.099, 51.5]);
    assert.ok(r.distM < 0.01, `distM ${r.distM}`);
    assert.ok(Math.abs(r.t - 0.5) < 1e-6, `t ${r.t}`);
});

test('pointToSegment: a point beside the segment measures the perpendicular', () => {
    // 0.0001 degrees of latitude is about 11.1 m.
    const r = pointToSegmentM([-0.1, 51.5001], [-0.101, 51.5], [-0.099, 51.5]);
    assert.ok(Math.abs(r.distM - 11.1) < 0.2, `distM ${r.distM}`);
});

test('pointToSegment: beyond either end clamps to the end', () => {
    const before = pointToSegmentM([-0.102, 51.5], [-0.101, 51.5], [-0.099, 51.5]);
    const after = pointToSegmentM([-0.098, 51.5], [-0.101, 51.5], [-0.099, 51.5]);
    assert.equal(before.t, 0);
    assert.equal(after.t, 1);
    assert.ok(Math.abs(before.distM - haversineM(-0.102, 51.5, -0.101, 51.5)) < 0.5);
});

test('pointToSegment: a zero-length segment is just its point', () => {
    const r = pointToSegmentM([-0.1, 51.5001], [-0.1, 51.5], [-0.1, 51.5]);
    assert.equal(r.t, 0);
    assert.ok(Math.abs(r.distM - 11.1) < 0.2);
});

test('grid: finds boxes near a point and not ones far away', () => {
    const grid = makeGrid(0.002);
    grid.insert(1, -0.1005, 51.5, -0.0995, 51.5002);
    grid.insert(2, -0.09, 51.5, -0.089, 51.5002); // about 700 m east

    assert.deepEqual([...grid.query(-0.1, 51.5001, 30)], [1]);
    assert.deepEqual([...grid.query(-0.0895, 51.5001, 30)], [2]);
    assert.deepEqual([...grid.query(-0.2, 51.6, 30)], []);
});

test('grid: a box spanning many cells is returned once', () => {
    const grid = makeGrid(0.002);
    grid.insert(7, -0.11, 51.5, -0.09, 51.51);

    assert.deepEqual([...grid.query(-0.1, 51.505, 500)], [7]);
});
