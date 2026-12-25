// Where a card goes, computed from sizes alone, kept apart so that Node's test runner reaches it without a DOM.

// The left and top of a card in the viewport: under its point and centred on it, above it when there is more room
// there, and always inside the viewport, its start visible when the card is larger than it.
export function placeCard(point, card, viewport, gap = 8) {
    const below = point.top + point.height + gap;
    const above = point.top - gap - card.height;
    const roomBelow = viewport.height - below;
    const fitsBelow = card.height + gap <= roomBelow;
    const top = fitsBelow || roomBelow >= point.top ? below : above;

    return {
        left: clamp(point.left + point.width / 2 - card.width / 2, gap, viewport.width - card.width - gap),
        top: clamp(top, gap, viewport.height - card.height - gap),
    };
}

function clamp(value, lowest, highest) {
    return Math.max(lowest, Math.min(value, highest));
}
