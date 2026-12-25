// Signing out of a browser that shows Web Push notifications: its subscription is dropped before the form is sent, so that
// whoever uses the browser next does not see those of the member who left. The form is always sent, after two seconds at
// most; the push service then tells the site to forget the subscription.
//
//     <form method="post" action="{{ path('app_logout') }}"
//           data-controller="phil--notifications-bundle--web-push-logout"
//           data-phil--notifications-bundle--web-push-logout-worker-value="{{ asset('phil-notifications-worker/push-worker.js') }}">

import { Controller } from '@hotwired/stimulus';

const PATIENCE = 2000;

export default class extends Controller {
    static values = { worker: String };

    connect() {
        this.window = this.element.ownerDocument.defaultView;
        this.waiting = false;
        this.released = false;
        this.onSubmit = (event) => this.submit(event);
        this.element.addEventListener('submit', this.onSubmit);
    }

    disconnect() {
        this.element.removeEventListener('submit', this.onSubmit);
    }

    async submit(event) {
        const workers = this.window.navigator.serviceWorker;

        if (this.released || event.defaultPrevented || !workers) {
            return;
        }

        event.preventDefault();

        if (this.waiting) {
            return;
        }

        this.waiting = true;
        const { submitter } = event;
        await Promise.race([this.drop(workers), new Promise((resolve) => this.window.setTimeout(resolve, PATIENCE))]);
        this.waiting = false;
        this.released = true;
        // Sent as a submission of its own, for Turbo and the application's listeners.
        this.element.requestSubmit(submitter);
        this.released = false;
    }

    async drop(workers) {
        try {
            const registration = await workers.getRegistration(this.workerValue);
            const subscription = await registration?.pushManager?.getSubscription();
            await subscription?.unsubscribe();
        } catch {
            // Nothing stops a sign-out; the button drops what is left when the next member sees it.
        }
    }
}
