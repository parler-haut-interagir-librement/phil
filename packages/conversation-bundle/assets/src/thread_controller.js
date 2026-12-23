import { Controller } from '@hotwired/stimulus';

/** How long to wait before opening again a connection the browser gave up on, in milliseconds, doubled at each failure. */
const FIRST_DELAY = 5_000;
const LAST_DELAY = 60_000;

/**
 * The sequence of the last message of the bundle's `_messages.html.twig`, or null when it shows none.
 */
const lastSequence = (html) => {
    const last = [...html.matchAll(/ id="message-(\d+)"/g)].at(-1);

    return last ? Number(last[1]) : null;
};

/**
 * Marks an open conversation read by posting its read form, with its CSRF token, since showing the page changes nothing;
 * a form left hidden says nothing is unread. With Mercure, loads the messages again when the hub says a new one came
 * in it, then marks it read up to that one: the update names the conversation and the message, never the body, and
 * the messages are read from the bundle's page, which checks that the reader takes part in the conversation. An update
 * about another conversation is left alone; a failed load leaves the messages as they were, and a failed post leaves
 * the form shown, until the next update or a reload.
 *
 * The browser asks the hub for the updates after the last one it received, its `Last-Event-ID`, but a hub replays only
 * what its history still holds, and nothing in the page says when it does not. So the latest messages are loaded each
 * time the connection opens, and shown when one of them is newer than the page.
 */
export default class extends Controller {
    static targets = ['messages', 'read'];

    static values = { hub: String, conversation: String, url: String };

    connect() {
        if (this.hasReadTarget && !this.readTarget.hidden) {
            this.markRead();
        }

        if (!this.hubValue || typeof EventSource === 'undefined') {
            return;
        }

        this.delay = FIRST_DELAY;
        this.subscribe();
    }

    disconnect() {
        clearTimeout(this.retry);
        this.source?.close();
        this.source = null;
    }

    subscribe() {
        this.source = new EventSource(this.hubValue, { withCredentials: true });
        this.source.onopen = () => this.opened();
        this.source.onmessage = (event) => this.received(event);
        this.source.onerror = () => this.failed();
    }

    /** A page of older messages has no read form, and stays on what it shows. */
    async opened() {
        this.delay = FIRST_DELAY;

        if (this.hasMessagesTarget && this.hasReadTarget) {
            await this.load();
        }
    }

    /** The browser opens a dropped connection again by itself, but gives up on a hub that answers with an error. */
    failed() {
        if (this.source?.readyState !== EventSource.CLOSED) {
            return;
        }

        this.retry = setTimeout(() => this.subscribe(), this.delay);
        this.delay = Math.min(this.delay * 2, LAST_DELAY);
    }

    async received(event) {
        let update;

        try {
            update = JSON.parse(event.data);
        } catch {
            return;
        }

        if (update?.conversation === this.conversationValue && this.hasMessagesTarget) {
            await this.load(update);
        }
    }

    async load(update = null) {
        let html;

        try {
            const response = await fetch(this.urlValue, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            html = await response.text();
        } catch {
            // The messages stay as they were; the next update, the next connection or a reload shows the new ones.
            return;
        }

        const shown = this.hasReadTarget ? Number(this.readTarget.elements.up_to.value) : 0;
        const last = lastSequence(html) ?? update?.sequence;

        // Older than the page when a later load answered first; without an update, no newer message is nothing to show.
        if (last < shown || (!update && !(last > shown))) {
            return;
        }

        this.messagesTarget.innerHTML = html;
        this.dispatch('updated', { detail: { message: update?.message ?? null } });

        if (this.hasReadTarget && Number.isInteger(last)) {
            this.readTarget.elements.up_to.value = String(last);
            await this.markRead();
        }
    }

    async markRead() {
        const form = this.readTarget;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams({ _token: form.elements._token.value, up_to: form.elements.up_to.value }),
                headers: { Accept: '*/*' },
                credentials: 'same-origin',
            });

            if (response.ok) {
                form.hidden = true;
            }
        } catch {
            // The form stays shown, for the reader or the next update.
        }
    }
}
