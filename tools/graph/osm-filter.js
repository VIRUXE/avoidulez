// Which OpenStreetMap ways a private car may use, and how fast.

/** Road classes, fastest first. An edge stores the index into this list. */
export const ROAD_CLASSES = [
    'motorway', 'trunk', 'primary', 'secondary', 'tertiary', 'unclassified',
    'residential', 'living_street', 'service',
    'motorway_link', 'trunk_link', 'primary_link', 'secondary_link', 'tertiary_link',
];

// Typical speeds in kph where no limit is tagged. London's residential streets
// are mostly 20 mph, and nobody averages the limit, so these are modest.
const DEFAULT_KPH = {
    motorway: 97, trunk: 64, primary: 48, secondary: 40, tertiary: 32,
    unclassified: 32, residential: 24, living_street: 16, service: 16,
};
const LINK_PENALTY_KPH = 16;

const NO = new Set(['no', 'private']);
const EXCLUDED_SERVICE = new Set(['parking_aisle', 'driveway']);

export function isDrivable(tags) {
    const highway = tags.highway;
    if (!ROAD_CLASSES.includes(highway) || tags.area === 'yes') return false;
    if (highway === 'service' && EXCLUDED_SERVICE.has(tags.service)) return false;

    // The most specific access tag wins: motorcar, then motor_vehicle, vehicle, access.
    for (const key of ['motorcar', 'motor_vehicle', 'vehicle', 'access']) {
        if (tags[key] !== undefined) return !NO.has(tags[key]);
    }

    return true;
}

/** 1 = one-way in the drawn direction, -1 = one-way against it, 0 = two-way. */
export function oneway(tags) {
    switch (tags.oneway) {
        case 'yes': case '1': case 'true': return 1;
        case '-1': case 'reverse': return -1;
        case 'no': case '0': case 'false': return 0;
    }

    return tags.junction === 'roundabout' || tags.highway === 'motorway' || tags.highway === 'motorway_link' ? 1 : 0;
}

export function speedKph(tags) {
    const posted = /^(\d+(?:\.\d+)?)\s*(mph)?$/.exec((tags.maxspeed ?? '').trim());
    if (posted) {
        const kph = Number(posted[1]) * (posted[2] ? 1.609344 : 1);
        if (kph > 0) return Math.min(255, Math.round(kph));
    }

    const highway = tags.highway;
    if (highway.endsWith('_link')) return DEFAULT_KPH[highway.slice(0, -5)] - LINK_PENALTY_KPH;

    return DEFAULT_KPH[highway];
}
