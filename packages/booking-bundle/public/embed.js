/*
 * <phil-booking src="https://example.org/booking/consultation" label="Book a consultation"></phil-booking>
 *
 * Shows a booking page of another site in a frame as tall as the page. The site of the page names this one in
 * `phil_booking.page.embed_origins`; otherwise the browser shows nothing. The link inside the element, if any, stays for
 * whoever has no JavaScript.
 */
(() => {
    const TALLEST = 10000;

    class PhilBooking extends HTMLElement {
        static observedAttributes = ['src', 'label'];

        #frame = null;

        #origin = '';

        #resize = (event) => {
            if (event.source !== this.#frame?.contentWindow || event.origin !== this.#origin) {
                return;
            }

            const { type, height } = event.data ?? {};

            if (type === 'phil-booking:height' && Number.isFinite(height) && height > 0) {
                this.#frame.style.height = `${Math.min(height, TALLEST)}px`;
            }
        };

        connectedCallback() {
            window.addEventListener('message', this.#resize);
            this.#show();
        }

        disconnectedCallback() {
            window.removeEventListener('message', this.#resize);
        }

        attributeChangedCallback() {
            if (this.isConnected) {
                this.#show();
            }
        }

        #show() {
            let address;

            try {
                address = new URL(this.getAttribute('src') ?? '', document.baseURI);
            } catch {
                return;
            }

            if (address.protocol !== 'https:' && address.protocol !== 'http:') {
                return;
            }

            if (this.#frame === null) {
                this.#frame = document.createElement('iframe');
                this.#frame.style.cssText = 'border:0;display:block;height:40rem;width:100%';
                this.#frame.referrerPolicy = 'strict-origin-when-cross-origin';
            }

            this.#origin = address.origin;
            this.#frame.title = this.getAttribute('label') || 'Booking';

            if (this.#frame.src !== address.href) {
                this.#frame.src = address.href;
            }

            if (this.#frame.parentNode !== this) {
                this.replaceChildren(this.#frame);
            }
        }
    }

    if (!customElements.get('phil-booking')) {
        customElements.define('phil-booking', PhilBooking);
    }
})();
