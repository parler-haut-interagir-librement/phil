// The core of Highlight, without Stimulus or the DOM: the parts of a text a script marks, as the filter
// `highlight_terms` of the server does. It gives text, never HTML: the caller writes each part with textContent.

const LETTER = '[\\p{L}\\p{N}]';

const LIGATURES = { œ: 'oe', æ: 'ae', ß: 'ss' };

/** A text without its case, its accents or its ligatures. */
const fold = (text) =>
    text
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/[œæß]/gu, (letter) => LIGATURES[letter]);

const words = (terms) => (Array.isArray(terms) ? terms : String(terms ?? '').split(/\s+/u));

/**
 * The text cut into parts, each marked or not, in order: `[{ text: 'Le ', isMatch: false }, …]`. A term only matches a
 * whole word, unless `isWholeWord` is false.
 */
export function highlight(text, terms, { isWholeWord = true } = {}) {
    const patterns = words(terms)
        .map((term) => fold(String(term).trim()))
        .filter((term) => term !== '')
        .sort((a, b) => b.length - a.length)
        .map((term) => RegExp.escape(term));

    if (text === '' || patterns.length === 0) {
        return text === '' ? [] : [{ text, isMatch: false }];
    }

    const letters = Array.from(new Intl.Segmenter().segment(text), ({ segment }) => segment);
    // The letter of the text each unit of the folded text comes from: a ligature gives two, a lone accent none.
    const origins = [];
    let folded = '';

    letters.forEach((letter, index) => {
        const plain = fold(letter);
        folded += plain;
        origins.push(...Array(plain.length).fill(index));
    });

    const any = patterns.join('|');
    const pattern = new RegExp(isWholeWord ? `(?<!${LETTER})(?:${any})(?!${LETTER})` : any, 'gu');
    const parts = [];
    let end = 0;

    for (const match of folded.matchAll(pattern)) {
        const from = Math.max(end, origins[match.index]);
        const to = origins[match.index + match[0].length - 1] + 1;

        if (to <= from) {
            continue;
        }

        if (from > end) {
            parts.push({ text: letters.slice(end, from).join(''), isMatch: false });
        }

        parts.push({ text: letters.slice(from, to).join(''), isMatch: true });
        end = to;
    }

    if (end < letters.length) {
        parts.push({ text: letters.slice(end).join(''), isMatch: false });
    }

    return parts;
}
