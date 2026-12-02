// The controllers `passkey` and `passkey-signal` under Node's test runner, Stimulus resolved to a stub and WebAuthn,
// the page and the network to stand-ins that record each call: `node --import ./tests/js/register.mjs --test tests/js`.
import { afterEach, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';

import PasskeyController from '../../assets/src/passkey_controller.js';
import PasskeySignalController from '../../assets/src/passkey_signal_controller.js';

const names = ['window', 'PublicKeyCredential', 'navigator', 'document', 'fetch'];
const saved = {};
let calls;
let rejections;
const onRejection = (reason) => rejections.push(reason);

const settle = async () => {
    for (let turn = 0; turn < 10; turn += 1) {
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

beforeEach(() => {
    for (const name of names) {
        saved[name] = Object.getOwnPropertyDescriptor(globalThis, name);
    }

    calls = [];
    rejections = [];
    process.on('unhandledRejection', onRejection);
});

afterEach(() => {
    process.off('unhandledRejection', onRejection);

    for (const name of names) {
        if (saved[name]) {
            Object.defineProperty(globalThis, name, saved[name]);
        } else {
            delete globalThis[name];
        }
    }
});

const install = (api, { field = true } = {}) => {
    const define = (name, value) => Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
    const window = { location: { assign: (url) => calls.push(['assign', url]) } };

    if (api !== undefined) {
        window.PublicKeyCredential = api;
        define('PublicKeyCredential', api);
    }

    define('window', window);
    define('document', {
        querySelector: (selector) => {
            calls.push(['query', selector]);

            return field ? {} : null;
        },
    });
    define('fetch', async (url, init) => {
        calls.push(['fetch', url, init.signal instanceof AbortSignal]);
        const body = url.endsWith('/options') ? { challenge: 'Y2hhbGxlbmdl', allowCredentials: [] } : { redirect: '/home' };

        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    });

    const credentials = {
        get: (options) => {
            if (options.mediation !== 'conditional') {
                calls.push(['get', 'modal']);

                return Promise.reject(new DOMException('Cancelled', 'NotAllowedError'));
            }

            calls.push(['get', 'conditional', options.signal instanceof AbortSignal]);

            return new Promise((resolve, reject) => {
                credentials.pick = () => resolve({ toJSON: () => ({ id: 'Y3JlZC0x' }) });
                options.signal.addEventListener('abort', () => {
                    calls.push(['aborted']);
                    reject(new DOMException('Aborted', 'AbortError'));
                });
            });
        },
    };
    define('navigator', { credentials });

    return credentials;
};

const webAuthn = (available) => {
    const api = { parseRequestOptionsFromJSON: (options) => options, parseCreationOptionsFromJSON: (options) => options };

    if (available !== undefined) {
        api.isConditionalMediationAvailable = typeof available === 'function' ? available : async () => (calls.push(['available']), available);
    }

    return api;
};

const signIn = ({ conditional = true } = {}) => {
    const instance = new PasskeyController();
    instance.element = { isConnected: true };
    instance.conditionalValue = conditional;
    instance.optionsUrlValue = '/passkey/options';
    instance.hasLoginUrlValue = true;
    instance.loginUrlValue = '/passkey/login';
    instance.hasTokenValue = false;
    instance.hasButtonTarget = false;
    instance.hasStatusTarget = true;
    instance.statusTarget = { textContent: '' };
    instance.unsupportedMessageValue = 'Unsupported';
    instance.cancelledMessageValue = 'Cancelled';
    instance.failedMessageValue = 'Failed';

    return instance;
};

test('a passkey picked in the autofill signs in through conditional mediation', async () => {
    const credentials = install(webAuthn(true));
    const instance = signIn();

    instance.connect();
    await settle();
    assert.deepEqual(calls, [
        ['query', 'input[autocomplete~="webauthn"]'],
        ['available'],
        ['fetch', '/passkey/options', true],
        ['get', 'conditional', true],
    ]);

    credentials.pick();
    await settle();
    assert.deepEqual(calls.slice(4), [['fetch', '/passkey/login', true], ['assign', '/home']]);
    assert.equal(instance.statusTarget.textContent, '');
    assert.deepEqual(rejections, []);
});

test('the button aborts the waiting request, and a failed ceremony starts it again', async () => {
    install(webAuthn(true));
    const instance = signIn();
    instance.connect();
    await settle();
    calls.length = 0;

    await instance.signIn();
    await settle();

    assert.deepEqual(calls, [
        ['aborted'],
        ['fetch', '/passkey/options', false],
        ['get', 'modal'],
        ['query', 'input[autocomplete~="webauthn"]'],
        ['available'],
        ['fetch', '/passkey/options', true],
        ['get', 'conditional', true],
    ]);
    assert.equal(instance.statusTarget.textContent, 'Cancelled', 'the aborted request says nothing; the cancelled button does');
});

test('a disconnection aborts the waiting request silently', async () => {
    install(webAuthn(true));
    const instance = signIn();
    instance.connect();
    await settle();

    instance.disconnect();
    await settle();

    assert.deepEqual(calls.at(-1), ['aborted']);
    assert.equal(instance.statusTarget.textContent, '');
    assert.deepEqual(rejections, []);
});

test('a login refused after a pick says that the passkey failed', async () => {
    const credentials = install(webAuthn(true));
    globalThis.fetch = async (url) => new Response('{}', { status: url.endsWith('/options') ? 200 : 401 });
    const instance = signIn();
    instance.connect();
    await settle();

    credentials.pick();
    await settle();

    assert.equal(instance.statusTarget.textContent, 'Failed');
});

for (const [name, api, field, conditional, expected] of [
    ['conditional mediation unavailable', webAuthn(false), true, true, [['query', 'input[autocomplete~="webauthn"]'], ['available']]],
    ['no isConditionalMediationAvailable()', webAuthn(undefined), true, true, [['query', 'input[autocomplete~="webauthn"]']]],
    ['isConditionalMediationAvailable() refused', webAuthn(() => Promise.reject(new Error('refused'))), true, true, [['query', 'input[autocomplete~="webauthn"]']]],
    ['no WebAuthn', undefined, true, true, [['query', 'input[autocomplete~="webauthn"]']]],
    ['no field whose autocomplete holds webauthn', webAuthn(true), false, true, [['query', 'input[autocomplete~="webauthn"]']]],
    ['conditional mediation turned off', webAuthn(true), true, false, []],
]) {
    test(`no request in the autofill with ${name}`, async () => {
        install(api, { field });
        const instance = signIn({ conditional });

        instance.connect();
        await settle();

        assert.deepEqual(calls, expected);
        assert.equal(instance.statusTarget.textContent, '');
        assert.deepEqual(rejections, []);
    });
}

test('a registration controller, without a login URL, starts no request in the autofill', async () => {
    install(webAuthn(true));
    const instance = signIn();
    instance.hasLoginUrlValue = false;

    instance.connect();
    await settle();

    assert.deepEqual(calls, []);
});

const signals = ({ credentialIds = ['Y3JlZC0x', 'Y3JlZC0y'], userId = 'dXNlci0x' } = {}) => {
    const instance = new PasskeySignalController();
    instance.rpIdValue = 'example.com';
    instance.userIdValue = userId;
    instance.hasCredentialIdsValue = credentialIds !== null;
    instance.credentialIdsValue = credentialIds ?? [];
    instance.nameValue = 'ada@example.com';
    instance.displayNameValue = 'Ada Lovelace';

    return instance;
};

const signalApi = () => ({
    signalAllAcceptedCredentials: async (options) => calls.push(['all', options]),
    signalCurrentUserDetails: async (options) => calls.push(['details', options]),
});

const details = ['details', { rpId: 'example.com', userId: 'dXNlci0x', name: 'ada@example.com', displayName: 'Ada Lovelace' }];

test('the signals name the passkeys that remain and the current names', async () => {
    install(signalApi());

    signals().connect();
    await settle();

    assert.deepEqual(calls, [['all', { rpId: 'example.com', userId: 'dXNlci0x', allAcceptedCredentialIds: ['Y3JlZC0x', 'Y3JlZC0y'] }], details]);
});

test('an empty list of passkeys is signalled: none remains', async () => {
    install(signalApi());

    signals({ credentialIds: [] }).connect();
    await settle();

    assert.deepEqual(calls, [['all', { rpId: 'example.com', userId: 'dXNlci0x', allAcceptedCredentialIds: [] }], details]);
});

test('without credential identifiers, only the names are signalled', async () => {
    install(signalApi());

    signals({ credentialIds: null }).connect();
    await settle();

    assert.deepEqual(calls, [details]);
});

test('each signal is sent only when the browser has its method', async () => {
    install({ signalCurrentUserDetails: signalApi().signalCurrentUserDetails });
    signals().connect();
    await settle();
    assert.deepEqual(calls, [details]);

    calls.length = 0;
    install({ signalAllAcceptedCredentials: signalApi().signalAllAcceptedCredentials });
    signals().connect();
    await settle();
    assert.deepEqual(calls, [['all', { rpId: 'example.com', userId: 'dXNlci0x', allAcceptedCredentialIds: ['Y3JlZC0x', 'Y3JlZC0y'] }]]);
});

for (const [name, api] of [
    ['no Signal API', webAuthn(true)],
    ['no WebAuthn', undefined],
    [
        'signals refused',
        {
            signalAllAcceptedCredentials: () => Promise.reject(new DOMException('Refused', 'SecurityError')),
            signalCurrentUserDetails: () => {
                throw new TypeError('Refused');
            },
        },
    ],
]) {
    test(`${name}: no call and no error`, async () => {
        install(api);

        assert.doesNotThrow(() => signals().connect());
        await settle();

        assert.deepEqual(calls, []);
        assert.deepEqual(rejections, []);
    });
}

test('no signal without a user handle', async () => {
    install(signalApi());

    signals({ userId: '' }).connect();
    await settle();

    assert.deepEqual(calls, []);
});
