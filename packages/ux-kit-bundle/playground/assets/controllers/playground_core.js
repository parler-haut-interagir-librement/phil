// The core of Playground, without Stimulus or the DOM: the address of the page to ask for, and whether what came back
// may be read.

/** The address of the page with the choices, a list of names and texts; the last one of a name wins on the server. */
export function address(action, choices) {
    const url = new URL(action);
    url.search = new URLSearchParams(choices).toString();

    return url.href;
}

/** Whether an answer is a page of this site: neither a failure, nor another format, nor a page of elsewhere. */
export function isReadable({ ok, url, type }, origin) {
    return ok && /^text\/html\b/i.test(type ?? '') && new URL(url).origin === origin;
}
