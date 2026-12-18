// Turns what someone typed into places on the map.
// Postcodes go to postcodes.io; everything else to Photon (OpenStreetMap search).

const POSTCODES_URL = 'https://api.postcodes.io/postcodes/';
const PHOTON_URL = 'https://photon.komoot.io/api/';
const POSTCODE = /^[A-Z]{1,2}\d[A-Z\d]?\d[A-Z]{2}$/;

export function inBbox(lng, lat, bbox) {
    return lng >= bbox[0] && lng <= bbox[2] && lat >= bbox[1] && lat <= bbox[3];
}

/**
 * @param {string} query what was typed
 * @param {number[]} bbox [minLng, minLat, maxLng, maxLat] to search within
 * @returns {Promise<{label:string,lng:number,lat:number}[]>}
 * @throws Error('search_failed') when the service cannot be reached or fails
 */
export async function search(query, bbox, fetchFn = fetch) {
    const text = query.trim();
    if (text === '') return [];

    const compact = text.replace(/\s+/g, '').toUpperCase();
    const asPostcode = POSTCODE.test(compact);
    const url = asPostcode
        ? POSTCODES_URL + encodeURIComponent(compact)
        : `${PHOTON_URL}?${new URLSearchParams({ q: text, limit: '5', bbox: bbox.join(','), lang: 'en' })}`;

    let response;
    try {
        response = await fetchFn(url);
    } catch {
        throw new Error('search_failed');
    }
    if (asPostcode && response.status === 404) return [];
    if (!response.ok) throw new Error('search_failed');

    let body;
    try {
        body = await response.json();
    } catch {
        throw new Error('search_failed');
    }

    if (asPostcode) {
        const r = body.result;

        return r && r.longitude != null && r.latitude != null ? [{ label: r.postcode, lng: r.longitude, lat: r.latitude }] : [];
    }

    return (body.features ?? []).map((feature) => {
        const p = feature.properties ?? {};
        const street = p.street ? [p.housenumber, p.street].filter(Boolean).join(' ') : null;
        // Name first, then street, area and town, without repeating a part.
        const parts = [];
        for (const part of [p.name, street, p.district, p.city, p.postcode]) {
            if (part && !parts.includes(part)) parts.push(part);
        }

        return { label: parts.join(', '), lng: feature.geometry.coordinates[0], lat: feature.geometry.coordinates[1] };
    }).filter((place) => place.label !== '');
}
