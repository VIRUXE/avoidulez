// Anonymous counters: what kind of result a plan gave, and how long the road
// map took to load. No places, routes or identifiers are sent.

/** The counter a finished plan belongs to. */
export function outcomeOf(result) {
    if (!result.ok) return 'route_none';
    if (result.camerasPassed.length) return 'route_cameras';

    return result.disabledPassed.length ? 'route_caution' : 'route_clear';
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
