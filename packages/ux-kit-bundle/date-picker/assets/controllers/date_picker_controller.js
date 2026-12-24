import { Controller } from '@hotwired/stimulus';
import {
    addMonths,
    allowed,
    clamp,
    destination,
    edge,
    iso,
    monthOf,
    ordered,
    parse,
    shownFrom,
    WEEK,
    weeks,
} from './date_picker_core.js';

/*
 * A month on a grid, in a popover opened by a button beside the date field: the date picker dialog of WAI-ARIA. The
 * arrows move by day and week, mirrored right to left, Home and End to the ends of the week, Page Up and Page Down by
 * month, and by year with Shift. Enter and the Space bar are those of the button of a day; the browser closes on
 * Escape and gives the focus back.
 *
 * With an `end` target, a range on as many months as there are `weeks` targets: the first day chosen is the start, the
 * second the end, the two swapped when the end comes first; until then the days between the start and the day under
 * the pointer or the focus are previewed. The field of the end never takes a date before that of the start.
 */
export default class extends Controller {
    static targets = ['input', 'end', 'trigger', 'panel', 'heading', 'weekdays', 'weeks', 'status'];

    static classes = ['day', 'weekday'];

    static values = {
        locale: String,
        firstDay: { type: Number, default: -1 },
        rangeStartLabel: String,
        rangeEndLabel: String,
    };

    #focused = 0;
    #first = 0;
    #pending = null;
    #preview = null;
    #buttons = [];

    connect() {
        this.triggerTarget.hidden = !('popover' in HTMLElement.prototype);
        this.limit();
    }

    /** The end of a range starts where its start is, or at the first date allowed. */
    limit() {
        if (!this.hasEndTarget) {
            return;
        }

        const start = this.inputTarget.value || this.inputTarget.min;

        if (start) {
            this.endTarget.min = start;
        } else {
            this.endTarget.removeAttribute('min');
        }
    }

    toggled(event) {
        const open = event.newState === 'open';
        this.triggerTarget.setAttribute('aria-expanded', String(open));
        this.#pending = null;
        this.#preview = null;

        if (!open) {
            return;
        }

        this.#focused = clamp(parse(this.inputTarget.value) ?? this.#today(), this.#bounds);
        this.#first = monthOf(this.#focused);
        this.#announce('');
        this.#render();
        this.#day(this.#focused)?.focus();
    }

    previous() {
        this.#turn(-1);
    }

    next() {
        this.#turn(1);
    }

    choose(event) {
        const day = event.target.closest('[data-date]');

        if (!day || day.disabled) {
            return;
        }

        if (!this.hasEndTarget) {
            this.#write(this.inputTarget, day.dataset.date);
            this.#close();

            return;
        }

        const time = parse(day.dataset.date);

        if (this.#pending === null) {
            this.#pending = time;
            this.#preview = time;
            this.#focused = time;
            this.#mark();
            this.#announce(`${this.#formatter({ dateStyle: 'full' }).format(time)}, ${this.rangeStartLabelValue}`);

            return;
        }

        const { start, end } = ordered(this.#pending, time);
        this.#write(this.inputTarget, iso(start));
        this.limit();
        this.#write(this.endTarget, iso(end));
        this.#close();
    }

    hover(event) {
        const day = event.target.closest('[data-date]');

        if (this.#pending === null || !day || day.disabled) {
            return;
        }

        this.#preview = parse(day.dataset.date);
        this.#mark();
    }

    navigate(event) {
        if (!event.target.closest('[data-date]')) {
            return;
        }

        const target = destination(event.key, this.#focused, {
            firstDay: this.#firstDay(),
            rtl: getComputedStyle(this.element).direction === 'rtl',
            shift: event.shiftKey,
        });

        if (target === null) {
            return;
        }

        event.preventDefault();
        this.#focused = clamp(target, this.#bounds);
        this.#preview = this.#focused;
        const first = shownFrom(this.#first, this.#focused, this.weeksTargets.length);

        if (first === this.#first) {
            this.#mark();
        } else {
            this.#first = first;
            this.#render();
        }

        this.#day(this.#focused)?.focus();
    }

    #turn(count) {
        this.#first = addMonths(this.#first, count);
        this.#focused = clamp(addMonths(this.#focused, count), this.#bounds);
        this.#first = shownFrom(this.#first, this.#focused, this.weeksTargets.length);
        this.#render();
    }

