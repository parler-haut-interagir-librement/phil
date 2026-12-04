// Locks the read-only placements of a laid-out form as it is filled. The logic controller of phil/form-logic, on the
// same form, computes a variable `@editable:<handle>` for each placement that has an editability condition and
// dispatches what it computed; this controller locks each wrapper whose variable is not true and unlocks the others:
//
//     <form data-controller="phil--field-layout-bundle--lock phil--form-logic--logic"
//           data-phil--form-logic--logic-steps-value="[…]">
//         <div data-field-layout-handle="price">…</div>
//     </form>
//
// A locked control keeps the value it was rendered with, the stored one, as the server keeps it: a text is read-only,
// a checkbox, a radio button or a select ignores the clicks and keys that would change it. Every locked control is
// marked `aria-readonly`. The server judges the submission again whatever the browser sends.

import { Controller } from '@hotwired/stimulus';

export const EDITABLE = '@editable:';

export const LOGIC_EVENT = 'phil--form-logic--logic:change';

const READ_ONLY_TYPES = [
    'text',
    'search',
    'url',
    'tel',
    'email',
    'password',
    'number',
    'date',
    'month',
    'week',
    'time',
    'datetime-local',
];

const KEPT_KEYS = ['Tab', 'Shift', 'Escape'];

// Whether the browser itself keeps the control from being changed under `readonly`.
export function readOnlyCapable(control) {
    return 'TEXTAREA' === control.tagName || ('INPUT' === control.tagName && READ_ONLY_TYPES.includes(control.type));
}

// Puts back the value the control was rendered with; true when it had changed.
export function restore(control) {
    let changed = false;

    if ('checkbox' === control.type || 'radio' === control.type) {
        changed = control.checked !== control.defaultChecked;
        control.checked = control.defaultChecked;
    } else if ('SELECT' === control.tagName) {
        for (const option of Array.from(control.options)) {
            changed = changed || option.selected !== option.defaultSelected;
            option.selected = option.defaultSelected;
        }
    } else {
        changed = control.value !== control.defaultValue;
        control.value = control.defaultValue;
    }

    return changed;
}

export default class extends Controller {
    connect() {
        this.refresh = (event) => this.apply(event.detail?.computed ?? {});
        this.guard = (event) => this.block(event);
        this.element.addEventListener(LOGIC_EVENT, this.refresh);

        for (const type of ['click', 'keydown', 'mousedown']) {
            this.element.addEventListener(type, this.guard, true);
        }
    }

    disconnect() {
        this.element.removeEventListener(LOGIC_EVENT, this.refresh);

        for (const type of ['click', 'keydown', 'mousedown']) {
            this.element.removeEventListener(type, this.guard, true);
        }
    }

    apply(computed) {
        const locked = [];
        let restored = false;

        for (const wrapper of this.element.querySelectorAll('[data-field-layout-handle]')) {
            const handle = wrapper.dataset.fieldLayoutHandle;

            if (!Object.hasOwn(computed, EDITABLE + handle)) {
                continue;
            }

            const lock = true !== computed[EDITABLE + handle];

            if (lock) {
                locked.push(handle);
            }

            for (const control of wrapper.querySelectorAll('input, select, textarea')) {
                restored = (lock ? this.lock(control) : this.unlock(control)) || restored;
            }
        }

        this.dispatch('change', { detail: { locked } });

        // A value put back may change what the conditions after it decide: the logic controller judges again.
        if (restored) {
            this.element.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    lock(control) {
        control.dataset.fieldLayoutLocked = '';
        control.setAttribute('aria-readonly', 'true');

        if (readOnlyCapable(control)) {
            control.readOnly = true;
        }

        return restore(control);
    }

    unlock(control) {
        if (undefined !== control.dataset.fieldLayoutLocked) {
            delete control.dataset.fieldLayoutLocked;
            control.removeAttribute('aria-readonly');
            control.removeAttribute('readonly');
        }

        return false;
    }

    block(event) {
        const control = event.target;

        if (undefined === control?.dataset?.fieldLayoutLocked || readOnlyCapable(control)) {
            return;
        }

        if ('keydown' === event.type && KEPT_KEYS.includes(event.key)) {
            return;
        }

        event.preventDefault();
    }
}
