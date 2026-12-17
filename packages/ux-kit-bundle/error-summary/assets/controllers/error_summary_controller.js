import { Controller } from '@hotwired/stimulus';

/*
 * Takes the focus once shown. A link focuses its control and scrolls the legend of its set, or else its label, into
 * view: the jump of the browser to the control alone would leave the question above the top of the screen, and would
 * not focus the control.
 */
export default class extends Controller {
    static values = { focus: { type: Boolean, default: true } };

    connect() {
        if (this.focusValue) {
            this.element.focus();
        }
    }

    follow(event) {
        const control = document.getElementById(decodeURIComponent(event.currentTarget.hash.slice(1)));

        if (control === null) {
            return;
        }

        event.preventDefault();
        (caption(control) ?? control).scrollIntoView();
        control.focus({ preventScroll: true });
    }
}

/** What names a control on screen: the legend of its set, else its first label. */
export function caption(control) {
    return control.closest('fieldset')?.querySelector('legend') ?? control.labels?.[0] ?? null;
}
