import { Controller } from '@hotwired/stimulus';
import { action, found, moved, TYPING } from './tree_core.js';

const ITEM = '[role="treeitem"]';

/*
 * A tree on the WAI-ARIA pattern: one stop of the Tab key, the arrows mirrored right to left, a branch opened and
 * closed in place, Home, End, a search by first letters, Enter and the Space bar choosing. `tree:select` carries the
 * value of the item chosen.
 */
export default class extends Controller {
    static targets = ['item', 'toggle', 'link'];

    #typed = '';
    #typing = null;

    connect() {
        const first = this.itemTargets.find((item) => item.getAttribute('aria-selected') === 'true') ?? this.itemTargets[0];
        this.#rove(first);
    }

    disconnect() {
        clearTimeout(this.#typing);
    }

    navigate(event) {
        const item = event.target.closest(ITEM);

        if (!item || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        if (this.#handle(event.key, item)) {
            event.preventDefault();
            event.stopPropagation();
        }
    }

    activate(event) {
        const item = event.target.closest(ITEM);

        if (!item) {
            return;
        }

        this.#focus(item);

        if (this.toggleTargets.includes(event.target)) {
            this.#flip(item);

            return;
        }

        this.#choose(item);
        this.#flip(item);
    }

    #handle(key, item) {
        const asked = action(key, { rtl: getComputedStyle(this.element).direction === 'rtl' });
        const visible = this.#visible();
        const index = visible.indexOf(item);

        switch (asked) {
            case null:
                return false;
            case 'open':
                this.#forward(item, visible[index + 1]);
                break;
            case 'close':
                this.#back(item);
                break;
            case 'choose':
                this.#enter(item);
                break;
            case 'search':
                this.#search(key, visible, index);
                break;
            default:
                this.#focus(visible[moved(asked, index, visible.length)]);
        }

        return true;
    }

    #forward(item, next) {
        const expanded = item.getAttribute('aria-expanded');

        if (expanded === 'false') {
            item.setAttribute('aria-expanded', 'true');
        } else if (expanded === 'true') {
            this.#focus(next);
        }
    }

    #back(item) {
        if (item.getAttribute('aria-expanded') === 'true') {
            item.setAttribute('aria-expanded', 'false');
        } else {
            this.#focus(item.parentElement.closest(ITEM));
        }
    }

    #enter(item) {
        const link = this.linkTargets.find((candidate) => candidate.closest(ITEM) === item);

        if (link) {
            link.click();
        } else {
            this.#choose(item);
            this.#flip(item);
        }
    }

    #search(key, visible, index) {
        clearTimeout(this.#typing);
        this.#typed += key.toLowerCase();
        this.#typing = setTimeout(() => {
            this.#typed = '';
        }, TYPING);

        this.#focus(
            visible[
                found(
                    visible.map((item) => item.textContent),
                    this.#typed,
                    index,
                )
            ],
        );
    }

    #visible() {
        return this.itemTargets.filter((item) => !item.parentElement.closest(`${ITEM}[aria-expanded="false"]`));
    }

    #flip(item) {
        const expanded = item.getAttribute('aria-expanded');

        if (expanded !== null) {
            item.setAttribute('aria-expanded', String(expanded !== 'true'));
        }
    }

    #choose(item) {
        for (const other of this.itemTargets) {
            other.setAttribute('aria-selected', String(other === item));
        }

        this.dispatch('select', { detail: { value: item.dataset.value } });
    }

    #focus(item) {
        if (item) {
            this.#rove(item);
            item.focus();
        }
    }

    #rove(current) {
        for (const item of this.itemTargets) {
            item.tabIndex = item === current ? 0 : -1;
        }
    }
}
