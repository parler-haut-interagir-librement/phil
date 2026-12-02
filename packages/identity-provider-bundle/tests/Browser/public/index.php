<?php

declare(strict_types=1);

/*
 * The front of the pages the browser suite drives, served by PHP's built-in server: the Stimulus build named by
 * `PHIL_STIMULUS_JS`, the bundle's two controllers, and two pages whose WebAuthn is a stand-in chosen by `?case=`,
 * installed before the controllers connect, which records each call in `window.calls` and each uncaught error in
 * `window.errors`. `/sign-in` holds a sign-in form beside the markup of `passkey/_sign_in.html.twig`; `/signals`
 * holds the markup of `passkey/_signals.html.twig`. `document.documentElement.dataset.settled` is set once the
 * controllers have had the time to call what they would.
 */

$root = dirname(__DIR__, 3);
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = (string) strtok(is_string($uri) ? $uri : '/', '?');
$stimulus = getenv('PHIL_STIMULUS_JS');
$files = [
    '/assets/stimulus.js' => is_string($stimulus) ? $stimulus : '',
    '/assets/passkey_controller.js' => $root.'/assets/src/passkey_controller.js',
    '/assets/passkey_signal_controller.js' => $root.'/assets/src/passkey_signal_controller.js',
];

if (isset($files[$path])) {
    header('Content-Type: text/javascript');
    readfile($files[$path]);

    return;
}

$case = $_GET['case'] ?? '';
$case = is_string($case) ? $case : '';
$cases = [
    '/sign-in' => ['available', 'unavailable', 'absent', 'refused', 'no-field', 'off'],
    '/signals' => ['present', 'without-credentials', 'absent', 'refused', 'no-webauthn'],
];

if (!in_array($case, $cases[$path] ?? [], true)) {
    http_response_code(404);

    return;
}

$c = 'data-phil--identity-provider-bundle--passkey';
$s = 'data-phil--identity-provider-bundle--passkey-signal';
$body = match ($path) {
    '/sign-in' => sprintf(
        <<<'HTML'
            <form method="post" action="/login">
                <label for="username">Email</label>
                <input id="username" name="_username" autocomplete="%s">
                <button>Sign in</button>
            </form>
            <div data-controller="phil--identity-provider-bundle--passkey"
                 %3$s-unsupported-message-value="Unsupported"
                 %3$s-cancelled-message-value="Cancelled"
                 %3$s-failed-message-value="Failed"
                 %3$s-options-url-value="/passkey/options"
                 %3$s-login-url-value="/passkey/login"
                 %3$s-conditional-value="%2$s">
                <button type="button" data-action="phil--identity-provider-bundle--passkey#signIn" %3$s-target="button">Use a passkey</button>
                <p role="status" %3$s-target="status"></p>
            </div>
            HTML,
        'no-field' === $case ? 'username' : 'username webauthn',
        'off' === $case ? 'false' : 'true',
        $c,
    ),
    default => sprintf(
        '<div hidden data-controller="phil--identity-provider-bundle--passkey-signal" %1$s-rp-id-value="example.com" %1$s-user-id-value="dXNlci0x" %1$s-name-value="ada@example.com" %1$s-display-name-value="Ada Lovelace"%2$s></div>',
        $s,
        'without-credentials' === $case ? '' : ' '.$s.'-credential-ids-value="[&quot;Y3JlZC0x&quot;,&quot;Y3JlZC0y&quot;]"',
    ),
};
$caseJson = json_encode($case, \JSON_THROW_ON_ERROR);

header('Content-Type: text/html; charset=utf-8');
echo <<<HTML
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <title>Passkeys</title>
        <script>
            window.calls = [];
            window.errors = [];
            window.addEventListener('error', (event) => window.errors.push(String(event.message)));
            window.addEventListener('unhandledrejection', (event) => window.errors.push(String(event.reason)));
            (() => {
                const testCase = {$caseJson};
                const json = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
                window.fetch = async (url, init) => {
                    window.calls.push(['fetch', String(url), init.signal instanceof AbortSignal]);

                    return String(url).endsWith('/options') ? json({ challenge: 'Y2hhbGxlbmdl', allowCredentials: [] }) : json({ redirect: '#signed-in' });
                };
                const credential = { toJSON: () => ({ id: 'Y3JlZC0x' }) };
                const get = (options) => {
                    if (options.mediation !== 'conditional') {
                        window.calls.push(['get', 'modal']);

                        return Promise.reject(new DOMException('Cancelled', 'NotAllowedError'));
                    }

                    window.calls.push(['get', 'conditional', options.signal instanceof AbortSignal]);

                    return new Promise((resolve, reject) => {
                        window.pick = () => resolve(credential);
                        options.signal.addEventListener('abort', () => {
                            window.calls.push(['aborted']);
                            reject(new DOMException('Aborted', 'AbortError'));
                        });
                    });
                };
                const api = { parseRequestOptionsFromJSON: (options) => options, parseCreationOptionsFromJSON: (options) => options };

                if (testCase === 'available' || testCase === 'no-field' || testCase === 'off') {
                    api.isConditionalMediationAvailable = async () => (window.calls.push(['available']), true);
                } else if (testCase === 'unavailable') {
                    api.isConditionalMediationAvailable = async () => (window.calls.push(['available']), false);
                } else if (testCase === 'refused' && location.pathname === '/sign-in') {
                    api.isConditionalMediationAvailable = () => Promise.reject(new Error('refused'));
                }

                if (testCase === 'present' || testCase === 'without-credentials') {
                    api.signalAllAcceptedCredentials = async (options) => window.calls.push(['all', options]);
                    api.signalCurrentUserDetails = async (options) => window.calls.push(['details', options]);
                } else if (testCase === 'refused' && location.pathname === '/signals') {
                    api.signalAllAcceptedCredentials = () => Promise.reject(new DOMException('Refused', 'SecurityError'));
                    api.signalCurrentUserDetails = () => { throw new TypeError('Refused'); };
                }

                Object.defineProperty(window, 'PublicKeyCredential', { value: testCase === 'no-webauthn' ? undefined : api, configurable: true, writable: true });
                Object.defineProperty(navigator.credentials, 'get', { value: get, configurable: true });
            })();
        </script>
        <script type="importmap">{"imports": {"@hotwired/stimulus": "/assets/stimulus.js"}}</script>
    </head>
    <body>
    <main>{$body}</main>
    <script type="module">
        import { Application } from '@hotwired/stimulus';
        import Passkey from '/assets/passkey_controller.js';
        import PasskeySignal from '/assets/passkey_signal_controller.js';
        const application = Application.start();
        application.register('phil--identity-provider-bundle--passkey', Passkey);
        application.register('phil--identity-provider-bundle--passkey-signal', PasskeySignal);
        setTimeout(() => { document.documentElement.dataset.settled = 'true'; }, 300);
    </script>
    </body>
    </html>
    HTML;
