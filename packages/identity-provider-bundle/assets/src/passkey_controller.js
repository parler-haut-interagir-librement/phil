import { Controller } from '@hotwired/stimulus';

/*
 * Passkeys, through WebAuthn: `register` asks the server for the options of a new passkey, lets the browser create
 * it and posts its JSON back; `signIn` asks for the options of a sign-in, lets the browser sign with a passkey of the
 * site and posts the answer to the passkey authenticator, which says where to go next. The options and answers are
 * the JSON forms WebAuthn Level 3 defines, read and written by the browser itself.
 *
 * A sign-in controller on a page with a field whose `autocomplete` holds `webauthn` also starts, on connection, a
 * sign-in by conditional mediation: the browser offers the site's passkeys in that field's autofill, and the request
 * waits until one is picked. It starts only when `PublicKeyCredential.isConditionalMediationAvailable()` exists and
 * says yes, and is aborted by a disconnection or by `signIn`, which starts it again when its own ceremony fails.
 */
export default class extends Controller {
    static targets = ['button', 'status', 'name'];

    static values = {
        optionsUrl: String,
        registerUrl: String,
        loginUrl: String,
        reloadUrl: String,
        conditional: { type: Boolean, default: true },
        token: String,
        unsupportedMessage: { type: String, default: 'This browser does not support passkeys.' },
        cancelledMessage: { type: String, default: 'The passkey was not used.' },
        failedMessage: { type: String, default: 'The passkey could not be verified.' },
    };

    connect() {
        this.pending = null;
        this.running = false;
        this.startConditional();
    }

    disconnect() {
        this.stopConditional();
    }

    async register() {
        if (!this.supported()) {
            return;
        }

        await this.run(async () => {
            const options = await this.post(this.optionsUrlValue, null);
            const credential = await navigator.credentials.create({
                publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(options),
            });
            const input = this.element.querySelector('input[name="passkey_name"]');
            const name = input ? input.value : '';
            const url = `${this.registerUrlValue}?name=${encodeURIComponent(name)}`;
            await this.post(url, credential.toJSON());
            window.location.assign(this.reloadUrlValue);
        });
    }

    async signIn() {
        if (!this.supported()) {
            return;
        }

        // A browser holds one WebAuthn request at a time: the one waiting in the autofill gives way.
        this.stopConditional();

        const signedIn = await this.run(async () => {
            const options = await this.post(this.optionsUrlValue, null);
            const credential = await navigator.credentials.get({
                publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options),
            });
            const answer = await this.post(this.loginUrlValue, credential.toJSON());
            window.location.assign(answer.redirect);
        });

        if (!signedIn) {
            this.startConditional();
        }
    }

    async startConditional() {
        if (
            !this.conditionalValue ||
            !this.hasLoginUrlValue ||
            this.pending !== null ||
            document.querySelector('input[autocomplete~="webauthn"]') === null ||
            !(await this.conditionalAvailable()) ||
            !this.element.isConnected ||
            this.running ||
            this.pending !== null
        ) {
            return;
        }

        const pending = new AbortController();
        this.pending = pending;

        try {
            const options = await this.post(this.optionsUrlValue, null, pending.signal);
            const credential = await navigator.credentials.get({
                mediation: 'conditional',
                publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options),
                signal: pending.signal,
            });
            const answer = await this.post(this.loginUrlValue, credential.toJSON(), pending.signal);
            window.location.assign(answer.redirect);
        } catch (error) {
            if (!pending.signal.aborted && !(error && ['AbortError', 'NotAllowedError'].includes(error.name))) {
                this.say(this.failedMessageValue);
            }
        } finally {
            if (this.pending === pending) {
                this.pending = null;
            }
        }
    }

    stopConditional() {
        if (this.pending) {
            this.pending.abort();
            this.pending = null;
        }
    }

    async conditionalAvailable() {
        const api = window.PublicKeyCredential;

        if (
            api === undefined ||
            typeof api.isConditionalMediationAvailable !== 'function' ||
            typeof api.parseRequestOptionsFromJSON !== 'function'
        ) {
            return false;
        }

        try {
            return (await api.isConditionalMediationAvailable()) === true;
        } catch {
            return false;
        }
    }

    supported() {
        const supported =
            window.PublicKeyCredential !== undefined &&
            typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function';

        if (!supported) {
            this.say(this.unsupportedMessageValue);
        }

        return supported;
    }

    async run(ceremony) {
        this.running = true;
        this.busy(true);

        try {
            await ceremony();

            return true;
        } catch (error) {
            this.say(error && error.name === 'NotAllowedError' ? this.cancelledMessageValue : this.failedMessageValue);

            return false;
        } finally {
            this.running = false;
            this.busy(false);
        }
    }

    async post(url, body, signal = undefined) {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };

        if (this.hasTokenValue && this.tokenValue !== '') {
            headers['X-CSRF-Token'] = this.tokenValue;
        }

        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: body === null ? '{}' : JSON.stringify(body),
            signal,
        });

        if (!response.ok) {
            throw new Error(`The server refused the passkey: ${response.status}`);
        }

        return response.json();
    }

    busy(busy) {
        if (this.hasButtonTarget) {
            this.buttonTarget.toggleAttribute('disabled', busy);
            this.buttonTarget.setAttribute('aria-busy', busy ? 'true' : 'false');
        }
    }

    say(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }
}
