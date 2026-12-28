// Telling the changed blocks apart.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    absorb,
    childLists,
    edits,
    encloses,
    isBlock,
    isEmpty,
    own,
    parseBlocks,
    snapshot,
    textOf,
} from '../../assets/src/lib/snapshot.js';

const p = (id, text = id) => ({ id, type: 'paragraph', data: { text } });

const doc = () => [
    p('a'),
    { id: 't', type: 'toggle', data: { text: 'T', open: true, blocks: [p('t1'), p('t2')] } },
    { id: 'c', type: 'columns', data: { cols: [{ blocks: [p('c1')] }, {}] } },
    { id: 'x', type: 'paragraph', data: [] },
    p('z'),
];

test('the blocks of a document are read leniently', () => {
    assert.deepEqual(parseBlocks('{"blocks":[{"id":"a"}]}'), [{ id: 'a' }]);
    assert.deepEqual(parseBlocks(''), []);
    assert.deepEqual(parseBlocks('{nope'), []);
    assert.deepEqual(parseBlocks('null'), []);
    assert.deepEqual(parseBlocks('{"blocks":{}}'), []);
    assert.equal(isBlock(p('a')), true);
    assert.equal(isBlock(null), false);
    assert.equal(isBlock({ id: 'a', type: 'p', data: [] }), false);
    assert.equal(isBlock({ id: 'a', type: 1, data: {} }), false);
});

test('a snapshot knows each block, its list and the block before it', () => {
    const known = snapshot(doc());

    assert.deepEqual([...known.keys()], ['a', 't', 't1', 't2', 'c', 'c1', 'z']);
    assert.deepEqual(
        ['a', 't', 't1', 't2', 'c', 'c1', 'z'].map((id) => [known.get(id).list, known.get(id).after]),
        [
            ['root', null],
            ['root', 'a'],
            ['t', null],
            ['t', 't1'],
            ['root', 't'],
            ['c:0', null],
            ['root', 'c'],
        ],
    );
    assert.equal(known.get('t').own, JSON.stringify(['toggle', { text: 'T', open: true, blocks: [] }, null]));
    assert.equal(known.get('c').own, JSON.stringify(['columns', { cols: [{ blocks: [] }, { blocks: [] }] }, null]));
    assert.equal(
        own({ id: 'q', type: 'quote', data: { text: 'x' }, tunes: { anchor: 'y' } }),
        JSON.stringify(['quote', { text: 'x' }, { anchor: 'y' }]),
    );
    assert.deepEqual(childLists(p('a')), []);
    assert.deepEqual(childLists({ id: 'c', type: 'columns', data: { cols: [null] } }), [{ key: 'c:0', list: [] }]);
});

const toggle = (id, ...blocks) => ({ id, type: 'toggle', data: { text: id, open: true, blocks } });
const columns = (id, ...lists) => ({ id, type: 'columns', data: { cols: lists.map((blocks) => ({ blocks })) } });
const plan = (before, after) => edits(snapshot(before), snapshot(after)).map(({ kind, id }) => kind + ' ' + id);

test('the edits: new blocks, changed ones, then removals', () => {
    assert.deepEqual(plan(doc(), doc()), []);
    assert.deepEqual(plan([p('a'), p('d')], [p('n'), p('a', 'ad'), p('m')]), [
        'save n',
        'save m',
        'save a',
        'remove d',
    ]);
    assert.deepEqual(plan([], [p('a'), p('b')]), ['save a', 'save b']);
});

test('a block travels with the one that holds it, once', () => {
    assert.deepEqual(plan([], [toggle('t', p('n'))]), ['save t']);
    assert.deepEqual(plan([toggle('t', p('n'))], []), ['remove t']);
    assert.deepEqual(plan([toggle('t')], [toggle('t', p('n'))]), ['save n']);
    assert.deepEqual(plan([columns('c', [], [])], [columns('c', [], [p('n')])]), ['save n']);
    assert.deepEqual(plan([columns('c', [])], [columns('c', [], [p('n')])]), ['save c']);
    assert.deepEqual(plan([p('t')], [toggle('t', p('n'))]), ['save t']);
});

test('the blocks of a toggle turned into a paragraph, or removed, follow it', () => {
    assert.deepEqual(plan([toggle('t', p('n'), p('m'))], [p('t'), p('n'), p('m')]), ['save t', 'save n', 'save m']);
    assert.deepEqual(plan([p('a'), toggle('t', p('n'))], [p('a'), p('n')]), ['remove t', 'save n']);
});

test('a block taken into a toggle leaves its old place first', () => {
    assert.deepEqual(plan([p('t'), p('n')], [toggle('t', p('n'))]), ['remove n', 'save t']);
});

test('a block only moved is not sent, nor an empty one the editor leaves out', () => {
    assert.deepEqual(plan([p('a'), p('b')], [p('b'), p('a')]), []);
    assert.deepEqual(plan([p('a'), p('e', '')], [p('a')]), []);
    assert.deepEqual(plan([p('a'), { id: 'd', type: 'delimiter', data: {} }], [p('a')]), ['remove d']);
});

