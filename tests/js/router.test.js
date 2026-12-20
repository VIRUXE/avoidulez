import test from 'node:test';
import assert from 'node:assert/strict';
import { createRouter, CAMERA_RADIUS_M, SNAP_MAX_M, CAMERA_PENALTY_S } from '../../resources/js/router/router.js';
import { tinyGraph, gridGraph, camera, at } from './helpers/tiny-graph.js';

/*
 * The town most tests use. Distances in metres.
 *
 *        C (500, 400)
 *       /           \
 *   A (0,0) ------- B (1000, 0) ------- D (2000, 0)
 *
 * A-B is the short way (1000 m). A-C-B is the detour (about 1280 m).
 */
function town(overrides = {}) {
    return tinyGraph({
        nodes: { A: [0, 0], B: [1000, 0], C: [500, 400], D: [2000, 0] },
        roads: [
            { path: ['A', 'B'], name: 'High Street', ...overrides.high },
            { path: ['A', 'C', 'B'], name: 'Hill Road', ...overrides.hill },
            { path: ['B', 'D'], name: 'East Road' },
        ],
        restrictions: overrides.restrictions ?? [],
    });
}

test('the constants are the ones the design fixes', () => {
    assert.equal(CAMERA_RADIUS_M, 20);
    assert.equal(SNAP_MAX_M, 300);
    assert.equal(CAMERA_PENALTY_S, 3600);
});

test('with no cameras it takes the short way and reports it', () => {
    const t = town();
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('D'));

    assert.equal(r.ok, true);
    assert.ok(!t.visits(r, 'C'));
    assert.ok(Math.abs(r.distanceM - 2000) < 5, `distance ${r.distanceM}`);
    assert.ok(Math.abs(r.durationS - 2000 / (48 / 3.6)) < 1, `duration ${r.durationS}`);
    assert.deepEqual(r.camerasPassed, []);
    assert.deepEqual(r.disabledPassed, []);
    assert.equal(r.startOnCamera, false);
    assert.equal(r.endOnCamera, false);
    assert.deepEqual(r.direct, { distanceM: r.distanceM, durationS: r.durationS, cameraCount: 0 });
    assert.ok(Math.abs(r.geometry[0][0] - t.pos('A').lng) < 1e-5);
    assert.ok(Math.abs(r.geometry.at(-1)[0] - t.pos('D').lng) < 1e-5);
});

test('it chooses by time, not distance', () => {
    const t = town({ high: { kph: 16 }, hill: { kph: 97 } });
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'C'), 'the longer but faster road wins');
});

test('it never drives a one-way street backwards', () => {
    const t = town({ high: { oneway: true } }); // A→B only
    const router = createRouter(t.graph, []);

    assert.ok(!t.visits(router.route(t.pos('A'), t.pos('B')), 'C'));
    assert.ok(t.visits(router.route(t.pos('B'), t.pos('A')), 'C'));
});

test('it obeys a no-turn restriction', () => {
    // Coming along High Street you may not continue into East Road.
    const t = town({ restrictions: [{ from: ['A', 'B'], to: ['B', 'D'] }] });
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('D'));

    assert.equal(r.ok, true);
    assert.ok(t.visits(r, 'C'));
});

test('it obeys an only-this-way restriction', () => {
    // From Hill Road at B you must turn back along High Street, so D is reached via High Street.
    const t = town({ restrictions: [{ from: ['C', 'B'], to: ['B', 'A'], only: true }], high: { kph: 16 } });
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('D'));

    assert.equal(r.ok, true);
    assert.ok(!t.visits(r, 'C'), 'Hill Road cannot continue to East Road');
});

test('a live camera on the short way forces the detour', () => {
    const t = town();
    const cam = camera(1, 500, 5);
    const r = createRouter(t.graph, [cam]).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'C'));
    assert.deepEqual(r.camerasPassed, []);
    assert.equal(r.direct.cameraCount, 1);
    assert.ok(r.direct.durationS < r.durationS);
    assert.ok(Math.abs(r.direct.distanceM - 1000) < 5);
});

