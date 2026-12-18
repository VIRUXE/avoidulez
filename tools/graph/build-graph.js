// Turns OpenStreetMap ways into a routable graph: junctions become nodes,
// the stretch of road between two junctions becomes one edge per allowed
// direction, and bends are kept only as the edge's shape.

import { haversineM } from '../../resources/js/router/geo.js';
import { isDrivable, oneway, speedKph, ROAD_CLASSES } from './osm-filter.js';

/**
 * @param osm {{nodes: Map<number,{lng:number,lat:number}>,
 *              ways: {id:number,nodes:number[],tags:object}[],
 *              relations: {tags:object,members:{type:string,ref:number,role:string}[]}[]}}
 * @param meta copied into the result
 * @returns RawGraph, as described in resources/js/router/graph-format.js
 */
export function buildGraph({ nodes, ways, relations }, meta) {
    const roads = ways.filter((w) => isDrivable(w.tags) && w.nodes.length >= 2 && w.nodes.every((id) => nodes.has(id)));

    // A node is a junction if a road starts or ends there, or roads meet there.
    const uses = new Map();
    for (const way of roads) {
        way.nodes.forEach((id, i) => {
            const ends = i === 0 || i === way.nodes.length - 1;
            uses.set(id, (uses.get(id) ?? 0) + (ends ? 2 : 1));
        });
    }
    // A blocked node (a bollard, say) always ends a stretch of road, and the
    // stretches that meet there are not joined: each gets its own copy of it.
    const isBlocked = (id) => nodes.get(id).blocked === true;
    const isJunction = (id) => uses.get(id) > 1 || isBlocked(id);

    const graphNodes = [];
    const nodeIndex = new Map();
    const indexOf = (osmId) => {
        let index = isBlocked(osmId) ? undefined : nodeIndex.get(osmId);
        if (index === undefined) {
            index = graphNodes.length;
            nodeIndex.set(osmId, index);
            graphNodes.push({ lng: nodes.get(osmId).lng, lat: nodes.get(osmId).lat });
        }

        return index;
    };

    const edges = [];
    // For turn restrictions: which edges of a way arrive at, or leave, a node.
    const arriving = new Map();
    const leaving = new Map();
    const remember = (map, wayId, osmNode, edge) => {
        const key = `${wayId}:${osmNode}`;
        if (map.has(key)) map.get(key).push(edge);
        else map.set(key, [edge]);
    };

    for (const way of roads) {
        const direction = oneway(way.tags);
        const common = {
            speedKph: speedKph(way.tags),
            cls: ROAD_CLASSES.indexOf(way.tags.highway),
            name: way.tags.name ?? way.tags.ref ?? '',
        };

        let start = 0;
        let previousEnd;
        for (let i = 1; i < way.nodes.length; i++) {
            if (!isJunction(way.nodes[i]) && i !== way.nodes.length - 1) continue;

            const ids = way.nodes.slice(start, i + 1);
            const points = ids.map((id) => [nodes.get(id).lng, nodes.get(id).lat]);
            let lengthM = 0;
            for (let p = 1; p < points.length; p++) lengthM += haversineM(...points[p - 1], ...points[p]);

            const a = ids[0];
            const b = ids[ids.length - 1];
            const inner = points.slice(1, -1);
            // A blocked start was already numbered as the end of the stretch before it;
            // give this stretch its own copy so the two do not connect.
            const from = isBlocked(a) || previousEnd === undefined ? indexOf(a) : previousEnd;
            const to = indexOf(b);
            previousEnd = to;
            if (direction !== -1) {
                edges.push({ from, to, lengthM, ...common, geom: inner });
                remember(leaving, way.id, a, edges.length - 1);
                remember(arriving, way.id, b, edges.length - 1);
            }
            if (direction !== 1) {
                edges.push({ from: to, to: from, lengthM, ...common, geom: inner.slice().reverse() });
                remember(leaving, way.id, b, edges.length - 1);
                remember(arriving, way.id, a, edges.length - 1);
            }
            start = i;
        }
    }

    const restrictions = [];
    for (const relation of relations) {
        const tags = relation.tags ?? {};
        const kind = tags.restriction;
        if (tags.type !== 'restriction' || !/^(no|only)_/.test(kind ?? '')) continue;
        if ((tags.except ?? '').split(';').some((v) => ['motorcar', 'motor_vehicle'].includes(v.trim()))) continue;

        const from = relation.members.filter((m) => m.role === 'from' && m.type === 'way');
        const via = relation.members.filter((m) => m.role === 'via');
        const to = relation.members.filter((m) => m.role === 'to' && m.type === 'way');
        if (from.length !== 1 || to.length !== 1 || via.length !== 1 || via[0].type !== 'node') continue;

        // Only unambiguous cases: exactly one edge of each way touches the via node.
        const fromEdges = arriving.get(`${from[0].ref}:${via[0].ref}`) ?? [];
        const toEdges = leaving.get(`${to[0].ref}:${via[0].ref}`) ?? [];
        if (fromEdges.length !== 1 || toEdges.length !== 1) continue;

        restrictions.push({
            fromEdge: fromEdges[0],
            viaNode: nodeIndex.get(via[0].ref),
            toEdge: toEdges[0],
            only: kind.startsWith('only_'),
        });
    }

    return { nodes: graphNodes, edges, restrictions, meta };
}
