// The core of ColorPicker, without Stimulus or the DOM: the colours a text writes.

/** A colour as `#rrggbb`, from three or six hexadecimal digits with or without `#`; null for anything else. */
export function normalize(text) {
    const digits = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(text.trim())?.[1].toLowerCase();

    if (digits === undefined) {
        return null;
    }

    return `#${digits.length === 3 ? [...digits].map((digit) => digit + digit).join('') : digits}`;
}
