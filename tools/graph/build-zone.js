// Works out the Greater London boundary and the roads in and out of it, from a
// graph that is already built. No need to rebuild the graph itself.
//
//   node tools/graph/build-zone.js data/osm/greater-london.poly public/graph
//
// Writes <graph folder>/zone.json and adds "zone" to manifest.json.

import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { decodeGraph } from '../../resources/js/router/graph-format.js';
import { buildZone, parsePoly } from './boundary.js';

/** Write zone.json beside a graph and point the manifest at it. */
export function writeZone(polyPath, graphDir) {
    const manifestPath = join(graphDir, 'manifest.json');
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const bytes = readFileSync(join(graphDir, manifest.file));
    const graph = decodeGraph(bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength));

    const zone = buildZone(graph, parsePoly(readFileSync(polyPath, 'utf8')), manifest.file);
    writeFileSync(join(graphDir, 'zone.json'), JSON.stringify(zone));
    writeFileSync(manifestPath, JSON.stringify({ ...manifest, zone: 'zone.json' }, null, 2));

    return zone;
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) {
    const [poly, dir] = process.argv.slice(2);
    if (!poly || !dir) {
        console.error('Usage: node tools/graph/build-zone.js <file.poly> <graph folder>');
        process.exit(1);
    }
    const zone = writeZone(poly, dir);
    const count = (key) => zone.entries.filter((e) => e[key]).length;
    console.log(`${zone.boundary.length} boundary points, ${zone.entries.length} entry points (${count('in')} in, ${count('out')} out)`);
}