    #write(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    #close() {
        this.panelTarget.hidePopover();
        this.triggerTarget.focus();
    }

    #announce(text) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = text;
        }
    }

    #render() {
        const month = this.#formatter({ month: 'long', year: 'numeric' });
        const short = this.#formatter({ weekday: 'short' });
        const full = this.#formatter({ weekday: 'long' });
        const number = this.#formatter({ day: 'numeric' });
        const today = iso(this.#today());
        const firstDay = this.#firstDay();
        const single = this.weeksTargets.length === 1;
        const bounds = this.#bounds;
        this.#buttons = [];

        this.weeksTargets.forEach((target, index) => {
            const shown = addMonths(this.#first, index);
            const rows = weeks(shown, firstDay);
            const prefix = iso(shown).slice(0, 7);

            this.headingTargets[index].textContent = month.format(shown);
            this.weekdaysTargets[index].replaceChildren(
                ...rows[0].map((time) => {
                    const cell = document.createElement('th');
                    cell.scope = 'col';
                    cell.abbr = full.format(time);
                    cell.textContent = short.format(time);
                    cell.classList.add(...this.weekdayClasses);

                    return cell;
                }),
            );
            target.replaceChildren(
                ...rows.map((week) => {
                    const row = document.createElement('tr');
                    row.append(
                        ...week.map((time) =>
                            this.#cell(time, { inside: iso(time).startsWith(prefix), single, number, today, bounds }),
                        ),
                    );

                    return row;
                }),
            );
        });

        this.#mark();
    }

    /** A day of the month, or one of the next or the last shown muted; left empty beside another month. */
    #cell(time, { inside, single, number, today, bounds }) {
        const cell = document.createElement('td');
        cell.setAttribute('role', 'gridcell');

        if (!inside && !single) {
            return cell;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.date = iso(time);
        button.textContent = number.format(time);
        button.disabled = !allowed(time, bounds);
        button.classList.add(...this.dayClasses);

        if (button.dataset.date === today) {
            button.setAttribute('aria-current', 'date');
        }

        if (!inside) {
            button.dataset.outside = 'true';
        }

        cell.append(button);
        this.#buttons.push({ time, button, cell });

        return cell;
    }

    /** The focus, the name and the state of each day, kept on the buttons as they are, for the pointer under them. */
    #mark() {
        const long = this.#formatter({ dateStyle: 'full' });
        const range = this.#range();
        const selected = this.inputTarget.value;
        const words = { start: this.rangeStartLabelValue, end: this.rangeEndLabelValue };

        for (const { time, button, cell } of this.#buttons) {
            const name = long.format(time);
            button.tabIndex = time === this.#focused ? 0 : -1;

            if (range === undefined) {
                button.setAttribute('aria-label', name);
                button.setAttribute('aria-pressed', String(button.dataset.date === selected));

                continue;
            }

            const place = edge(time, range);
            cell.setAttribute('aria-selected', String(place !== null));
            button.setAttribute('aria-label', place === null || place === 'within' ? name : `${name}, ${words[place]}`);

            if (place === null) {
                delete button.dataset.range;
            } else {
                button.dataset.range = place;
            }
        }
    }

    /** The range shown: undefined for a single date, null when nothing is chosen. */
    #range() {
        if (!this.hasEndTarget) {
            return undefined;
        }

        if (this.#pending !== null) {
            return ordered(this.#pending, this.#preview ?? this.#pending);
        }

        return ordered(parse(this.inputTarget.value), parse(this.endTarget.value));
    }

    #day(time) {
        const date = iso(time);

        return this.#buttons.find(({ button }) => button.dataset.date === date)?.button ?? null;
    }

    get #bounds() {
        return { min: parse(this.inputTarget.min), max: parse(this.inputTarget.max) };
    }

    #today() {
        const now = new Date();

        return Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
    }

    #locale() {
        return this.localeValue || document.documentElement.lang || undefined;
    }

    #firstDay() {
        if (this.firstDayValue >= 0) {
            return this.firstDayValue % WEEK;
        }

        const locale = new Intl.Locale(this.#locale() ?? navigator.language);

        return ((locale.getWeekInfo?.() ?? locale.weekInfo)?.firstDay ?? 1) % WEEK;
    }

    #formatter(options) {
        return new Intl.DateTimeFormat(this.#locale(), { ...options, timeZone: 'UTC' });
    }
}
