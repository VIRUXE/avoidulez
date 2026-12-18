import test from 'node:test';
import assert from 'node:assert/strict';
import { blocksCars, isDrivable, speedKph, oneway, ROAD_CLASSES } from '../../tools/graph/osm-filter.js';

test('ordinary roads are drivable', () => {
    for (const highway of ['motorway', 'trunk', 'primary', 'secondary', 'tertiary', 'unclassified', 'residential', 'living_street', 'motorway_link', 'primary_link', 'service']) {
        assert.equal(isDrivable({ highway }), true, highway);
    }
});

test('paths, construction and non-roads are not', () => {
    for (const highway of ['footway', 'cycleway', 'path', 'pedestrian', 'steps', 'track', 'bridleway', 'construction', 'proposed', 'bus_guideway']) {
        assert.equal(isDrivable({ highway }), false, highway);
    }
    assert.equal(isDrivable({}), false);
    assert.equal(isDrivable({ building: 'yes' }), false);
    assert.equal(isDrivable({ highway: 'residential', area: 'yes' }), false);
});

test('private and no-motor-vehicle roads are excluded', () => {
    assert.equal(isDrivable({ highway: 'residential', access: 'private' }), false);
    assert.equal(isDrivable({ highway: 'residential', access: 'no' }), false);
    assert.equal(isDrivable({ highway: 'residential', motor_vehicle: 'no' }), false);
    assert.equal(isDrivable({ highway: 'residential', motorcar: 'no' }), false);
    assert.equal(isDrivable({ highway: 'residential', vehicle: 'no' }), false);
    // A general "no" that cars are exempt from is fine.
    assert.equal(isDrivable({ highway: 'residential', access: 'no', motor_vehicle: 'yes' }), true);
    assert.equal(isDrivable({ highway: 'residential', access: 'permissive' }), true);
});

test('service roads count, except car park aisles and driveways', () => {
    assert.equal(isDrivable({ highway: 'service' }), true);
    assert.equal(isDrivable({ highway: 'service', service: 'alley' }), true);
    assert.equal(isDrivable({ highway: 'service', service: 'parking_aisle' }), false);
    assert.equal(isDrivable({ highway: 'service', service: 'driveway' }), false);
});

test('one-way direction', () => {
    assert.equal(oneway({ highway: 'residential' }), 0);
    assert.equal(oneway({ highway: 'residential', oneway: 'yes' }), 1);
    assert.equal(oneway({ highway: 'residential', oneway: '1' }), 1);
    assert.equal(oneway({ highway: 'residential', oneway: 'true' }), 1);
    assert.equal(oneway({ highway: 'residential', oneway: '-1' }), -1);
    assert.equal(oneway({ highway: 'residential', oneway: 'reverse' }), -1);
    assert.equal(oneway({ highway: 'primary', junction: 'roundabout' }), 1);
    assert.equal(oneway({ highway: 'motorway' }), 1);
    assert.equal(oneway({ highway: 'motorway', oneway: 'no' }), 0);
    assert.equal(oneway({ highway: 'primary', junction: 'roundabout', oneway: 'no' }), 0);
});

test('default speeds by road class', () => {
    const want = { motorway: 97, trunk: 64, primary: 48, secondary: 40, tertiary: 32, unclassified: 32, residential: 24, living_street: 16, service: 16, motorway_link: 81, trunk_link: 48, primary_link: 32 };
    for (const [highway, kph] of Object.entries(want)) {
        assert.equal(speedKph({ highway }), kph, highway);
    }
});

test('a posted limit overrides the default', () => {
    assert.equal(speedKph({ highway: 'residential', maxspeed: '20 mph' }), 32);
    assert.equal(speedKph({ highway: 'residential', maxspeed: '30mph' }), 48);
    assert.equal(speedKph({ highway: 'primary', maxspeed: '50' }), 50);
    assert.equal(speedKph({ highway: 'primary', maxspeed: 'national' }), 48);
    assert.equal(speedKph({ highway: 'primary', maxspeed: 'signals' }), 48);
    assert.equal(speedKph({ highway: 'primary', maxspeed: '0' }), 48);
});

test('speeds fit in a byte and classes are indexed', () => {
    assert.equal(speedKph({ highway: 'motorway', maxspeed: '400' }), 255);
    assert.equal(ROAD_CLASSES[0], 'motorway');
    assert.ok(ROAD_CLASSES.includes('service'));
    assert.ok(ROAD_CLASSES.includes('primary_link'));
});

test('barriers a car cannot pass block the road', () => {
    for (const barrier of ['bollard', 'block', 'planter', 'cycle_barrier', 'chain', 'jersey_barrier', 'bus_trap', 'sump_buster']) {
        assert.equal(blocksCars({ barrier }), true, barrier);
    }
});

test('barriers that normally open for cars do not block', () => {
    for (const barrier of ['gate', 'lift_gate', 'cattle_grid', 'toll_booth', 'border_control', 'height_restrictor', 'entrance', 'kerb']) {
        assert.equal(blocksCars({ barrier }), false, barrier);
    }
    assert.equal(blocksCars({ barrier: 'bollard', bollard: 'rising' }), false);
    assert.equal(blocksCars({}), false);
    assert.equal(blocksCars({ highway: 'traffic_signals' }), false);
});

test('access tags on a barrier decide, most specific first', () => {
    assert.equal(blocksCars({ barrier: 'gate', access: 'private' }), true);
    assert.equal(blocksCars({ barrier: 'gate', access: 'no' }), true);
    assert.equal(blocksCars({ barrier: 'gate', motor_vehicle: 'no' }), true);
    assert.equal(blocksCars({ barrier: 'bollard', motor_vehicle: 'yes' }), false);
    assert.equal(blocksCars({ barrier: 'gate', access: 'no', motor_vehicle: 'yes' }), false);
    assert.equal(blocksCars({ barrier: 'bollard', access: 'permissive' }), false);
});

test('roads open only to permit holders, deliveries and the like are not drivable', () => {
    for (const access of ['permit', 'delivery', 'agricultural', 'forestry', 'military', 'emergency', 'customers']) {
        assert.equal(isDrivable({ highway: 'service', access }), access === 'customers', access);
    }
});
