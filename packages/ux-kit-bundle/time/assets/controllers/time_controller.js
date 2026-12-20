import { Controller } from '@hotwired/stimulus';
import { browserZone, localText } from './time_core.js';

/*
 * Writes the moment of a `time` again in the zone of the browser, once, when it connects; the label, translated by the
 * server, says it is the reader's time. Nothing is announced: the text changes before anyone reads it. What the core
 * cannot write leaves the server's words, which name their own zone. The browser's zone is never sent anywhere.
 */
export default class extends Controller {
    static values = {
        locale: String,
        dateStyle: { type: String, default: 'medium' },
        timeStyle: { type: String, default: 'none' },
        zoneStyle: { type: String, default: 'short' },
        label: String,
    };

    connect() {
        const text = localText(new Date(this.element.getAttribute('datetime')), {
            zone: browserZone(),
            locale: this.localeValue || this.element.closest('[lang]')?.getAttribute('lang') || document.documentElement.lang,
            dateStyle: this.dateStyleValue,
            timeStyle: this.timeStyleValue,
            zoneStyle: this.zoneStyleValue,
            label: this.labelValue,
        });

        if (null !== text) {
            this.element.textContent = text;
        }
    }
}
