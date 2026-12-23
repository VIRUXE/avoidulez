// A camera in everyday words, the same on the map and in a planned route.

const LABELS = {
    live: 'In place',
    unknown: 'Not confirmed',
    obscured: 'Covered up',
    destroyed: 'Broken or missing',
};

// The map library hands properties back as text, so "nothing" can arrive as 'null'.
const given = (value) => (value && value !== 'null' ? value : null);

export const statusLabel = (camera) => LABELS[camera.status] ?? 'Not confirmed';

/** When we last heard about it: our own change if that is newer than the last report. */
export function lastNews(camera, formatDate) {
    const seen = given(camera.last_observed_at);
    const changed = given(camera.changed_at);
    if (changed && (!seen || changed > seen)) return `we updated this on ${formatDate(changed)}`;

    return seen ? `last reported ${formatDate(seen)}` : 'date of last report not known';
}
