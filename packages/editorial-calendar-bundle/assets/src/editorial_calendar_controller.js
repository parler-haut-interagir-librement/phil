// Moves an item of the calendar to another day by dragging it: the hidden form of the page is filled and sent, and the
// server decides. The page of the item does the same without a pointer and without JavaScript.

import { Controller } from '@hotwired/stimulus';

const OVER = 'phil-editorial__day--over';

export default class extends Controller {
    static targets = ['day', 'form'];

    connect() {
        this.dragged = null;
        this.listeners = new AbortController();
        const { signal } = this.listeners;

        this.element.addEventListener('dragstart', (event) => this.start(event), { signal });
        this.element.addEventListener('dragover', (event) => this.over(event), { signal });
        this.element.addEventListener('drop', (event) => this.drop(event), { signal });
        this.element.addEventListener('dragend', () => this.stop(), { signal });
    }

    disconnect() {
        this.listeners.abort();
        this.stop();
    }

    start(event) {
        const entry = event.target instanceof Element ? event.target.closest('[data-item]') : null;

        // Selected text, or a link outside of an item, keeps what the browser does with it.
        if (entry === null || event.target !== entry) {
            return;
        }

        this.dragged = entry;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', entry.dataset.item);
    }

    over(event) {
        const day = this.dayOf(event);
        this.mark(day);

        if (day !== null) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
        }
    }

    drop(event) {
        const day = this.dayOf(event);
        const entry = this.dragged;
        this.stop();

        if (day === null) {
            return;
        }

        event.preventDefault();
        const fields = this.formTarget.elements;
        fields.namedItem('item').value = entry.dataset.item;
        fields.namedItem('revision').value = entry.dataset.revision;
        fields.namedItem('day').value = day.dataset.day;
        this.formTarget.requestSubmit();
    }

    stop() {
        this.dragged = null;
        this.mark(null);
    }

    /** The day under the pointer, or null when the item dragged is already there. */
    dayOf(event) {
        if (this.dragged === null || !(event.target instanceof Element)) {
            return null;
        }

        const day = event.target.closest('[data-day]');

        return day === null || day.contains(this.dragged) ? null : day;
    }

    mark(over) {
        for (const day of this.dayTargets) {
            day.classList.toggle(OVER, day === over);
        }
    }
}
