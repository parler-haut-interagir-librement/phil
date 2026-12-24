// The core of ErrorSummary, without Stimulus: the control a link leads to, and what names it on screen.

/** What names a control on screen: the legend of its set, else its first label. */
export function caption(control) {
    return control.closest('fieldset')?.querySelector('legend') ?? control.labels?.[0] ?? null;
}

/** The identifier of the control a link leads to, from its fragment. */
export function targetOf(hash) {
    return decodeURIComponent(hash.slice(1));
}
