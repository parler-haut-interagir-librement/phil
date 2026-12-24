// The core of Popover, without Stimulus or the DOM: when a popover closes for another of its group.

/** Whether a popover closes for the one just `opened`: it is open, and both have the same name and not the same source. */
export function yields({ open, name, source }, opened) {
    return open && name !== '' && opened.name === name && opened.source !== source;
}
