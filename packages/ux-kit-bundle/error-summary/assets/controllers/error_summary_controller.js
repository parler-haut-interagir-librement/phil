import { Controller } from '@hotwired/stimulus';
import { caption, targetOf } from './error_summary_core.js';

/*
 * Takes the focus once shown. A link focuses its control and scrolls the legend of its set, or else its label, into
 * view: the jump of the browser to the control alone would leave the question above the top of the screen, and would
 * not focus the control. A control too far from its caption to share the screen with it is the one shown.
 */
export default class extends Controller {
    static values = { focus: { type: Boolean, default: true } };

    connect() {
        if (this.focusValue) {
            this.element.focus();
        }
    }

    follow(event) {
        const control = document.getElementById(targetOf(event.currentTarget.hash));

        if (control === null) {
            return;
        }

        event.preventDefault();
        // At once, even on a page that scrolls smoothly: the second call reads where the first one ended.
        (caption(control) ?? control).scrollIntoView({ behavior: 'instant' });
        control.scrollIntoView({ behavior: 'instant', block: 'nearest', inline: 'nearest' });
        control.focus({ preventScroll: true });
    }
}
