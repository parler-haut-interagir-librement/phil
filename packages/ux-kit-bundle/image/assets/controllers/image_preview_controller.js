import { Controller } from '@hotwired/stimulus';
import { blurred, isPreview } from './image_preview_core.js';

/*
 * The blurred preview of an image while it loads. The template hands it the tiny image in a value and writes no style:
 * the controller paints it behind the image through the CSSOM, which a strict Content Security Policy allows, where a
 * style attribute would be dropped, and takes it away once the image has loaded or failed. An image already loaded or
 * failed, or a value that is no tiny inline image, is left alone.
 */
export default class extends Controller {
    static values = { src: String };

    connect() {
        this.clear = this.clear.bind(this);

        if (this.element.complete || !isPreview(this.srcValue)) {
            return;
        }

        this.element.style.setProperty('background-image', blurred(this.srcValue, Number(this.element.getAttribute('width')), Number(this.element.getAttribute('height'))));
        this.element.addEventListener('load', this.clear, { once: true });
        this.element.addEventListener('error', this.clear, { once: true });
    }

    disconnect() {
        this.clear();
    }

    clear() {
        this.element.style.removeProperty('background-image');
        this.element.removeEventListener('load', this.clear);
        this.element.removeEventListener('error', this.clear);
    }
}
