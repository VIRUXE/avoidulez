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

const waypointsOf = (route, places) => new URL(googleMapsUrl(route, places)).searchParams.get('waypoints').split('|').map((w) => w.split(',').map(Number));

test('waypoints go beside cameras the route only just misses', () => {
    const route = longRoute(101);
    // A camera 60 m north of the point at index 30, another near index 70.
    route.camerasNear = [
        { id: 1, lng: route.geometry[30][0], lat: 51.5 + 0.0005 },
        { id: 2, lng: route.geometry[70][0], lat: 51.5 + 0.0005 },
    ];
    const waypoints = waypointsOf(route);

    assert.equal(waypoints.length, 9);
    for (const camera of route.camerasNear) {
        assert.ok(waypoints.some(([lat, lng]) => haversineM(lng, lat, camera.lng, 51.5) < 5), `a waypoint beside camera ${camera.id}`);
    }
});

test('more near cameras than waypoints are spread along the route', () => {
    const route = longRoute(101);
    route.camerasNear = Array.from({ length: 30 }, (_, i) => ({ id: i, lng: route.geometry[3 + i * 3][0], lat: 51.5005 }));
    const waypoints = waypointsOf(route);

    assert.equal(waypoints.length, 9);
    const lngs = waypoints.map(([, lng]) => lng);
    assert.ok(lngs[8] - lngs[0] > 0.05, 'not all bunched at one end');
});

test('a route that joins London at an entry point starts at the real place and passes through the entry', () => {
    const route = { ...longRoute(11), entry: { name: 'Godstone Road' } };
    const from = { lng: -0.25, lat: 51.45 };
    const url = new URL(googleMapsUrl(route, { from, to: { lng: 0, lat: 51.5 } }));
    const waypoints = url.searchParams.get('waypoints').split('|');

    assert.equal(url.searchParams.get('origin'), '51.45000,-0.25000');
    assert.equal(waypoints[0], '51.50000,-0.20000', 'the entry point is the first waypoint');
    assert.equal(url.searchParams.get('destination'), '51.50000,-0.19000', 'no exit, so the route end');
    assert.equal(waypoints.length, 9);
});

test('a route that leaves London ends at the real place, via the exit', () => {
    const route = { ...longRoute(11), exit: { name: 'Kitts End Road' } };
    const to = { lng: 0.3, lat: 51.6 };
    const url = new URL(googleMapsUrl(route, { from: { lng: 0, lat: 51 }, to }));
    const waypoints = url.searchParams.get('waypoints').split('|');

    assert.equal(url.searchParams.get('destination'), '51.60000,0.30000');
    assert.equal(waypoints.at(-1), '51.50000,-0.19000');
});
