import { Controller } from '@hotwired/stimulus';
import { choice, stored, THEMES } from './theme_switcher_core.js';

/*
 * The choice of the colour scheme: it checks the stored choice, shows the group, and writes each new choice in the
 * storage of the browser and on the root, `data-theme`, which phil-ux reads; the system's removes both. A choice made
 * in another tab follows here.
 */

const storage = () => globalThis.localStorage;

/** Writes the scheme on the root, or takes it away for the system's. */
export function apply(theme) {
    const dataset = document.documentElement.dataset;

    if (THEMES.includes(theme)) {
        dataset.theme = theme;
    } else {
        delete dataset.theme;
    }
}

export default class extends Controller {
    static targets = ['option'];

    static values = { key: { type: String, default: 'theme' } };

    #follow = (event) => {
        if (event.key === this.keyValue) {
            this.#show(stored(storage, this.keyValue));
        }
    };

    connect() {
        this.#show(stored(storage, this.keyValue));
        this.element.hidden = false;
        window.addEventListener('storage', this.#follow);
    }

    disconnect() {
        window.removeEventListener('storage', this.#follow);
    }

    choose(event) {
        const theme = choice(event.target.value);

        try {
            if (theme === 'system') {
                globalThis.localStorage.removeItem(this.keyValue);
            } else {
                globalThis.localStorage.setItem(this.keyValue, theme);
            }
        } catch {
            // The storage is refused: the choice holds for this page alone.
        }

        apply(theme);
        this.dispatch('change', { detail: { theme } });
    }

    #show(theme) {
        apply(theme);

        for (const option of this.optionTargets) {
            option.checked = option.value === theme;
        }
    }
}
