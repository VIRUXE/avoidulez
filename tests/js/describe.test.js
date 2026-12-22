import assert from 'node:assert/strict';
import { test } from 'node:test';
import { lastNews, statusLabel } from '../../resources/js/planner/describe.js';

const on = (iso) => iso.slice(0, 10);

test('each status is said in everyday words', () => {
    assert.equal(statusLabel({ status: 'live' }), 'In place');
    assert.equal(statusLabel({ status: 'destroyed' }), 'Broken or missing');
    assert.equal(statusLabel({ status: 'anything else' }), 'Not confirmed');
});

test('our own change is given when it is newer than the last report', () => {
    const camera = { last_observed_at: '2023-08-27T23:57:00Z', changed_at: '2026-12-22T12:26:55Z' };
    assert.equal(lastNews(camera, on), 'we updated this on 2026-12-22');
    assert.equal(lastNews({ ...camera, last_observed_at: '2026-12-23T00:00:00Z' }, on), 'last reported 2026-12-23');
});

test('missing dates are handled, also when the map turns them into text', () => {
    assert.equal(lastNews({ last_observed_at: 'null', changed_at: 'null' }, on), 'date of last report not known');
    assert.equal(lastNews({ last_observed_at: '2024-03-04T00:00:00Z', changed_at: 'null' }, on), 'last reported 2024-03-04');
});
