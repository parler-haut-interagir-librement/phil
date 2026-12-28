// What the editor holds, block by block, so that the blocks a writer changed are told apart: each block by its own
// fields, its list and the block before it; and what the other writers have, kept up to date save by save.

/** The blocks of a document's JSON; none when it cannot be read. */
export function parseBlocks(json) {
    try {
        const value = JSON.parse(json);

        return null !== value && 'object' === typeof value && Array.isArray(value.blocks) ? value.blocks : [];
    } catch {
        return [];
    }
}

export function isBlock(block) {
    return (
        null !== block &&
        'object' === typeof block &&
        'string' === typeof block.id &&
        'string' === typeof block.type &&
        null !== block.data &&
        'object' === typeof block.data &&
        !Array.isArray(block.data)
    );
}

/** The lists a block holds, keyed as the block editor keys them: its id, or its id and a column's index. */
export function childLists(block) {
    const lists = [];

    if (Array.isArray(block.data.blocks)) {
        lists.push({ key: block.id, list: block.data.blocks });
    }

    if (Array.isArray(block.data.cols)) {
        block.data.cols.forEach((column, index) => {
            lists.push({ key: block.id + ':' + index, list: Array.isArray(column?.blocks) ? column.blocks : [] });
        });
    }

    return lists;
}

/**
 * Every block by its identifier, in reading order: `{block, list, after, own, empty}`. The blocks themselves stay under
 * `blocks`.
 */
export function snapshot(blocks) {
    const blocksById = new Map();
    blocksById.blocks = blocks;
    const visit = (list, key) => {
        let after = null;

        for (const block of list) {
            if (!isBlock(block)) {
                continue;
            }

            blocksById.set(block.id, { block, list: key, after, own: own(block), empty: isEmpty(block) });
            after = block.id;
            childLists(block).forEach((child) => {
                visit(child.list, child.key);
            });
        }
    };

    visit(blocks, 'root');

    return blocksById;
}

/**
 * A block's own fields, without the blocks it holds: a paragraph added to a toggle does not change the toggle. The
 * number of columns and their other fields are its own.
 */
export function own(block) {
    const data = { ...block.data };

    if (Array.isArray(data.blocks)) {
        data.blocks = [];
    }

    if (Array.isArray(data.cols)) {
        data.cols = data.cols.map((column) => ({ ...column, blocks: [] }));
    }

    return JSON.stringify([block.type, data, block.tunes ?? null]);
}

const TEXTS = ['text', 'caption', 'title', 'message', 'code', 'items', 'content'];

/**
 * Whether the block editor leaves a block out of its JSON because it shows nothing. Missing there, a block the other
 * writers have empty is not one the writer removed.
 */
export function isEmpty(block) {
    if (childLists(block).some((child) => child.list.some((nested) => isBlock(nested) && !isEmpty(nested)))) {
        return false;
    }

    return 'image' === block.type
        ? '' === (block.data.file?.url ?? '')
        : 'columns' === block.type || (TEXTS.some((name) => name in block.data) && '' === ownText(block).trim());
}

/** What a writer reads in a block and in the blocks it holds, as plain text, one line per field, item or row. */
export function textOf(block) {
    const nested = childLists(block).flatMap((child) => child.list.filter(isBlock).map(textOf));

    return [ownText(block), ...nested].filter((text) => '' !== text.trim()).join('\n');
}

function ownText(block) {
    const read = (value, name) => {
        if ('string' === typeof value) {
            return 'code' === name ? value : plain(value);
        }

        if (!Array.isArray(value)) {
            return '';
        }

        return value
            .flatMap((entry) =>
                Array.isArray(entry)
                    ? [entry.map((cell) => read(cell, name)).join('\t')]
                    : [read(entry?.content ?? '', name), read(entry?.items ?? [], name)],
            )
            .filter((text) => '' !== text.trim())
            .join('\n');
    };

    return TEXTS.map((name) => read(block.data[name], name))
        .filter((text) => '' !== text.trim())
        .join('\n');
}

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', '#39': "'", '#039': "'", nbsp: ' ' };

