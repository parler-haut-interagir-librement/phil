// The core of NumberInput, without Stimulus: what a step does to the field.

/**
 * The value a step gives, `method` being `stepUp` or `stepDown`, or null when none is left that way. A copy of the
 * field takes the step, so that the browser counts it from the same base and to the same decimals as the arrows.
 */
export function stepped(input, method) {
    const copy = input.cloneNode();
    copy.value = input.value;

    if (input.step.toLowerCase() === 'any') {
        return steppedByOne(copy, method);
    }

    copy[method]();

    return Object.is(copy.valueAsNumber, input.valueAsNumber) ? null : copy.value;
}

/** Without a step to count by, stepUp() throws where the arrows add one to the value, whatever it is, up to its limit. */
function steppedByOne(copy, method) {
    const { min, max, value } = copy;
    const from = value === '' ? 0 : copy.valueAsNumber;

    // The steps are counted from the lowest value, else from the one the field was given: this one, so that it is kept.
    copy.removeAttribute('min');
    copy.removeAttribute('max');
    copy.defaultValue = value;
    copy.step = '1';
    copy[method]();

    if (max !== '' && copy.valueAsNumber > Number(max)) {
        copy.value = max;
    }

    if (min !== '' && copy.valueAsNumber < Number(min)) {
        copy.value = min;
    }

    const moved = method === 'stepUp' ? copy.valueAsNumber > from : copy.valueAsNumber < from;

    return moved ? copy.value : null;
}
