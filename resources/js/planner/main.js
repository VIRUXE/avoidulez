// The route planner page: wires the form, the map and the route-finding worker.

import { search, inBbox } from './geocode.js';
import { lastNews, statusLabel } from './describe.js';
import { streetViewUrl } from './gmaps.js';
import { createMap } from './map.js';
import { renderError, renderResult, errorMessage } from './results.js';
import { outcomeOf, refusalOf, sendStat } from './stats.js';

const root = document.getElementById('planner');
const form = document.getElementById('planner-form');
const statusBox = document.getElementById('planner-status');
const resultBox = document.getElementById('planner-result');
const planButton = document.getElementById('plan-route');
const dataDate = document.getElementById('planner-data-date');
const allowDisabled = document.getElementById('allow-disabled');

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const sentence = (text) => `${text[0].toUpperCase()}${text.slice(1)}.`;
const formatDate = (iso) => (iso
    ? new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })
    : 'date not known');

// Places this far beyond the road map are still accepted: the route joins London at the nearest way in.
const REACH_DEG = [0.45, 0.28];

const state = {
    bbox: [-0.52, 51.28, 0.34, 51.7],
    points: { from: null, to: null },   // {lng, lat} once a place is chosen
    lastFocused: 'from',
    ready: false,
    requestId: 0,
    asked: {},          // the places the current route was planned for
};

// ---------------------------------------------------------------- the map

const map = createMap(document.getElementById('map'), {
    onMapClick: (point) => {
        // Fill whichever box is empty, else the one last used.
        const which = !state.points.from ? 'from' : !state.points.to ? 'to' : state.lastFocused;
        setPoint(which, point, `Point on map (${point.lat.toFixed(5)}, ${point.lng.toFixed(5)})`);
    },
    onCameraClick: (camera, point) => {
        const updateUrl = root.dataset.updateUrlTemplate.replace('__ID__', encodeURIComponent(camera.id));
        const disabled = ['obscured', 'destroyed'].includes(camera.status);
        map.popup(point, `
            <p><strong>Camera ${escapeHtml(camera.id)}: ${escapeHtml(statusLabel(camera).toLowerCase())}</strong></p>
            <p>${disabled ? 'It may have been repaired since.' : 'We plan routes to avoid it.'}</p>
            <p>${escapeHtml(sentence(lastNews(camera, formatDate)))}</p>
            <p><a class="govuk-link" href="${escapeHtml(streetViewUrl(camera))}" target="_blank" rel="noopener noreferrer">See the street (opens Google)</a></p>
            <p><a class="govuk-link" href="${escapeHtml(updateUrl)}">Tell us it has changed</a></p>`);
    },
});

// ------------------------------------------------------------- the worker

const worker = new Worker(new URL('../router/worker.js', import.meta.url), { type: 'module' });

const statTarget = {
    url: root.dataset.statsUrl,
    token: document.querySelector('meta[name="csrf-token"]')?.content,
};
let loadStartedAt = 0;

function startWorker() {
    state.ready = false;
    loadStartedAt = performance.now();
    setPlanEnabled(false);
    statusBox.innerHTML = `
        <p class="govuk-body-s" id="planner-progress-text">Loading the road map…</p>
        <div class="app-progress" role="progressbar" aria-labelledby="planner-progress-text" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <div class="app-progress__bar"></div>
        </div>`;
    worker.postMessage({ type: 'init', manifestUrl: root.dataset.graphManifestUrl, camerasUrl: root.dataset.camerasUrl });
}

worker.onmessage = ({ data }) => {
    if (data.type === 'progress') {
        const percent = Math.round((data.loaded / data.total) * 100);
        const bar = statusBox.querySelector('.app-progress');
        if (bar) {
            bar.setAttribute('aria-valuenow', String(percent));
            bar.firstElementChild.style.width = `${percent}%`;
        }
    } else if (data.type === 'ready') {
        state.ready = true;
        sendStat('graph_loaded', { ...statTarget, ms: performance.now() - loadStartedAt });
        if (Array.isArray(data.meta?.bbox)) state.bbox = data.meta.bbox;
        statusBox.innerHTML = '';
        setPlanEnabled(true);
        map.setCameras(data.cameras);
        if (data.boundary) map.setBoundary(data.boundary);
        dataDate.innerHTML = `${data.cameras.length.toLocaleString('en-GB')} cameras on our list, last updated ${escapeHtml(formatDate(data.updatedAt))}. Seen one that is missing or has gone? <a class="govuk-link" href="${escapeHtml(root.dataset.reportUrl)}">Report it</a>.`;
    } else if (data.type === 'error') {
        statusBox.innerHTML = renderError(data.error);
    } else if (data.type === 'result' && data.id === state.requestId) {
        showResult(data.result);
    }
};

worker.onerror = () => {
    statusBox.innerHTML = renderError('graph_failed');
};

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-retry]')) startWorker();
});

function setPlanEnabled(enabled) {
    planButton.disabled = !enabled;
    planButton.setAttribute('aria-disabled', String(!enabled));
}

// -------------------------------------------------------- the two places

const fields = {};
for (const which of ['from', 'to']) {
    fields[which] = {
        input: document.getElementById(which),
        list: document.getElementById(`${which}-suggestions`),
        error: document.getElementById(`${which}-error`),
        group: document.querySelector(`[data-place="${which}"]`),
        timer: null,
        searchId: 0,
        results: [],
    };
    wireField(which);
}

