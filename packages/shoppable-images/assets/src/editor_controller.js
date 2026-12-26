// The editor controller, registered as `phil--shoppable-images--editor`, on the fieldset HotspotEditorRenderer writes.
// The rows of fields hold the hotspots and are what the form sends; the markers on the image only show them and move
// them.

import { Controller } from '@hotwired/stimulus';

import { fromField, fromPointer, nudge, toField } from './positions.js';

const CENTRE = { left: 5000, top: 5000 };

export default class extends Controller {
    static targets = ['frame', 'image', 'rows', 'row', 'template', 'scripted', 'status'];

    static values = {
        max: Number,
        next: Number,
        hotspot: String,
        added: String,
        moved: String,
        full: String,
    };

    connect() {
        this.markers = new Map();
        this.dragged = null;

        // A page kept by Turbo comes back with the markers of its last visit.
        for (const marker of this.frameTarget.querySelectorAll('.shoppable-editor__marker')) {
            marker.remove();
        }

        this.refresh();
    }

    disconnect() {
        for (const marker of this.markers.values()) {
            marker.remove();
        }

        this.markers.clear();
    }

    // The hint and the buttons that need this script are written hidden, those of a row added later included.
    scriptedTargetConnected(element) {
        element.hidden = false;
    }

    place(event) {
        // A SKU typed before its place is chosen takes the click.
        const waiting = this.rowTargets.find(
            (row) => '' !== this.field(row, 'sku').value.trim() && this.isBlank(row, ['left', 'top']),
        );
        this.fillRow(waiting, fromPointer(event.clientX, event.clientY, this.imageTarget.getBoundingClientRect()));
    }

    add() {
        this.fillRow(null, CENTRE);
    }

    // Writes a position in the row given, else in the first blank row, else in a new one.
    fillRow(given, position) {
        const blank = (row) => this.isBlank(row, ['sku', 'left', 'top']);
        const row = given ?? this.rowTargets.find(blank) ?? this.newRow();

        if (null === row) {
            this.statusTarget.textContent = this.fullValue;

            return;
        }

        this.write(row, position);
        this.announce(this.addedValue, row);
        this.field(row, 'sku').focus();
    }

    newRow() {
        if (this.rowTargets.filter((row) => !this.field(row, 'remove').checked).length >= this.maxValue) {
            return null;
        }

        const row = this.templateTarget.content.firstElementChild.cloneNode(true);

        for (const input of row.querySelectorAll('[name]')) {
            input.name = input.name.replace('__index__', String(this.nextValue));
        }

        this.nextValue++;
        this.rowsTarget.append(row);

        return row;
    }

    move(event) {
        const button = event.currentTarget;
        const row = button.closest('li');

        if (event.params.by < 0) {
            row.previousElementSibling?.before(row);
        } else {
            row.nextElementSibling?.after(row);
        }

        this.refresh();
        // Moving an element in the document takes its focus away.
        button.focus();
        this.announce(this.movedValue, row);
    }

    // Draws the markers again from the rows, and numbers both in the order of the rows.
    refresh() {
        const rows = this.rowTargets;

        for (const [row, marker] of this.markers) {
            if (!rows.includes(row)) {
                marker.remove();
                this.markers.delete(row);
            }
        }

        rows.forEach((row, index) => {
            const name = this.fill(this.hotspotValue, index + 1);
            const position = this.read(row);
            const removed = this.field(row, 'remove').checked;
            this.field(row, 'legend').textContent = name;

            // The browser checks the fields it sends: a wrong number in a row to remove would stop the form.
            for (const typed of ['sku', 'left', 'top']) {
                this.field(row, typed).disabled = removed;
            }

            if (null === position || removed) {
                this.markers.get(row)?.remove();
                this.markers.delete(row);

                return;
            }

            const marker = this.markers.get(row) ?? this.newMarker(row);
            const sku = this.field(row, 'sku').value.trim();
            marker.textContent = String(index + 1);
            marker.setAttribute('aria-label', '' === sku ? name : `${name}, ${sku}`);
            marker.style.setProperty('--x', `${toField(position.left)}%`);
            marker.style.setProperty('--y', `${toField(position.top)}%`);
        });

        // Tab follows the reading order. Only when it changed: an element moved in the document loses its focus.
        const markers = rows.map((row) => this.markers.get(row)).filter(Boolean);
        const shown = this.frameTarget.querySelectorAll('.shoppable-editor__marker');

        if (markers.some((marker, index) => marker !== shown[index])) {
            this.frameTarget.append(...markers);
        }
    }

