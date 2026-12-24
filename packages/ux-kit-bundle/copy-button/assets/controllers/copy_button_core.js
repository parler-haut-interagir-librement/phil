// The core of CopyButton, without Stimulus or the DOM: what a source gives to copy.

/** The value of a field, even empty, else the text of an element; nothing for a source that is not in the page. */
export function textOf(source) {
    return source?.value ?? source?.textContent ?? '';
}
