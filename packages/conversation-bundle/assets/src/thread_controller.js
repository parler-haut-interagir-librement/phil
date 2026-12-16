import { Controller } from '@hotwired/stimulus';

/**
 * Marks an open conversation read by posting its read form, with its CSRF token, since showing the page changes nothing;
 * a form left hidden says nothing is unread. With Mercure, loads the messages again when the hub says a new one came
 * in it, then marks it read up to that one: the update names the conversation and the message, never the body, and
 * the messages are read from the bundle's page, which checks that the reader takes part in the conversation. An update
 * about another conversation is left alone; a failed load leaves the messages as they were, and a failed post leaves
 * the form shown, until the next update or a reload.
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

        this.source = new EventSource(this.hubValue, { withCredentials: true });
        this.source.onmessage = (event) => this.received(event);
    }

    disconnect() {
        this.source?.close();
        this.source = null;
    }

    async received(event) {
        let update;

        try {
            update = JSON.parse(event.data);
        } catch {
            return;
        }

        if (update?.conversation !== this.conversationValue || !this.hasMessagesTarget) {
            return;
        }

        try {
            const response = await fetch(this.urlValue, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            this.messagesTarget.innerHTML = await response.text();
            this.dispatch('updated', { detail: { message: update.message } });
        } catch {
            // The messages stay as they were; the next update or a reload shows the new one.
            return;
        }

        if (this.hasReadTarget && Number.isInteger(update.sequence)) {
            this.readTarget.elements.up_to.value = String(update.sequence);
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
