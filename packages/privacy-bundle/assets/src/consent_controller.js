/*
 * The Stimulus controller of phil/privacy-bundle's consent, on the banner or the page of the choices:
 *
 *     <aside data-controller="phil--privacy-bundle--consent"
 *            data-phil--privacy-bundle--consent-granted-value="[]"
 *            data-phil--privacy-bundle--consent-dismiss-value="true">
 *         <form method="post" action="…" data-action="submit->phil--privacy-bundle--consent#submit">…</form>
 *     </aside>
 *
 * The forms work without it. With it, a decision is sent in the background and the person stays where they are: the
 * banner closes, the `phil--privacy-bundle--consent:changed` event gives the categories in effect, and the
 * `<template data-privacy-consent="analytics">` of a newly granted category come to life. A consent withdrawn reloads
 * the page, the only way to stop what a script has already started. When the request fails, the form is submitted the
 * ordinary way.
 *
 * A decision reaches the other tabs of the site through a `BroadcastChannel`: a consent withdrawn in one reloads the
 * others, a category granted comes to life in them. A tab the browser froze or put in its back-forward cache misses
 * the message, so it reads the choice again from the page of the choices (`url`, `Accept: application/json`) when it
 * comes back. A page where the person is no longer asked carries the controller on a hidden element, so that it
 * listens too. What a withdrawn category keeps in local and session storage, named by the answer under `forget`, is
 * removed from this tab and from the others.
 */
import { Controller } from '@hotwired/stimulus';

/** The channel every tab of the site listens to. */
export const CHANNEL = 'phil-privacy-consent';

const names = (value) => Array.isArray(value) && value.every((name) => typeof name === 'string');

export default class extends Controller {
    static values = { granted: Array, dismiss: Boolean, url: String };

    connect() {
        if (typeof BroadcastChannel === 'function') {
            this.channel = new BroadcastChannel(CHANNEL);
            this.channel.onmessage = (event) => this.received(event.data);
        }

        this.shown = (event) => {
            if (event.persisted) {
                this.refresh();
            }
        };
        this.resumed = () => this.refresh();
        window.addEventListener('pageshow', this.shown);
        document.addEventListener('resume', this.resumed);
    }

    disconnect() {
        this.channel?.close();
        this.channel = undefined;
        window.removeEventListener('pageshow', this.shown);
        document.removeEventListener('resume', this.resumed);
    }

    async submit(event) {
        if (this.submittingNatively) {
            return;
        }

        event.preventDefault();
        const form = event.target;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form, event.submitter ?? undefined),
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`The consent was refused with status ${response.status}.`);
            }

            const answer = await response.json();
            const forget = Array.isArray(answer.forget) ? answer.forget : [];

            this.channel?.postMessage({ granted: answer.granted, forget });
            this.apply(answer.granted, forget);
        } catch {
            this.submittingNatively = true;
            form.requestSubmit(event.submitter ?? undefined);
        }
    }

    /**
     * A decision another tab made, or the choice read again: applied when it changes anything.
     */
    received(data) {
        if (!names(data?.granted)) {
            return;
        }

        const same =
            data.granted.length === this.grantedValue.length &&
            data.granted.every((category) => this.grantedValue.includes(category));

        if (!same) {
            this.apply(data.granted, Array.isArray(data.forget) ? data.forget : []);
        }
    }

    /**
     * Reads the choice in effect from the page of the choices, for a tab that may have missed a message.
     */
    async refresh() {
        const url = this.urlValue || this.element.querySelector?.('form')?.action;

        if (!url) {
            return;
        }

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });

            if (response.ok) {
                this.received(await response.json());
            }
        } catch {
            // The next return to the tab tries again; the page as it is keeps what it had.
        }
    }

    apply(granted, forget = []) {
        const withdrawn = this.grantedValue.some((category) => !granted.includes(category));

        this.forget(forget);
        this.grantedValue = granted;
        this.dispatch('changed', { detail: { granted } });

        if (withdrawn) {
            window.location.reload();

            return;
        }

        this.activate(granted);

        if (this.dismissValue) {
            this.element.hidden = true;
        }
    }

    forget(entries) {
        for (const entry of entries) {
            const storage = { local_storage: globalThis.localStorage, session_storage: globalThis.sessionStorage }[
                entry?.storage
            ];

            if (!storage || typeof entry.name !== 'string') {
                continue;
            }

            if (!entry.name.endsWith('*')) {
                storage.removeItem(entry.name);

                continue;
            }

            const prefix = entry.name.slice(0, -1);

            for (let index = storage.length - 1; index >= 0; index--) {
                const key = storage.key(index);

                if (key?.startsWith(prefix)) {
                    storage.removeItem(key);
                }
            }
        }
    }

    activate(granted) {
        for (const template of document.querySelectorAll('template[data-privacy-consent]')) {
            if (granted.includes(template.dataset.privacyConsent)) {
                template.replaceWith(document.importNode(template.content, true));
            }
        }
    }
}
