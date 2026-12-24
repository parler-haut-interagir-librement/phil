import { Controller } from '@hotwired/stimulus';
import { moved } from './tabs_core.js';

/*
 * Tabs as the WAI-ARIA pattern has them: one panel shown, the selected tab alone in the tab order, the arrows, Home and
 * End moving the selection. Without JavaScript, every panel shows.
 */
export default class extends Controller {
    static targets = ['trigger', 'tab'];

    static values = { activeTab: String };

    connect() {
        if (!this.activeTabValue && this.triggerTargets.length > 0) {
            this.activeTabValue = this.triggerTargets[0].dataset.tabId;
        }

        this.#render();
    }

    open(event) {
        this.activeTabValue = event.currentTarget.dataset.tabId;
    }

    move(event) {
        const trigger = event.currentTarget;
        const index = moved(event.key, this.triggerTargets.indexOf(trigger), this.triggerTargets.length, {
            rtl: getComputedStyle(trigger).direction === 'rtl',
            vertical: trigger.parentElement?.getAttribute('aria-orientation') === 'vertical',
        });

        if (index !== null) {
            event.preventDefault();
            this.activeTabValue = this.triggerTargets[index].dataset.tabId;
            this.triggerTargets[index].focus();
        }
    }

    activeTabValueChanged() {
        this.#render();
    }

    #render() {
        for (const trigger of this.triggerTargets) {
            const active = trigger.dataset.tabId === this.activeTabValue;
            trigger.setAttribute('aria-selected', String(active));
            trigger.setAttribute('tabindex', active ? '0' : '-1');
            trigger.dataset.active = String(active);
        }

        for (const tab of this.tabTargets) {
            const active = tab.dataset.tabId === this.activeTabValue;
            tab.hidden = !active;
            tab.classList.toggle('isCurrent', active);
            tab.dataset.active = String(active);
            tab.dataset.state = active ? 'active' : 'inactive';
        }
    }
}
