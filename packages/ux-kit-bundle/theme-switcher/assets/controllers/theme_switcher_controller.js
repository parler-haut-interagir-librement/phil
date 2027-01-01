import { Controller } from '@hotwired/stimulus';
import { choice, scopedTheme, stored, THEMES } from './theme_switcher_core.js';

/*
 * The choice of the colour scheme: it checks the stored choice, shows the group, and writes each new choice in the
 * storage of the browser and on the root, `data-theme`, which phil-ux reads; the system's removes both. A choice made
 * in another tab follows here.
 *
 * With the value `scope`, the id of an element of the page, the scheme is that of this element alone, and nothing is
 * stored. The group stays hidden while the element is not there.
 */

const storage = () => globalThis.localStorage;

/** The choices the storage refused, by key: a switcher that comes back in the same page, after a Turbo visit, finds them. */
const kept = new Map();

/** Writes the scheme on the root, or on another element, or takes it away for the system's. */
export function apply(theme, element = document.documentElement) {
    const { dataset } = element;

    if (THEMES.includes(theme)) {
        dataset.theme = theme;
    } else {
        delete dataset.theme;
    }
}

export default class extends Controller {
    static targets = ['option'];

    static values = { key: { type: String, default: 'theme' }, scope: { type: String, default: '' } };

    #follow = (event) => {
        // The key is null when the other tab emptied the whole storage.
        if (event.key === this.keyValue || event.key === null) {
            kept.delete(this.keyValue);
            this.#show(stored(storage, this.keyValue));
        }
    };

    connect() {
        if (this.scopeValue) {
            this.#connectScope();

            return;
        }

        this.#show(kept.get(this.keyValue) ?? stored(storage, this.keyValue));
        this.element.hidden = false;
        window.addEventListener('storage', this.#follow);
    }

    disconnect() {
        window.removeEventListener('storage', this.#follow);
    }

    choose(event) {
        const theme = choice(event.target.value);

        if (this.scopeValue) {
            const scope = this.#scope();

            if (scope) {
                apply(theme, scope);
                this.dispatch('change', { detail: { theme, scope: this.scopeValue } });
            }

            return;
        }

        try {
            if (theme === 'system') {
                globalThis.localStorage.removeItem(this.keyValue);
            } else {
                globalThis.localStorage.setItem(this.keyValue, theme);
            }

            kept.delete(this.keyValue);
        } catch {
            kept.set(this.keyValue, theme);
        }

        apply(theme);
        this.dispatch('change', { detail: { theme } });
    }

    #scope() {
        return document.getElementById(this.scopeValue);
    }

    #connectScope() {
        const scope = this.#scope();

        if (!scope) {
            return;
        }

        const checked = this.optionTargets.find((option) => option.checked)?.value;
        this.#show(scopedTheme(scope.dataset.theme, checked), scope);
        this.element.hidden = false;
    }

    #show(theme, element) {
        apply(theme, element);

        for (const option of this.optionTargets) {
            option.checked = option.value === theme;
        }
    }
}
