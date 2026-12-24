import { Controller } from '@hotwired/stimulus';
import { textOf } from './copy_button_core.js';

/*
 * Copies a text to the clipboard, says so on the button for a moment and in the live region. The button shows only
 * where the browser can copy.
 */
export default class extends Controller {
    static targets = ['trigger', 'status'];

    static values = {
        text: String,
        source: String,
        label: String,
        copiedLabel: String,
        failedLabel: String,
        duration: { type: Number, default: 2000 },
    };

    #timer = null;

    connect() {
        this.triggerTarget.hidden = !navigator.clipboard;
    }

    disconnect() {
        clearTimeout(this.#timer);
    }

    async copy() {
        try {
            await navigator.clipboard.writeText(this.#text());
            this.#say(this.copiedLabelValue);
            this.dispatch('copied');
        } catch {
            this.#say(this.failedLabelValue);
        }
    }

    #text() {
        return this.sourceValue === '' ? this.textValue : textOf(document.querySelector(this.sourceValue));
    }

    #say(message) {
        clearTimeout(this.#timer);
        this.triggerTarget.textContent = message;
        this.statusTarget.textContent = message;
        this.#timer = setTimeout(() => {
            this.triggerTarget.textContent = this.labelValue;
            this.statusTarget.textContent = '';
        }, this.durationValue);
    }
}
