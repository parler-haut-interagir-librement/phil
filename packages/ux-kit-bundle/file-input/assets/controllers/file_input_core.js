// The core of FileInput, without Stimulus or the DOM: the files a field takes, their sizes in words.

/** Whether a file is of the types the attribute `accept` writes: a `.extension`, a `type/*` or a whole media type. */
export function accepted(file, accept) {
    if (accept === '') {
        return true;
    }

    const name = file.name.toLowerCase();
    const type = file.type.toLowerCase();

    return accept
        .toLowerCase()
        .split(',')
        .map((token) => token.trim())
        .some((token) => {
            if (token.startsWith('.')) {
                return name.endsWith(token);
            }

            return token.endsWith('/*') ? type.startsWith(token.slice(0, -1)) : type === token;
        });
}

/** A size in the unit that suits it, in the language of the page. */
export function sizeText(bytes, locale) {
    const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
    const power = Math.min(units.length - 1, Math.floor(Math.log(Math.max(bytes, 1)) / Math.log(1024)));

    return new Intl.NumberFormat(locale, { style: 'unit', unit: units[power], maximumFractionDigits: 1 }).format(
        bytes / 1024 ** power,
    );
}

/** The files a field keeps of those given: of its types, no larger than `maxSize` unless it is 0, one alone without `multiple`. */
export function sifted(files, { accept = '', maxSize = 0, multiple = false } = {}) {
    const fitting = files.filter((file) => accepted(file, accept) && (maxSize === 0 || file.size <= maxSize));

    return multiple ? fitting : fitting.slice(0, 1);
}
