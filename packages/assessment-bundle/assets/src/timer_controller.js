// The timer controller, registered as `phil--assessment-bundle--timer`, on the form of an attempt with a time limit.
// The server gives the seconds left; the controller counts them down where they are shown, without a live region, and
// says the time aloud through its `announcer` target, a status region, only at 10, 5 and 1 minutes left and when the
// time runs out. At zero it sends the attempt with its `submit` button; the server closes the attempt at its deadline
// whether the page sends it or not, and keeps the answers recorded before.
//
//     <form data-controller="phil--assessment-bundle--timer" data-phil--assessment-bundle--timer-seconds-value="600"
//           data-phil--assessment-bundle--timer-messages-value='{"10": "10 minutes left.", "0": "The time has run out."}'>
//         <time data-phil--assessment-bundle--timer-target="display">10:00</time>
//         <p class="isVisuallyHidden" role="status" data-phil--assessment-bundle--timer-target="announcer"></p>
//         <button type="submit" name="action" value="submit" data-phil--assessment-bundle--timer-target="submit">
//     </form>

import { Controller } from '@hotwired/stimulus';

import { announcement, format, remaining } from './clock.js';

export default class extends Controller {
    static targets = ['display', 'announcer', 'submit'];

    // `messages` holds what is said at each announced minute and at 0, translated by the page.
    static values = { seconds: Number, messages: Object };

    connect() {
        this.startedAt = Date.now();
        this.left = this.secondsValue;
        this.interval = window.setInterval(() => this.tick(), 1000);
    }

    disconnect() {
        window.clearInterval(this.interval);
    }

    tick() {
        const before = this.left;
        this.left = remaining(this.secondsValue, this.startedAt, Date.now());

        if (this.hasDisplayTarget) {
            this.displayTarget.textContent = format(this.left);
            this.displayTarget.setAttribute('datetime', `PT${this.left}S`);
        }

        const minutes = announcement(before, this.left);

        if (null !== minutes && this.hasAnnouncerTarget) {
            this.announcerTarget.textContent = this.messagesValue[String(minutes)] ?? '';
        }

        if (0 === this.left) {
            window.clearInterval(this.interval);

            if (this.hasSubmitTarget && 0 !== before) {
                this.element.requestSubmit(this.submitTarget);
            }
        }
    }
}
