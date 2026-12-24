// The core of ThemeSwitcher, without Stimulus or the DOM: the choices of the colour scheme and the one stored.

export const THEMES = ['light', 'dark'];

/** A choice of the switcher, `light` or `dark`, else `system`. */
export function choice(value) {
    return THEMES.includes(value) ? value : 'system';
}

/**
 * The scheme stored under a key; `system` where the storage cannot be read. `read` gives the storage: a browser that
 * refuses it throws as soon as it is named, which is caught here.
 */
export function stored(read, key) {
    try {
        return choice(read().getItem(key));
    } catch {
        return 'system';
    }
}

/** The scheme of one part of the page: the one it already has, else the one checked, else `light`. */
export function scopedTheme(current, checked) {
    return [current, checked].find((theme) => THEMES.includes(theme)) ?? 'light';
}
