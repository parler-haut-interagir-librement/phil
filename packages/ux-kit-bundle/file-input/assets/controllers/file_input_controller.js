import { Controller } from '@hotwired/stimulus';
import { sifted, sizeText } from './file_input_core.js';

/*
 * The list of what a file field holds, and the drop on its zone. Whatever comes in, by the dialog or by a drop, goes
 * through the same sieve: the types, the size and the number the field takes.
 */
export default class extends Controller {
    static targets = ['zone', 'input', 'list', 'error', 'clear'];

    static classes = ['item', 'dragging'];

    static values = {
        maxSize: { type: Number, default: 0 },
        rejectedLabel: String,
    };

    over(event) {
        event.preventDefault();

        if (!this.inputTarget.disabled) {
            this.zoneTarget.classList.add(...this.draggingClasses);
        }
    }

    leave() {
        this.zoneTarget.classList.remove(...this.draggingClasses);
    }

    drop(event) {
        event.preventDefault();
        this.leave();

        if (this.inputTarget.disabled) {
            return;
        }

        this.inputTarget.files = this.#transfer([...event.dataTransfer.files]);
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }

    list() {
        const input = this.inputTarget;
        const given = [...input.files];
        const kept = sifted(given, { accept: input.accept, maxSize: this.maxSizeValue, multiple: input.multiple });

        if (kept.length !== given.length) {
            input.files = this.#transfer(kept);
        }

        this.errorTarget.textContent =
            kept.length === given.length
                ? ''
                : this.rejectedLabelValue.replace('{count}', String(given.length - kept.length));
        this.#show(kept);
    }

    clear() {
        this.inputTarget.value = '';
        this.errorTarget.textContent = '';
        this.#show([]);
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
        this.inputTarget.focus();
    }

    #transfer(files) {
        const transfer = new DataTransfer();

        for (const file of files) {
            transfer.items.add(file);
        }

        return transfer.files;
    }

    #show(files) {
        const locale = document.documentElement.lang || undefined;

        this.listTarget.replaceChildren(
            ...files.map((file) => {
                const item = document.createElement('li');
                item.classList.add(...this.itemClasses);
                item.textContent = `${file.name} (${sizeText(file.size, locale)})`;

                return item;
            }),
        );
        this.clearTarget.hidden = files.length === 0;
    }
}
