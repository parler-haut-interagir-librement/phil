// The document a preview is written in, the bundle's empty frame: its head is replaced where it differs, so that a
// stylesheet already loaded stays, and its body is morphed by Turbo, so that the scroll and the images stay.

export const MARKER = 'data-phil-live-preview-frame';

/** The names `setAttribute()` takes in every browser; the parser takes others, such as the `@click` of Alpine. */
const ATTRIBUTE = /^[\p{L}_:][\p{L}\p{N}_:.-]*$/u;

/** The document of the frame or window once it is the bundle's own, or null: not loaded yet, or refused. */
export function writable(view) {
    try {
        const doc = view?.document;

        return doc?.documentElement?.hasAttribute(MARKER) && doc.body ? doc : null;
    } catch {
        return null;
    }
}

/** The page parsed, without what runs, leaves the page or takes the focus from the form. */
export function parsePage(html, Parser = globalThis.DOMParser) {
    const page = new Parser().parseFromString(html, 'text/html');

    // The morphing creates the elements with the code of the page of the form: a stream would act and a frame would load.
    for (const element of page.querySelectorAll('script, meta[http-equiv], turbo-stream, turbo-stream-source')) {
        element.remove();
    }

    for (const frame of page.querySelectorAll('turbo-frame[src]')) {
        frame.removeAttribute('src');
    }

    // The policy of the frame runs no `onclick` either; it reads the page after it was parsed here, under another policy.
    for (const element of page.querySelectorAll('*')) {
        for (const { name } of [...element.attributes]) {
            // A name the morphing cannot copy would lose the whole preview; only a script reads it, and none runs.
            if ('autofocus' === name || name.startsWith('on') || !ATTRIBUTE.test(name)) {
                element.removeAttribute(name);
            }
        }
    }

    return page;
}

function copyAttributes(from, to) {
    for (const { name } of [...to.attributes]) {
        if (name !== MARKER && !from.hasAttribute(name)) {
            to.removeAttribute(name);
        }
    }

    for (const { name, value } of [...from.attributes]) {
        if (to.getAttribute(name) !== value) {
            to.setAttribute(name, value);
        }
    }
}

/** Puts the elements of the new head in the old one, in their order, keeping those that did not change. */
export function syncHead(head, next) {
    const kept = new Map();

    for (const element of [...head.children]) {
        const key = element.outerHTML;
        kept.set(key, [...(kept.get(key) ?? []), element]);
    }

    const wanted = [...next.children].map((element) => [element, kept.get(element.outerHTML)?.shift()]);

    // What is gone leaves first: the elements kept then stay where they are.
    for (const elements of kept.values()) {
        for (const element of elements) {
            element.remove();
        }
    }

    let cursor = head.firstElementChild;

    for (const [element, same] of wanted) {
        if (same && same === cursor) {
            cursor = cursor.nextElementSibling;
        } else {
            // Moving a stylesheet loads it again: one is moved only when its order changed.
            head.insertBefore(same ?? head.ownerDocument.importNode(element, true), cursor);
        }
    }
}

export function writePage(doc, html, morphChildren, Parser = globalThis.DOMParser) {
    const page = parsePage(html, Parser);

    copyAttributes(page.documentElement, doc.documentElement);
    syncHead(doc.head, page.head);
    copyAttributes(page.body, doc.body);
    morphChildren(doc.body, page.body);
}

let turbo = null;

/**
 * Turbo's morphing. Importing Turbo starts its navigation on the whole page: it is turned off when the application had
 * not loaded Turbo itself.
 */
export function loadMorph(scope = globalThis, load = () => import('@hotwired/turbo')) {
    turbo ??= (async () => {
        const used = undefined !== scope.Turbo;
        const module = await load();

        if (!used && module.config?.drive) {
            module.config.drive.enabled = false;
        }

        return module.morphChildren;
    })().catch((error) => {
        turbo = null;

        throw error;
    });

    return turbo;
}