test('a camera of unknown status is avoided like a live one', () => {
    const t = town();
    const r = createRouter(t.graph, [camera(1, 500, 5, 'unknown')]).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'C'));
});

test('a disabled camera is passed with a caution, unless asked to avoid it', () => {
    const t = town();
    const cam = camera(1, 500, 5, 'destroyed');
    const router = createRouter(t.graph, [cam]);

    const relaxed = router.route(t.pos('A'), t.pos('B'));
    assert.ok(!t.visits(relaxed, 'C'));
    assert.deepEqual(relaxed.disabledPassed.map((c) => c.id), [1]);
    assert.deepEqual(relaxed.camerasPassed, []);

    const strict = router.route(t.pos('A'), t.pos('B'), { avoidDisabled: true });
    assert.ok(t.visits(strict, 'C'));
    assert.deepEqual(strict.disabledPassed, []);
    assert.deepEqual(strict.camerasPassed, []);
});

test('an obscured camera counts as disabled; a removed one is ignored', () => {
    const t = town();
    const router = createRouter(t.graph, [camera(1, 300, 5, 'obscured'), camera(2, 600, 5, 'removed')]);
    const r = router.route(t.pos('A'), t.pos('B'));

    assert.deepEqual(r.disabledPassed.map((c) => c.id), [1]);
    assert.deepEqual(r.camerasPassed, []);
    assert.ok(!t.visits(r, 'C'));

    const strict = router.route(t.pos('A'), t.pos('B'), { avoidDisabled: true });
    assert.ok(t.visits(strict, 'C'), 'the obscured camera is now avoided');

    const onlyRemoved = createRouter(t.graph, [camera(2, 600, 5, 'removed')]).route(t.pos('A'), t.pos('B'), { avoidDisabled: true });
    assert.ok(!t.visits(onlyRemoved, 'C'));
    assert.equal(onlyRemoved.direct.cameraCount, 0);
});

test('when every way has cameras it passes the fewest and lists them', () => {
    const t = town();
    const cameras = [camera(1, 300, 5), camera(2, 700, 5), camera(3, 250, 200)]; // two on High Street, one on Hill Road
    const r = createRouter(t.graph, cameras).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'C'));
    assert.deepEqual(r.camerasPassed.map((c) => c.id), [3]);
    assert.equal(r.direct.cameraCount, 2);
    assert.ok(r.durationS < 1000, 'the reported time does not include the avoidance penalty');
});

test('a camera just outside the radius changes nothing', () => {
    const t = town();
    const r = createRouter(t.graph, [camera(1, 500, 25)]).route(t.pos('A'), t.pos('B'));

    assert.ok(!t.visits(r, 'C'));
    assert.deepEqual(r.camerasPassed, []);
    assert.equal(r.direct.cameraCount, 0);
});

test('a camera at a junction blocks every road meeting there', () => {
    const t = tinyGraph({
        nodes: { A: [0, 0], J: [500, 0], B: [1000, 0], N: [500, 500], S: [500, -500], X: [0, -500], Y: [1000, -500] },
        roads: [{ path: ['A', 'J', 'B'] }, { path: ['N', 'J', 'S'] }, { path: ['A', 'X', 'S', 'Y', 'B'] }],
    });
    const r = createRouter(t.graph, [camera(1, 505, 5)]).route(t.pos('A'), t.pos('B'));

    assert.ok(!t.visits(r, 'J'));
    assert.ok(t.visits(r, 'X') && t.visits(r, 'Y'));
    assert.deepEqual(r.camerasPassed, []);
});

test('a destination before a camera on the same road is reached from the clean side', () => {
    // Camera near B. Destination 300 m along High Street from A: no need to pass it.
    const t = town();
    const r = createRouter(t.graph, [camera(1, 950, 5)]).route(t.pos('A'), at(300, 0));

    assert.deepEqual(r.camerasPassed, []);
    assert.equal(r.endOnCamera, false);
    assert.ok(Math.abs(r.distanceM - 300) < 5);
    assert.ok(!t.visits(r, 'B'));
});

