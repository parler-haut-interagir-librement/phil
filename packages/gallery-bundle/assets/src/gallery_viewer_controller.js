// The gallery viewer controller, registered as `phil--gallery-bundle--gallery-viewer`, on a `Gallery` of phil/ux-kit-bundle
// rendered with `lightbox`. While one of its photos is enlarged, the arrow keys, Home and End, or a swipe across the
// photo, close its dialog and open the next one, and the announcer says which photo is shown. Each dialog stays the
// native one of the `Lightbox` recipe: Escape and its close button still close it, and the browser gives the focus
// back to the thumbnail of the photo last shown.
//
//     <div data-controller="phil--gallery-bundle--gallery-viewer"
//          data-phil--gallery-bundle--gallery-viewer-position-text-value="{{ 'gallery.position'|trans }}">
//         <twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page)" />
//         <p data-phil--gallery-bundle--gallery-viewer-target="announcer" class="visually-hidden" aria-live="polite"></p>
//     </div>

import { Controller } from '@hotwired/stimulus';

import { positionText, stepFrom, swipeStep } from './viewer.js';

export default class extends Controller {
    static targets = ['announcer'];

    static values = {
        positionText: { type: String, default: 'Photo {position} of {total}' },
    };

    connect() {
        this.onKey = (event) => this.key(event);
        this.onDown = (event) => this.down(event);
        this.onUp = (event) => this.up(event);
        this.element.addEventListener('keydown', this.onKey);
        this.element.addEventListener('pointerdown', this.onDown);
        this.element.addEventListener('pointerup', this.onUp);
    }

    disconnect() {
        this.element.removeEventListener('keydown', this.onKey);
        this.element.removeEventListener('pointerdown', this.onDown);
        this.element.removeEventListener('pointerup', this.onUp);
    }

    get dialogs() {
        return [...this.element.querySelectorAll('dialog')];
    }

    get rtl() {
        return 'rtl' === getComputedStyle(this.element).direction;
    }

    key(event) {
        const dialogs = this.dialogs;
        const index = dialogs.findIndex((dialog) => dialog.open);

        if (index < 0 || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        const target = stepFrom(event.key, index, dialogs.length, this.rtl);

        if (null !== target) {
            event.preventDefault();
            this.show(dialogs, index, target);
        }
    }

    down(event) {
        this.start = event.target.closest('dialog[open]') ? { x: event.clientX, y: event.clientY } : null;
    }

    up(event) {
        if (null === (this.start ?? null)) {
            return;
        }

        const dialogs = this.dialogs;
        const index = dialogs.findIndex((dialog) => dialog.open);
        const step = swipeStep(event.clientX - this.start.x, event.clientY - this.start.y, this.rtl);
        this.start = null;

        if (index >= 0 && 0 !== step && index + step >= 0 && index + step < dialogs.length) {
            this.show(dialogs, index, index + step);
        }
    }

    show(dialogs, from, to) {
        dialogs[from].close();
        // The dialog gives the focus back, when it closes, to what had it when it opened: the thumbnail of this photo.
        this.element.querySelector(`[commandfor="${CSS.escape(dialogs[to].id)}"]`)?.focus({ preventScroll: true });
        dialogs[to].showModal();

        if (this.hasAnnouncerTarget) {
            this.announcerTarget.textContent = positionText(this.positionTextValue, to, dialogs.length);
        }
    }
}
