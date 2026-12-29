import { Controller } from '@hotwired/stimulus';
import { pairsOf, requestPreview } from './lib/client.js';
import { askToComeBack, diagnose, isElsewhere } from './lib/diagnosis.js';
import { loadMorph, writable, writePage } from './lib/document.js';
import { controlOf, fieldsIn, focusControl, labelOf, placeAround } from './lib/fields.js';

const CLOSED_INTERVAL = 500;

/** How long an empty frame may be loading before the panel asks why it stays so. */
const BLANK_DELAY = 5000;

/**
 * The preview of a form, asked of the server after each pause in the typing and written in place in the frame, or in a
 * window once detached. One request runs at a time: a newer one aborts it.
 *
 * It dispatches `phil--live-preview-bundle--live-preview:locate`, cancelable, with `{field, block}`, when an element
 * of the preview is clicked, before the focus goes to the field; and `…:rendered` with `{document}` after each
 * preview. A `phil-live-preview:refresh` event on the form asks for a preview, for an editor that changes the form
 * without an `input` or `change` event.
 */
export default class extends Controller {
    static targets = [
        'mode',
        'size',
        'detach',
        'attach',
        'status',
        'stage',
        'frame',
        'checks',
        'results',
        'places',
        'fields',
    ];

    static values = {
        form: String,
        frame: String,
        debounce: { type: Number, default: 400 },
        messages: { type: Object, default: {} },
    };

    connect() {
        this.form = document.getElementById(this.formValue);
        this.window = null;
        this.html = null;
        this.unseen = false;
        this.reloaded = false;
        this.watched = new WeakSet();
        this.schedule = () => {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(), this.debounceValue);
        };
        this.onClick = (event) => this.locate(event);
        // Leaving the page does not disconnect the controller, and the window would stay, no longer updated.
        this.onLeave = () => this.window?.close();
        window.addEventListener('pagehide', this.onLeave);

        if (!this.form) {
            this.sayKey('unavailable');

            return;
        }

        for (const type of ['input', 'change', 'reset', 'phil-live-preview:refresh']) {
            this.form.addEventListener(type, this.schedule);
        }

