import { FakeElement } from './fake.mjs';

/** A number field, as far as NumberInput asks: the steps of the browser, counted from `min`, else from the first value. */
export class FakeNumber extends FakeElement {
    constructor({ value = '', min = '', max = '', step = '', disabled = false, readOnly = false } = {}) {
        super({ tagName: 'INPUT' });
        Object.assign(this, { value, defaultValue: value, min, max, step, disabled, readOnly });
    }

    get valueAsNumber() {
        return this.value === '' ? Number.NaN : Number(this.value);
    }

    /** A copy starts from the first value, so that the value of the moment has to be given to it. */
    cloneNode() {
        return new FakeNumber({ ...this, value: this.defaultValue });
    }

    removeAttribute(name) {
        this[name] = '';
    }

    stepUp() {
        this.#move(1);
    }

    stepDown() {
        this.#move(-1);
    }

    #move(way) {
        if (this.step === 'any') {
            throw new Error('InvalidStateError');
        }

        const step = Number(this.step) || 1;
        const base = Number(this.min === '' ? this.defaultValue : this.min);
        const from = Number(this.value);
        const least = this.min === '' ? Number.NEGATIVE_INFINITY : base;
        const most = this.max === '' ? Number.POSITIVE_INFINITY : base + Math.floor((Number(this.max) - base) / step) * step;
        const steps = (from - base) / step;
        const next = base + (Number.isInteger(steps) ? steps + way : way > 0 ? Math.ceil(steps) : Math.floor(steps)) * step;
        const kept = Math.min(Math.max(next, least), most);

        if ((kept - from) * way > 0) {
            this.value = String(kept);
        }
    }
}
