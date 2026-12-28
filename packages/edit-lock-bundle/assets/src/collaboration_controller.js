// Writing together, block by block, in the block editor of phil/block-editor-bundle: the block a writer enters is
// leased to them and kept by heartbeats; every block they change is saved and pushed to the others; the blocks the
// others hold are closed and named; their saves are applied as they arrive from Mercure. No character-level merge:
// one writer per block.
//
//     <div data-controller="phil--edit-lock-bundle--collaboration"
//          data-phil--edit-lock-bundle--collaboration-config-value="{{ config|json_encode }}">
//         {{ form_row(form.body) }}
//         <aside data-phil--edit-lock-bundle--collaboration-target="presence"></aside>
//         <p data-phil--edit-lock-bundle--collaboration-target="status" role="status"></p>
//         <div data-phil--edit-lock-bundle--collaboration-target="lost"></div>
//     </div>

import { Controller } from '@hotwired/stimulus';

import { translator } from './lib/i18n.js';
import { LeaseClient } from './lib/leases.js';
import { active, locks, roster, sameLocks, withDeadlines } from './lib/presence.js';
import { absorb, edits, encloses, parseBlocks, snapshot, textOf } from './lib/snapshot.js';
import { readStreams } from './lib/streams.js';

const EDITOR = 'phil--block-editor-bundle--editor';

export default class extends Controller {
    static targets = ['presence', 'status', 'lost'];

    static values = { config: Object };

    connect() {
        const config = this.configValue ?? {};
        const document = this.element.ownerDocument;
        this.me = config.holder?.id ?? null;
        this.takeOverOffered = true === config.takeOver;
        this.live = 'string' === typeof config.hub && 'function' === typeof globalThis.EventSource;
        this.t = translator(config.locale ?? document.documentElement.lang, config.messages ?? {});
        this.client = new LeaseClient(config, (url, init) => globalThis.fetch(url, init));
        this.editor = this.element.querySelector('[data-controller~="' + EDITOR + '"]') ?? this.element;
        // What the others have, and what this editor shows.
        this.known = snapshot(
            parseBlocks(this.editor.querySelector('[data-' + EDITOR + '-target="input"]')?.value ?? ''),
        );
        this.current = this.known;
        this.refusals = new Map();
        this.session = {};
        this.held = null;
        this.focused = null;
        this.queue = Promise.resolve();
        this.presence = [];
        this.locked = {};
        this.listeners = [];
        this.listen(this.editor, EDITOR + ':focus', (event) => this.enter(event.detail?.id ?? null));
        this.listen(this.editor, EDITOR + ':change', (event) => this.changed(event.detail?.json ?? ''));
        this.listen(this.element, 'click', (event) => this.click(event));
        this.listen(document.defaultView, 'pagehide', () => this.client.leave(true));

        if (this.live) {
            this.source = new EventSource(config.hub, { withCredentials: true });
            this.source.addEventListener('message', (event) => this.receive(event.data));
        }

        const seconds = Math.max(5, Number(config.seconds) || 30);
        this.beat = setInterval(() => this.heartbeat(), (seconds * 1000) / 3);
        this.tick = setInterval(() => this.show(), 1000);
        this.refresh();
    }

    disconnect() {
        clearInterval(this.beat);
        clearInterval(this.tick);
        this.source?.close();
        this.listeners.forEach(([target, type, handler]) => {
            target.removeEventListener(type, handler);
        });
        this.listeners = [];
        this.session = null;
        this.client.leave(true);
    }

    listen(target, type, handler) {
        target.addEventListener(type, handler);
        this.listeners.push([target, type, handler]);
    }

    /** Runs the requests one after the other, in the order the writer acted; none once the editor is closed. */
    enqueue(step) {
        const { session } = this;
        this.queue = this.queue.then(() => (session === this.session ? step() : null)).catch(() => null);

        return this.queue;
    }

    // The writer ------------------------------------------------------------------------------------------------

