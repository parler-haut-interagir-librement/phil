import { Controller } from '@hotwired/stimulus';
import { dropped, endOf, isSame, moved, placeOf, without } from './lib/outline.js';

/** How far the pointer goes sideways for one level, in CSS pixels. */
const STEP = 32;

const ARROWS = { ArrowUp: 'up', ArrowDown: 'down' };

/**
 * Moves the entries of a menu in the page, with everything under them: by their buttons, by the arrow keys on their
 * handle, or by dragging it. Each move is said in the live region and the focus stays where it was. The fields of the
 * form hold the menu; the server draws the page again for the rest, and does all of it without this script.
 */
export default class extends Controller {
    static targets = ['entry', 'list', 'status', 'help', 'stale'];

    static values = { levels: Number, changed: Boolean, messages: Object };

    connect() {
        for (const element of [...this.helpTargets, ...this.element.querySelectorAll('[data-part="handle"]')]) {
            element.hidden = false;
        }
    }

    disconnect() {
        this.dragged = null;
    }

    /** A button of an entry: its form is not sent. */
    move(event) {
        event.preventDefault();
        this.apply(this.keyOf(event.currentTarget), event.currentTarget.dataset.move, event.currentTarget);
    }

    remove(event) {
        event.preventDefault();
        const key = this.keyOf(event.currentTarget);
        const rows = this.rows();
        const at = rows.findIndex((row) => row.key === key);
        const label = this.labelOf(key);

        this.entryOf(key).remove();
        this.write(without(rows, key));
        this.say('removed', { label });

        const next = this.entryTargets[Math.min(at, this.entryTargets.length - 1)];
        (next?.querySelector('[data-part="handle"]') ?? this.listTarget).focus();
    }

    /** The arrow keys on a handle: up and down among the siblings, in and out sideways, as the page is written. */
    steer(event) {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }

        if ('Escape' === event.key && this.dragged) {
            event.preventDefault();
            this.cancel();

            return;
        }

        const inward = this.isRightToLeft() ? 'ArrowLeft' : 'ArrowRight';
        const sideways = ['ArrowLeft', 'ArrowRight'].includes(event.key) ? (event.key === inward ? 'in' : 'out') : null;
        const direction = ARROWS[event.key] ?? sideways;

        if (!direction || this.dragged) {
            return;
        }

