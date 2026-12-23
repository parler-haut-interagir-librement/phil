// Names the last field touched when a form is left without being sent, so that the site counts where people give up:
//
//     <form data-controller="phil--forms-bundle--abandonment"
//           data-phil--forms-bundle--abandonment-url-value="/forms/registration/abandonment">
//
// Only the field's name leaves the page, at most once a page, never a value nor an identifier. `pagehide` is the one
// event read: a hidden tab may come back to the form.

import { Controller } from '@hotwired/stimulus';

const FIELD_NAME = /^[^[\]]+\[(?:_confirm_)?([a-z][a-z0-9_]*)\]/;

// The field a control belongs to, `phil_form[team]` and its confirmation `phil_form[_confirm_team]` read as `team`; null
// for any other control: a button, the CSRF token, the spam protection.
export function fieldOf(control) {
    return FIELD_NAME.exec(control?.name ?? '')?.[1] ?? null;
}

export default class extends Controller {
    static values = { url: String };

    connect() {
        this.last = null;
        this.done = false;
        this.touch = (event) => {
            this.last = fieldOf(event.target) ?? this.last;
        };
        this.send = () => {
            this.done = true;
        };
        this.leave = () => this.report();
        this.element.addEventListener('input', this.touch);
        this.element.addEventListener('submit', this.send);
        window.addEventListener('pagehide', this.leave);
    }

    disconnect() {
        this.element.removeEventListener('input', this.touch);
        this.element.removeEventListener('submit', this.send);
        window.removeEventListener('pagehide', this.leave);
    }

    report() {
        if (this.done || null === this.last) {
            return;
        }

        this.done = true;
        navigator.sendBeacon(this.urlValue, new URLSearchParams({ field: this.last }));
    }
}
