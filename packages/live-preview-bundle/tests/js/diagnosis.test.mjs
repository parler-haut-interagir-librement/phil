// Why a preview cannot be seen, under Node's test runner: `node --import ./tests/js/register.mjs --test tests/js`.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { askToComeBack, diagnose, isElsewhere, isSignedOut, signedOutKey } from '../../assets/src/lib/diagnosis.js';

const MARKED = '<!doctype html><html data-phil-live-preview-frame>';

/** The page of the form, at the top or framed by another site. */
const scope = ({ framed = false, secure = true, cookies = true, access, fetch } = {}) => {
    const page = {
        location: new URL('https://example.org/admin/articles/1'),
        navigator: { cookieEnabled: cookies },
        isSecureContext: secure,
        document: access ? { hasStorageAccess: access } : {},
        fetch,
    };
    page.self = page;
    page.top = framed ? {} : page;

    return page;
};

const answers = (status, text = '', type = 'basic') =>
    scope({ fetch: async () => ({ status, type, text: async () => text }) });

test('another host, port or scheme is elsewhere', () => {
    assert.equal(isElsewhere('/admin/_preview/frame', scope()), false);
    assert.equal(isElsewhere('https://example.org/frame', scope()), false);

    for (const url of ['https://www.example.org/frame', 'https://example.org:8443/frame', 'http://example.org/frame']) {
        assert.equal(isElsewhere(url, scope()), true, url);
    }
});

test('a firewall redirects or answers 401', () => {
    assert.equal(isSignedOut({ type: 'opaqueredirect', status: 0 }), true);
    assert.equal(isSignedOut({ type: 'basic', status: 401 }), true);
    assert.equal(isSignedOut({ type: 'basic', status: 403 }), false);
});

test('the cookies are blamed only when the browser holds them back', async () => {
    const yes = async () => true;
    const no = async () => false;
    const fails = async () => {
        throw new Error('no document');
    };

    assert.equal(await signedOutKey(scope()), 'session');
    assert.equal(await signedOutKey(scope({ cookies: false })), 'cookies');
    assert.equal(await signedOutKey(scope({ access: no })), 'session', 'not framed');
    assert.equal(await signedOutKey(scope({ framed: true, access: no })), 'cookies');
    assert.equal(await signedOutKey(scope({ framed: true, access: yes })), 'session');
    assert.equal(await signedOutKey(scope({ framed: true, access: no, secure: false })), 'session');
    assert.equal(await signedOutKey(scope({ framed: true })), 'session', 'an older browser');
    assert.equal(await signedOutKey(scope({ framed: true, access: fails })), 'session');
});

test('the frame is asked again, without a redirect nor a place to come back to', async () => {
    let sent = null;
    const { signal } = new AbortController();
    const page = scope({
        fetch: async (url, options) => {
            sent = { url, ...options };

            return { status: 200, type: 'basic', text: async () => MARKED };
        },
    });

    assert.equal(await diagnose('/frame', signal, page), null);
    assert.equal(sent.url, '/frame');
    assert.equal(sent.headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(sent.redirect, 'manual');
    assert.equal(sent.signal, signal);
});

test('what answers in place of the frame', async () => {
    assert.equal(await diagnose('http://example.org/frame', undefined, scope()), 'otherHost');
    assert.equal(await diagnose('/frame', undefined, answers(200, '<h1>Sign in</h1>')), 'unavailable');
    assert.equal(await diagnose('/frame', undefined, answers(404, MARKED)), 'unavailable');
    assert.equal(await diagnose('/frame', undefined, answers(500)), 'unavailable');
    assert.equal(await diagnose('/frame', undefined, answers(401)), 'session');
    assert.equal(await diagnose('/frame', undefined, answers(0, '', 'opaqueredirect')), 'session');
    assert.equal(
        await diagnose(
            '/frame',
            undefined,
            scope({
                fetch: async () => {
                    throw new TypeError('offline');
                },
            }),
        ),
        'unavailable',
    );
});

test('the page of the form is where the next login leads', async () => {
    let sent = null;
    await askToComeBack(
        scope({
            fetch: async (url, options) => {
                sent = { url, ...options };
            },
        }),
    );

    assert.equal(sent.url, 'https://example.org/admin/articles/1');
    // Symfony does not come back to a request a script says it sent.
    assert.equal(sent.headers, undefined);
    assert.equal(sent.redirect, 'manual');

    await askToComeBack(
        scope({
            fetch: async () => {
                throw new TypeError('offline');
            },
        }),
    );
});