        event.preventDefault();
        this.apply(this.keyOf(event.currentTarget), direction, event.currentTarget);
    }

    apply(key, direction, focused) {
        const rows = moved(this.rows(), key, direction, this.levelsValue);

        if (!rows) {
            this.say(`stuck_${direction}`, { label: this.labelOf(key) });

            return;
        }

        this.write(rows);
        focused.focus();
        this.announce(key, rows);
    }

    grab(event) {
        if (0 !== event.button || !event.isPrimary || this.dragged) {
            return;
        }

        const key = this.keyOf(event.currentTarget);
        const rows = this.rows();

        this.dragged = {
            key,
            rows,
            depth: rows.find((row) => row.key === key).depth,
            x: event.clientX,
            y: event.clientY,
            handle: event.currentTarget,
            pointer: event.pointerId,
            moving: false,
        };
        event.currentTarget.setPointerCapture(event.pointerId);
        // Safari does not focus a button on a click, and the Escape key comes to the one that has the focus.
        event.currentTarget.focus();
    }

    drag(event) {
        const dragged = this.dragged;

        if (!dragged || dragged.pointer !== event.pointerId) {
            return;
        }

        // A click that trembles is not a drag.
        if (!dragged.moving && Math.hypot(event.clientX - dragged.x, event.clientY - dragged.y) < 5) {
            return;
        }

        dragged.moving = true;
        const current = this.rows();
        const at = current.findIndex((row) => row.key === dragged.key);
        const block = current.slice(at, endOf(current, at)).map((row) => row.key);
        const others = this.entryTargets.filter((entry) => !block.includes(entry.dataset.key));
        const below = others.findIndex((entry) => {
            const box = entry.getBoundingClientRect();

            return event.clientY < box.top + box.height / 2;
        });
        const across = Math.round((event.clientX - dragged.x) / STEP) * (this.isRightToLeft() ? -1 : 1);
        const rows = dropped(
            current,
            dragged.key,
            below < 0 ? others.length : below,
            dragged.depth + across,
            this.levelsValue,
        );

        if (rows && !isSame(rows, current)) {
            this.write(rows);
            // The capture and the focus are lost when the handle moves in the page.
            dragged.handle.setPointerCapture(dragged.pointer);
            dragged.handle.focus();
        }

        for (const entry of this.entryTargets) {
            entry.classList.toggle('phil-menu-dragged', block.includes(entry.dataset.key));
        }
    }

    drop(event) {
        const dragged = this.dragged;

        if (!dragged || dragged.pointer !== event.pointerId) {
            return;
        }

        this.release();
        dragged.handle.focus();
        const rows = this.rows();

        if (!isSame(rows, dragged.rows)) {
            this.announce(dragged.key, rows);
        }
    }

    /** Puts everything back where it was. */
    cancel() {
        const dragged = this.dragged;

        if (!dragged) {
            return;
        }

        this.release();

        if (!isSame(this.rows(), dragged.rows)) {
            this.write(dragged.rows);
            this.say('cancelled', { label: this.labelOf(dragged.key) });
        }

        dragged.handle.focus();
    }

    release() {
        const { handle, pointer } = this.dragged;
        this.dragged = null;

        if (handle.hasPointerCapture(pointer)) {
            handle.releasePointerCapture(pointer);
        }

        for (const entry of this.entryTargets) {
            entry.classList.remove('phil-menu-dragged');
        }
    }

    /** A field changed: the names shown follow the labels. */
    edited(event) {
        if ('label' === event.target.dataset.part) {
            this.refresh(this.rows());
        }

        if (event.target.closest('[data-key]')) {
            this.touch();
        }
    }

    send() {
        this.sent = true;
    }

    leave(event) {
        if (this.changedValue && !this.sent) {
            event.preventDefault();
        }
    }

    rows() {
        return this.entryTargets.map((entry) => ({ key: entry.dataset.key, depth: Number(entry.dataset.depth) }));
    }

    /** Puts the entries of the page in the order and at the depth of the rows. */
    write(rows) {
        const entries = new Map(this.entryTargets.map((entry) => [entry.dataset.key, entry]));

        rows.forEach((row, index) => {
            const entry = entries.get(row.key);
            entry.dataset.depth = String(row.depth);
            entry.querySelector('[data-part="depth"]').value = String(row.depth);

            if (this.listTarget.children[index] !== entry) {
                this.listTarget.insertBefore(entry, this.listTarget.children[index] ?? null);
            }
        });

        this.refresh(rows);
        this.touch();
    }

    refresh(rows) {
        for (const entry of this.entryTargets) {
            const key = entry.dataset.key;
            const label = this.labelOf(key);

            for (const name of entry.querySelectorAll('[data-part="name"]')) {
                name.textContent = label;
            }

            entry.querySelector('[data-part="place"]').textContent = this.placeText(key, rows, 'place');

            for (const button of entry.querySelectorAll('[data-move]')) {
                const stuck = null === moved(rows, key, button.dataset.move, this.levelsValue);
                button.setAttribute('aria-disabled', String(stuck));
            }
        }
    }

    touch() {
        this.changedValue = true;

        for (const notice of this.staleTargets) {
            notice.hidden = false;
        }
    }

    announce(key, rows) {
        this.statusTarget.textContent = this.placeText(key, rows, 'moved');
    }

    placeText(key, rows, message) {
        const { position, count, level, parent } = placeOf(rows, key);

        return this.text(null === parent ? message : `${message}_under`, {
            label: this.labelOf(key),
            position,
            count,
            level,
            parent: null === parent ? '' : this.labelOf(parent),
        });
    }

    say(message, parameters) {
        // The same sentence twice in a row is read twice.
        this.statusTarget.textContent = '';
        requestAnimationFrame(() => {
            this.statusTarget.textContent = this.text(message, parameters);
        });
    }

    text(message, parameters) {
        return (this.messagesValue[message] ?? '').replace(/%(\w+)%/g, (whole, name) =>
            name in parameters ? String(parameters[name]) : whole,
        );
    }

    /** The label in the language of the page, as the server names the entry. */
    labelOf(key) {
        const fields = [...this.entryOf(key).querySelectorAll('[data-part="label"]')].filter((field) =>
            field.value.trim(),
        );
        const language = document.documentElement.lang.toLowerCase();
        const own = fields.find((field) => field.lang.toLowerCase() === language);
        const near = fields.find((field) => field.lang.toLowerCase().split('-')[0] === language.split('-')[0]);

        return (own ?? near ?? fields[0])?.value.trim() ?? this.text('unnamed', {});
    }

    entryOf(key) {
        return this.entryTargets.find((entry) => entry.dataset.key === key);
    }

    keyOf(element) {
        return element.closest('[data-key]').dataset.key;
    }

    isRightToLeft() {
        return 'rtl' === getComputedStyle(this.listTarget).direction;
    }
}
