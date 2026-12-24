import { Controller } from '@hotwired/stimulus';
import { action, found, moved, TYPEAHEAD } from './dropdown_menu_core.js';

const isDisabled = (item) => item.dataset.disabled === 'true';

/*
 * A menu on the popover API, opened by its invoker and closed by the browser on Escape and on a click outside, the focus
 * going back to the button. The controller moves the focus between its items and runs their roles; the stylesheet places
 * the menu against its button, the `source` of the popover.
 */
export default class extends Controller {
    static targets = ['trigger', 'content', 'item'];

    static values = { open: { type: Boolean, default: false } };

    #connected = false;
    #focusOnOpen = 'first';
    #typed = '';
    #typedTimer = null;

    connect() {
        this.#apply();
        this.#connected = true;
    }

    disconnect() {
        this.#connected = false;
        clearTimeout(this.#typedTimer);
    }

    itemTargetConnected(item) {
        item.tabIndex = -1;
    }

    toggle(event) {
        if (event?.currentTarget?.hasAttribute('popovertarget')) {
            return;
        }

        this.openValue ? this.close() : this.open();
    }

    open({ focus = 'first' } = {}) {
        this.#focusOnOpen = focus;
        this.openValue = true;
    }

    close({ focus = true } = {}) {
        this.openValue = false;

        if (focus && this.hasTriggerTarget) {
            this.triggerTarget.focus();
        }
    }

    sync(event) {
        this.openValue = event.newState === 'open';
    }

    openValueChanged() {
        if (!this.#connected) {
            return;
        }

        this.#apply();

        if (this.openValue && this.#focusOnOpen) {
            const items = this.#itemsOf(this.contentTarget);
            items[this.#focusOnOpen === 'last' ? items.length - 1 : 0]?.focus();
        }

        this.#focusOnOpen = 'first';
    }

    closeFromItem(event) {
        const item = event.currentTarget;

        if (isDisabled(item)) {
            event.preventDefault();

            return;
        }

        this.#closeAfter(item);
    }

    toggleCheckbox(event) {
        const item = event.currentTarget;

        if (isDisabled(item)) {
            event.preventDefault();

            return;
        }

        const checked = item.getAttribute('aria-checked') !== 'true';
        item.setAttribute('aria-checked', String(checked));
        this.#indicate(item, '[data-checkbox-indicator]', checked);
        this.#closeAfter(item);
    }

    selectRadio(event) {
        const item = event.currentTarget;

        if (isDisabled(item)) {
            event.preventDefault();

            return;
        }

        const group = item.closest('[data-slot="dropdown-menu-radio-group"]');

        if (!group) {
            return;
        }

        group.dataset.value = item.dataset.value;

        for (const radio of group.querySelectorAll('[role="menuitemradio"]')) {
            radio.setAttribute('aria-checked', String(radio === item));
            this.#indicate(radio, '[data-radio-indicator]', radio === item);
        }

        this.#closeAfter(item);
    }

    onTriggerKeydown(event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            this.open({ focus: event.key === 'ArrowDown' ? 'first' : 'last' });
        }
    }

    onContentKeydown(event) {
        const item = event.target.closest('[role^="menuitem"]');
        const menu = item ? item.closest('[role="menu"]') : this.contentTarget;
        const items = this.#itemsOf(menu);
        const index = items.indexOf(item);
        const asked = action(event, { rtl: getComputedStyle(menu).direction === 'rtl' });

        switch (asked) {
            case null:
                break;
            case 'open':
                this.#openSub(event, item);
                break;
            case 'close':
                // The browser gives the focus back only when the outermost popover closes.
                this.#closeSub(event, menu);
                break;
            case 'choose':
                if (item && item.tagName !== 'BUTTON') {
                    event.preventDefault();
                    item.click();
                }

                break;
            case 'leave':
                this.close({ focus: false });
                break;
            case 'search':
                this.#type(event.key, items);
                break;
            default:
                this.#move(event, items[moved(asked, index, items.length)]);
        }
    }

    #itemsOf(menu) {
        return this.itemTargets.filter((item) => item.closest('[role="menu"]') === menu && !isDisabled(item));
    }

    #indicate(item, selector, shown) {
        const indicator = item.querySelector(selector);

        if (indicator) {
            indicator.hidden = !shown;
        }
    }

    #closeAfter(item) {
        if (item.dataset.closeOnSelect === 'true') {
            this.close();
        }
    }

    #move(event, item) {
        event.preventDefault();
        item?.focus();
    }

    #openSub(event, item) {
        if (item?.getAttribute('aria-haspopup') !== 'menu') {
            return;
        }

        event.preventDefault();
        const sub = item.parentElement.querySelector('[role="menu"]');

        if (!sub.matches(':popover-open')) {
            sub.showPopover({ source: item });
        }

        this.#itemsOf(sub)[0]?.focus();
    }

    #closeSub(event, menu) {
        if (menu === this.contentTarget) {
            return;
        }

        event.preventDefault();
        menu.hidePopover();
        menu.parentElement.querySelector('[aria-haspopup="menu"]')?.focus();
    }

    #type(key, items) {
        clearTimeout(this.#typedTimer);
        this.#typed += key.toLocaleLowerCase();
        this.#typedTimer = setTimeout(() => {
            this.#typed = '';
        }, TYPEAHEAD);
        items[
            found(
                items.map((item) => item.textContent),
                this.#typed,
            )
        ]?.focus();
    }

    #apply() {
        const open = this.openValue;
        const state = open ? 'open' : 'closed';

        this.element.dataset.state = state;

        if (this.hasTriggerTarget) {
            this.triggerTarget.dataset.state = state;
            this.triggerTarget.setAttribute('aria-expanded', String(open));
        }

        if (this.hasContentTarget) {
            this.contentTarget.dataset.state = state;

            if (open !== this.contentTarget.matches(':popover-open')) {
                open ? this.contentTarget.showPopover({ source: this.triggerTargets[0] }) : this.contentTarget.hidePopover();
            }
        }
    }
}
