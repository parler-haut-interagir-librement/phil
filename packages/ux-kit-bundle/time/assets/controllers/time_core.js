// The core of Time, without Stimulus or the DOM: the words of a moment in a zone, from Intl alone, so that Node's test
// runner and the web components of lot I reach it as the controller does. Its texts come from outside: the label is
// translated by the server, `{time}` and `{zone}` left in it.

const DATE_STYLES = ['short', 'medium', 'long', 'full'];
const TIME_STYLES = ['short', 'medium'];

/** The zone of the browser, or null when it reports none. */
export function browserZone() {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || null;
}

/** A language tag Intl knows, `fr_CA` read as `fr-CA`; undefined, the browser's own, for any other. */
export function knownLocale(locale) {
    if (!locale) {
        return undefined;
    }

    try {
        const tag = String(locale).replaceAll('_', '-');

        return Intl.DateTimeFormat.supportedLocalesOf(tag).length > 0 ? tag : undefined;
    } catch {
        return undefined;
    }
}

/**
 * The words of `instant` in `zone`, as the server writes them: the date and the time in their styles, then, with a time,
 * the zone named inside the label. Null for an instant or a zone Intl cannot read, the server's words then staying.
 */
export function localText(instant, { zone, locale, dateStyle = 'medium', timeStyle = 'none', zoneStyle = 'short', label = '' }) {
    if (!(instant instanceof Date) || Number.isNaN(instant.getTime()) || !zone) {
        return null;
    }

    const language = knownLocale(locale);
    const styles = {};
    const withTime = TIME_STYLES.includes(timeStyle);

    if (DATE_STYLES.includes(dateStyle)) {
        styles.dateStyle = dateStyle;
    }

    if (withTime) {
        styles.timeStyle = timeStyle;
    }

    // Both left out: the date stays, as on the server.
    if (!styles.dateStyle && !withTime) {
        styles.dateStyle = 'medium';
    }

    try {
        const time = new Intl.DateTimeFormat(language, { ...styles, timeZone: zone }).format(instant);

        if (!withTime) {
            return time;
        }

        // Intl refuses timeZoneName beside dateStyle and timeStyle: the zone is named apart.
        const name = new Intl.DateTimeFormat(language, {
            timeZone: zone,
            timeZoneName: 'long' === zoneStyle ? 'long' : 'short',
        })
            .formatToParts(instant)
            .find((part) => 'timeZoneName' === part.type).value;

        return (label || '{time} ({zone})').replace('{time}', () => time).replace('{zone}', () => name);
    } catch {
        return null;
    }
}