test('start and end beside a camera are flagged', () => {
    const t = town();
    const router = createRouter(t.graph, [camera(1, 10, 5)]);

    assert.equal(router.route(at(5, 0), t.pos('D')).startOnCamera, true);
    assert.equal(router.route(t.pos('D'), at(5, 0)).endOnCamera, true);
    assert.equal(router.route(t.pos('B'), t.pos('D')).startOnCamera, false);
});

test('points are snapped to the nearest road within the limit', () => {
    const t = town();
    const router = createRouter(t.graph, []);

    const near = router.route(at(300, -299), t.pos('D'));
    assert.equal(near.ok, true);
    assert.ok(Math.abs(near.distanceM - 1700) < 5, 'route starts where the point meets the road');

    assert.deepEqual(router.route(at(300, -301), t.pos('D')), { ok: false, error: 'from_too_far' });
    assert.deepEqual(router.route(t.pos('A'), at(300, -301)), { ok: false, error: 'to_too_far' });
});

test('an unreachable destination ends in no_route, promptly', () => {
    const big = gridGraph(45); // 2,025 junctions
    const island = tinyGraph({ nodes: { P: [0, 0], Q: [100, 0] }, roads: [{ path: ['P', 'Q'] }] });
    // One graph holding both: the grid, plus an island well away from it.
    const t = tinyGraph({
        nodes: { ...Object.fromEntries(Array.from({ length: 45 * 45 }, (_, i) => [`g${i}`, [(i % 45) * 100, Math.floor(i / 45) * 100]])), P: [9000, 0], Q: [9100, 0] },
        roads: [
            ...Array.from({ length: 45 }, (_, row) => ({ path: Array.from({ length: 45 }, (_, col) => `g${row * 45 + col}`) })),
            ...Array.from({ length: 45 }, (_, col) => ({ path: Array.from({ length: 45 }, (_, row) => `g${row * 45 + col}`) })),
            { path: ['P', 'Q'] },
        ],
    });
    assert.ok(big.graph.nodeCount > 2000 && island.graph.nodeCount === 2);

    const router = createRouter(t.graph, []);
    const started = performance.now();
    const r = router.route(t.pos('g0'), t.pos('Q'));
    const took = performance.now() - started;

    assert.deepEqual(r, { ok: false, error: 'no_route' });
    assert.ok(took < 200, `took ${took} ms`);
});

test('a one-way street into a dead end cannot be left: no_route, not a hang', () => {
    const t = tinyGraph({
        nodes: { A: [0, 0], B: [500, 0], C: [1000, 0] },
        roads: [{ path: ['A', 'B'], oneway: true }, { path: ['C', 'B'], oneway: true }],
    });

    assert.deepEqual(createRouter(t.graph, []).route(t.pos('A'), t.pos('C')), { ok: false, error: 'no_route' });
});

test('start equal to end is a route of no length', () => {
    const t = town();
    const r = createRouter(t.graph, []).route(at(400, 0), at(400, 0));

    assert.equal(r.ok, true);
    assert.ok(r.distanceM < 1);
});

test('two points on the same road go straight there', () => {
    const t = town();
    const r = createRouter(t.graph, []).route(at(700, 0), at(200, 0));

    assert.ok(Math.abs(r.distanceM - 500) < 5, `distance ${r.distanceM}`);
    assert.ok(!t.visits(r, 'A') && !t.visits(r, 'B'));
});

test('directions merge consecutive stretches of the same street and add up', () => {
    const t = tinyGraph({
        nodes: { A: [0, 0], B: [400, 0], C: [800, 0], D: [800, 300], E: [800, 600] },
        roads: [{ path: ['A', 'B', 'C'], name: 'High Street' }, { path: ['C', 'D'], name: '' }, { path: ['D', 'E'], name: 'Park Lane' }],
    });
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('E'));

    assert.deepEqual(r.steps.map((s) => s.name), ['High Street', 'Unnamed road', 'Park Lane']);
    assert.ok(Math.abs(r.steps[0].distanceM - 800) < 5);
    assert.ok(Math.abs(r.steps.reduce((sum, s) => sum + s.distanceM, 0) - r.distanceM) < 1);
});

