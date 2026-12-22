// Anonymous counters: what kind of result a plan gave, why a plan or
// a place failed, and how long the road map took to load. No places, routes or identifiers are sent.

// Why a plan failed, by the router's error code.
const FAILURES = {
    from_too_far: 'fail_from_too_far',
    to_too_far: 'fail_to_too_far',
    too_far_outside: 'fail_too_far_outside',
    no_route: 'fail_no_route',
};

// Why a place was turned down before a route could be planned.
const REFUSALS = {
    not_found: 'place_not_found',
    outside_area: 'place_outside_area',
    search_failed: 'place_search_failed',
};

/** The counter a finished plan belongs to. A failure with no known reason is "route_none". */
export function outcomeOf(result) {
    if (!result.ok) return FAILURES[result.error] ?? 'route_none';
    if (result.camerasPassed.length) return 'route_cameras';

    return result.disabledPassed.length ? 'route_caution' : 'route_clear';
}

/** The counter for a place that was turned down, or null if that is not counted. */
export function refusalOf(code) {
    return REFUSALS[code] ?? null;
}

/** Reports one event. Never throws: counting must not get in the way of planning. */
export async function sendStat(event, { url, token, ms = null, fetchFn = globalThis.fetch }) {
    if (!url) return;
    const body = ms === null ? { event } : { event, ms: Math.round(ms) };
    try {
        await fetchFn(url, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' },
            body: JSON.stringify(body),
        });
    } catch {
        // Offline or blocked: the visitor loses nothing.
    }
}
