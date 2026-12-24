// The core of Carousel, without Stimulus or the DOM: where a key moves, where a scroll stands, the names of the slides.

/** The direction a key moves in, along the axis of the carousel and the direction of the page; 0 for any other key. */
export function direction(key, { vertical = false, rtl = false } = {}) {
    if (vertical) {
        return { ArrowDown: 1, ArrowUp: -1 }[key] ?? 0;
    }

    return { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[key] ?? 0;
}

/** Where a scroll stands: at the start, at the end, and on which of `count` slides of `size` pixels. */
export function standing(position, max, size, count) {
    const distance = Math.abs(position);

    return {
        atStart: distance <= 1,
        atEnd: distance >= max - 1,
        index: size > 0 ? Math.min(count - 1, Math.max(0, Math.round(distance / size))) : 0,
    };
}

/** The name of the slide at `index` (from 0) of `count`: `template` with `{index}` from 1 and `{count}`. */
export function slideLabel(template, index, count) {
    return template.replaceAll('{index}', String(index + 1)).replaceAll('{count}', String(count));
}