test('the blocks the editor leaves out', () => {
    const block = (type, data) => isEmpty({ id: 'x', type, data });

    assert.equal(block('paragraph', { text: ' &nbsp;<b></b>' }), true);
    assert.equal(block('quote', { text: '', caption: 'who' }), false);
    assert.equal(block('list', { items: [{ content: '', items: [{ content: 'x', items: [] }] }] }), false);
    assert.equal(block('list', { items: [{ content: '', items: [] }] }), true);
    assert.equal(
        block('table', {
            content: [
                ['', ''],
                ['', 'x'],
            ],
        }),
        false,
    );
    assert.equal(block('table', { content: [['', '']] }), true);
    assert.equal(block('image', { file: { url: '' }, caption: 'x' }), true);
    assert.equal(block('image', { file: { url: '/x' }, caption: '' }), false);
    assert.equal(block('image', {}), true);
    assert.equal(block('columns', { cols: [{ blocks: [p('a', '')] }] }), true);
    assert.equal(block('columns', { cols: [{ blocks: [p('a')] }] }), false);
    assert.equal(block('toggle', { text: '', blocks: [p('a')] }), false);
    assert.equal(block('delimiter', {}), false);
    assert.equal(block('poll', { choices: 3 }), false);
});

test('the text of a block, as a writer reads it', () => {
    assert.equal(textOf(p('a', 'Tom &amp; <b>Ada</b><br>&lt;3&nbsp;&#39;x&#039;')), "Tom & Ada\n<3 'x'");
    assert.equal(textOf({ id: 'c', type: 'code', data: { code: 'a &amp; <b>' } }), 'a &amp; <b>');
    assert.equal(textOf(toggle('t', p('n'), toggle('u', p('m')))), 't\nn\nu\nm');
    assert.equal(
        textOf({
            id: 'l',
            type: 'list',
            data: { items: [{ content: '1', items: [{ content: '1.1', items: [] }] }, { content: '2' }] },
        }),
        '1\n1.1\n2',
    );
    assert.equal(
        textOf({
            id: 'g',
            type: 'table',
            data: {
                content: [
                    ['a', 'b'],
                    ['', 'd'],
                ],
            },
        }),
        'a\tb\n\td',
    );
});

test('a save or a removal of another writer, absorbed', () => {
    const known = snapshot(doc());
    const save = (block, list = 'root', after = null) =>
        [...absorb(known, { kind: 'save', block, list, after }).keys()].join(' ');

    assert.equal(save(p('n')), 'n a t t1 t2 c c1 z');
    assert.equal(save(p('n'), 'root', 'a'), 'a n t t1 t2 c c1 z');
    assert.equal(save(p('n'), 't', 't1'), 'a t t1 n t2 c c1 z');
    assert.equal(save(p('n'), 't', 'gone'), 'a t t1 t2 n c c1 z');
    assert.equal(save(p('n'), 'c:1'), 'a t t1 t2 c c1 n z');
    assert.equal(save(p('n'), 'c:7'), 'a t t1 t2 c c1 z n');
    assert.equal(save(p('n'), 'a'), 'a t t1 t2 c c1 z n');
    assert.equal(save(p('n'), 'gone'), 'a t t1 t2 c c1 z n');
    assert.equal(save(toggle('t', p('t2')), 'root', 'z'), 'a t t2 c c1 z');
    assert.equal([...absorb(known, { kind: 'remove', id: 't' }).keys()].join(' '), 'a c c1 z');
    assert.equal([...absorb(known, { kind: 'remove', id: 'c1' }).keys()].join(' '), 'a t t1 t2 c z');
    assert.equal([...absorb(known, { kind: 'remove', id: 'gone' }).keys()].join(' '), 'a t t1 t2 c c1 z');
    assert.equal([...known.keys()].join(' '), 'a t t1 t2 c c1 z');
});

test('the edits bring the others every block, whatever the change', () => {
    let seed = 7;
    const pick = (count) => {
        seed = (seed * 48271) % 2147483647;

        return seed % count;
    };
    const document = () => {
        const ids = 'abcdefgh'.split('').filter(() => pick(3) > 0);
        const fill = (depth) => {
            const list = [];

            while (ids.length > 0 && pick(4) > 0) {
                const id = ids.splice(pick(ids.length), 1)[0];
                const kind = depth > 1 ? 0 : pick(3);
                list.push(
                    0 === kind
                        ? p(id, 'v' + pick(3))
                        : 1 === kind
                          ? toggle(id, ...fill(depth + 1))
                          : columns(id, fill(depth + 1), fill(depth + 1), [p(id + '0')]),
                );
            }

            return list;
        };

        return fill(0);
    };

    for (let round = 0; round < 3000; round++) {
        const [before, after] = [snapshot(document()), snapshot(document())];
        const all = edits(before, after);
        const reached = all.reduce(
            (known, edit) => absorb(known, 'save' === edit.kind ? { kind: 'save', ...after.get(edit.id) } : edit),
            before,
        );
        const fields = (known) => [...known].map(([id, entry]) => id + entry.own).sort();
        const count = (known) => JSON.stringify(known.blocks).match(/"id"/g)?.length ?? 0;

        assert.deepEqual(fields(reached), fields(after));
        assert.equal(count(reached), after.size, 'no block twice');
        assert.deepEqual(edits(reached, after), []);
    }
});

test('a block encloses the blocks nested in it, at any depth', () => {
    const known = snapshot([
        {
            id: 't',
            type: 'toggle',
            data: {
                text: 'T',
                blocks: [p('t1'), { id: 'c', type: 'columns', data: { cols: [{ blocks: [null, p('c1')] }] } }],
            },
        },
        p('a'),
    ]);

    assert.equal(encloses(known, 't', 't1'), true);
    assert.equal(encloses(known, 't', 'c1'), true);
    assert.equal(encloses(known, 'c', 'c1'), true);
    assert.equal(encloses(known, 'c', 't1'), false);
    assert.equal(encloses(known, 't', 'a'), false);
    assert.equal(encloses(known, 't', 't'), false);
    assert.equal(encloses(known, 'a', 'a'), false);
    assert.equal(encloses(known, 't', null), false);
    assert.equal(encloses(known, 'gone', 't1'), false);
});
