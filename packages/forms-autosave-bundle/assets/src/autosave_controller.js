// A form's input kept while it is filled. Each change is saved, once the typing stops, as a draft in the browser's
// local storage under a key the server derived; with the server store, the draft is also sent to the server, by the
// revision read. When the form is shown again, the draft is put back with a notice that can discard it; when the
// server keeps a newer draft than this browser — saved from another device or tab —, a notice offers to use it. A draft
// the server did not keep is told, and sent again when the network comes back or the user asks.
// Passwords, files, CSRF tokens, hidden fields and fields marked sensitive are never kept. Once the form is sent and
// valid, the server says so in a cookie, and the draft is forgotten. The form's tag carries the controller:
//
//     {{ form_start(form) }}   {# with the option autosave: true #}
//         {{ include('@PhilFormsAutosave/status.html.twig') }}

import { Controller } from '@hotwired/stimulus';

import { newToken } from './lib/csrf.js';
import { debounce } from './lib/debounce.js';
import { apply, collect, remount, sameFields } from './lib/fields.js';
import { DraftClient } from './lib/server.js';
import { adoptDraft, browserStorage, forgetDone, readDraft, removeDraft, tellSent, writeDraft } from './lib/storage.js';
import { buildButton, buildUi, labels, momentText } from './lib/ui.js';

const ID = 'phil--forms-autosave-bundle--autosave';

export default class extends Controller {
    static values = {
        key: String,
        previousKeys: Array,
        version: String,
        ttl: { type: Number, default: 604800 },
        debounce: { type: Number, default: 800 },
        serverDebounce: { type: Number, default: 5000 },
        maxBytes: { type: Number, default: 262144 },
        endpoint: String,
        previousEndpoints: Array,
        csrf: String,
        invalid: Boolean,
        labels: Object,
    };

    connect() {
        const document = this.element.ownerDocument;
        this.texts = labels(this.labelsValue);

        if (null === this.part('status')) {
            this.element.prepend(buildUi(document, this.texts, ID));
        }

        // A template of the application, or of a kit, may have a notice from before this button.
        if (null !== this.part('notice') && null === this.part('retry')) {
            this.part('notice').append(buildButton(document, this.texts, ID, 'retry', true));
        }

        this.storage = browserStorage(document.defaultView ?? globalThis);
        this.conflict = null;
        this.discarding = false;
        this.discards = 0;
        this.pushing = null;
        this.saving = false;
        this.unsent = false;
        this.unanswered = null;
        this.lastSaved = null;
        this.shown = null;
        this.restored = false;
        this.superseding = false;
        forgetDone(this.storage, document);
        this.original = collect(this.element);
        this.local = debounce(() => this.save(), Math.max(100, this.debounceValue));
        this.remote = debounce(() => this.push(), Math.max(1000, this.serverDebounceValue));
        this.client = this.clientOf(this.endpointValue);
        this.previousClients = this.previousEndpointsValue.map((endpoint, index) =>
            Object.assign(this.clientOf(endpoint), { key: this.previousKeysValue[index], revision: null }),
        );
        this.listeners = [];
        this.listen(this.element, 'input', () => this.local.schedule());
        this.listen(this.element, 'change', () => this.local.schedule());
        this.listen(this.element, 'submit', () => this.sent());
        this.listen(document.defaultView ?? globalThis, 'pagehide', () => this.flush());
        this.listen(document.defaultView ?? globalThis, 'online', () => this.unsent && this.retry());

        if (null === this.storage) {
            this.say('unavailable');
        }

        const kept = readDraft(this.storage, this.keyValue, this.versionValue, this.ttlValue, Date.now());
        const adopted =
            null === kept
                ? adoptDraft(
                      this.storage,
                      this.keyValue,
                      this.previousKeysValue,
                      this.versionValue,
                      this.ttlValue,
                      Date.now(),
                  )
                : null;
        const draft = kept ?? adopted?.draft ?? null;

        // The storage is shared by the tabs: after an invalid submission, the draft is this form's only with its values.
        const own = null !== draft && (!this.invalidValue || sameFields(draft.fields, this.original));
        this.revision = own ? draft.revision : null;
        this.adopted = own ? adopted : null;

        if (this.invalidValue) {
            this.save();
        } else if (null !== draft) {
            this.restore(draft.fields);
        }

        if (null !== this.client) {
            this.sync(null !== draft || this.invalidValue);
        }
    }

    disconnect() {
        this.flush();
        this.remote.cancel();
        this.listeners.forEach(([target, type, handler]) => {
            target.removeEventListener(type, handler);
        });
        this.listeners = [];
    }

    clientOf(endpoint) {
        return '' === endpoint
            ? null
            : new DraftClient(
                  endpoint,
                  this.csrfValue,
                  (url, init) => globalThis.fetch(url, init),
                  this.element.ownerDocument,
              );
    }

    listen(target, type, handler) {
        target.addEventListener(type, handler);
        this.listeners.push([target, type, handler]);
    }

