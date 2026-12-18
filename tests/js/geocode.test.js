import test from 'node:test';
import assert from 'node:assert/strict';
import { search, inBbox } from '../../resources/js/planner/geocode.js';

const BBOX = [-0.52, 51.28, 0.34, 51.7];

/** A fake fetch that records the URLs asked for and answers from a table. */
function fakeFetch(answers) {
    const calls = [];
    const fn = async (url) => {
        calls.push(String(url));
        const hit = Object.entries(answers).find(([prefix]) => String(url).startsWith(prefix));
        if (!hit) throw new TypeError('network down');
        const [, { status = 200, body }] = hit;

        return { ok: status >= 200 && status < 300, status, json: async () => body };
    };
    fn.calls = calls;

    return fn;
}

const POSTCODES = 'https://api.postcodes.io/postcodes/';
const PHOTON = 'https://photon.komoot.io/api/';

test('a postcode is looked up with postcodes.io, whatever its spacing or case', async () => {
    for (const typed of ['SW1A 1AA', 'sw1a1aa', '  Sw1a  1aa ']) {
        const fetchFn = fakeFetch({ [POSTCODES]: { body: { status: 200, result: { postcode: 'SW1A 1AA', longitude: -0.141588, latitude: 51.501009 } } } });

        const results = await search(typed, BBOX, fetchFn);

        assert.deepEqual(fetchFn.calls, [`${POSTCODES}SW1A1AA`]);
        assert.deepEqual(results, [{ label: 'SW1A 1AA', lng: -0.141588, lat: 51.501009 }]);
    }
});

test('an unknown postcode gives no results rather than an error', async () => {
    const fetchFn = fakeFetch({ [POSTCODES]: { status: 404, body: { status: 404, error: 'Postcode not found' } } });

    assert.deepEqual(await search('ZZ99 9ZZ', BBOX, fetchFn), []);
});

test('other text is searched with Photon, limited to the covered area', async () => {
    const fetchFn = fakeFetch({
        [PHOTON]: {
            body: {
                features: [
                    { geometry: { coordinates: [-0.0993, 51.3727] }, properties: { name: 'High Street', city: 'Croydon', postcode: 'CR0 1QQ' } },
                    { geometry: { coordinates: [-0.1, 51.5] }, properties: { street: 'Baker Street', housenumber: '221B', district: 'Marylebone', city: 'London' } },
                    { geometry: { coordinates: [-0.2, 51.5] }, properties: { name: 'Croydon', city: 'Croydon' } },
                ],
            },
        },
    });

    const results = await search('croydon high street', BBOX, fetchFn);

    const url = new URL(fetchFn.calls[0]);
    assert.equal(url.origin + url.pathname, PHOTON);
    assert.equal(url.searchParams.get('q'), 'croydon high street');
    assert.equal(url.searchParams.get('limit'), '5');
    assert.equal(url.searchParams.get('bbox'), '-0.52,51.28,0.34,51.7');
    assert.deepEqual(results, [
        { label: 'High Street, Croydon, CR0 1QQ', lng: -0.0993, lat: 51.3727 },
        { label: '221B Baker Street, Marylebone, London', lng: -0.1, lat: 51.5 },
        { label: 'Croydon', lng: -0.2, lat: 51.5 },
    ]);
});

test('a place search with nothing found gives an empty list', async () => {
    assert.deepEqual(await search('qwertyuiop', BBOX, fakeFetch({ [PHOTON]: { body: { features: [] } } })), []);
    assert.deepEqual(await search('qwertyuiop', BBOX, fakeFetch({ [PHOTON]: { body: {} } })), []);
});

test('blank input asks nobody', async () => {
    const fetchFn = fakeFetch({});

    assert.deepEqual(await search('   ', BBOX, fetchFn), []);
    assert.deepEqual(fetchFn.calls, []);
});

test('a service that is down or failing throws search_failed', async () => {
    await assert.rejects(search('croydon', BBOX, fakeFetch({})), /search_failed/);
    await assert.rejects(search('croydon', BBOX, fakeFetch({ [PHOTON]: { status: 503, body: {} } })), /search_failed/);
    await assert.rejects(search('SW1A 1AA', BBOX, fakeFetch({ [POSTCODES]: { status: 500, body: {} } })), /search_failed/);
    await assert.rejects(search('SW1A 1AA', BBOX, fakeFetch({})), /search_failed/);
});

test('inBbox', () => {
    assert.equal(inBbox(-0.1, 51.5, BBOX), true);
    assert.equal(inBbox(-0.52, 51.28, BBOX), true);
    assert.equal(inBbox(-2.24, 53.48, BBOX), false);
    assert.equal(inBbox(0.35, 51.5, BBOX), false);
    assert.equal(inBbox(-0.1, 51.71, BBOX), false);
});
