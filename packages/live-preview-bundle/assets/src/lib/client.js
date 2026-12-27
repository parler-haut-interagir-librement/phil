// The requests for previews: the text input of the form, sent as pairs so that no field is dropped on the way. Files
// and passwords are never sent. A failed request is answered as such, never thrown, unless it was aborted.

import { isSignedOut, signedOutKey } from './diagnosis.js';

export const HEADER = 'X-Phil-Live-Preview';

/** The names and values of the form, without its files, passwords and hidden method. */
export function pairsOf(form, FormDataClass = globalThis.FormData) {
    const secrets = new Set(['_method']);

    for (const element of form.elements) {
        // A password shown by its button is a text field: `autocomplete` still tells it.
        if ('password' === element.type || /password|one-time-code/.test(element.autocomplete ?? '')) {
            secrets.add(element.name);
        }
    }

    return [...new FormDataClass(form)].filter(([name, value]) => 'string' === typeof value && !secrets.has(name));
}

/** `{status: 'ok', html, checks}`, or `{status: 'gone' | 'tooLarge' | 'session' | 'cookies' | 'failed'}`. */
export async function requestPreview(url, fields, signal, fetcher = globalThis.fetch) {
    try {
        const response = await fetcher(url, {
            method: 'POST',
            headers: { [HEADER]: '1', Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ fields }),
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'manual',
            signal,
        });

        if (200 === response.status) {
            const body = await response.json();

            return 'string' === typeof body?.html
                ? { status: 'ok', html: body.html, checks: Array.isArray(body.checks) ? body.checks : null }
                : { status: 'failed' };
        }

        if (isSignedOut(response)) {
            return { status: await signedOutKey() };
        }

        return { status: { 404: 'gone', 413: 'tooLarge' }[response.status] ?? 'failed' };
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }

        return { status: 'failed' };
    }
}