    /** An element of the status or the notice, from the template or the one the controller added. */
    part(name) {
        return this.element.querySelector(`[data-${ID}-target~="${name}"]`);
    }

    /** Saves at once what waits to be saved. */
    flush() {
        this.local.flush();
    }

    /**
     * Saves in the browser, and tells the server which revision leaves with the form, the only one it then deletes, with
     * the save it has not answered. The save waiting for the server is dropped: it would become a newer draft than the
     * one sent.
     */
    sent() {
        this.flush();

        if (null !== this.client) {
            this.remote.cancel();
            const document = this.element.ownerDocument;
            tellSent(document, this.keyValue, this.revision, this.unanswered);

            for (const { key, revision } of this.previousClients) {
                if (null !== revision) {
                    tellSent(document, key, revision);
                }
            }
        }
    }

    /** Keeps the draft in the browser, with the revision of the server it was read from. */
    keep() {
        return writeDraft(
            this.storage,
            this.keyValue,
            { version: this.versionValue, savedAt: Date.now(), revision: this.revision, fields: collect(this.element) },
            this.maxBytesValue,
            this.ttlValue,
        );
    }

    save() {
        const result = this.keep();
        this.say(result);

        if ('saved' === result && null !== this.client) {
            this.remote.schedule();
        }
    }

    async push() {
        // One save at a time: a second would name the revision the first is replacing.
        if (this.discarding || this.saving) {
            this.remote.schedule();

            return;
        }

        const discards = this.discards;
        const before = this.unanswered;
        const fields = collect(this.element);
        // The same name until an answer comes: whichever of these saves the server kept, this page recognizes it.
        this.unanswered ??= newToken();
        this.saving = true;
        this.pushing = this.client.save(this.revision, this.versionValue, fields, this.unanswered);
        const { status, revision } = await this.pushing;
        this.saving = false;

        if ('saved' === status) {
            this.revision = revision;
            this.unanswered = null;
        } else if ('failed' !== status) {
            this.unanswered = before;
        }

        if (discards !== this.discards) {
            return;
        }

        if ('saved' === status) {
            this.lastSaved = Date.now();
            this.keep();
            this.recovered();
            this.supersede();

            if (sameFields(fields, collect(this.element))) {
                this.say('savedServer');
            }
        } else if ('conflict' === status) {
            await this.sync(true, true);
        } else if ('tooLarge' === status) {
            this.recovered();
            this.say('saved' === this.keep() ? 'tooLargeServer' : 'tooLarge');
        } else {
            this.failed(status);
        }
    }

    /** Sends to the server at once what it did not keep. */
    retry() {
        this.remote.cancel();

        return this.push();
    }

    /** Tells that the server did not keep the draft, whether the browser did, and when the server last did. */
    failed(kind) {
        this.unsent = true;

        if (null !== this.conflict) {
            return;
        }

        const kept = 'saved' === this.keep();
        const told = kept || 'refused' === kind ? [this.texts[kind]] : [];

        if (!kept) {
            told.push(this.texts.failedUnkept);
        }

        if (null !== this.lastSaved) {
            const language = this.element.ownerDocument.documentElement?.lang;
            const time = momentText(this.lastSaved, Date.now(), language);
            told.push(this.texts.lastSaved.replace('{time}', () => time));
        }

        const text = told.join(' ');

        if (this.shown !== kind || this.part('message').textContent !== text) {
            this.notice(kind, text);
        }
    }

    /** Takes back what `failed()` told, and shows again the notice of a restored draft it had replaced. */
    recovered() {
        this.unsent = false;

        if ('failed' !== this.shown && 'refused' !== this.shown) {
            return;
        }

        if (this.restored) {
            this.show('restored');
        } else {
            this.hide();
        }
    }

    /** Deletes the drafts kept under the replaced keys, once the server keeps theirs under the current one. */
    supersede() {
        if (!this.superseding) {
            return;
        }

        this.superseding = false;

        for (const client of this.previousClients) {
            client.revision = null;
            client.discard();
        }
    }

    /**
     * Reads the server's draft: put back when the browser had none and nothing was typed while it was read, told as newer
     * otherwise, when it is another revision than the one this browser read and holds other values. After a conflict,
     * what could not be read, is gone or cannot be shown is told or replaced, never left in silence.
     */
    async sync(hasLocal, afterConflict = false) {
        const discards = this.discards;
        let answer = await this.client.read();

        if ('none' === answer.status && !afterConflict) {
            answer = await this.readPrevious();
        }

        if (discards !== this.discards) {
            return;
        }

        if ('found' !== answer.status) {
            if (afterConflict && 'failed' === answer.status) {
                this.failed('failed');
            } else if (afterConflict) {
                this.revision = null;
                this.remote.schedule();
            }

            return;
        }

        const { draft } = answer;

        if (draft.version !== this.versionValue) {
            if (afterConflict) {
                this.conflict = { ...draft, fields: null };
                this.notice('otherVersion');
            } else {
                // It cannot be put back here: the next save replaces it.
                this.revision = draft.revision;
            }

            return;
        }

        const own = null !== this.unanswered && draft.save === this.unanswered;
        const known = draft.known || (null !== draft.revision && draft.revision === this.revision);

        if (own || known || sameFields(draft.fields, collect(this.element))) {
            this.hold(draft);
            this.unanswered = null;
            this.recovered();

            if (null !== this.conflict) {
                this.conflict = null;
                this.hide();
            }

            if (own || this.superseding) {
                this.remote.schedule();
            }

            return;
        }

        if (!hasLocal && sameFields(this.original, collect(this.element))) {
            this.hold(draft);
            this.restore(draft.fields);

            return;
        }

        this.conflict = draft;
        this.notice('conflict');
    }