    newMarker(row) {
        const marker = document.createElement('button');
        marker.type = 'button';
        marker.className = 'shoppable-editor__marker';
        marker.dataset.action = [
            ['pointerdown', 'grab'],
            ['pointermove', 'drag'],
            ['pointerup', 'drop'],
            ['pointercancel', 'cancel'],
            ['keydown', 'nudge'],
            ['click', 'edit'],
        ]
            .map(([event, method]) => `${event}->${this.identifier}#${method}`)
            .join(' ');
        this.markers.set(row, marker);

        return marker;
    }

    grab(event) {
        if (0 !== event.button || !event.isPrimary) {
            return;
        }

        const row = this.rowOf(event.currentTarget);
        this.wasDragged = false;
        event.currentTarget.setPointerCapture(event.pointerId);
        this.dragged = { row, from: this.read(row), x: event.clientX, y: event.clientY, moved: false };
    }

    drag(event) {
        if (null === this.dragged) {
            return;
        }

        // A hand that shakes on a click does not move the hotspot.
        if (!this.dragged.moved && Math.hypot(event.clientX - this.dragged.x, event.clientY - this.dragged.y) < 4) {
            return;
        }

        this.dragged.moved = true;
        const position = fromPointer(event.clientX, event.clientY, this.imageTarget.getBoundingClientRect());
        this.write(this.dragged.row, position);
    }

    drop() {
        this.wasDragged = this.dragged?.moved ?? false;
        this.dragged = null;
    }

    cancel() {
        if (null !== this.dragged) {
            this.write(this.dragged.row, this.dragged.from);
        }

        this.dragged = null;
    }

    nudge(event) {
        const row = this.rowOf(event.currentTarget);
        const position = nudge(this.read(row), event.key, event.shiftKey);

        if (null !== position) {
            event.preventDefault();
            this.write(row, position);
            this.statusTarget.textContent = `${toField(position.left)} %, ${toField(position.top)} %`;
        }
    }

    // The click that ends a drag leaves the focus on the marker, for the arrow keys. A finger's drag ends without a
    // click, so a click from the keyboard, whose detail is 0, is never taken for one.
    edit(event) {
        const wasDragged = this.wasDragged;
        this.wasDragged = false;

        if (!wasDragged || 0 === event.detail) {
            this.field(this.rowOf(event.currentTarget), 'sku').focus();
        } else {
            // Safari gives no focus to a button that is clicked.
            event.currentTarget.focus();
        }
    }

    rowOf(marker) {
        for (const [row, candidate] of this.markers) {
            if (candidate === marker) {
                return row;
            }
        }

        return null;
    }

    field(row, name) {
        return row.querySelector(`[data-field="${name}"]`);
    }

    isBlank(row, names) {
        return !this.field(row, 'remove').checked && names.every((name) => '' === this.field(row, name).value.trim());
    }

    read(row) {
        const left = fromField(this.field(row, 'left').value);
        const top = fromField(this.field(row, 'top').value);

        return null === left || null === top ? null : { left, top };
    }

    write(row, position) {
        this.field(row, 'left').value = toField(position.left);
        this.field(row, 'top').value = toField(position.top);
        this.refresh();
    }

    announce(text, row) {
        this.statusTarget.textContent = this.fill(text, this.rowTargets.indexOf(row) + 1);
    }

    fill(text, number) {
        return text.replaceAll('{number}', String(number));
    }
}
