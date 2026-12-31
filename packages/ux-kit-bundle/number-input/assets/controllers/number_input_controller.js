import { Controller } from '@hotwired/stimulus';
import { stepped } from './number_input_core.js';

/*
 * The two buttons of a number field: each steps it as its arrows would, tells the page, and stops once no step is left.
 * It is then `aria-disabled` rather than `disabled`, which would take the focus from the button just pressed.
 */
export default class extends Controller {
    static targets = ['input', 'decrement', 'increment'];

    connect() {
        this.decrementTarget.hidden = false;
        this.incrementTarget.hidden = false;
        this.refresh();
    }

    decrement() {
        this.#step('stepDown');
    }

    increment() {
        this.#step('stepUp');
    }

    refresh() {
        this.#mark(this.decrementTarget, 'stepDown');
        this.#mark(this.incrementTarget, 'stepUp');
    }

    #mark(button, method) {
        const input = this.inputTarget;
        button.disabled = input.disabled || input.readOnly;
        button.setAttribute('aria-disabled', String(stepped(input, method) === null));
    }

    #step(method) {
        const input = this.inputTarget;
        const value = stepped(input, method);

        if (value !== null) {
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        this.refresh();
    }
}