test('the same camera near two stretches of the route is listed once', () => {
    const t = tinyGraph({ nodes: { A: [0, 0], B: [500, 0], C: [1000, 0] }, roads: [{ path: ['A', 'B', 'C'] }] });
    const r = createRouter(t.graph, [camera(1, 500, 5)]).route(t.pos('A'), t.pos('C'));

    assert.deepEqual(r.camerasPassed.map((c) => c.id), [1]);
});

test('a corner-to-corner route across a 100 by 100 grid is fast', () => {
    const t = gridGraph(100);
    const router = createRouter(t.graph, [camera(1, 5000, 5000)]);
    const started = performance.now();
    const r = router.route(t.pos('0,0'), t.pos('99,99'));
    const took = performance.now() - started;

    assert.equal(r.ok, true);
    assert.ok(Math.abs(r.distanceM - 19800) < 20);
    assert.deepEqual(r.camerasPassed, []);
    assert.ok(took < 500, `took ${took} ms`);
});

test('the router can be asked again and again', () => {
    const t = town();
    const router = createRouter(t.graph, [camera(1, 500, 5)]);
    const first = router.route(t.pos('A'), t.pos('B'));
    const second = router.route(t.pos('A'), t.pos('B'));

    assert.deepEqual(second, first);
});

test('one camera beside several stretches of a road counts once, so one camera beats two', () => {
    // North road: a staggered junction (A-J1-J2-B, 15 m apart) with ONE camera beside it,
    // within 20 m of three stretches. South road: longer, with TWO separate cameras.
    const t = tinyGraph({
        nodes: { A: [0, 0], J1: [500, 0], J2: [515, 0], B: [1000, 0], S1: [300, -400], S2: [700, -400], X: [500, 300], Y: [515, -300] },
        roads: [
            { path: ['A', 'J1', 'J2', 'B'], name: 'North Road' },
            { path: ['X', 'J1'] }, { path: ['J2', 'Y'] },
            { path: ['A', 'S1', 'S2', 'B'], name: 'South Road' },
        ],
    });
    const cameras = [camera(1, 507, 5), camera(2, 400, -400), camera(3, 600, -400)];
    const r = createRouter(t.graph, cameras).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'J1') && !t.visits(r, 'S1'), 'takes the road with one camera');
    assert.deepEqual(r.camerasPassed.map((c) => c.id), [1]);
});

test('motorway speeds do not make the search miss the fastest route', () => {
    // A fast road that first heads away from the destination, against a slow direct one.
    const t = tinyGraph({
        nodes: { A: [0, 0], B: [3000, 0], M1: [0, 600], M2: [3000, 600] },
        roads: [{ path: ['A', 'B'], kph: 30 }, { path: ['A', 'M1', 'M2', 'B'], kph: 113 }],
    });
    const r = createRouter(t.graph, []).route(t.pos('A'), t.pos('B'));

    assert.ok(t.visits(r, 'M1'), `took ${Math.round(r.durationS)} s`);
});

/*
 * A town with a boundary round it. Metres east and north of the origin.
 *
 *   boundary: x from -1000 to 1050, y from -1000 to 1000
 *
 *                      N2 (1000, 600) -- O2 (1100, 600)
 *                     /
 *   I (0, 0) ------- N1 (1000, 0) ----- O1 (1100, 0)
 *
 * N1 and N2 are the last junctions inside the boundary; O1 and O2 are just outside.
 */
