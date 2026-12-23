import { Controller } from '@hotwired/stimulus';

/*
 * A sub-menu on a nested popover: the pointer opens and closes it after the delays asked for; the keyboard goes through
 * the controller of the menu that holds it.
 */
export default class extends Controller {
    static targets = ['trigger', 'content'];

    static values = {
        openDelay: { type: Number, default: 0 },
        closeDelay: { type: Number, default: 0 },
    };

    #timer = null;

    disconnect() {
        clearTimeout(this.#timer);
    }

    show() {
        this.#after(this.openDelayValue, () => {
            if (!this.contentTarget.matches(':popover-open')) {
                this.contentTarget.showPopover({ source: this.triggerTarget });
            }
        });
    }

    hide() {
        this.#after(this.closeDelayValue, () => {
            if (this.contentTarget.matches(':popover-open')) {
                this.contentTarget.hidePopover();
            }
        });
    }

    sync(event) {
        const open = event.newState === 'open';
        const state = open ? 'open' : 'closed';

        this.contentTarget.dataset.state = state;
        this.triggerTarget.dataset.state = state;
        this.triggerTarget.setAttribute('aria-expanded', String(open));
    }

    #after(delay, action) {
        clearTimeout(this.#timer);

        if (delay > 0) {
            this.#timer = setTimeout(action, delay);
        } else {
            action();
        }
    }
}
