// The way from an element of the preview to the field of the form it shows, by the attributes the server writes in
// previews only.

const SELECTOR = '[data-preview-field], [data-preview-block]';
const MAX_PLACES = 100;

function placeOf(element) {
    return { field: element.dataset.previewField ?? null, block: element.dataset.previewBlock ?? null };
}

/** The field and block of the nearest marked element around a node, or null. */
export function placeAround(node) {
    const element = node?.closest ? node : node?.parentElement;
    const marked = element?.closest?.(SELECTOR);

    return marked ? placeOf(marked) : null;
}

/** The fields the document shows, each once, in the order of the page. */
export function fieldsIn(doc) {
    const names = new Set();

    for (const element of doc.querySelectorAll('[data-preview-field]')) {
        names.add(element.dataset.previewField);

        if (names.size >= MAX_PLACES) {
            break;
        }
    }

    return [...names];
}

/**
 * The control the focus can go to for this name, or null: the one that has it, or the first of those under it, as
 * `article[date][year]` and `article[tags][]` are under `article[date]` and `article[tags]`.
 */
export function controlOf(form, name) {
    const controls = [...form.elements].filter(
        (element) => element.name && 'hidden' !== element.type && !element.matches(':disabled'),
    );

    return (
        controls.find((control) => control.name === name) ??
        controls.find((control) => control.name.startsWith(`${name}[`)) ??
        null
    );
}

/** What the form calls the control: the legend of its choices, its label, its accessible name, or its name. */
export function labelOf(control) {
    const choices = 'radio' === control.type || ('checkbox' === control.type && control.name.endsWith('[]'));
    const text =
        (choices ? control.closest('fieldset')?.querySelector('legend')?.textContent : null) ??
        control.labels?.[0]?.textContent ??
        control.getAttribute('aria-label') ??
        '';

    return text.replace(/\s+/g, ' ').trim() || control.name;
}

/** Whether the control took the focus, the collapsed sections around it opened first. */
export function focusControl(control) {
    if (!control) {
        return false;
    }

    for (let details = control.closest('details'); details; details = details.parentElement?.closest('details')) {
        details.open = true;
    }

    control.focus();

    return control.ownerDocument.activeElement === control;
}
