import { Controller } from '@hotwired/stimulus';

/** How long the tooltip stays once the pointer left, so that it can reach the tooltip (WCAG 1.4.13). */
export const GRACE = 100;

/*
 * A tooltip on a manual popover, in the top layer so that no overflow cuts it. It shows on hover and focus, after the
 * delay asked for, stays while the pointer is on it, and Escape dismisses it from anywhere in the page.
 */
export default class extends Controller {
    static values = {
        delayDuration: { type: Number, default: 0 },
        wrapperSelector: String,
    };

    static targets = ['trigger', 'wrapper'];

    #showTimer = null;
    #hideTimer = null;
    #escape = (event) => {
        if (event.key === 'Escape') {
            this.#conceal();
        }
    };

    disconnect() {
        this.#conceal();
    }

    show() {
        clearTimeout(this.#hideTimer);
        clearTimeout(this.#showTimer);

        if (this.delayDurationValue > 0) {
            this.#showTimer = setTimeout(() => this.#reveal(), this.delayDurationValue);
        } else {
            this.#reveal();
        }
    }

    hide() {
        clearTimeout(this.#showTimer);
        clearTimeout(this.#hideTimer);
        this.#hideTimer = setTimeout(() => this.#conceal(), GRACE);
    }

    get #wrapper() {
        return this.hasWrapperTarget ? this.wrapperTarget : document.querySelector(this.wrapperSelectorValue);
    }

    #reveal() {
        const wrapper = this.#wrapper;

        if (!wrapper || wrapper.matches(':popover-open')) {
            return;
        }

        // A strict policy refuses a style attribute, not a property set by a script.
        wrapper.style.setProperty('--phil-tooltip-offset', `${Number(wrapper.dataset.sideOffset ?? 0)}px`);
        wrapper.showPopover({ source: this.triggerTarget });
        document.addEventListener('keydown', this.#escape);
    }

    #conceal() {
        clearTimeout(this.#showTimer);
        clearTimeout(this.#hideTimer);
        document.removeEventListener('keydown', this.#escape);

        const wrapper = this.#wrapper;

        if (wrapper?.matches(':popover-open')) {
            wrapper.hidePopover();
        }
    }
}
