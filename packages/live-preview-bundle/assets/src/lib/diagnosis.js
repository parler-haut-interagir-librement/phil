// Why a preview cannot be seen, as the key of a message: what the person can do about it, never what the server said.

import { MARKER } from './document.js';

/** Whether the address belongs to another origin, where neither the session nor the frame can be reached. */
export function isElsewhere(url, scope = globalThis) {
    return new URL(url, scope.location.href).origin !== scope.location.origin;
}

/** Whether a firewall answered in place of the bundle, which never redirects nor answers 401. */
export function isSignedOut(response) {
    return 'opaqueredirect' === response.type || 401 === response.status;
}

/** Why the session was not recognized: `cookies` when the browser holds them back, `session` otherwise. */
export async function signedOutKey(scope = globalThis) {
    if (false === scope.navigator?.cookieEnabled) {
        return 'cookies';
    }

    // Only a page framed by another site loses its cookies so; outside HTTPS the browser always answers false.
    if (scope.isSecureContext && scope.top !== scope.self) {
        try {
            if (false === (await scope.document.hasStorageAccess?.())) {
                return 'cookies';
            }
        } catch {
            return 'session';
        }
    }

    return 'session';
}

/**
 * Asks again for the page of a frame that shows something else: `otherHost`, `cookies`, `session`, `unavailable`, or
 * null when the server gives the right page, and the browser is then what refused it, or it was not given before.
 */
export async function diagnose(url, signal, scope = globalThis) {
    if (isElsewhere(url, scope)) {
        return 'otherHost';
    }

    try {
        const response = await scope.fetch(url, {
            // Without it, Symfony would lead to the empty frame after the next login.
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'manual',
            signal,
        });

        if (isSignedOut(response)) {
            return await signedOutKey(scope);
        }

        return 200 === response.status && (await response.text()).includes(MARKER) ? null : 'unavailable';
    } catch {
        return 'unavailable';
    }
}

/**
 * Asks for the page of the form, so that the next login leads back to it: Symfony returns to the last page refused,
 * which could be the empty frame.
 */
export async function askToComeBack(scope = globalThis) {
    try {
        await scope.fetch(scope.location.href, { credentials: 'same-origin', cache: 'no-store', redirect: 'manual' });
    } catch {
        // The login then leads where the application chose.
    }
}