const NODE_NAMES = ['I', 'N1', 'N2', 'O1', 'O2'];
function gate({ entries } = {}) {
    const t = tinyGraph({
        nodes: { I: [0, 0], N1: [1000, 0], N2: [1000, 600], O1: [1100, 0], O2: [1100, 600] },
        roads: [
            { path: ['I', 'N1'], name: 'South Road' },
            { path: ['I', 'N2'], name: 'North Road' },
            { path: ['N1', 'O1'], name: 'South Road' },
            { path: ['N2', 'O2'], name: 'North Road' },
        ],
    });
    const ring = [at(-1000, -1000), at(1050, -1000), at(1050, 1000), at(-1000, 1000)].map((p) => [p.lng, p.lat]);
    const entry = (name, node, flags = {}) => ({
        node: NODE_NAMES.indexOf(node), lng: t.pos(node).lng, lat: t.pos(node).lat, name, in: true, out: true, ...flags,
    });
    const zone = { boundary: ring, entries: entries ?? [entry('South Road', 'N1'), entry('North Road', 'N2')] };

    return { ...t, zone, entry };
}

test('a start outside the area joins at the nearest way in', () => {
    const t = gate();
    const r = createRouter(t.graph, [], t.zone).route(at(1500, 50), t.pos('I'));

    assert.equal(r.ok, true);
    assert.equal(r.entry.name, 'South Road');
    assert.equal(r.exit, null);
    assert.ok(t.visits(r, 'N1'));
    assert.ok(!t.visits(r, 'O1'), 'the route is only the part inside the area');
    assert.ok(Math.abs(r.distanceM - 1000) < 5, `distance ${r.distanceM}`);
});

test('a camera on the nearest way in sends the route to another', () => {
    const t = gate();
    const r = createRouter(t.graph, [camera(1, 500, 5)], t.zone).route(at(1500, 50), t.pos('I'));

    assert.equal(r.ok, true);
    assert.equal(r.entry.name, 'North Road');
    assert.deepEqual(r.camerasPassed, []);
    assert.equal(r.direct.cameraCount, 1, 'the fastest way in, ignoring cameras, is the one with the camera');
});

test('a way in that cannot be driven in is not used', () => {
    const t = gate({ entries: [gate().entry('South Road', 'N1', { in: false }), gate().entry('North Road', 'N2')] });
    const r = createRouter(t.graph, [], t.zone).route(at(1500, 50), t.pos('I'));

    assert.equal(r.entry.name, 'North Road');
});

test('a destination outside the area leaves at the nearest way out', () => {
    const t = gate();
    const r = createRouter(t.graph, [], t.zone).route(t.pos('I'), at(1500, 650));

    assert.equal(r.ok, true);
    assert.equal(r.exit.name, 'North Road');
    assert.equal(r.entry, null);
    assert.ok(t.visits(r, 'N2'));
    assert.ok(!t.visits(r, 'O2'));
});

test('both ends outside the area join and leave it', () => {
    const t = gate();
    const r = createRouter(t.graph, [], t.zone).route(at(1500, 50), at(1500, 650));

    assert.equal(r.ok, true);
    // Joining and leaving by the same road is quicker overall than joining at the nearer one.
    assert.equal(r.entry.name, 'North Road');
    assert.equal(r.exit.name, 'North Road');
});

test('a place too far outside the area is refused', () => {
    const t = gate();
    const router = createRouter(t.graph, [], t.zone);

    assert.deepEqual(router.route(at(60000, 0), t.pos('I')), { ok: false, error: 'too_far_outside' });
    assert.deepEqual(router.route(t.pos('I'), at(60000, 0)), { ok: false, error: 'too_far_outside' });
});

test('a route inside the area has no entry or exit', () => {
    const t = gate();
    const r = createRouter(t.graph, [], t.zone).route(t.pos('I'), t.pos('N2'));

    assert.equal(r.ok, true);
    assert.equal(r.entry, null);
    assert.equal(r.exit, null);
});

test('without a zone every point is treated as inside', () => {
    const t = gate();
    const r = createRouter(t.graph, []).route(at(1500, 50), t.pos('I'));

    assert.deepEqual(r, { ok: false, error: 'from_too_far' });
});
