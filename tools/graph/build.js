// Builds the road graph the route planner downloads.
//
//   node tools/graph/build.js data/osm/greater-london-latest.osm.pbf public/graph data/osm/greater-london.poly
//
// The .poly file is optional but without it the planner cannot route to or from places outside London.
//
// Writes <out>/london-<hash>.bin and <out>/manifest.json. Old .bin files in
// the output folder are removed, so the folder always holds one graph.

import { createHash } from 'node:crypto';
import { mkdirSync, readdirSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { gzipSync } from 'node:zlib';
import { createOSMStream } from 'osm-pbf-parser-node';
import { encodeGraph } from '../../resources/js/router/graph-format.js';
import { buildGraph } from './build-graph.js';
import { writeZone } from './build-zone.js';
import { keepMainNetwork } from './main-network.js';
import { blocksCars, isDrivable } from './osm-filter.js';

const [input, outDir, polyFile] = process.argv.slice(2);
if (!input || !outDir) {
    console.error('Usage: node tools/graph/build.js <file.osm.pbf> <output folder> [file.poly]');
    process.exit(1);
}

const started = Date.now();
const log = (message) => console.log(`[${((Date.now() - started) / 1000).toFixed(1)}s] ${message}`);

// Pass 1: roads and turn restrictions, and which nodes the roads need.
const ways = [];
const relations = [];
const needed = new Set();
let osmDate = null;

for await (const item of createOSMStream(input)) {
    if (item.type === 'way') {
        const tags = item.tags ?? {};
        if (!isDrivable(tags)) continue;
        ways.push({ id: item.id, nodes: item.refs, tags });
        for (const ref of item.refs) needed.add(ref);
    } else if (item.type === 'relation') {
        if (item.tags?.type === 'restriction') relations.push({ tags: item.tags, members: item.members });
    } else if (item.type === undefined && item.osmosis_replication_timestamp) {
        osmDate = new Date(item.osmosis_replication_timestamp * 1000).toISOString();
    }
}
log(`${ways.length} roads, ${relations.length} turn restrictions, ${needed.size} nodes needed`);

// Pass 2: positions of those nodes.
const nodes = new Map();
let blocked = 0;
let minLng = Infinity;
let minLat = Infinity;
let maxLng = -Infinity;
let maxLat = -Infinity;

for await (const item of createOSMStream(input)) {
    if (item.type === 'way') break; // nodes come first in the file
    if (item.type !== 'node' || !needed.has(item.id)) continue;
    const node = { lng: item.lon, lat: item.lat };
    if (item.tags && blocksCars(item.tags)) {
        node.blocked = true;
        blocked++;
    }
    nodes.set(item.id, node);
    if (item.lon < minLng) minLng = item.lon;
    if (item.lon > maxLng) maxLng = item.lon;
    if (item.lat < minLat) minLat = item.lat;
    if (item.lat > maxLat) maxLat = item.lat;
}
log(`${nodes.size} node positions read, ${blocked} of them barriers cars cannot pass`);

const round = (v, up) => (up ? Math.ceil(v * 1000) : Math.floor(v * 1000)) / 1000;
const meta = {
    version: 1,
    builtAt: new Date().toISOString(),
    osmDate: osmDate ?? statSync(input).mtime.toISOString(),
    bbox: [round(minLng, false), round(minLat, false), round(maxLng, true), round(maxLat, true)],
};

const whole = buildGraph({ nodes, ways, relations }, meta);
log(`graph: ${whole.nodes.length} junctions, ${whole.edges.length} directed edges, ${whole.restrictions.length} restrictions kept`);

// Drop roads that cannot be driven both to and from the rest of London.
const raw = keepMainNetwork(whole);
log(`main network: ${raw.nodes.length} junctions, ${raw.edges.length} directed edges (${whole.edges.length - raw.edges.length} cut-off edges dropped)`);

const bytes = encodeGraph(raw);
const file = `london-${createHash('sha1').update(bytes).digest('hex').slice(0, 10)}.bin`;

mkdirSync(outDir, { recursive: true });
for (const old of readdirSync(outDir)) {
    if (/^london-[0-9a-f]+\.bin$/.test(old) && old !== file) unlinkSync(join(outDir, old));
}
writeFileSync(join(outDir, file), bytes);
writeFileSync(join(outDir, 'manifest.json'), JSON.stringify({
    version: 1, file, bytes: bytes.length, builtAt: meta.builtAt, osmDate: meta.osmDate, bbox: meta.bbox,
    nodes: raw.nodes.length, edges: raw.edges.length,
}, null, 2));

const mb = (n) => `${(n / 1048576).toFixed(1)} MB`;
log(`wrote ${file}: ${mb(bytes.length)} raw, ${mb(gzipSync(bytes).length)} gzipped`);

if (polyFile) {
    const zone = writeZone(polyFile, outDir);
    log(`zone: ${zone.boundary.length} boundary points, ${zone.entries.length} entry points`);
} else {
    log('no .poly file given: places outside London will not be routable');
}
