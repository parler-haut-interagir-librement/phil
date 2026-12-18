// The searchable legend and the marker clusters, decided without Leaflet.

/**
 * Text as a search compares it: lower case, accents and spaces around dropped, inner spaces made one.
 *
 * @param {string} text
 * @returns {string}
 */
export function normalize(text) {
    return String(text).normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('und').replace(/\s+/gu, ' ').trim();
}

/**
 * Whether a text holds every word of the query, in any order; an empty query matches everything.
 *
 * @param {string} query
 * @param {string} text
 * @returns {boolean}
 */
export function matches(query, text) {
    const words = normalize(query)
        .split(' ')
        .filter((word) => word !== '');
    const haystack = normalize(text);

    return words.every((word) => haystack.includes(word));
}

/**
 * The status of the search, `%shown%` and `%total%` replaced in the template the server translated.
 *
 * @param {string} template
 * @param {number} shown
 * @param {number} total
 * @returns {string}
 */
export function shownText(template, shown, total) {
    return String(template).replaceAll('%shown%', String(shown)).replaceAll('%total%', String(total));
}

/**
 * The clustering the server described under extra.phil.cluster, checked, or null.
 *
 * @param {unknown} cluster
 * @returns {{radius: number, label: string}|null}
 */
export function readCluster(cluster) {
    if (
        !cluster ||
        typeof cluster !== 'object' ||
        !Number.isInteger(cluster.radius) ||
        cluster.radius < 1 ||
        cluster.radius > 200
    ) {
        return null;
    }

    return { radius: cluster.radius, label: typeof cluster.label === 'string' ? cluster.label : '%count%' };
}

/**
 * Points of the screen grouped by square cells `radius` pixels wide: the same points at the same zoom always give the
 * same groups, and a group of one is a marker left alone. Groups come in the order of their first point.
 *
 * @param {Array<{x: number, y: number}>} points
 * @param {number} radius
 * @returns {Array<{members: number[], x: number, y: number}>}
 */
export function clusterPoints(points, radius) {
    const cells = new Map();

    points.forEach((point, index) => {
        const key = `${Math.floor(point.x / radius)}:${Math.floor(point.y / radius)}`;
        const cell = cells.get(key) ?? { members: [], x: 0, y: 0 };
        cell.members.push(index);
        cell.x += point.x;
        cell.y += point.y;
        cells.set(key, cell);
    });

    return [...cells.values()].map(({ members, x, y }) => ({ members, x: x / members.length, y: y / members.length }));
}