/** The road map's box, widened to take in places just outside London. */
const reach = () => [state.bbox[0] - REACH_DEG[0], state.bbox[1] - REACH_DEG[1], state.bbox[2] + REACH_DEG[0], state.bbox[3] + REACH_DEG[1]];

function setFieldError(which, code) {
    const field = fields[which];
    field.error.hidden = !code;
    field.error.textContent = code ? errorMessage(code) : '';
    field.group.classList.toggle('govuk-form-group--error', Boolean(code));
    field.input.classList.toggle('govuk-input--error', Boolean(code));
}

/** Shows why a place was turned down, and counts the reason. */
function refusePlace(which, code) {
    setFieldError(which, code);
    const event = refusalOf(code);
    if (event) sendStat(event, statTarget);
}

function setPoint(which, point, label) {
    const field = fields[which];
    hideSuggestions(which);
    if (!inBbox(point.lng, point.lat, reach())) {
        state.points[which] = null;
        map.setMarker(which, null);
        refusePlace(which, 'outside_area');

        return false;
    }
    state.points[which] = { lng: point.lng, lat: point.lat };
    field.input.value = label;
    setFieldError(which, null);
    map.setMarker(which, point);

    return true;
}

function hideSuggestions(which) {
    const field = fields[which];
    field.list.hidden = true;
    field.list.innerHTML = '';
    field.input.setAttribute('aria-expanded', 'false');
}

function showSuggestions(which, results) {
    const field = fields[which];
    field.results = results;
    field.list.innerHTML = results.map((r, i) => `<li role="option" data-index="${i}">${escapeHtml(r.label)}</li>`).join('');
    // Results can arrive after the box has been left; do not open the list then.
    const open = results.length > 0 && document.activeElement === field.input;
    field.list.hidden = !open;
    field.input.setAttribute('aria-expanded', String(open));
}

function wireField(which) {
    const field = fields[which];

    field.input.addEventListener('focus', () => { state.lastFocused = which; });

    field.input.addEventListener('input', () => {
        // Typing again means the chosen place no longer stands.
        state.points[which] = null;
        map.setMarker(which, null);
        setFieldError(which, null);
        clearTimeout(field.timer);

        const text = field.input.value.trim();
        if (text.length < 3) {
            hideSuggestions(which);

            return;
        }
        field.timer = setTimeout(async () => {
            const id = ++field.searchId;
            try {
                const results = await search(text, reach());
                if (id === field.searchId) showSuggestions(which, results);
            } catch {
                // Place search is down: say so, and leave map-clicking available.
                if (id === field.searchId) {
                    hideSuggestions(which);
                    setFieldError(which, 'search_failed');
                }
            }
        }, 300);
    });

    // mousedown, not click, so it lands before the input loses focus.
    field.list.addEventListener('mousedown', (event) => {
        const item = event.target.closest('li');
        if (!item) return;
        event.preventDefault();
        const place = field.results[Number(item.dataset.index)];
        if (setPoint(which, place, place.label)) map.flyTo(place);
    });

    field.input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') hideSuggestions(which);
    });
    field.input.addEventListener('blur', () => setTimeout(() => hideSuggestions(which), 150));
}

document.getElementById('use-location').addEventListener('click', () => {
    if (!navigator.geolocation) {
        setFieldError('from', 'not_found');

        return;
    }
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            const point = { lng: coords.longitude, lat: coords.latitude };
            if (setPoint('from', point, 'My location')) map.flyTo(point);
        },
        () => {
            fields.from.error.hidden = false;
            fields.from.error.textContent = 'We could not get your location. Type a place or click the map.';
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
});

// ------------------------------------------------------- planning a route

/** Make sure a box has a place: use the chosen one, or look up what was typed. */
async function resolve(which) {
    if (state.points[which]) return true;

    const field = fields[which];
    const text = field.input.value.trim();
    if (text === '') {
        setFieldError(which, 'need_both');

        return false;
    }
    clearTimeout(field.timer);
    field.searchId++;
    try {
        const results = await search(text, reach());
        if (results.length === 0) {
            refusePlace(which, 'not_found');

            return false;
        }

        return setPoint(which, results[0], results[0].label);
    } catch {
        refusePlace(which, 'search_failed');

        return false;
    }
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!state.ready) return;

    resultBox.innerHTML = '';
    const haveFrom = await resolve('from');
    const haveTo = await resolve('to');
    if (!haveFrom || !haveTo) {
        (haveFrom ? fields.to : fields.from).input.focus();

        return;
    }

    resultBox.innerHTML = '<p class="govuk-body">Working out the route…</p>';
    state.requestId++;
    state.asked = { from: state.points.from, to: state.points.to };
    worker.postMessage({
        type: 'route', id: state.requestId,
        from: state.points.from, to: state.points.to, avoidDisabled: !allowDisabled.checked,
    });
});

function showResult(result) {
    sendStat(outcomeOf(result), statTarget);
    if (!result.ok) {
        resultBox.innerHTML = renderError(result.error);
        map.setRoute(null);

        return;
    }
    resultBox.innerHTML = renderResult(result, { formatDate, aboutUrl: root.dataset.aboutUrl, places: state.asked });
    map.setRoute(result, state.asked);
    resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// Changing the tick box re-plans a route that is already showing.
allowDisabled.addEventListener('change', () => {
    if (state.ready && state.points.from && state.points.to && resultBox.innerHTML !== '') form.requestSubmit();
});

if (typeof Worker === 'undefined') {
    statusBox.innerHTML = renderError('graph_failed');
} else {
    startWorker();
}