        this.refresh();
    }

    disconnect() {
        clearTimeout(this.timer);
        clearInterval(this.closedTimer);
        clearTimeout(this.blankTimer);
        this.request?.abort();
        this.diagnosis?.abort();
        window.removeEventListener('pagehide', this.onLeave);
        this.window?.close();
        this.window = null;
        this.showDetached(false);

        for (const type of ['input', 'change', 'reset', 'phil-live-preview:refresh']) {
            this.form?.removeEventListener(type, this.schedule);
        }
    }

    async refresh() {
        if (!this.form || !this.modeTarget.value) {
            return;
        }

        clearTimeout(this.timer);
        this.request?.abort();
        this.diagnosis?.abort();

        if (isElsewhere(this.modeTarget.value)) {
            this.sayKey('otherHost');

            return;
        }

        const request = new AbortController();
        this.request = request;
        this.stageTarget.setAttribute('aria-busy', 'true');

        try {
            const answer = await requestPreview(this.modeTarget.value, pairsOf(this.form), request.signal);

            if (request.signal.aborted) {
                return;
            }

            if ('ok' !== answer.status) {
                this.sayWhy(answer.status);

                return;
            }

            this.html = answer.html;
            this.checks = answer.checks;
            this.list(answer.checks);
            await this.write();

            if (!request.signal.aborted) {
                this.sayFound(answer.checks);
            }
        } catch {
            if (!request.signal.aborted) {
                this.sayKey('failed');
            }
        } finally {
            if (this.request === request) {
                this.stageTarget.removeAttribute('aria-busy');
            }
        }
    }

    /** The frame loaded, or was led elsewhere: the last preview is written in it. */
    async loaded() {
        if (null === this.html || this.window) {
            return;
        }

        if (this.refused()) {
            await this.explain();

            return;
        }

        const { unseen } = this;

        try {
            await this.write();
        } catch {
            this.sayKey('failed');

            return;
        }

        // The message that said why it was empty no longer holds.
        if (unseen && !this.unseen) {
            this.sayFound(this.checks);
        }
    }

    /** Says why the frame shows no preview, after loading it once more when the server now gives its page. */
    async explain() {
        this.diagnosis?.abort();
        const diagnosis = new AbortController();
        this.diagnosis = diagnosis;
        this.unseen = true;
        const reason = await diagnose(this.frameValue, diagnosis.signal);

        if (diagnosis.signal.aborted) {
            return;
        }

        if (null !== reason) {
            this.sayWhy(reason);
        } else if (!this.reloaded && !this.isBlank()) {
            // It may hold the login page of a session opened again since.
            this.reloaded = true;
            this.sayKey('unavailable');
            this.frameTarget.src = this.frameValue;
        } else {
            this.sayKey(this.frameTarget.contentDocument && !this.isBlank() ? 'unavailable' : 'framing');
        }
    }

    /**
     * Whether the frame holds nothing yet: it is loading, or refused by a browser that says so in no other way, as
     * Firefox does for the `frame-src` of the page.
     */
    isBlank() {
        return !this.window && 'about:blank' === this.frameTarget.contentDocument?.URL;
    }

    waitForFrame() {
        this.unseen = true;
        clearTimeout(this.blankTimer);
        this.blankTimer = setTimeout(() => {
            if (this.isBlank()) {
                this.explain();
            }
        }, BLANK_DELAY);
    }

    /** Whether the frame was refused, or holds another page, such as a login; one still loading is neither. */
    refused() {
        if (this.window) {
            return false;
        }

        // The browser keeps the document of a refused frame out of reach.
        const doc = this.frameTarget.contentDocument;

        return !doc || ('complete' === doc.readyState && !this.isBlank() && !writable(this.frameTarget.contentWindow));
    }

    /** Writes the last preview where it is shown; when that is not loaded yet, its `load` event does it. */
    async write() {
        const morphChildren = await loadMorph();
        const doc = writable(this.window ?? this.frameTarget.contentWindow);

        if (!doc || null === this.html || !this.element.isConnected) {
            return;
        }

        writePage(doc, this.html, morphChildren);
        this.diagnosis?.abort();
        this.unseen = false;
        this.reloaded = false;

        if (!this.watched.has(doc)) {
            this.watched.add(doc);
            doc.addEventListener('click', this.onClick, true);
            doc.addEventListener('auxclick', this.onClick, true);
        }

        this.listFields(doc);
        this.dispatch('rendered', { detail: { document: doc } });
    }

    resize({ currentTarget, params }) {
        for (const button of this.sizeTargets) {
            button.setAttribute('aria-pressed', String(button === currentTarget));
        }

        const { width = null, height = null } = params;
        this.device = width && height ? { width, height } : null;
        this.frameTarget.style.inlineSize = width ? `${width}px` : '';
        this.frameTarget.style.blockSize = height ? `${height}px` : '';

        if (this.window && width && height) {
            const { outerWidth, innerWidth, outerHeight, innerHeight } = this.window;
            this.window.resizeTo(width + outerWidth - innerWidth, height + outerHeight - innerHeight);
        }
    }

    detach() {
        const { width, height } = this.device ?? { width: 1024, height: 768 };
        const opened = window.open(this.frameValue, '_blank', `popup,width=${width},height=${height}`);

        if (!opened) {
            this.sayKey('blocked');

            return;
        }

        // A page of another site embedded there may lead the window elsewhere, and from there this page too. The panel still
        // reaches the window by its own reference.
        opened.opener = null;
        this.diagnosis?.abort();
        this.window = opened;
        this.showDetached(true);
        this.sayKey('detached');
        this.attachTarget.focus();

        // A window tells its opener neither that it loaded, reloaded nor that it closed, in a way every browser keeps.
        this.closedTimer = setInterval(() => {
            if (opened.closed) {
                this.attach();

                return;
            }

            const doc = writable(opened);

            if (doc && 'complete' === doc.readyState && !this.watched.has(doc) && null !== this.html) {
                this.write().catch(() => this.sayKey('failed'));
            }
        }, CLOSED_INTERVAL);
    }

    attach() {
        const focused = document.activeElement === this.attachTarget;
        clearInterval(this.closedTimer);
        this.window?.close();
        this.window = null;
        this.showDetached(false);
        this.say('');

        if (focused) {
            this.detachTarget.focus();
        }

        this.write()
            .then(() => {
                if (this.refused()) {
                    return this.explain();
                }

                return this.isBlank() ? this.waitForFrame() : null;
            })
            .catch(() => this.sayKey('failed'));
    }

    showDetached(detached) {
        this.stageTarget.hidden = detached;
        this.detachTarget.hidden = detached;
        this.attachTarget.hidden = !detached;
    }

    /** A click in the preview never leaves it: it leads to the field or block shown there. */
    locate(event) {
        event.preventDefault();
        event.stopPropagation();

        const place = 'click' === event.type ? placeAround(event.target) : null;

        if (place) {
            this.goTo(place);
        }
    }

    goTo(place) {
        if (this.dispatch('locate', { detail: place, cancelable: true }).defaultPrevented || null === place.field) {
            return;
        }

        if (this.window) {
            window.focus();
        }

        focusControl(controlOf(this.form, place.field));
    }

    list(checks) {
        const found = JSON.stringify(checks ?? []);

        // Rebuilt only when it changed: the focus may be in it.
        if (found === this.found) {
            return;
        }

        this.found = found;
        this.resultsTarget.replaceChildren(
            ...(checks ?? []).map(({ level, message, detail, field }) => {
                const item = document.createElement('li');
                const name = document.createElement('strong');
                item.dataset.level = level;
                name.textContent = this.messagesValue[level] ?? level;
                item.append(name, ' ', message);

                if (detail) {
                    const code = document.createElement('code');
                    code.textContent = detail;
                    item.append(' ', code);
                }

                if (field) {
                    item.append(' ', ...this.fieldButton(field));
                }

                return item;
            }),
        );
        this.checksTarget.hidden = !checks?.length;
    }

    /** What the last preview has to say: why it cannot be seen, or what the checks found. */
    sayFound(checks) {
        if (this.refused()) {
            this.explain();
        } else if (this.isBlank()) {
            this.waitForFrame();
        } else if (null === checks) {
            this.say('');
        } else if (0 === checks.length) {
            this.sayKey('noProblem');
        } else {
            this.say((this.messagesValue.problems ?? '').replace('%count%', String(checks.length)));
        }
    }

    listFields(doc) {
        const buttons = fieldsIn(doc).flatMap((name) => this.fieldButton(name));
        const names = buttons.map((button) => button.dataset.field).join('\n');
        this.placesTarget.hidden = 0 === buttons.length;

        // As above, for the focus.
        if (names === this.listed) {
            return;
        }

        this.listed = names;
        this.fieldsTarget.replaceChildren(
            ...buttons.map((button) => {
                const item = document.createElement('li');
                item.append(button);

                return item;
            }),
        );
    }

    /** The button that leads to a field, in a list; none when the form has no control of this name to focus. */
    fieldButton(name) {
        const control = controlOf(this.form, name);

        if (!control) {
            return [];
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'isOutline isSmall';
        button.dataset.field = name;
        button.textContent = labelOf(control, name);
        button.addEventListener('click', () => this.goTo({ field: name, block: null }));

        return [button];
    }

    /** Says why there is no preview; after a session that ended, the next login comes back here. */
    sayWhy(reason) {
        this.sayKey(reason);

        if ('session' === reason) {
            askToComeBack();
        }
    }

    sayKey(key) {
        this.say(this.messagesValue[key] ?? '');
    }

    /** The same text is left alone, so that a screen reader does not say it after each pause. */
    say(text) {
        if (this.statusTarget.textContent !== text) {
            this.statusTarget.textContent = text;
        }
    }
}
