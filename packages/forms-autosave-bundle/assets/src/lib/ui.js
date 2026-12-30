// The status and notice a form gets when its template has none: a polite live region the controller writes what it
// did in, and the notice of a restored or newer draft, hidden, with its buttons wired to the controller's actions.

/** The labels in English, for a page that gives none. */
export const ENGLISH = {
    saved: 'Draft saved on this device.',
    savedServer: 'Draft saved.',
    restored: 'Your unsaved input was restored.',
    discarded: 'The draft was discarded.',
    discardFailed: 'The draft could not be discarded: it may come back. Try again.',
    conflict: 'A newer draft was saved from another device or tab.',
    tooLarge: 'This form is too large to be kept as a draft.',
    tooLargeKept:
        'This form is now too large to be kept as a draft. The draft saved before your latest changes is still there.',
    tooLargeServer: 'Kept on this device only: this form is too large to be saved on the server.',
    failed: 'Not saved on the server. Your text stays in this browser.',
    failedUnkept: 'Your text is saved nowhere. Copy it before you leave this page.',
    refused: 'The server refused the draft: you may be signed out. Sign in again in another tab, then try again.',
    lastSaved: 'Last saved on the server: {time}.',
    otherVersion:
        'The draft on the server comes from another version of this form and cannot be shown here. Keep your text to replace it.',
    unavailable: 'Drafts cannot be kept in this browser.',
    discard: 'Discard the draft',
    dismiss: 'Keep it',
    useServer: 'Use the newer draft',
    retry: 'Try again',
};

/** The labels a page gives, each text in place of the English one. */
export function labels(given) {
    const merged = { ...ENGLISH };

    for (const [name, text] of Object.entries(given ?? {})) {
        if (Object.hasOwn(ENGLISH, name) && 'string' === typeof text && '' !== text) {
            merged[name] = text;
        }
    }

    return merged;
}

/** A moment as the page's language writes it: the time, with the date when it is not today. */
export function momentText(moment, now, language) {
    const date = new Date(moment);
    const today = date.toDateString() === new Date(now).toDateString();
    const format = today ? { timeStyle: 'short' } : { dateStyle: 'medium', timeStyle: 'short' };

    try {
        return new Intl.DateTimeFormat(language || undefined, format).format(date);
    } catch {
        // A page may give a language that is not one.
        return new Intl.DateTimeFormat(undefined, format).format(date);
    }
}

/** A button of the notice, hidden or not, wired to the action of its name. */
export function buildButton(doc, texts, identifier, name, hidden) {
    const button = doc.createElement('button');
    button.setAttribute('type', 'button');
    button.setAttribute(`data-${identifier}-target`, name);
    button.setAttribute('data-action', `${identifier}#${name}`);
    button.textContent = texts[name];
    button.hidden = hidden;

    return button;
}

/** The status and the notice, as the bundle's template draws them, for the controller `identifier`. */
export function buildUi(doc, texts, identifier) {
    const target = `data-${identifier}-target`;
    const element = (tag, attributes, text = '') => {
        const node = doc.createElement(tag);

        for (const [name, value] of Object.entries(attributes)) {
            node.setAttribute(name, value);
        }

        node.textContent = text;

        return node;
    };
    const button = (name, hidden) => buildButton(doc, texts, identifier, name, hidden);

    const notice = element('div', { class: 'phil-autosave__notice', role: 'group', [target]: 'notice' });
    notice.hidden = true;
    notice.append(
        element('p', { [target]: 'message' }),
        button('useServer', true),
        button('retry', true),
        button('discard', false),
        button('dismiss', false),
    );
    const root = element('div', { class: 'phil-autosave' });
    root.append(
        element('p', { class: 'phil-autosave__status', role: 'status', 'aria-live': 'polite', [target]: 'status' }),
        notice,
    );

    return root;
}
