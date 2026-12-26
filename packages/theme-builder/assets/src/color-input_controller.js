import { Controller } from '@hotwired/stimulus';
import { format, gamut, hueIndex, MAX_CHROMA, parse, toHex } from './lib/oklch.js';

/** Below this chroma a colour is a grey, whose hue nobody sees. */
const GREY = 0.01;

/*
 * Keeps a colour's text, its three sliders and the colour well in step. The text becomes the field of the form, since
 * the well holds sRGB in 8 bits only; without this script, the well is the field.
 */
export default class extends Controller {
    static targets = ['well', 'panel', 'text', 'lightness', 'chroma', 'hue', 'problem'];
    static values = { name: String, hues: Array, messages: Object };

    connect() {
        this.panelTarget.hidden = false;
        this.wellTarget.removeAttribute('name');
        this.textTarget.name = this.nameValue;

        const colour = parse(this.textTarget.value);

        if (colour !== null) {
            this.#show(colour);
        }
    }

    disconnect() {
        const colour = parse(this.textTarget.value);

        if (colour !== null) {
            this.wellTarget.value = toHex(colour);
        }

        this.panelTarget.hidden = true;
        this.textTarget.removeAttribute('name');
        this.wellTarget.name = this.nameValue;
    }

    pick() {
        this.#write(parse(this.wellTarget.value));
    }

    slide() {
        this.#write({
            lightness: this.lightnessTarget.valueAsNumber,
            chroma: this.chromaTarget.valueAsNumber,
            hue: this.hueTarget.valueAsNumber % 360,
        });
    }

    type() {
        const colour = parse(this.textTarget.value);

        if (colour === null) {
            this.#say(this.messagesValue.unreadable, true);
        } else {
            this.#show(colour);
        }
    }

    #write(colour) {
        this.textTarget.value = format(colour);
        this.#show(colour);
    }

    #show(colour) {
        const { lightness, chroma, hue } = colour;
        const messages = this.messagesValue;
        const inside = gamut(colour);

        this.lightnessTarget.valueAsNumber = lightness;
        this.chromaTarget.valueAsNumber = Math.min(MAX_CHROMA, chroma);
        this.hueTarget.valueAsNumber = hue;
        this.wellTarget.value = toHex(colour);

        this.lightnessTarget.setAttribute(
            'aria-valuetext',
            messages.lightness.replace('%value%', Math.round(lightness * 100)),
        );
        this.chromaTarget.setAttribute('aria-valuetext', chroma.toFixed(3));
        this.hueTarget.setAttribute(
            'aria-valuetext',
            messages.hue
                .replace('%value%', Math.round(hue))
                .replace('%name%', chroma < GREY ? messages.grey : this.huesValue[hueIndex(hue)]),
        );

        if (inside === 'srgb') {
            this.#say('', false);
        } else {
            this.#say(inside === 'p3' ? messages.wide : messages.outside, true);
        }
    }

    #say(message, invalid) {
        // A status is announced again whenever it is written, even with the same words.
        if (this.problemTarget.textContent !== message) {
            this.problemTarget.textContent = message;
        }

        if (invalid) {
            this.textTarget.setAttribute('aria-invalid', 'true');
        } else {
            this.textTarget.removeAttribute('aria-invalid');
        }
    }
}
