// OKLCH colours, without Stimulus or the DOM: what a text says, what a screen can show. The matrices are those of the
// published definition of OKLab, as in `Phil\UxCss\Color\Oklch`; the server has the last word on a colour.

/** What rounding a colour to the digits written may add to a linear channel, as in `Phil\ThemeBuilder\ColorInput`. */
const TOLERANCE = 0.0005;

/** The largest chroma of the slider: no colour of sRGB or Display P3 goes further. */
export const MAX_CHROMA = 0.4;

/** A colour `{ lightness, chroma, hue }` from `#rgb`, `#rrggbb` or `oklch(L C H)`; null for anything else. */
export function parse(text) {
    const written = text.trim().toLowerCase();
    const hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/.exec(written)?.[1];

    if (hex !== undefined) {
        return fromHex(hex);
    }

    const number = '([+-]?(?:\\d+\\.?\\d*|\\.\\d+))';
    const parts = new RegExp(`^oklch\\(\\s*${number}(%?)\\s+${number}\\s+${number}(?:deg)?\\s*\\)$`).exec(written);

    if (parts === null) {
        return null;
    }

    const colour = {
        lightness: Number(parts[1]) / (parts[2] === '%' ? 100 : 1),
        chroma: Number(parts[3]),
        hue: ((Number(parts[4]) % 360) + 360) % 360,
    };

    return colour.lightness < 0 || colour.lightness > 1 || colour.chroma < 0 ? null : colour;
}

/** The colour as the theme writes it. */
export function format({ lightness, chroma, hue }) {
    return `oklch(${lightness.toFixed(4)} ${chroma.toFixed(4)} ${hue.toFixed(2)})`;
}

/** The colour as `#rrggbb`, each channel clipped to sRGB. */
export function toHex(colour) {
    return `#${toLinearSrgb(colour)
        .map((channel) => Math.min(1, Math.max(0, channel)))
        .map((channel) => (channel <= 0.0031308 ? 12.92 * channel : 1.055 * channel ** (1 / 2.4) - 0.055))
        .map((channel) =>
            Math.round(channel * 255)
                .toString(16)
                .padStart(2, '0'),
        )
        .join('')}`;
}

/** The smallest gamut that holds the colour: `srgb`, `p3`, or null when neither does. */
export function gamut(colour) {
    const srgb = toLinearSrgb(colour);

    if (isInside(srgb)) {
        return 'srgb';
    }

    return isInside(toLinearP3(srgb)) ? 'p3' : null;
}

/** The place of a hue among eight names, from pink around the circle to purple. */
export function hueIndex(hue) {
    const starts = [15, 45, 80, 120, 165, 215, 280, 330];
    const index = starts.findIndex((start) => hue < start);

    return index === -1 ? 0 : index;
}

function isInside(channels) {
    return channels.every((channel) => channel >= -TOLERANCE && channel <= 1 + TOLERANCE);
}

function toLinearSrgb({ lightness, chroma, hue }) {
    const a = chroma * Math.cos((hue * Math.PI) / 180);
    const b = chroma * Math.sin((hue * Math.PI) / 180);
    const l = (lightness + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (lightness - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (lightness - 0.0894841775 * a - 1.291485548 * b) ** 3;

    return [
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];
}

/** Linear sRGB to linear Display P3, both on the D65 white. */
function toLinearP3([red, green, blue]) {
    return [
        0.8224619688 * red + 0.1775380312 * green,
        0.0331941989 * red + 0.9668058011 * green,
        0.0170826307 * red + 0.0723974407 * green + 0.9105199286 * blue,
    ];
}

function fromHex(hex) {
    const digits = hex.length === 3 ? [...hex].map((digit) => digit + digit).join('') : hex;
    const [red, green, blue] = [0, 2, 4]
        .map((start) => Number.parseInt(digits.slice(start, start + 2), 16) / 255)
        .map((channel) => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4));
    const l = Math.cbrt(0.4122214708 * red + 0.5363325363 * green + 0.0514459929 * blue);
    const m = Math.cbrt(0.2119034982 * red + 0.6806995451 * green + 0.1073969566 * blue);
    const s = Math.cbrt(0.0883024619 * red + 0.2817188376 * green + 0.6299787005 * blue);
    const a = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
    const b = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
    const chroma = Math.hypot(a, b);

    return {
        lightness: 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
        chroma: chroma < 0.00005 ? 0 : chroma,
        hue: chroma < 0.00005 ? 0 : ((Math.atan2(b, a) * 180) / Math.PI + 360) % 360,
    };
}