    /** The writer entered a block, or left the editor: the lease follows them. */
    enter(id) {
        const { session } = this;
        this.focused = id;

        return this.enqueue(async () => {
            // Left meanwhile for another block, whose own step follows.
            if (id === this.held || id !== this.focused) {
                return;
            }

            if (null !== this.held) {
                await this.client.release(this.held);
                this.held = null;
            }

            if (session !== this.session || null === id || undefined !== this.locked[id]) {
                return;
            }

            const answer = await this.take(id);

            if (session !== this.session) {
                return;
            }

            if (answer.ok) {
                this.held = id;
            } else if (409 === answer.status) {
                this.announce(this.t('held', { name: answer.body?.lease?.holder?.name ?? '' }));
            }

            if (!this.live) {
                await this.refresh();
            }
        });
    }

    /** The editor wrote a new value: what the others do not have yet is sent to them. */
    changed(json) {
        this.current = snapshot(parseBlocks(json));

        return this.enqueue(() => this.flush());
    }

    /**
     * Sends the others every block the writer changed, added or removed. The leases of the blocks they already have come
     * first, all of them, so that a paragraph merged into another is never removed when the other one is refused; a new
     * block, which nobody else can hold, is leased as it is sent. What the network or the server failed to take stays
     * to be sent, and the next heartbeat tries again.
     */
    async flush() {
        const { session, current } = this;
        const plan = this.client.enabled ? this.sendable(edits(this.known, current), current) : [];
        const taken = [];

        if (0 === plan.length) {
            return;
        }

        for (const { id } of plan) {
            this.refusals.delete(id);
        }

        const lease = async (id) => {
            if (id === this.held || taken.includes(id)) {
                return null;
            }

            const answer = await this.take(id);

            if (answer.ok) {
                taken.push(id);
            }

            return answer.ok ? null : answer;
        };

        await this.send(plan, current, session, lease);

        if (session !== this.session) {
            return;
        }

        for (const id of taken) {
            if (id !== this.focused) {
                await this.client.release(id);
            }
        }

        if (session === this.session && this.focused !== this.held && taken.includes(this.focused)) {
            const left = this.held;
            this.held = this.focused;

            if (null !== left) {
                await this.client.release(left);
            }
        }
    }

    /** The edits left to send: not those the server refused as they are, nor a removal while a save is refused. */
    sendable(plan, current) {
        const refused = ({ kind, id }) =>
            this.refusals.has(id) && this.refusals.get(id) === ('save' === kind ? current.get(id).own : null);
        const textRefused = plan.some((edit) => 'save' === edit.kind && refused(edit));

        return plan.filter((edit) => !refused(edit) && !(textRefused && 'remove' === edit.kind));
    }

    async send(plan, current, session, lease) {
        const existing = new Set(plan.map(({ id }) => id).filter((id) => this.known.has(id)));
        let textRefused = false;

        for (const id of existing) {
            const answer = await lease(id);

            if (session !== this.session || (null !== answer && !this.refuse(answer, id, plan, current))) {
                return;
            }

            textRefused ||= null !== answer && current.has(id);
        }

        for (const edit of plan) {
            const { kind, id } = edit;

            if (this.refusals.has(id) || (textRefused && 'remove' === kind)) {
                continue;
            }

            const entry = current.get(id);
            let answer = existing.has(id) ? null : await lease(id);

            if (null === answer && session === this.session) {
                answer =
                    'save' === kind
                        ? await this.client.save(entry.block, entry.list, entry.after)
                        : await this.client.remove(id);
            }

            if (session !== this.session) {
                return;
            }

            if (answer.ok) {
                this.refusals.delete(id);
                this.known = absorb(this.known, 'save' === kind ? { kind, ...entry } : edit);
            } else if (!this.refuse(answer, id, plan, current)) {
                return;
            } else {
                textRefused ||= 'save' === kind;
            }
        }
    }

    /**
     * What an answer that is not a success means for the edits after it; whether they may go on. A block another writer
     * holds goes back to what it was. An answer the same request would get again is kept, so as not to ask in a loop.
     */
    refuse(answer, id, plan, current) {
        const holder = answer.body?.lease;

        if (409 === answer.status && holder && (holder.part ?? id) === id) {
            this.revert(id, plan, holder.holder?.name ?? '');

            return false;
        }

        if (409 === answer.status && holder) {
            this.announceOnce(this.t('held', { name: holder.holder?.name ?? '' }));
        }

        if (answer.status < 400 || answer.status >= 500 || 409 === answer.status) {
            return false;
        }

        this.refusals.set(id, current.get(id)?.own ?? null);

        return true;
    }

