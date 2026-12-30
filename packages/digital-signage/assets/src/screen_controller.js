import { Controller } from '@hotwired/stimulus';

import { announcedVersion, clockTime, fillTime, isStale, reloadDelay, retryDelay, shouldReload } from './screen.js';

// A signage screen: reloads its page when the snapshot is due or an update announces a new version, ticks the clock,
// and shows when the page was last updated once it is stale — the service worker answering with the last page while
// the network is down.
export default class extends Controller {
    static targets = ['status', 'clock'];

    static values = {
        version: String,
        generatedAt: String,
        refreshAt: String,
        timeZone: String,
        language: String,
        updatesUrl: String,
        staleAfter: { type: Number, default: 120 },
    };

    connect() {
        this.failures = 0;
        this.schedule(reloadDelay(this.refreshAtValue, Date.now()));
        if (this.updatesUrlValue !== '' && typeof EventSource !== 'undefined') {
            this.updates = new EventSource(this.updatesUrlValue);
            this.updates.onmessage = (event) => {
                if (shouldReload(this.versionValue, announcedVersion(event.data))) {
                    this.reload();
                }
            };
        }

        // Last: a clock that fails to be written must not keep the screen from its updates.
        this.ticker = setInterval(() => this.tick(), 1000);
        this.tick();
    }

    disconnect() {
        clearTimeout(this.timer);
        clearInterval(this.ticker);
        this.updates?.close();
    }

    schedule(delay) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.reload(), delay);
    }

    tick() {
        const now = Date.now();

        if (this.hasClockTarget) {
            this.clockTarget.textContent = clockTime(now, this.timeZoneValue, this.languageValue);
            this.clockTarget.dateTime = new Date(now).toISOString();
        }

        if (this.hasStatusTarget) {
            const stale = isStale(this.generatedAtValue, now, this.staleAfterValue);
            const made = Date.parse(this.generatedAtValue);

            this.statusTarget.hidden = !stale;
            this.statusTarget.textContent =
                stale && !Number.isNaN(made)
                    ? fillTime(
                          this.statusTarget.dataset.template,
                          clockTime(made, this.timeZoneValue, this.languageValue),
                      )
                    : '';
        }
    }

    // Replaces the screen with the one of the page fetched again; Stimulus connects the new one.
    async reload() {
        try {
            const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const screen = page.querySelector(`main[data-controller~="${this.identifier}"]`);

            if (screen === null) {
                throw new Error('No screen in the page.');
            }

            this.element.replaceWith(document.importNode(screen, true));
        } catch {
            this.failures += 1;
            this.tick();
            this.schedule(retryDelay(this.failures));
        }
    }
}
