// Web Push for the current recipient: the button turns this browser's notifications on — the permission asked, the
// browser subscribed with the application's key, the subscription sent to the site — and off again. A
// subscription the browser kept from another member is dropped. It stays hidden in a browser that cannot receive
// notifications, and without JavaScript.
//
//     <twig:PhilNotifications:WebPush />

import { Controller } from '@hotwired/stimulus';

import { contentEncoding, hasKey, isSupported, keyBytes, subscriptionBody } from './lib/push.js';

export default class extends Controller {
    static targets = ['button', 'status'];

    static values = { config: Object };

    async connect() {
        this.config = this.configValue ?? {};
        this.window = this.element.ownerDocument.defaultView;
        this.registration = null;

        if (!isSupported(this.window) || 'string' !== typeof this.config.worker) {
            return;
        }

        try {
            this.registration = await this.window.navigator.serviceWorker.register(this.config.worker);
            const subscription = await this.registration.pushManager.getSubscription();
            this.pressed(null !== subscription && (await this.isKept(subscription)));
            this.element.hidden = false;
        } catch {
            this.registration = null;
        }
    }

    /**
     * Whether the notifications of this browser are the current member's. The browser keeps its subscription when another
     * member signs in, and would go on showing them those of the one before: a subscription the site does not know as
     * theirs is dropped. Without a clear answer, nothing is.
     */
    async isKept(subscription) {
        if (!hasKey(subscription, this.config.key)) {
            return true;
        }

        try {
            const response = await this.post('status', JSON.stringify({ endpoint: subscription.endpoint }));

            if (!response.ok || false !== (await response.json()).subscribed) {
                return true;
            }

            return !(await subscription.unsubscribe());
        } catch {
            return true;
        }
    }

    async toggle() {
        if (null === this.registration) {
            return;
        }

        this.buttonTarget.disabled = true;

        try {
            const current = await this.registration.pushManager.getSubscription();

            if (null !== current) {
                await this.post('unsubscribe', JSON.stringify({ endpoint: current.endpoint }));
                await current.unsubscribe();
                this.pressed(false);
                this.say('off');

                return;
            }

            if ('granted' !== (await this.window.Notification.requestPermission())) {
                this.say('denied');

                return;
            }

            const subscription = await this.registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: keyBytes(this.config.key),
            });

            const response = await this.post(
                'subscribe',
                subscriptionBody(subscription, contentEncoding(this.window.PushManager)),
            );

            if (!response.ok) {
                await subscription.unsubscribe();
                this.say('failed');

                return;
            }

            this.pressed(true);
            this.say('on');
        } catch {
            this.say('failed');
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    async post(action, body) {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
        headers[this.config.header ?? 'X-Phil-Notifications-Token'] = this.config.token ?? '';

        return globalThis.fetch(this.config.urls?.[action] ?? '', {
            method: 'POST',
            headers,
            body,
            credentials: 'same-origin',
        });
    }

    pressed(on) {
        this.buttonTarget.setAttribute('aria-pressed', String(on));
    }

    say(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = this.config.messages?.[message] ?? '';
        }
    }
}
