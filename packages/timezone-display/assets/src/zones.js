// What the controllers compute with Intl alone, kept apart so that Node's test runner reaches it without a DOM.

// The zone of the browser, or null when it reports none.
export function browserZone() {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || null;
}

// The offset of a zone at an instant, such as `GMT-05:00`: two zones that share it show the same time.
export function offset(instant, zone) {
    const formatter = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'longOffset' });

    return formatter.formatToParts(instant).find((part) => 'timeZoneName' === part.type).value;
}

// The date and the time in a zone, then its short name apart: Intl refuses `timeZoneName` beside `dateStyle`.
export function write(instant, zone, locale, dateStyle, timeStyle) {
    const styles = {};

    if ('none' !== dateStyle) {
        styles.dateStyle = dateStyle;
    }

    if ('none' !== timeStyle) {
        styles.timeStyle = timeStyle;
    }

    const name = new Intl.DateTimeFormat(locale, { timeZone: zone, timeZoneName: 'short' }).formatToParts(instant);

    return {
        text: new Intl.DateTimeFormat(locale, { ...styles, timeZone: zone }).format(instant),
        abbreviation: name.find((part) => 'timeZoneName' === part.type).value,
    };
}

// A locale tag the browser does not know falls back to its own locale rather than leaving the server's time.
export function knownLocale(locale) {
    try {
        return Intl.DateTimeFormat.supportedLocalesOf(locale).length > 0 ? locale : undefined;
    } catch {
        return undefined;
    }
}