    /** What the page shows comes from this draft of the server, or replaces it. */
    hold({ revision, previous = null }) {
        this.revision = revision;

        if (null !== previous) {
            previous.client.revision = previous.revision;
            this.superseding = true;
        }
    }

    /**
     * The server's draft under the first replaced key that has one, as a draft the current key does not hold yet: `known`
     * when this browser's draft came from it, `previous` its client and the revision it has there.
     */
    async readPrevious() {
        for (const client of this.previousClients) {
            const read = await client.read();

            if ('found' === read.status) {
                const { revision } = read.draft;
                const known = this.adopted?.key === client.key && this.adopted.revision === revision;

                return {
                    status: 'found',
                    draft: { ...read.draft, revision: null, known, previous: { client, revision } },
                };
            }
        }

        return { status: 'none' };
    }

    restore(fields) {
        const changed = apply(this.element, fields);

        if (0 === changed.length) {
            return;
        }

        // Before the page hears of the changes: only the fields the draft and this form both keep were put back.
        const restored = Object.fromEntries(
            Object.entries(collect(this.element)).filter(([name]) => Object.hasOwn(fields, name)),
        );
        this.changed(changed);
        this.restored = true;
        this.notice('restored');
        this.dispatch('restored', { detail: { fields: restored } });
    }

    /**
     * Puts the values the page was shown with back, and forgets the draft here and on the server; told as discarded only
     * once both did, the notice staying to try again otherwise.
     */
    async discard() {
        if (this.discarding) {
            return;
        }

        this.discarding = true;
        this.discards++;
        this.conflict = null;
        this.changed(apply(this.element, this.original));
        // After the changes above, which schedule a save.
        this.local.cancel();
        this.remote.cancel();
        const here = [this.keyValue, ...this.previousKeysValue]
            .map((key) => removeDraft(this.storage, key))
            .every(Boolean);
        const there = null === this.client || (await this.discardOnServer());
        this.discarding = false;

        if (!here || !there) {
            this.notice('discardFailed');

            return;
        }

        this.revision = null;
        this.lastSaved = null;
        this.unsent = false;
        this.unanswered = null;
        this.restored = false;
        this.superseding = false;
        this.hide();
        this.say('discarded');
        this.dispatch('discarded');
    }

    async discardOnServer() {
        // A save received after the deletion would keep the draft again.
        await this.pushing;

        const clients = [this.client, ...this.previousClients];

        return (await Promise.all(clients.map((client) => client.discard()))).every(Boolean);
    }

    /** Keeps the values in the form; after a conflict, they replace the newer draft at the next save. */
    dismiss() {
        if (null !== this.conflict) {
            this.hold(this.conflict);
            this.conflict = null;
            this.save();
        }

        this.restored = false;
        this.hide();
    }

    /** Puts the newer draft of the server in the form. */
    useServer() {
        if (null === (this.conflict?.fields ?? null)) {
            return;
        }

        this.hold(this.conflict);
        this.restored = false;
        this.changed(apply(this.element, this.conflict.fields));
        this.conflict = null;
        this.save();
        this.hide();
        this.say('restored');
    }

    /** Tells the page the fields changed, and mounts again the editors around them. */
    changed(elements) {
        for (const element of elements) {
            element.dispatchEvent(new Event('change', { bubbles: true }));
        }

        remount(elements);
    }

    notice(kind, text = this.texts[kind]) {
        this.show(kind, text);
        this.part('status').textContent = text;
    }

    show(kind, text = this.texts[kind]) {
        const conflict = 'conflict' === kind || 'otherVersion' === kind;
        const failure = 'failed' === kind || 'refused' === kind;
        this.shown = kind;
        this.part('message').textContent = text;
        this.part('useServer').hidden = 'conflict' !== kind;
        this.part('retry').hidden = !failure;
        // A failure leaves the choice of a restored draft in place, and gives none of its own.
        this.part('discard').hidden = conflict || (failure && !this.restored);
        this.part('dismiss').hidden = failure && !this.restored;
        this.part('notice').hidden = false;
    }

    hide() {
        this.shown = null;
        this.part('notice').hidden = true;
    }

    say(kind) {
        this.part('status').textContent = this.texts[kind] ?? '';
    }
}
