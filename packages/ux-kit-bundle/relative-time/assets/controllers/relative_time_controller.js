import { Controller } from '@hotwired/stimulus';
import { relativeText } from './relative_time_core.js';

/*
 * The time from now of a `time` element, kept right by one timer, set again when the page comes back. The date of the
 * server follows it, read by screen readers; past the limit and for what cannot be read, it stands alone again.
 */
export default class extends Controller {
    static values = {
        locale: String,
        length: { type: String, default: 'long' },
        limit: { type: Number, default: 0 },
    };

    #timer = null;
    #date = '';
    #visible = () => this.#write();

    connect() {
        this.#date = this.element.textContent;
        document.addEventListener('visibilitychange', this.#visible);
        this.#write();
    }

    /** The date of the server comes back, for the copy of the page Turbo keeps. */
    disconnect() {
        clearTimeout(this.#timer);
        document.removeEventListener('visibilitychange', this.#visible);
        this.element.textContent = this.#date;
    }

    #write() {
        clearTimeout(this.#timer);

        const words = relativeText(Date.parse(this.element.getAttribute('datetime')), Date.now(), {
            locale: this.localeValue || this.element.closest('[lang]')?.getAttribute('lang') || document.documentElement.lang,
            length: this.lengthValue,
            limit: this.limitValue,
        });

        if (null === words) {
            this.element.textContent = this.#date;

            return;
        }

        const date = document.createElement('span');
        date.className = 'isVisuallyHidden';
        date.textContent = ` (${this.#date})`;
        this.element.textContent = words.text;
        this.element.append(date);
        this.#timer = setTimeout(() => this.#write(), words.next);
    }
}
