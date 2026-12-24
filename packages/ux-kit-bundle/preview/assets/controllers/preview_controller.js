import { Controller } from '@hotwired/stimulus';
import { bounds, clamp, widthAfter, widthDragged } from './preview_core.js';

/*
 * The frame of an example, resized by its buttons, by the keys of its handle or by dragging it, and painted in the
 * scheme of its stage. The width goes through the style object, which a strict Content-Security-Policy allows. Without
 * a width chosen, the frame takes all the room, whatever the screen becomes.
 */
export default class extends Controller {
    static targets = ['stage', 'frame', 'handle', 'sizes'];

    static values = { widthLabel: { type: String, default: '{width}' } };

    #width = null;

    #grabbed = null;

    #observer = null;

    connect() {
        this.handleTarget.hidden = false;
        this.sizesTarget.hidden = false;
        this.#show();
        this.#observer = new ResizeObserver(() => this.#show());
        this.#observer.observe(this.stageTarget);
        // The frame may have loaded before the controller was there.
        this.paint();
    }

    disconnect() {
        this.#observer?.disconnect();
        this.drop();
    }

    size({ params }) {
        this.#resize(params.size || null);
    }

    press(event) {
        const width = widthAfter(event.key, this.#shown(), this.#bounds(), { rtl: this.#rtl(), shift: event.shiftKey });

        if (width === null || event.ctrlKey || event.altKey || event.metaKey) {
            return;
        }

        event.preventDefault();
        this.#resize(event.key === 'End' ? null : width);
    }

    grab(event) {
        if (event.button !== 0) {
            return;
        }

        this.#grabbed = { at: event.clientX, width: this.#shown() };
        this.handleTarget.setPointerCapture(event.pointerId);
        // The frame would take the moves of the pointer that passes over it.
        this.frameTarget.style.pointerEvents = 'none';
    }

    drag(event) {
        if (this.#grabbed) {
            this.#resize(widthDragged(this.#grabbed.width, this.#grabbed.at, event.clientX, this.#bounds(), this.#rtl()));
        }
    }

    drop() {
        this.#grabbed = null;
        this.frameTarget.style.pointerEvents = '';
    }

    /** Gives the page of the frame the scheme of the stage; a page of another site is out of reach and stays as it is. */
    paint() {
        const root = this.frameTarget.contentDocument?.documentElement;

        if (root) {
            root.dataset.theme = this.stageTarget.dataset.theme;
        }
    }

    #rtl() {
        return getComputedStyle(this.stageTarget).direction === 'rtl';
    }

    #bounds() {
        return bounds(this.stageTarget.clientWidth - this.handleTarget.offsetWidth);
    }

    #shown() {
        const limits = this.#bounds();

        return clamp(this.#width ?? limits.max, limits);
    }

    #resize(width) {
        this.#width = width;
        this.#show();
    }

    #show() {
        const { min, max } = this.#bounds();
        const width = this.#shown();
        this.frameTarget.style.inlineSize = this.#width === null ? '' : `${width}px`;

        for (const [name, value] of Object.entries({
            'aria-valuemin': min,
            'aria-valuemax': max,
            'aria-valuenow': width,
            'aria-valuetext': this.widthLabelValue.replace('{width}', width),
        })) {
            this.handleTarget.setAttribute(name, String(value));
        }
    }
}
