// The browser time zone controller, registered as `phil--timezone-display--browser-time-zone`, on the form that
// offers the browser's zone to an account without one (TimeZoneOffer). The server renders the form `hidden`; the
// controller fills in the zone and shows the form, or leaves it hidden when the browser reports none. Nothing is sent
// until the visitor sends the form: the zone is kept only if they accept.
//
//     <form method="post" hidden data-controller="phil--timezone-display--browser-time-zone">
//         Use <strong data-phil--timezone-display--browser-time-zone-target="name"></strong> as your time zone?
//         <input type="hidden" name="time_zone" data-phil--timezone-display--browser-time-zone-target="field">
//         <button name="answer" value="accept">Yes</button> <button name="answer" value="decline">No</button>
//     </form>

import { Controller } from '@hotwired/stimulus';

import { browserZone } from './zones.js';

export default class extends Controller {
    static targets = ['field', 'name'];

    connect() {
        const zone = browserZone();

        if (null === zone) {
            return;
        }

        for (const field of this.fieldTargets) {
            field.value = zone;
        }

        for (const name of this.nameTargets) {
            name.textContent = zone;
        }

        this.element.hidden = false;
    }
}
