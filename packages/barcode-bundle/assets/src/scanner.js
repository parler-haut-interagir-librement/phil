/*
 * What the scanner field does with a code, apart from the DOM: the prefix the scanner types taken off, its stand-in
 * for the group separator made one, and the formats of the browser's Barcode Detection API kept to those the
 * application reads.
 */

/** The group separator, FNC1 in GS1 data. */
export const GROUP_SEPARATOR = '\u001d';

/** The longest code read, as on the server. */
export const MAX_LENGTH = 512;

/** The formats of the Barcode Detection API, by the symbology of phil/barcode they read as. */
const FORMATS = {
    ean_13: 'ean13',
    ean_8: 'ean8',
    upc_a: 'upca',
    upc_e: 'upce',
    code_128: 'code128',
    qr_code: null,
    data_matrix: null,
};

/**
 * The code a scanner typed, its prefix taken off and its stand-in for the group separator replaced; null when
 * nothing is left, or more than 512 characters.
 *
 * @param {string} typed
 * @param {{prefix?: string, groupSeparator?: string}} settings
 */
export function normalize(typed, settings = {}) {
    let code = typed;
    const prefix = settings.prefix ?? '';
    const stand = settings.groupSeparator ?? '';

    if (prefix !== '' && code.startsWith(prefix)) {
        code = code.slice(prefix.length);
    }

    if (stand !== '') {
        code = code.split(stand).join(GROUP_SEPARATOR);
    }

    code = code.replace(/^[\r\n\t ]+|[\r\n\t ]+$/g, '');

    return code === '' || code.length > MAX_LENGTH ? null : code;
}

/**
 * The formats to ask the detector for: those it supports that the application reads, in the order above.
 *
 * @param {string[]} supported what `BarcodeDetector.getSupportedFormats()` gave
 */
export function formats(supported) {
    return Object.keys(FORMATS).filter((format) => supported.includes(format));
}

/**
 * The symbology of phil/barcode a detected format reads as, null for a two-dimensional code.
 *
 * @param {string} format
 */
export function symbology(format) {
    return Object.hasOwn(FORMATS, format) ? FORMATS[format] : null;
}

/**
 * The message a live region announces for a code: `%code%` replaced by it, its group separators shown as spaces.
 *
 * @param {string} template
 * @param {string} code
 */
export function announcement(template, code) {
    return template.split('%code%').join(code.split(GROUP_SEPARATOR).join(' '));
}
