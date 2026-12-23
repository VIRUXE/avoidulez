// Builds the HTML for a planned route and for errors. Pure functions: text in,
// markup out, so the wording can be tested without a browser.

import { lastNews, statusLabel } from './describe.js';
import { googleMapsUrl } from './gmaps.js';

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
// Off for now: a link can carry only 9 waypoints, too few to hold Google to our route.
// The link builder and its tests are kept so this can be switched back on.
export const GOOGLE_MAPS_LINK = false;

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

export function formatMiles(metres) {
    return `${Math.max(0.1, metres / 1609.344).toFixed(1)} miles`;
}

export function formatMinutes(seconds) {
    const minutes = Math.max(1, Math.round(seconds / 60));
    if (minutes < 60) return `${minutes} min`;

    return `${Math.floor(minutes / 60)} hr ${minutes % 60} min`;
}

function cameraLine(camera, formatDate) {
    return `Camera ${escapeHtml(camera.id)}: ${escapeHtml(statusLabel(camera))}, ${escapeHtml(lastNews(camera, formatDate))}`;
}

function comparison(result) {
    const extraMinutes = Math.round((result.durationS - result.direct.durationS) / 60);
    const cameras = plural(result.direct.cameraCount, 'camera', 'cameras');
    if (result.direct.cameraCount === 0 && extraMinutes < 1) return '';
    if (extraMinutes < 1) return `<p class="govuk-body">The direct route passes ${cameras} and takes about the same time.</p>`;

    return `<p class="govuk-body">${extraMinutes} min longer than the direct route, which passes ${cameras}.</p>`;
}

function roadName(place) {
    return place.name ? `<strong>${escapeHtml(place.name)}</strong>` : 'an unnamed road';
}

/** Where a route from or to a place outside Greater London joins or leaves it. */
function outsideNotes(result) {
    const notes = [];
    if (result.entry) {
        notes.push(`You are starting outside Greater London. Make your own way to ${roadName(result.entry)} and join the route where it is marked E on the map. The route starts there.`);
    }
    if (result.exit) {
        notes.push(`You are going outside Greater London. The route ends where ${roadName(result.exit)} leaves it, marked E on the map. The rest of the way is yours to plan.`);
    }

    return notes.map((text) => `<div class="govuk-inset-text">${text}</div>`).join('');
}

/**
 * @param result a successful route from the router
 * @param formatDate turns an ISO date (or null) into words
 * @param places the places that were asked for, {from, to}, for the Google Maps link
 */
export function renderResult(result, { formatDate, aboutUrl = null, places = {} }) {
    const passed = result.camerasPassed;
    const disabled = result.disabledPassed;
    const parts = [];

    const heading = passed.length
        ? `This route passes ${plural(passed.length, 'known camera', 'known cameras')}`
        : 'No known cameras on this route';
    parts.push(`
        <div class="app-result-panel${passed.length ? ' app-result-panel--warning' : ''}">
            <h2 class="govuk-heading-m">${heading}</h2>
            <p class="govuk-body">${formatMiles(result.distanceM)} · about ${formatMinutes(result.durationS)}</p>
            ${comparison(result)}
        </div>`);

    parts.push(outsideNotes(result));

    if (passed.length) {
        parts.push(`
            <p class="govuk-body">We could not find a reasonable route that avoids every camera. This one passes:</p>
            <ul class="govuk-list govuk-list--bullet">${passed.map((c) => `<li>${cameraLine(c, formatDate)}</li>`).join('')}</ul>`);
    }

    if (result.startOnCamera) {
        parts.push('<div class="govuk-inset-text">Your starting place is next to a known camera.</div>');
    }
    if (result.endOnCamera) {
        parts.push('<div class="govuk-inset-text">The place you are going to is next to a known camera.</div>');
    }

    if (disabled.length) {
        const one = disabled.length === 1;
        parts.push(`
            <div class="govuk-warning-text">
                <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
                <strong class="govuk-warning-text__text">
                    <span class="govuk-visually-hidden">Warning</span>
                    Take care: this route passes ${plural(disabled.length, 'camera', 'cameras')} last reported broken or covered. ${one ? 'It' : 'They'} may have been repaired since.
                </strong>
            </div>
            <ul class="govuk-list govuk-list--bullet">${disabled.map((c) => `<li>${cameraLine(c, formatDate)}</li>`).join('')}</ul>`);
    }

    const more = aboutUrl ? ` <a class="govuk-link" href="${escapeHtml(aboutUrl)}">More about this</a>` : '';
    parts.push(`<p class="govuk-body-s">The charge is still owed. By law, a vehicle that does not meet the ULEZ standard and has no exemption owes the charge for every day it drives in the zone. TfL can only send a penalty when a camera reads the number plate, and there may be cameras we do not know about, including mobile ones.${more}</p>`);

    if (GOOGLE_MAPS_LINK) {
        parts.push(`
        <p class="govuk-body">
            <a class="govuk-link" href="${escapeHtml(googleMapsUrl(result, places))}" target="_blank" rel="noopener">Open in Google Maps (opens in new tab)</a>
        </p>
        <div class="govuk-warning-text">
            <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
            <strong class="govuk-warning-text__text">
                <span class="govuk-visually-hidden">Warning</span>
                Google may change the route between points, and can send you past a camera. Check its route against the map here before you set off.
            </strong>
        </div>`);
    }

    parts.push(`
        <details class="govuk-details">
            <summary class="govuk-details__summary"><span class="govuk-details__summary-text">Show the directions, road by road</span></summary>
            <div class="govuk-details__text app-steps">
                <ol class="govuk-list govuk-list--number">
                    ${result.steps.map((s) => `<li>${escapeHtml(s.name)}, ${formatMiles(s.distanceM)}</li>`).join('')}
                </ol>
            </div>
        </details>`);

    return parts.join('');
}

const ERRORS = {
    need_both: 'Enter where you are starting from and where you are going.',
    not_found: 'We could not find that place. Check the spelling, try a postcode, or press the spot on the map.',
    outside_area: 'That place is too far from London. Choose somewhere within about 20 miles of Greater London.',
    too_far_outside: 'That place is too far outside Greater London for us to find a road in. Choose somewhere closer, or press a spot on the map.',
    from_too_far: 'Your starting place is not near a road we know. Choose somewhere closer to a road.',
    to_too_far: 'The place you are going to is not near a road we know. Choose somewhere closer to a road.',
    no_route: 'We could not find a way to drive between these two places. Try a different start or finish nearby.',
    search_failed: 'Place search is not working at the moment. You can still press a box, then press the spot on the map.',
    graph_failed: 'The road map did not load. Check you are connected to the internet, then try again.',
    cameras_failed: 'The camera list did not load. Check you are connected to the internet, then try again.',
};
const RETRY = new Set(['graph_failed', 'cameras_failed']);

export function errorMessage(code) {
    return ERRORS[code] ?? 'Something went wrong. Reload the page and try again.';
}

export function renderError(code) {
    const retry = RETRY.has(code)
        ? '<button type="button" class="govuk-button govuk-button--secondary" data-retry>Try again</button>'
        : '';

    return `
        <div class="govuk-error-summary" data-module="govuk-error-summary">
            <div role="alert">
                <h2 class="govuk-error-summary__title">There is a problem</h2>
                <div class="govuk-error-summary__body">
                    <ul class="govuk-list govuk-error-summary__list"><li>${escapeHtml(errorMessage(code))}</li></ul>
                    ${retry}
                </div>
            </div>
        </div>`;
}