function plain(html) {
    return html
        .replace(/<br\s*\/?>/gi, '\n')
        .replace(/<\/?[a-z][^>]*>/gi, '')
        .replace(/&(amp|lt|gt|quot|#0?39|nbsp);/g, (whole, name) => ENTITIES[name]);
}

/**
 * Whether the block of an identifier, as the editor holds it, has the block `held` nested in it, at any depth: another
 * writer's save or removal of that block would replace or drop the block the writer is in.
 */
export function encloses(known, id, held) {
    const entry = known.get(id);

    if (null === held || undefined === entry || id === held) {
        return false;
    }

    const inside = (block) =>
        childLists(block).some((child) =>
            child.list.some((nested) => isBlock(nested) && (nested.id === held || inside(nested))),
        );

    return inside(entry.block);
}

/**
 * A snapshot once a block is saved, `{kind: 'save', block, list, after}`, or removed, `{kind: 'remove', id}`: the block
 * goes where the block editor puts it, with the blocks it holds and no other. The snapshot given is left as it was.
 */
export function absorb(known, action) {
    const blocks = structuredClone(known.blocks);

    if ('remove' === action.kind) {
        const found = locate(blocks, action.id);
        found?.list.splice(found.index, 1);

        return snapshot(blocks);
    }

    const block = structuredClone(action.block);
    const found = locate(blocks, block.id);

    if (null !== found) {
        found.list[found.index] = block;

        return snapshot(blocks);
    }

    const list = 'root' === action.list ? blocks : listOf(blocks, action.list);

    if (null === list) {
        blocks.push(block);
    } else {
        const before = list.findIndex((sibling) => sibling?.id === action.after);
        list.splice(null === action.after ? 0 : before < 0 ? list.length : before + 1, 0, block);
    }

    return snapshot(blocks);
}

/** Every list of blocks, the outermost first. */
function* lists(blocks, key = 'root') {
    yield { key, list: blocks };

    for (const block of blocks.filter(isBlock)) {
        for (const child of childLists(block)) {
            yield* lists(child.list, child.key);
        }
    }
}

function locate(blocks, id) {
    for (const { list } of lists(blocks)) {
        const index = list.findIndex((block) => block?.id === id);

        if (index >= 0) {
            return { list, index };
        }
    }

    return null;
}

/** The list of a key; the one of a column that held no list yet is given to it. */
function listOf(blocks, key) {
    const [id, column] = key.split(':');
    const found = locate(blocks, id);
    const data = found?.list[found.index].data;

    if (undefined === column) {
        return Array.isArray(data?.blocks) ? data.blocks : null;
    }

    const holder = data?.cols?.[Number(column)];

    if (null === holder || 'object' !== typeof holder) {
        return null;
    }

    holder.blocks = Array.isArray(holder.blocks) ? holder.blocks : [];

    return holder.blocks;
}

/**
 * What to send, in order, for the others to go from one snapshot to the next, `{kind: 'save' | 'remove', id}`: the new
 * blocks, those whose own fields changed, the removals, then the blocks that left a block saved or removed. A block
 * travels with the block that holds it and is not sent twice. A block only moved is not sent.
 */
export function edits(before, after) {
    const list = [];
    let known = before;
    const send = (id) => {
        const { block, list: key, after: previous } = after.get(id);

        // A block the others have elsewhere would show twice once it comes with its new container.
        for (const nested of snapshot([block]).keys()) {
            if (nested !== id && known.has(nested) && !encloses(known, id, nested)) {
                list.push({ kind: 'remove', id: nested });
                known = absorb(known, { kind: 'remove', id: nested });
            }
        }

        list.push({ kind: 'save', id });
        known = absorb(known, { kind: 'save', block, list: key, after: previous });
    };
    const hasPlace = ({ list: key, after: previous }) => {
        const container = key.split(':')[0];

        return (
            ('root' === key || known.get(container)?.own === after.get(container).own) &&
            (null === previous || known.get(previous)?.list === key)
        );
    };

    for (const [id, entry] of after) {
        if (!known.has(id) && hasPlace(entry)) {
            send(id);
        }
    }

    for (const [id, entry] of after) {
        if (known.has(id) && known.get(id).own !== entry.own) {
            send(id);
        }
    }

    for (const [id, entry] of before) {
        if (!after.has(id) && known.has(id) && !entry.empty) {
            list.push({ kind: 'remove', id });
            known = absorb(known, { kind: 'remove', id });
        }
    }

    // Sending one of these can take another away, with the block that held it until now.
    const missing = () => [...after.keys()].find((id) => !known.has(id));

    for (let id = missing(); undefined !== id; id = missing()) {
        send(id);
    }

    return list;
}
