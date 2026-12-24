// The core of Tag, without Stimulus or the DOM: where the focus goes once a tag is taken away.

/** The button of the next tag, else that of the previous one, else null: the list then takes the focus. */
export function beside(next, previous) {
    return next ?? previous ?? null;
}
