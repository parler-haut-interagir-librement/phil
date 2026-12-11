// What the PDF viewer controller decides without a DOM, kept apart so that Node's test runner reaches it.

// The most pages drawn at once: a long document stays a download, its link under the viewer.
export const MAX_PAGES = 50;

// Whether the page should offer the scripted viewer: only where the browser says it has no PDF viewer of its own, or
// is too old to say (`navigator.pdfViewerEnabled`, HTML Living Standard).
export function needsScriptedViewer(navigator) {
    return true !== navigator.pdfViewerEnabled;
}

// The pages drawn, from the one the document opens at, at most MAX_PAGES of them, never past the last.
export function pagesToDraw(pageCount, firstPage) {
    const first = Number.isInteger(firstPage) && firstPage >= 1 && firstPage <= pageCount ? firstPage : 1;
    const last = Math.min(pageCount, first + MAX_PAGES - 1);
    const pages = [];

    for (let page = first; page <= last; page++) {
        pages.push(page);
    }

    return pages;
}

// The scale a page is drawn at: as wide as its box, sharp on a dense screen, never wider than four times its size.
export function drawingScale(pageWidth, boxWidth, pixelRatio) {
    if (!(pageWidth > 0) || !(boxWidth > 0)) {
        return 1;
    }

    return Math.min(4, (boxWidth / pageWidth) * (pixelRatio > 0 ? pixelRatio : 1));
}

// The text alternative of a drawn page, from the template the server wrote with its title already in.
export function pageLabel(template, page) {
    return template.replaceAll('{page}', String(page));
}
