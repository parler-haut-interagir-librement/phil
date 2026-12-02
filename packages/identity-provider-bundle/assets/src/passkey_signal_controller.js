import { Controller } from '@hotwired/stimulus';

/*
 * The Signal API of WebAuthn: on connection, tells the passkey provider of the browser which passkeys the site still
 * accepts for the account, when the page gives their identifiers, so that it hides a passkey removed on the site, and
 * the account's current name and display name, so that its passkeys show them. Each signal is sent only when the
 * browser has its method; a browser without it gets no call, and a refused signal changes nothing on the page.
 */
export default class extends Controller {
    static values = {
        rpId: String,
        userId: String,
        credentialIds: Array,
        name: String,
        displayName: String,
    };

    connect() {
        const api = window.PublicKeyCredential;

        if (api === undefined || this.rpIdValue === '' || this.userIdValue === '') {
            return;
        }

        if (this.hasCredentialIdsValue && typeof api.signalAllAcceptedCredentials === 'function') {
            this.send(() =>
                api.signalAllAcceptedCredentials({
                    rpId: this.rpIdValue,
                    userId: this.userIdValue,
                    allAcceptedCredentialIds: this.credentialIdsValue,
                }),
            );
        }

        if (typeof api.signalCurrentUserDetails === 'function') {
            this.send(() =>
                api.signalCurrentUserDetails({
                    rpId: this.rpIdValue,
                    userId: this.userIdValue,
                    name: this.nameValue,
                    displayName: this.displayNameValue,
                }),
            );
        }
    }

    send(signal) {
        try {
            Promise.resolve(signal()).catch(() => {});
        } catch {
            // A signal is advice to the passkey provider: one it refuses leaves the page as it is.
        }
    }
}
