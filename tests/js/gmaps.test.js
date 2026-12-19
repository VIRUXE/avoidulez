import test from 'node:test';
import assert from 'node:assert/strict';
import { googleMapsUrl, streetViewUrl } from '../../resources/js/planner/gmaps.js';
import { haversineM } from '../../resources/js/router/geo.js';

/** A straight west-to-east route with a point every ~70 m. */
function longRoute(points) {
    return { geometry: Array.from({ length: points }, (_, i) => [-0.2 + i * 0.001, 51.5]) };
}

test('a two-point route has an origin and destination and no waypoints', () => {
    const url = new URL(googleMapsUrl({ geometry: [[-0.1276123, 51.5072456], [-0.0993, 51.3727]] }));

    assert.equal(url.origin + url.pathname, 'https://www.google.com/maps/dir/');
    assert.equal(url.searchParams.get('api'), '1');
    assert.equal(url.searchParams.get('travelmode'), 'driving');
    assert.equal(url.searchParams.get('origin'), '51.50725,-0.12761');
    assert.equal(url.searchParams.get('destination'), '51.37270,-0.09930');
    assert.equal(url.searchParams.has('waypoints'), false);
});

test('a long route carries nine waypoints spread evenly along it', () => {
    const route = longRoute(101);
    const url = new URL(googleMapsUrl(route));
    const waypoints = url.searchParams.get('waypoints').split('|').map((w) => w.split(',').map(Number));

    assert.equal(waypoints.length, 9);
    // Evenly spaced: each a tenth of the way further along.
    const total = haversineM(...route.geometry[0], ...route.geometry.at(-1));
    waypoints.forEach(([lat, lng], i) => {
        const along = haversineM(route.geometry[0][0], route.geometry[0][1], lng, lat);
        assert.ok(Math.abs(along - (total * (i + 1)) / 10) < total * 0.02, `waypoint ${i} at ${along}`);
        assert.equal(lat, 51.5);
    });
});

test('a short route with few points uses the points it has', () => {
    const url = new URL(googleMapsUrl(longRoute(4)));

    assert.equal(url.searchParams.get('waypoints').split('|').length, 2);
});

test('waypoints follow the bends of the route, not the straight line', () => {
    // An L-shaped route: east, then north.
    const geometry = [];
    for (let i = 0; i <= 50; i++) geometry.push([-0.2 + i * 0.001, 51.5]);
    for (let i = 1; i <= 50; i++) geometry.push([-0.15, 51.5 + i * 0.0006]);
    const waypoints = new URL(googleMapsUrl({ geometry })).searchParams.get('waypoints').split('|').map((w) => w.split(',').map(Number));

    for (const [lat, lng] of waypoints) {
        assert.ok(Math.abs(lat - 51.5) < 1e-4 || Math.abs(lng + 0.15) < 1e-4, `${lat},${lng} is on the route`);
    }
});

test('a Street View link opens Google Maps in Street View at the point', () => {
    const url = new URL(streetViewUrl({ lat: 51.501234, lng: -0.125 }));

    assert.equal(url.origin + url.pathname, 'https://www.google.com/maps/@');
    assert.equal(url.searchParams.get('api'), '1');
    assert.equal(url.searchParams.get('map_action'), 'pano');
    assert.equal(url.searchParams.get('viewpoint'), '51.501234,-0.125');
});
