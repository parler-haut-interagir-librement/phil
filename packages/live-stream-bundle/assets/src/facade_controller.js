// The facade controller, registered as `phil--live-stream-bundle--facade`, on the block FacadeHtml renders for a
// stream on the air. It shows the button, and puts the platform's player in place when the viewer presses it: before
// that, nothing of the platform is fetched.

import { Controller } from '@hotwired/stimulus';

import { offer, reveal } from './reveal.js';

export default class extends Controller {
    static targets = ['button', 'player'];

    connect() {
        offer(this.buttonTarget);
    }

    load() {
        reveal(this.element, this.playerTarget);
    }
}
