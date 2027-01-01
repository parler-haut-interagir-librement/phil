/*
 * The Stimulus controller of the listings by distance, on the element of the `distance-sort` controller of
 * phil/geo-bundle: it gives that one the distance chosen, and says in a live region what it found. The visitor's
 * position stays in the browser; choosing another distance measures again from the same one.
 */
import { Controller } from '@hotwired/stimulus';

const SORT = 'phil--geo-bundle--distance-sort';

export default class extends Controller {
    static targets = ['around', 'radius', 'status'];

    static values = { found: String, searching: String, denied: String };

    connect() {
        this.origin = null;
        this.aroundTarget.hidden = false;
    }

    /** Asks the browser where the visitor is, at their request only. */
    locate() {
        const sort = this.sort();

        if (sort === null) {
            this.denied();

            return;
        }

        this.statusTarget.textContent = this.searchingValue;
        this.choose();
        sort.locate();
    }

    /** Another distance: nothing to measure before the visitor gave their position. */
    measure() {
        if (this.origin !== null) {
            this.choose();
            this.sort()?.sortFrom(this.origin);
        }
    }

    sorted({ detail }) {
        this.origin = detail.origin;
        this.statusTarget.textContent = this.foundValue
            .replace('%count%', String(detail.shown))
            .replace('%radius%', this.radiusTarget.value);
    }

    denied() {
        this.statusTarget.textContent = this.deniedValue;
    }

    choose() {
        this.element.setAttribute(`data-${SORT}-radius-value`, String(Number(this.radiusTarget.value) * 1000));
    }

    sort() {
        return this.application.getControllerForElementAndIdentifier(this.element, SORT);
    }
}
