// The hotspots controller, registered as `phil--shoppable-images--hotspots`, on the figure ShoppableImageRenderer
// writes. It places each button on the image from its `data-x` and `data-y`, and each card beside its button when it
// opens. It sets the styles through the CSSOM, which a strict Content-Security-Policy allows, unlike a `style`
// attribute in the HTML. The browser opens and closes the cards itself.

import { Controller } from '@hotwired/stimulus';

import { placeCard } from './placement.js';

export default class extends Controller {
    static targets = ['point'];

    connect() {
        this.follow = () => this.position();
        // Capture, since the scroll of an inner container does not bubble.
        window.addEventListener('scroll', this.follow, { capture: true, passive: true });
        window.addEventListener('resize', this.follow);
        // The style sheet puts the buttons over the image, and hides their names from the eye, only from here on.
        this.element.dataset.placed = '';
    }

    disconnect() {
        window.removeEventListener('scroll', this.follow, { capture: true });
        window.removeEventListener('resize', this.follow);
        this.card = null;
    }

    pointTargetConnected(point) {
        point.style.setProperty('--x', point.dataset.x);
        point.style.setProperty('--y', point.dataset.y);
    }

    toggle(event) {
        const card = event.currentTarget;

        if ('open' === event.newState) {
            this.card = card;
            // `beforetoggle` comes before the card has a size; the next frame has it, and is not painted yet.
            requestAnimationFrame(() => this.position());
        } else if (this.card === card) {
            this.card = null;
        }
    }

    position() {
        const card = this.card;
        const point = card && this.pointTargets.find((target) => target.getAttribute('popovertarget') === card.id);

        if (!point) {
            return;
        }

        // The browser centres a popover with `inset: 0; margin: auto`. Measured from the corner: where it was placed
        // last, a window made narrower since would squeeze it.
        Object.assign(card.style, { inset: '0 auto auto 0', margin: '0' });

        const { left, top } = placeCard(point.getBoundingClientRect(), card.getBoundingClientRect(), {
            width: document.documentElement.clientWidth,
            height: window.innerHeight,
        });

        Object.assign(card.style, { left: `${left}px`, top: `${top}px` });
    }
}
