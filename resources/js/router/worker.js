// Runs the route-finder off the main thread so the page stays responsive
// while the road graph downloads and while a route is being worked out.
//
// Messages in:
//   { type: 'init', manifestUrl, camerasUrl }
//   { type: 'route', id, from: {lng,lat}, to: {lng,lat}, avoidDisabled }
// Messages out:
//   { type: 'progress', loaded, total }
//   { type: 'ready', meta, cameras, updatedAt, boundary }
//   { type: 'error', error: 'graph_failed' | 'cameras_failed' }
//   { type: 'result', id, result }

import { decodeGraph } from './graph-format.js';
import { createRouter } from './router.js';

let router = null;

async function downloadGraph(manifestUrl) {
    const manifestResponse = await fetch(manifestUrl, { cache: 'no-cache' });
    if (!manifestResponse.ok) throw new Error('manifest');
    const manifest = await manifestResponse.json();

    // The graph file's name carries a hash of its contents, so it can be cached for good.
    const response = await fetch(new URL(manifest.file, manifestUrl));
    if (!response.ok || !response.body) throw new Error('graph');

    const total = manifest.bytes;
    const bytes = new Uint8Array(total);
    const reader = response.body.getReader();
    let loaded = 0;
    let lastReport = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        if (loaded + value.length > total) throw new Error('graph larger than its manifest says');
        bytes.set(value, loaded);
        loaded += value.length;
        if (loaded - lastReport > total / 50) {
            lastReport = loaded;
            postMessage({ type: 'progress', loaded, total });
        }
    }
    if (loaded !== total) throw new Error('graph incomplete');

    return { graph: decodeGraph(bytes.buffer), manifest };
}

/** The boundary and the roads across it. Optional: without it the planner only routes inside the graph. */
async function downloadZone(manifestUrl, manifest) {
    if (!manifest.zone) return null;
    try {
        const response = await fetch(new URL(manifest.zone, manifestUrl), { cache: 'no-cache' });
        if (!response.ok) return null;
        const zone = await response.json();

        // Junction numbers only mean something for the graph they were made from.
        return zone.graph === manifest.file ? zone : null;
    } catch {
        return null;
    }
}

async function init({ manifestUrl, camerasUrl }) {
    router = null;

    let graph;
    let manifest;
    try {
        ({ graph, manifest } = await downloadGraph(manifestUrl));
    } catch {
        postMessage({ type: 'error', error: 'graph_failed' });

        return;
    }

    let data;
    try {
        const response = await fetch(camerasUrl, { cache: 'no-cache' });
        if (!response.ok) throw new Error('cameras');
        data = await response.json();
    } catch {
        postMessage({ type: 'error', error: 'cameras_failed' });

        return;
    }

    const zone = await downloadZone(manifestUrl, manifest);
    router = createRouter(graph, data.cameras, zone);
    postMessage({ type: 'ready', meta: graph.meta, cameras: data.cameras, updatedAt: data.updated_at, boundary: zone?.boundary ?? null });
}

onmessage = ({ data }) => {
    if (data.type === 'init') {
        init(data);
    } else if (data.type === 'route') {
        const result = router
            ? router.route(data.from, data.to, { avoidDisabled: data.avoidDisabled })
            : { ok: false, error: 'graph_failed' };
        postMessage({ type: 'result', id: data.id, result });
    }
};
