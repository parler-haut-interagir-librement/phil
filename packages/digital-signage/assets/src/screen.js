// What the screen controller decides without a DOM, kept apart so that Node's test runner reaches it.

// Bounds of the wait before the page is reloaded: never a reload loop, never more than the server's own maximum.
export const MIN_RELOAD_MS = 1000;
export const MAX_RELOAD_MS = 300000;

// The wait after a failed reload, doubled at each failure up to MAX_RELOAD_MS.
export const RETRY_MS = 15000;

// The wait before the page made at `refreshAt` is reloaded, an ISO 8601 instant; an unreadable one waits a minute.
export function reloadDelay(refreshAt, now) {
    const due = Date.parse(refreshAt);

    if (Number.isNaN(due)) {
        return 60000;
    }

    return Math.min(MAX_RELOAD_MS, Math.max(MIN_RELOAD_MS, due - now));
}

export function retryDelay(failures) {
    return Math.min(MAX_RELOAD_MS, RETRY_MS * 2 ** Math.max(0, failures - 1));
}

// Whether the page shown is too old to be trusted: made more than `staleAfterSeconds` ago, or at an unreadable instant.
export function isStale(generatedAt, now, staleAfterSeconds) {
    const made = Date.parse(generatedAt);

    return Number.isNaN(made) || now - made > staleAfterSeconds * 1000;
}

// The version an update announces, or null for a message that is not one of ours.
export function announcedVersion(data) {
    try {
        const update = JSON.parse(data);

        return typeof update?.version === 'string' && update.version !== '' ? update.version : null;
    } catch {
        return null;
    }
}

export function shouldReload(currentVersion, announced) {
    return announced !== null && announced !== currentVersion;
}

// The language as `Intl` takes it, a BCP 47 tag: PHP writes `fr_CA`, and a system `fr_CA.UTF-8`. English when unreadable.
function languageTag(language) {
    try {
        return Intl.getCanonicalLocales(language.split(/[.@]/)[0].replaceAll('_', '-'))[0];
    } catch {
        return 'en';
    }
}

// The time of day of an instant on the screen's clock, in the screen's time zone and language, on 24 hours.
export function clockTime(instant, timeZone, language) {
    return new Intl.DateTimeFormat(languageTag(language), {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: timeZone || 'UTC',
    }).format(instant);
}

export function fillTime(template, time) {
    return template.replaceAll('{time}', time);
}
