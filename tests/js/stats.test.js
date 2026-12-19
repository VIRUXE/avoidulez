import test from 'node:test';
import assert from 'node:assert/strict';
import { outcomeOf, sendStat } from '../../resources/js/planner/stats.js';

const cam = { id: 1 };

test('a route with no cameras at all is "route_clear"', () => {
    assert.equal(outcomeOf({ ok: true, camerasPassed: [], disabledPassed: [] }), 'route_clear');
});

test('a route past only disabled cameras is "route_caution"', () => {
    assert.equal(outcomeOf({ ok: true, camerasPassed: [], disabledPassed: [cam] }), 'route_caution');
});

test('a route past a working camera is "route_cameras", whatever else it passes', () => {
    assert.equal(outcomeOf({ ok: true, camerasPassed: [cam], disabledPassed: [cam] }), 'route_cameras');
});

test('a failed plan is "route_none"', () => {
    assert.equal(outcomeOf({ ok: false, error: 'no_route' }), 'route_none');
});

test('sendStat posts the event and time as JSON with the CSRF token', async () => {
    const calls = [];
    await sendStat('graph_loaded', { url: '/x/api/stats', token: 'tok', ms: 1234.6, fetchFn: async (...a) => { calls.push(a); return { ok: true }; } });
    assert.equal(calls.length, 1);
    const [url, init] = calls[0];
    assert.equal(url, '/x/api/stats');
    assert.equal(init.method, 'POST');
    assert.equal(init.headers['X-CSRF-TOKEN'], 'tok');
    assert.equal(init.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(init.body), { event: 'graph_loaded', ms: 1235 });
});

test('sendStat leaves ms out when there is none', async () => {
    let body;
    await sendStat('route_clear', { url: '/api/stats', token: 't', fetchFn: async (u, init) => { body = init.body; return { ok: true }; } });
    assert.deepEqual(JSON.parse(body), { event: 'route_clear' });
});

test('sendStat never throws and does nothing without a url', async () => {
    await sendStat('route_clear', { url: '/api/stats', token: 't', fetchFn: async () => { throw new Error('offline'); } });
    let called = false;
    await sendStat('route_clear', { url: '', token: 't', fetchFn: async () => { called = true; } });
    assert.equal(called, false);
});
