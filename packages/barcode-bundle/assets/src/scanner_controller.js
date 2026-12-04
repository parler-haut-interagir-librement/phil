/*
 * The Stimulus controller of phil/barcode-bundle, on the scanner field `barcode_scanner()` renders:
 *
 *     <div data-controller="phil--barcode-bundle--scanner"
 *          data-action="keydown->phil--barcode-bundle--scanner#escape"
 *          data-phil--barcode-bundle--scanner-prefix-value=""
 *          data-phil--barcode-bundle--scanner-group-separator-value="~"
 *          data-phil--barcode-bundle--scanner-camera-value="true"
 *          data-phil--barcode-bundle--scanner-announcement-value="Code read: %code%">
 *         <label for="code">Scan a code</label>
 *         <input id="code" data-phil--barcode-bundle--scanner-target="input"
 *                data-action="keydown->phil--barcode-bundle--scanner#key">
 *         <button type="button" hidden data-phil--barcode-bundle--scanner-target="camera"
 *                 data-action="phil--barcode-bundle--scanner#toggle">Scan with the camera</button>
 *         <p role="status" aria-live="polite" data-phil--barcode-bundle--scanner-target="status"></p>
 *     </div>
 *
 * A handheld scanner types the code in the field as a keyboard does, then Enter, or Tab when the field is set so;
 * a person may type it the same way. When the browser offers the Barcode Detection API and a camera, the camera
 * button shows: it films until a code is seen, Escape or the button again stopping it. Either way the code, its
 * prefix taken off and its stand-in for the group separator replaced, is put in the field, announced in the live
 * region, and dispatched as `scanned` with `{code, source, symbology}`; the form is sent when `submit` is set.
 * Focus stays in, or comes back to, the field.
 */
import { Controller } from '@hotwired/stimulus';
import { announcement, formats, normalize, symbology } from './scanner.js';

/** The pause between two looks at the film, in milliseconds. */
const INTERVAL = 200;

export default class extends Controller {
    static targets = ['input', 'camera', 'status'];

    static values = {
        prefix: String,
        groupSeparator: String,
        suffixKey: { type: String, default: 'Enter' },
        camera: { type: Boolean, default: true },
        submit: Boolean,
        announcement: { type: String, default: 'Code read: %code%' },
        cameraError: { type: String, default: 'The camera could not be opened.' },
        startLabel: { type: String, default: 'Scan with the camera' },
        stopLabel: { type: String, default: 'Stop the camera' },
    };

    stream = null;
    timer = null;
    detector = null;
    film = null;

    async connect() {
        const window = this.element.ownerDocument.defaultView;

        if (
            !this.cameraValue ||
            !this.hasCameraTarget ||
            !window?.BarcodeDetector ||
            !window.navigator?.mediaDevices?.getUserMedia
        ) {
            return;
        }

        try {
            const supported = formats(await window.BarcodeDetector.getSupportedFormats());

            if (supported.length > 0) {
                this.detector = new window.BarcodeDetector({ formats: supported });
                this.cameraTarget.hidden = false;
            }
        } catch (error) {
            this.dispatch('failed', { detail: error });
        }
    }

    disconnect() {
        this.stop();
        this.film?.remove();
        this.film = null;
    }

    key(event) {
        if (event.key !== this.suffixKeyValue || event.isComposing) {
            return;
        }

        event.preventDefault();
        this.read(this.inputTarget.value, 'keyboard', null);
    }

    toggle() {
        if (this.stream === null) {
            return this.start();
        }

        this.stop();
        this.inputTarget.focus();

        return Promise.resolve();
    }

    async start() {
        if (this.detector === null || this.stream !== null) {
            return;
        }

        const window = this.element.ownerDocument.defaultView;

        try {
            this.stream = await window.navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment' },
                audio: false,
            });
        } catch (error) {
            this.say(this.cameraErrorValue);
            this.dispatch('failed', { detail: error });

            return;
        }

        const video = this.video();
        video.srcObject = this.stream;
        video.hidden = false;
        await video.play?.();
        this.cameraTarget.textContent = this.stopLabelValue;
        this.cameraTarget.setAttribute('aria-pressed', 'true');
        this.look(video);
    }

    stop() {
        if (this.timer !== null) {
            this.element.ownerDocument.defaultView.clearTimeout(this.timer);
            this.timer = null;
        }

        if (this.stream !== null) {
            for (const track of this.stream.getTracks()) {
                track.stop();
            }

            this.stream = null;
        }

        if (this.film !== null) {
            this.film.hidden = true;
            this.film.srcObject = null;
        }

        if (this.hasCameraTarget) {
            this.cameraTarget.textContent = this.startLabelValue;
            this.cameraTarget.setAttribute('aria-pressed', 'false');
        }
    }

    escape(event) {
        if (event.key === 'Escape' && this.stream !== null) {
            event.preventDefault();
            this.stop();
            this.inputTarget.focus();
        }
    }

    look(video) {
        this.timer = this.element.ownerDocument.defaultView.setTimeout(async () => {
            this.timer = null;

            if (this.stream === null) {
                return;
            }

            try {
                const [found] = await this.detector.detect(video);

                if (found !== undefined && this.stream !== null) {
                    this.stop();
                    this.read(found.rawValue, 'camera', symbology(found.format));
                    this.inputTarget.focus();

                    return;
                }
            } catch (error) {
                this.dispatch('failed', { detail: error });
            }

            this.look(video);
        }, INTERVAL);
    }

    read(typed, source, detected) {
        const code = normalize(typed, { prefix: this.prefixValue, groupSeparator: this.groupSeparatorValue });

        if (code === null) {
            return;
        }

        this.inputTarget.value = code;
        this.say(announcement(this.announcementValue, code));
        this.dispatch('scanned', { detail: { code, source, symbology: detected } });

        if (this.submitValue) {
            this.inputTarget.form?.requestSubmit();
        }
    }

    say(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }

    video() {
        if (this.film === null) {
            this.film = this.element.ownerDocument.createElement('video');
            this.film.className = 'phil-barcode-scanner-video';
            this.film.setAttribute('playsinline', '');
            this.film.setAttribute('aria-hidden', 'true');
            this.film.muted = true;
            this.cameraTarget.after(this.film);
        }

        return this.film;
    }
}
