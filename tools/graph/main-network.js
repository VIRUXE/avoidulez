// Keeps only the main road network: the largest set of junctions where every
// one can be driven to from every other. OpenStreetMap is full of car-park
// aisles, gated yards and one-way stubs joined to nothing; a start or end
// point snapped onto one of those would have no route.

/** Number each node with its strongly connected component (Tarjan, without recursion). */
function components(nodeCount, edges) {
    // Outgoing edges per node, as a compact adjacency list.
    const offset = new Int32Array(nodeCount + 1);
    for (const e of edges) offset[e.from + 1]++;
    for (let i = 0; i < nodeCount; i++) offset[i + 1] += offset[i];
    const targets = new Int32Array(edges.length);
    const fill = offset.slice(0, nodeCount);
    for (const e of edges) targets[fill[e.from]++] = e.to;

    const order = new Int32Array(nodeCount).fill(-1);
    const low = new Int32Array(nodeCount);
    const component = new Int32Array(nodeCount).fill(-1);
    const onStack = new Uint8Array(nodeCount);
    const cursor = new Int32Array(nodeCount);
    const stack = [];
    const sizes = [];
    let counter = 0;

    for (let start = 0; start < nodeCount; start++) {
        if (order[start] !== -1) continue;
        const path = [start];
        order[start] = low[start] = counter++;
        cursor[start] = offset[start];
        stack.push(start);
        onStack[start] = 1;

        while (path.length) {
            const v = path[path.length - 1];
            if (cursor[v] < offset[v + 1]) {
                const w = targets[cursor[v]++];
                if (order[w] === -1) {
                    order[w] = low[w] = counter++;
                    cursor[w] = offset[w];
                    stack.push(w);
                    onStack[w] = 1;
                    path.push(w);
                } else if (onStack[w] && order[w] < low[v]) {
                    low[v] = order[w];
                }
            } else {
                path.pop();
                if (path.length) {
                    const parent = path[path.length - 1];
                    if (low[v] < low[parent]) low[parent] = low[v];
                }
                if (low[v] === order[v]) {
                    let size = 0;
                    let w;
                    do {
                        w = stack.pop();
                        onStack[w] = 0;
                        component[w] = sizes.length;
                        size++;
                    } while (w !== v);
                    sizes.push(size);
                }
            }
        }
    }

    return { component, sizes };
}

/** @returns a RawGraph holding only the main network, renumbered. */
export function keepMainNetwork(raw) {
    const { component, sizes } = components(raw.nodes.length, raw.edges);
    let main = 0;
    for (let i = 1; i < sizes.length; i++) if (sizes[i] > sizes[main]) main = i;

    const newNode = new Int32Array(raw.nodes.length).fill(-1);
    const nodes = [];
    raw.nodes.forEach((node, i) => {
        if (component[i] === main) {
            newNode[i] = nodes.length;
            nodes.push(node);
        }
    });

    const newEdge = new Int32Array(raw.edges.length).fill(-1);
    const edges = [];
    raw.edges.forEach((edge, i) => {
        if (newNode[edge.from] === -1 || newNode[edge.to] === -1) return;
        newEdge[i] = edges.length;
        edges.push({ ...edge, from: newNode[edge.from], to: newNode[edge.to] });
    });

    const restrictions = raw.restrictions
        .filter((r) => newEdge[r.fromEdge] !== -1 && newEdge[r.toEdge] !== -1)
        .map((r) => ({ ...r, fromEdge: newEdge[r.fromEdge], toEdge: newEdge[r.toEdge], viaNode: newNode[r.viaNode] }));

    return { nodes, edges, restrictions, meta: raw.meta };
}
