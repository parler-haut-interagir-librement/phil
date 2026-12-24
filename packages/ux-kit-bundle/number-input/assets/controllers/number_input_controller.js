import { Controller } from '@hotwired/stimulus';
import { blocked } from './number_input_core.js';

/*
 * The two buttons of a number field: each steps it as its arrows would, tells the page, and stops at its limit.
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
        const input = this.inputTarget;
        const { down, up } = blocked(input.valueAsNumber, input);

        this.decrementTarget.disabled = down;
        this.incrementTarget.disabled = up;
    }

    #step(method) {
        const input = this.inputTarget;
        input[method]();
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        this.refresh();
    }
}
