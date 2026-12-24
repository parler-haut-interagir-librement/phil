import { Controller } from '@hotwired/stimulus';
import { address, isReadable } from './playground_core.js';

/*
 * Renders the example again at each choice: the page of the form, asked for with the choices, gives the scene and the
 * code of the same identifiers. The controls are not touched, so the focus stays where it is. A choice made while
 * another is on its way takes its place; after a failure, the scene stays as it was and the status says so.
 */
export default class extends Controller {
    static targets = ['form', 'status'];

    static values = { updated: String, failed: String };

    #request = null;

    disconnect() {
        this.#request?.abort();
    }

    async update(event) {
        event.preventDefault();
        this.#request?.abort();
        const request = new AbortController();
        this.#request = request;
        this.statusTarget.textContent = '';
        this.#part('stage')?.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(address(this.formTarget.action, [...new FormData(this.formTarget)]), {
                headers: { Accept: 'text/html' },
                signal: request.signal,
            });

            if (!isReadable({ ok: response.ok, url: response.url, type: response.headers.get('Content-Type') }, location.origin)) {
                throw new Error(String(response.status));
            }

            this.#show(await response.text());
            this.statusTarget.textContent = this.updatedValue;
        } catch {
            if (!request.signal.aborted) {
                this.statusTarget.textContent = this.failedValue;
            }
        } finally {
            if (this.#request === request) {
                this.#part('stage')?.removeAttribute('aria-busy');
            }
        }
    }

    #part(name, page = document) {
        return page.getElementById(`${this.element.id}-example-${name}`);
    }

    /** The page was rendered by this site, its template escaping every choice; a script parsed so never runs. */
    #show(html) {
        const page = new DOMParser().parseFromString(html, 'text/html');
        const stage = this.#part('stage', page);

        if (!stage) {
            throw new Error('The page has no such example.');
        }

        this.#part('stage').replaceChildren(...stage.childNodes);
        this.#part('code')?.replaceChildren(...(this.#part('code', page)?.childNodes ?? []));
    }
}
