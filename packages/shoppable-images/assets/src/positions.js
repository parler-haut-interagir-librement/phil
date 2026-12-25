// The positions of the editor, in hundredths of a percent as Phil\ShoppableImages\Position keeps them, kept apart so
// that Node's test runner reaches them without a DOM.

const WHOLE = 10000;

const DIRECTIONS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

function onImage(hundredths) {
    return Math.max(0, Math.min(WHOLE, Math.round(hundredths)));
}

// The position of a pointer over the rectangle of the image, brought back to its edge when it is outside.
export function fromPointer(clientX, clientY, rect) {
    return {
        left: onImage(((clientX - rect.left) / rect.width) * WHOLE),
        top: onImage(((clientY - rect.top) / rect.height) * WHOLE),
    };
}

// The hundredths a field holds, `.5` included, or null when it is blank or is not a position.
export function fromField(text) {
    const match = /^(?=.)(\d{0,3})(?:[.,](\d{1,2}))?$/.exec(text.trim());

    if (null === match) {
        return null;
    }

    const hundredths = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));

    return hundredths <= WHOLE ? hundredths : null;
}

export function toField(hundredths) {
    return String(hundredths / 100);
}

// One percent an arrow, a tenth with Shift; null for any other key.
export function nudge({ left, top }, key, fine) {
    const direction = Object.hasOwn(DIRECTIONS, key) ? DIRECTIONS[key] : null;

    if (null === direction) {
        return null;
    }

    const step = fine ? 10 : 100;

    return { left: onImage(left + direction[0] * step), top: onImage(top + direction[1] * step) };
}
