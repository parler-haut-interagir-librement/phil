import { Controller } from '@hotwired/stimulus';

/** Long enough for a slider to stop, short enough to feel live. */
const DELAY = 250;

/*
 * Draws the result again as the colours change. The server computes every theme; the page replaces its result once the
 * new stylesheet is there, so the preview never shows without its colours, and the form keeps the focus.
 */
export default class extends Controller {
    static targets = ['form', 'result', 'status'];
    static values = { url: String, failed: String };

    #timer = null;
    #request = null;
    #stylesheet = null;

    disconnect() {
        clearTimeout(this.#timer);
        this.#request?.abort();
        this.#stylesheet?.remove();
        this.#stylesheet = null;
    }

    change() {
        clearTimeout(this.#timer);
        this.#timer = setTimeout(() => this.#draw(), DELAY);
    }

    async #draw() {
        this.#request?.abort();
        const request = new AbortController();
        this.#request = request;

        const query = new URLSearchParams(new FormData(this.formTarget));

        try {
            const response = await fetch(`${this.urlValue}?${query}`, {
                signal: request.signal,
                headers: { Accept: 'text/html' },
            });

            // A session that ended redirects to a sign-in page, which is no result.
            if (!response.ok || response.redirected) {
                throw new Error(`The preview answered ${response.status}.`);
            }

            const drawn = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = drawn.querySelector(`[data-${this.identifier}-target="result"]`);

            if (next === null) {
                throw new Error('The preview answered another page.');
            }

            const loaded = await this.#load(next.querySelector('link[rel="stylesheet"]')?.getAttribute('href'));

            if (request.signal.aborted) {
                loaded?.remove();
                return;
            }

            const pairsOpen = this.resultTarget.querySelector('details')?.open ?? false;
            const pairs = next.querySelector('details');

            if (pairs !== null) {
                pairs.open = pairsOpen;
            }

            // The stylesheet is there already: a second link to it would paint the result only once loaded in turn.
            next.querySelector('link[rel="stylesheet"]')?.remove();
            this.resultTarget.replaceWith(document.importNode(next, true));
            this.#stylesheet?.remove();
            this.#stylesheet = loaded;
            this.statusTarget.textContent = next.dataset.status ?? '';
        } catch (error) {
            if (error.name !== 'AbortError') {
                // The result still shows the colours before: say so. The button of the form shows what went wrong.
                this.statusTarget.textContent = this.failedValue;
                console.error(error);
            }
        }
    }

    #load(href) {
        if (!href) {
            return null;
        }

        return new Promise((resolve) => {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.addEventListener('load', () => resolve(link), { once: true });
            link.addEventListener('error', () => resolve(link), { once: true });
            document.head.append(link);
        });
    }
}
