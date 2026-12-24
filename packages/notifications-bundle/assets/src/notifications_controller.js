// The notification centre: the bell's button opens and closes the panel, its forms are sent in the background with the
// centre's CSRF token, a failure is said in the panel, and the recipient's Mercure topic brings the new unread count and the toasts as they come.
// Without JavaScript, the forms still post and come back to the page.
//
//     <twig:PhilNotifications:Bell />
//     <twig:PhilNotifications:Toasts />

import { Controller } from '@hotwired/stimulus';

import { dismissDelay, parseUpdate, toastElement } from './lib/updates.js';

export default class extends Controller {
    static targets = ['button', 'panel', 'count', 'countLabel', 'status'];

    static values = { config: Object };

    connect() {
        const config = this.configValue ?? {};
        const document = this.element.ownerDocument;
        this.config = config;
        this.window = document.defaultView;
        this.region = document.querySelector('[data-phil-notifications-toasts]');
        this.reducedMotion = this.window?.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
        this.onSubmit = (event) => this.submit(event);
        this.onClick = (event) => this.dismiss(event);
        this.element.addEventListener('submit', this.onSubmit);
        this.region?.addEventListener('click', this.onClick);
        this.source = null;

        if ('string' === typeof config.hub && 'function' === typeof globalThis.EventSource) {
            this.source = new globalThis.EventSource(config.hub, { withCredentials: true });
            this.source.onmessage = (event) => this.receive(event.data);
        }
    }

    disconnect() {
        this.element.removeEventListener('submit', this.onSubmit);
        this.region?.removeEventListener('click', this.onClick);
        this.source?.close();
    }

    toggle() {
        const open = 'true' !== this.buttonTarget.getAttribute('aria-expanded');
        this.buttonTarget.setAttribute('aria-expanded', String(open));
        this.panelTarget.hidden = !open;
    }

    receive(data) {
        const update = parseUpdate(data);

        if (null === update) {
            return;
        }

        this.count(update.unread);

        if (null !== update.toast && this.region) {
            const toast = toastElement(this.element.ownerDocument, update.toast, this.config.dismiss ?? 'Dismiss');
            toast.classList.toggle('phil-notifications-toast--still', this.reducedMotion);
            this.region.append(toast);
            this.window?.setTimeout(() => toast.remove(), dismissDelay(this.reducedMotion));
        }
    }

    async submit(event) {
        const form = event.target;

        if (!(form instanceof this.window.HTMLFormElement) || !form.hasAttribute('data-phil-notifications-form')) {
            return;
        }

        event.preventDefault();
        // Emptied first: a second failure is announced again.
        this.say('');
        let unread;

        try {
            unread = await this.send(form);
        } catch {
            this.say(this.config.failed ?? '');

            return;
        }

        this.count(unread);
        const item = form.closest('[data-notification-id]');

        if (!item) {
            for (const each of this.element.querySelectorAll('.phil-notifications-item--unread')) {
                this.markRead(each);
            }
        } else if (form.action.endsWith('/archive')) {
            this.archive(item);
        } else {
            this.markRead(item);
        }
    }

    /** The unread count the centre answers; throws when it refused, or answered something else, such as a login page. */
    async send(form) {
        const headers = { Accept: 'application/json' };
        headers[this.config.header ?? 'X-Phil-Notifications-Token'] = this.config.token ?? '';
        const response = await globalThis.fetch(form.action, {
            method: 'POST',
            headers,
            body: new this.window.FormData(form),
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`The centre answered ${response.status}.`);
        }

        return (await response.json()).unread;
    }

    markRead(item) {
        const form = this.formOf(item, '/read');
        item.classList.remove('phil-notifications-item--unread');
        item.querySelector('[data-phil-notifications-unread]')?.remove();

        if (this.hasFocus(form)) {
            this.focus(item);
        }

        form?.remove();
    }

    archive(item) {
        if (this.hasFocus(item)) {
            this.focus(item.nextElementSibling ?? item.previousElementSibling);
        }

        item.remove();
    }

    /** Before the focused button goes: the notification's archive button takes the focus, or the bell without one. */
    focus(item) {
        const button = this.formOf(item, '/archive')?.querySelector('button');
        (button ?? (this.hasButtonTarget ? this.buttonTarget : null))?.focus();
    }

    hasFocus(element) {
        return element?.contains(this.element.ownerDocument.activeElement) ?? false;
    }

    formOf(item, action) {
        return Array.from(item?.querySelectorAll('form') ?? []).find((form) => form.action.endsWith(action)) ?? null;
    }

    dismiss(event) {
        const button = event.target.closest?.('[data-phil-notifications-dismiss]');
        button?.closest('.phil-notifications-toast')?.remove();
    }

    count(unread) {
        if (!Number.isInteger(unread)) {
            return;
        }

        if (this.hasCountTarget) {
            this.countTarget.textContent = String(unread);
            this.countTarget.hidden = 0 === unread;
        }

        // Written by the page in its own language, without the plural forms only ICU would choose.
        const label = this.config.unread?.[0 === unread ? 'none' : 'some'];

        if (this.hasCountLabelTarget && 'string' === typeof label) {
            this.countLabelTarget.textContent = label.replace('%count%', String(unread));
        }
    }

    say(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }
}
