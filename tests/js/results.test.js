import test from 'node:test';
import assert from 'node:assert/strict';
import { renderResult, renderError, formatMiles, formatMinutes, GOOGLE_MAPS_LINK } from '../../resources/js/planner/results.js';

const formatDate = (iso) => (iso ? `on ${iso.slice(0, 10)}` : 'date not known');

function result(overrides = {}) {
    return {
        ok: true,
        geometry: [[-0.1, 51.5], [-0.09, 51.5]],
        distanceM: 22853,          // 14.2 miles
        durationS: 52 * 60,
        steps: [{ name: 'Whitehall', distanceM: 480 }, { name: 'Unnamed road', distanceM: 60 }, { name: 'High Street', distanceM: 22313 }],
        camerasPassed: [],
        disabledPassed: [],
        startOnCamera: false,
        endOnCamera: false,
        direct: { distanceM: 20000, durationS: 41 * 60, cameraCount: 7 },
        ...overrides,
    };
}

const cam = (id, extra = {}) => ({ id, lat: 51.5, lng: -0.1, status: 'live', raw_status: 'LIVE', last_observed_at: '2024-03-04T10:00:00Z', source_ref: id, ...extra });
const html = (r) => renderResult(r, { formatDate });

test('units', () => {
    assert.equal(formatMiles(22853), '14.2 miles');
    assert.equal(formatMiles(1609.344), '1.0 miles');
    assert.equal(formatMiles(120), '0.1 miles');
    assert.equal(formatMinutes(52 * 60), '52 min');
    assert.equal(formatMinutes(20), '1 min');
    assert.equal(formatMinutes(125 * 60), '2 hr 5 min');
});

test('a clean route says so, with distance, time and the comparison', () => {
    const out = html(result());

    assert.match(out, /No known cameras on this route/);
    assert.match(out, /14\.2 miles/);
    assert.match(out, /about 52 min/);
    assert.match(out, /11 min longer than the direct route, which passes 7 cameras/);
    assert.doesNotMatch(out, /app-result-panel--warning/);
});

test('the comparison reads naturally for one camera, and is left out when there is nothing to say', () => {
    assert.match(html(result({ direct: { distanceM: 1, durationS: 41 * 60, cameraCount: 1 } })), /which passes 1 camera\b/);
    assert.match(html(result({ direct: { distanceM: 1, durationS: 52 * 60, cameraCount: 3 } })), /The direct route passes 3 cameras and takes about the same time/);
    assert.doesNotMatch(html(result({ direct: { distanceM: 22853, durationS: 52 * 60, cameraCount: 0 } })), /direct route/);
});

test('cameras that could not be avoided are a warning, each listed', () => {
    const out = html(result({ camerasPassed: [cam(11), cam(12, { status: 'unknown', raw_status: null, last_observed_at: null })] }));

    assert.match(out, /This route passes 2 known cameras/);
    assert.match(out, /app-result-panel--warning/);
    assert.match(out, /Camera 11: In place/);
    assert.match(out, /Camera 12: Not confirmed/);
    assert.match(out, /date of last report not known/);
    assert.doesNotMatch(out, /No known cameras/);
});

test('one unavoidable camera is singular', () => {
    assert.match(html(result({ camerasPassed: [cam(11)] })), /This route passes 1 known camera\b/);
});

test('disabled cameras on the route bring a caution with what was reported and when', () => {
    const out = html(result({ disabledPassed: [
        cam(21, { status: 'destroyed', raw_status: 'Polecut' }),
        cam(22, { status: 'obscured', raw_status: 'Painted', last_observed_at: '2023-11-13T12:56:00Z' }),
        cam(23, { status: 'destroyed', raw_status: null }),
    ] }));

    assert.match(out, /Take care: this route passes 3 cameras last reported broken or covered\. They may have been repaired since\./);
    assert.match(out, /Camera 21: Broken or missing, last reported on 2024-03-04/);
    assert.match(out, /Camera 22: Covered up, last reported on 2023-11-13/);
    assert.match(out, /Camera 23: Broken or missing, last reported on 2024-03-04/);
    assert.match(out, /No known cameras on this route/, 'disabled cameras do not turn the panel into a warning');
});

test('one disabled camera is singular', () => {
    assert.match(html(result({ disabledPassed: [cam(21, { status: 'destroyed' })] })), /passes 1 camera last reported broken or covered\. It may have been repaired since\./);
});

