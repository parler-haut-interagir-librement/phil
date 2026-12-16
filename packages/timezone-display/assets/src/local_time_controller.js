// The local time controller, registered as `phil--timezone-display--local-time`, on a `<time>` element that
// LocalTimeFormatter gave its attributes. The server has written the time in the zone it knows; the controller
// rewrites it in the browser's zone. For an in-person event the venue's time stays, and the browser's time fills the
// `visitor` part, shown only when its offset differs from the venue's. The browser's zone is never sent anywhere.
//
//     <time datetime="2026-12-12T00:00:00Z" data-controller="phil--timezone-display--local-time" …>
//         <span data-phil--timezone-display--local-time-target="text">7:00 PM</span>
//         <abbr data-phil--timezone-display--local-time-target="abbreviation">EST</abbr> in Toronto
//         <span data-phil--timezone-display--local-time-target="visitor" hidden>,
//             <span data-phil--timezone-display--local-time-target="visitorText"></span>
//             <abbr data-phil--timezone-display--local-time-target="visitorAbbreviation"></abbr> for you</span>
//     </time>

import { Controller } from '@hotwired/stimulus';

import { browserZone, knownLocale, offset, write } from './zones.js';

export default class extends Controller {
    static targets = ['text', 'abbreviation', 'visitor', 'visitorText', 'visitorAbbreviation'];

    static values = {
        zone: String,
        attendance: String,
        locale: String,
        dateStyle: { type: String, default: 'medium' },
        timeStyle: { type: String, default: 'short' },
    };

    connect() {
        const zone = browserZone();
        const instant = new Date(this.element.getAttribute('datetime'));

        if (null === zone || Number.isNaN(instant.getTime())) {
            return;
        }

        const written = write(instant, zone, knownLocale(this.localeValue), this.dateStyleValue, this.timeStyleValue);

        if ('in-person' !== this.attendanceValue) {
            this.fill(this.textTargets, written.text);
            this.fill(this.abbreviationTargets, written.abbreviation);

            return;
        }

        const differs = offset(instant, zone) !== offset(instant, this.zoneValue);
        this.fill(this.visitorTextTargets, written.text);
        this.fill(this.visitorAbbreviationTargets, written.abbreviation);

        for (const target of this.visitorTargets) {
            target.hidden = !differs;
        }
    }

    fill(targets, text) {
        for (const target of targets) {
            target.textContent = text;
        }
    }
}
