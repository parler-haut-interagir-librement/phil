// The core of NumberInput, without Stimulus or the DOM: which of the two buttons are blocked.

/**
 * Whether the buttons that step down and up are blocked: both when the field is disabled or read only, each once the
 * value is at its limit or beyond. `min` and `max` are the attributes, empty without a limit; `value` is NaN for an
 * empty field, which blocks neither.
 */
export function blocked(value, { min = '', max = '', disabled = false, readOnly = false } = {}) {
    const locked = disabled || readOnly;
    const known = Number.isFinite(value);

    return {
        down: locked || (min !== '' && known && value <= Number(min)),
        up: locked || (max !== '' && known && value >= Number(max)),
    };
}
