import { Controller } from '@hotwired/stimulus';

/*
 * A popover on the HTML popover API: the browser opens it from its invoker, closes it on Escape and on a click outside.
 * The controller keeps the state of the panel in its value and its attributes, moves the focus inside, and closes the
 * other popovers of its group. The stylesheet places the panel against what opened it, the `source` of the popover.
 */
export default class extends Controller {
    static targets = ['trigger', 'content'];

    static values = {
        open: { type: Boolean, default: false },
        name: { type: String, default: '' },
    };

    #connected = false;

    connect() {
        this.updateState();
        this.#connected = true;
    }

    disconnect() {
        this.#connected = false;
    }

    toggle(event) {
        // An invoker opens and closes the panel itself; opening again what a click outside just closed is avoided.
        if (event?.currentTarget?.hasAttribute('popovertarget')) {
            return;
        }

        this.openValue = !this.openValue;
    }

    close() {
        this.openValue = false;
    }

    sync(event) {
        this.openValue = event.newState === 'open';
    }

    openValueChanged() {
        if (!this.#connected) {
            return;
        }

        this.updateState();

        if (this.openValue) {
            if (this.nameValue) {
                window.dispatchEvent(
                    new CustomEvent('popover:open', { detail: { name: this.nameValue, source: this.element } }),
                );
            }

            this.#focusContent();
        }
    }

    handleGroupOpen(event) {
        if (
            this.openValue &&
            this.nameValue &&
            event.detail.name === this.nameValue &&
            event.detail.source !== this.element
        ) {
            this.openValue = false;
        }
    }

    handleOutsideClick(event) {
        if (this.openValue && !this.element.contains(event.target)) {
            this.openValue = false;
        }
    }

    handleEscape() {
        if (this.openValue) {
            this.openValue = false;
            this.triggerTargets[0]?.focus();
        }
    }

    updateState() {
        const open = this.openValue;
        const state = open ? 'open' : 'closed';
        const content = this.contentTargets[0];

        this.element.dataset.state = state;

        for (const trigger of this.triggerTargets) {
            trigger.dataset.state = state;
            trigger.setAttribute('aria-expanded', String(open));
        }

        if (content) {
            content.dataset.state = state;

            if (open !== content.matches(':popover-open')) {
                open ? content.showPopover({ source: this.triggerTargets[0] }) : content.hidePopover();
            }
        }
    }

    #focusContent() {
        this.contentTargets[0]
            ?.querySelector(
                '[autofocus], input:not([type="hidden"]), select, textarea, button, a[href], [tabindex]:not([tabindex="-1"])',
            )
            ?.focus();
    }
}
