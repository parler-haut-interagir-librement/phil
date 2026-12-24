import { Controller } from '@hotwired/stimulus';
import { hasInvokers, hasLightDismiss, isOutside } from './lightbox_core.js';

/*
 * The fallback of a lightbox. Its buttons carry `command` and `commandfor` and its dialog `closedby`: where the
 * browser runs them, the controller does nothing. Where it does not, the controller opens the dialog as a modal from
 * the thumbnail, closes it from its button, and, for `closedby="any"`, on a click on its backdrop.
 */
export default class extends Controller {
    static targets = ['dialog'];

    open() {
        if (!hasInvokers() && !this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    close() {
        if (!hasInvokers() && this.dialogTarget.open) {
            this.dialogTarget.close();
        }
    }

    closeOnClickOutside(event) {
        if (!hasLightDismiss() && event.target === this.dialogTarget && isOutside(event, this.dialogTarget.getBoundingClientRect())) {
            this.dialogTarget.close();
        }
    }
}