test('start and end beside a camera are called out', () => {
    assert.match(html(result({ startOnCamera: true })), /Your starting place is next to a known camera/);
    assert.match(html(result({ endOnCamera: true })), /The place you are going to is next to a known camera/);
    assert.doesNotMatch(html(result()), /next to a known camera/);
});

test('directions list each street with its distance', () => {
    const out = html(result());

    assert.match(out, /Whitehall/);
    assert.match(out, /0\.3 miles/);
    assert.match(out, /Unnamed road/);
    assert.equal(GOOGLE_MAPS_LINK, false);
    assert.doesNotMatch(out, /Google Maps/);
});

test('text from the data is escaped', () => {
    const out = html(result({
        steps: [{ name: '<img src=x onerror=alert(1)>', distanceM: 100 }],
        disabledPassed: [cam(21, { status: 'destroyed', raw_status: '<script>alert(1)</script>' })],
    }));

    assert.doesNotMatch(out, /<script>alert|<img src=x/);
    assert.match(out, /&lt;img src=x/);
});

test('no result ever promises anything', () => {
    for (const r of [result(), result({ camerasPassed: [cam(1)] }), result({ disabledPassed: [cam(2, { status: 'destroyed' })] })]) {
        assert.doesNotMatch(html(r), /guarantee/i);
    }
});

test('every error has its own message in an error summary', () => {
    const codes = ['from_too_far', 'to_too_far', 'too_far_outside', 'no_route', 'outside_area', 'not_found', 'search_failed', 'graph_failed', 'cameras_failed', 'need_both'];
    const seen = new Set();
    for (const code of codes) {
        const out = renderError(code);
        assert.match(out, /govuk-error-summary/, code);
        assert.match(out, /There is a problem/, code);
        const message = /<li>(.*?)<\/li>/s.exec(out)[1];
        assert.ok(message.length > 20, code);
        assert.ok(!seen.has(message), `${code} repeats another message`);
        seen.add(message);
    }
});

test('download failures offer a retry; others do not', () => {
    assert.match(renderError('graph_failed'), /<button[^>]*data-retry[^>]*>\s*Try again/);
    assert.match(renderError('cameras_failed'), /data-retry/);
    assert.doesNotMatch(renderError('no_route'), /data-retry/);
});

test('an unknown error code still says something useful', () => {
    assert.match(renderError('whatever'), /Something went wrong/);
});

test('every result says the charge is still owed', () => {
    for (const r of [result(), result({ camerasPassed: [cam(1)] }), result({ disabledPassed: [cam(2, { status: 'destroyed' })] })]) {
        assert.match(renderResult(r, { formatDate, aboutUrl: '/avoidulez/about' }), /The charge is still owed\. By law, a vehicle that does not meet the ULEZ standard and has no exemption owes the charge for every day it drives in the zone\. TfL can only send a penalty when a camera reads the number plate/);
    }
    assert.match(renderResult(result(), { formatDate, aboutUrl: '/avoidulez/about' }), /href="\/avoidulez\/about"/);
});

test('an unavoidable camera is not described as proof that no clean route exists', () => {
    const out = html(result({ camerasPassed: [cam(11)] }));

    assert.doesNotMatch(out, /There is no way/);
    assert.match(out, /We could not find a reasonable route that avoids every camera/);
});

test('a route that joins London at an entry point says where to join it', () => {
    const out = renderResult(result({ entry: { lng: -0.08, lat: 51.31, name: 'Godstone Road' } }), { formatDate });

    assert.match(out, /starting outside Greater London/);
    assert.match(out, /<strong>Godstone Road<\/strong>/);
    assert.match(out, /marked E on the map/);
});

test('a route that leaves London at an unnamed road still says so', () => {
    const out = renderResult(result({ exit: { lng: -0.5, lat: 51.4, name: '' } }), { formatDate });

    assert.match(out, /going outside Greater London/);
    assert.match(out, /an unnamed road/);
});

test('a route inside London has no outside notes', () => {
    assert.doesNotMatch(renderResult(result(), { formatDate }), /outside Greater London/);
});

test('there is no Google Maps link while it is switched off', () => {
    assert.doesNotMatch(renderResult(result(), { formatDate }), /google\.com|Google/);
});