    /**
     * Puts a refused change back in the editor to what the others have, and shows the writer the text they lose. A
     * change of several blocks, such as a paragraph split or merged, goes back whole: half of it would show a text
     * twice, or lose one.
     */
    revert(id, plan, name) {
        this.editor.dispatchEvent(new CustomEvent('phil-block-editor:settle'));
        const before = this.current;
        const whole = plan.some((edit) => 'remove' === edit.kind || !this.known.has(edit.id));
        const changed = new Set(
            edits(this.known, before)
                .filter((edit) => 'save' === edit.kind && (whole || edit.id === id))
                .map((edit) => edit.id),
        );
        const lost = [...before.keys()]
            .filter((part) => changed.has(part))
            .map((part) => textOf(before.get(part).block))
            .filter((text) => '' !== text);
        const back = edits(before, this.known).filter(
            (edit) => (whole || edit.id === id) && !('save' === edit.kind && this.known.get(edit.id).empty),
        );

        for (const { kind, id: part } of back) {
            const entry = this.known.get(part);
            this.apply('save' === kind ? { kind, ...entry } : { kind, id: part });
        }

        const message = this.t('reverted', { name });
        this.announce(message);

        if (lost.length > 0) {
            this.showLost(message, lost.join('\n\n'));
        }
    }

    /** Has the editor put a block in place or take it out; its `change` event then holds nothing to send. */
    apply(action) {
        this.current = absorb(this.current, action);
        this.editor.dispatchEvent(
            new CustomEvent('save' === action.kind ? 'phil-block-editor:apply' : 'phil-block-editor:remove', {
                detail: action,
            }),
        );
    }

    /**
     * Asks for the lease of a block, or takes it over. Granted to an editor closed meanwhile, it is given back: the
     * page's farewell was sent before.
     */
    async take(id, how = 'acquire') {
        const { session } = this;
        const answer = await this.client[how](id);

        if (session !== this.session && answer.ok && this.held !== id) {
            await this.client.release(id, true);
        }

        return answer;
    }

    heartbeat() {
        const { session } = this;

        return this.enqueue(async () => {
            if (null !== this.held) {
                const answer = await this.client.heartbeat(this.held);

                if (session !== this.session) {
                    return;
                }

                if (409 === answer.status) {
                    this.held = null;
                    this.announce(this.t('lost'));
                }
            }

            await this.flush();

            if (!this.live) {
                await this.refresh();
            }
        });
    }

    click(event) {
        const button = event.target.closest?.('button[data-take-over]') ?? null;

        if (null === button) {
            return;
        }

        const part = button.dataset.takeOver;
        const { session } = this;
        this.enqueue(async () => {
            if (null !== this.held && part !== this.held) {
                await this.client.release(this.held);
            }

            const answer = await this.take(part, 'takeOver');

            if (session !== this.session) {
                return;
            }

            this.held = answer.ok ? part : null;
            this.announce(this.t(answer.ok ? 'tookOver' : 'refused'));

            if (answer.ok) {
                this.presence = this.presence.filter((item) => item.part !== part || item.holder === this.me);
                this.show();
            }
        });
    }

    // The others ------------------------------------------------------------------------------------------------

    async refresh() {
        const answer = await this.client.presence();

        if (answer.ok && Array.isArray(answer.body?.leases)) {
            this.present(
                answer.body.leases.map((lease) => ({
                    holder: lease.holder.id,
                    name: lease.holder.name,
                    part: lease.part ?? '',
                    expiresIn: lease.expiresIn,
                })),
            );
        }
    }

