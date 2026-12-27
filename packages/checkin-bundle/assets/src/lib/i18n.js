// The labels of the desk controller, in English and French; a locale such as `fr_CA` takes French, an unknown one
// English. `{label}`, `{time}` and `{count}` are replaced. A label counted has a `…One` form for a count of one.

export const MESSAGES = {
    en: {
        admitted: 'Admitted',
        checked_out: 'Checked out',
        already_admitted: 'Already admitted',
        already_admitted_at: 'Already admitted at {time}',
        not_inside: 'Not checked in',
        not_yet_valid: 'Not valid yet',
        expired: 'Expired',
        revoked: 'Revoked',
        wrong_checkpoint: 'Not valid at this checkpoint',
        unknown: 'Unknown code',
        collision: 'Duplicate scan, scan again',
        busy: 'Busy, scan again',
        refused: 'The scan was refused',
        not_allowed: 'Not allowed on this device',
        offline: 'Offline',
        online: 'Online',
        offlineNoManifest: 'Offline, and no list of credentials on this device',
        decidedOffline: 'decided offline',
        pending: '{count} scans to send',
        pendingOne: '{count} scan to send',
        unrecorded: '{count} offline scans not recorded by the server',
        unrecordedOne: '{count} offline scan not recorded by the server',
        notKept: 'not kept on this device',
        listNotKept: 'list not kept: do not close this page',
        toConfirm: 'Presence was to verify, check who came in',
    },
    fr: {
        admitted: 'Admis',
        checked_out: 'Sortie notée',
        already_admitted: 'Déjà admis',
        already_admitted_at: 'Déjà admis à {time}',
        not_inside: 'Pas entré',
        not_yet_valid: 'Pas encore valide',
        expired: 'Expiré',
        revoked: 'Révoqué',
        wrong_checkpoint: 'Non valide à ce point de contrôle',
        unknown: 'Code inconnu',
        collision: 'Scan en double, scannez de nouveau',
        busy: 'Occupé, scannez de nouveau',
        refused: 'Le scan a été refusé',
        not_allowed: 'Non permis sur cet appareil',
        offline: 'Hors ligne',
        online: 'En ligne',
        offlineNoManifest: 'Hors ligne, et aucune liste de titres sur cet appareil',
        decidedOffline: 'décidé hors ligne',
        pending: '{count} scans à envoyer',
        pendingOne: '{count} scan à envoyer',
        unrecorded: '{count} scans hors ligne non enregistrés par le serveur',
        unrecordedOne: '{count} scan hors ligne non enregistré par le serveur',
        notKept: 'non gardé sur cet appareil',
        listNotKept: 'liste non gardée : ne fermez pas cette page',
        toConfirm: 'Présence à vérifier, regardez qui est entré',
    },
};

export function translator(locale, overrides = {}) {
    const language = String(locale ?? '')
        .toLowerCase()
        .split(/[-_]/)[0];
    const messages = { ...MESSAGES.en, ...(MESSAGES[language] ?? {}), ...overrides };

    return (key, values = {}) => {
        const one = `${key}One`;
        // An application that replaced only the plural keeps its own label for one too.
        const replaced = Object.hasOwn(overrides, key) && !Object.hasOwn(overrides, one);
        const label = 1 === values.count && !replaced ? (messages[one] ?? messages[key]) : messages[key];

        return String(label ?? key).replace(/\{(\w+)\}/g, (whole, name) =>
            undefined === values[name] ? whole : String(values[name]),
        );
    };
}