    /**
     * A message from the hub: presence, or a block another writer saved or removed. A save or a removal of a block
     * that holds the block this writer is in is left out: it would replace or drop what the writer is typing. The
     * server refuses it while the lease is held, except for the blocks no block store tells it of.
     */
    receive(data) {
        const root = new DOMParser().parseFromString(String(data), 'text/html').body;

        for (const action of readStreams(root)) {
            if ('presence' === action.kind) {
                this.present(action.items);
            } else if (
                action.holder !== this.me &&
                !encloses(this.known, 'save' === action.kind ? action.block.id : action.id, this.held)
            ) {
                this.known = absorb(this.known, action);
                this.apply(action);
            }
        }
    }

    present(items) {
        this.presence = withDeadlines(items, Date.now());
        this.show();
    }

    /** The blocks of the others closed in the editor, and the roster drawn, as presence stands now. */
    show() {
        const now = active(this.presence, Date.now());
        const held = locks(now, this.me, [...this.known.keys()]);

        if (null !== this.held && undefined !== held[this.held]) {
            this.announce(this.t('takenOver', { name: held[this.held] }));
            this.held = null;
        }

        if (!sameLocks(held, this.locked)) {
            this.locked = held;
            this.editor.dispatchEvent(new CustomEvent('phil-block-editor:lock', { detail: { blocks: held } }));
        }

        const writers = roster(now, this.me);
        const drawn = JSON.stringify(writers);

        if (this.hasPresenceTarget && drawn !== this.drawn) {
            this.drawn = drawn;
            this.drawRoster(writers);
        }
    }

    drawRoster(writers) {
        const document = this.element.ownerDocument;
        const list = document.createElement('ul');
        list.className = 'phil-edit-lock-roster';
        list.setAttribute('aria-label', this.t('presence'));

        for (const writer of writers) {
            const entry = document.createElement('li');
            entry.className =
                'phil-edit-lock-roster__writer' + (writer.mine ? ' phil-edit-lock-roster__writer--mine' : '');
            const name = document.createElement('span');
            name.className = 'phil-edit-lock-roster__name';
            name.textContent = writer.mine ? writer.name + ' (' + this.t('you') + ')' : writer.name;
            const what = document.createElement('span');
            what.className = 'phil-edit-lock-roster__what';
            what.textContent =
                this.t('editing') +
                ' ' +
                (writer.whole
                    ? this.t('whole')
                    : 1 === writer.parts.length
                      ? this.t('block')
                      : this.t('blocks', { count: writer.parts.length }));
            entry.append(name, ' ', what);

            if (this.takeOverOffered && !writer.mine) {
                for (const part of writer.parts) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'phil-edit-lock-roster__take-over';
                    button.dataset.takeOver = part;
                    button.textContent = this.t('takeOver');
                    entry.append(' ', button);
                }
            }

            list.append(entry);
        }

        this.presenceTarget.replaceChildren(list);
    }

    /** The text a refused change would lose, in a field to copy it from, until the writer closes it. */
    showLost(message, text) {
        const document = this.element.ownerDocument;
        const make = (name, className, content = '') => {
            const element = document.createElement(name);
            element.className = 'phil-edit-lock-lost' + className;
            element.textContent = content;

            return element;
        };
        const panel = make('div', '');
        const label = make('label', '__label', this.t('yourText'));
        const field = make('textarea', '__text');
        field.readOnly = true;
        field.rows = Math.min(8, text.split('\n').length + 1);
        field.value = text;
        label.append(field);

        const copy = make('button', '__button', this.t('copy'));
        copy.type = 'button';
        copy.addEventListener('click', async () => {
            field.select();

            try {
                await globalThis.navigator.clipboard.writeText(text);
                this.announce(this.t('copied'));
            } catch {
                // Without the permission or a secure page, the selected text is copied from the keyboard.
            }
        });

        const dismiss = make('button', '__button', this.t('dismiss'));
        dismiss.type = 'button';
        dismiss.addEventListener('click', () => panel.remove());

        panel.append(make('p', '__message', message), label, copy, ' ', dismiss);
        (this.hasLostTarget ? this.lostTarget : this.element).append(panel);
    }

    announce(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }

    /** Announces what a retry would otherwise repeat at each heartbeat. */
    announceOnce(message) {
        if (this.hasStatusTarget && message !== this.statusTarget.textContent) {
            this.announce(message);
        }
    }
}
