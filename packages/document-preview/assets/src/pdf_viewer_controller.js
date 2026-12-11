// The PDF viewer controller, registered as `phil--document-preview--pdf-viewer`, on the figure DocumentPreviewRenderer
// writes when it is given PDF.js's worker. Where the browser shows PDFs itself, it does nothing: the `object` does the
// work. Elsewhere it reveals the button the server wrote hidden; only a click loads PDF.js, then the document's pages
// are drawn in place of the page images. The link to the document stays under the figure whatever happens.

import { Controller } from '@hotwired/stimulus';

import { drawingScale, needsScriptedViewer, pageLabel, pagesToDraw } from './viewer.js';

export default class extends Controller {
    static targets = ['open', 'pages'];

    static values = {
        src: String,
        worker: String,
        page: { type: Number, default: 1 },
        pageLabel: String,
    };

    connect() {
        if (needsScriptedViewer(window.navigator)) {
            this.showButtons(true);
        }
    }

    async open() {
        this.showButtons(false);

        try {
            const pdfjs = await import('pdfjs-dist');
            pdfjs.GlobalWorkerOptions.workerSrc = this.workerValue;
            // No `eval` for fonts: a PDF uploaded by anyone must not run code in the page (CVE-2024-4367).
            const document = await pdfjs.getDocument({ url: this.srcValue, isEvalSupported: false }).promise;
            const canvases = [];

            for (const number of pagesToDraw(document.numPages, this.pageValue)) {
                canvases.push(await this.draw(await document.getPage(number), number));
            }

            this.pagesTarget.replaceChildren(...canvases);
        } catch (error) {
            // The page images and the link are still there; the reader may try again.
            this.showButtons(true);
            console.error(error);
        }
    }

    async draw(page, number) {
        const width = page.getViewport({ scale: 1 }).width;
        const viewport = page.getViewport({
            scale: drawingScale(width, this.pagesTarget.clientWidth, window.devicePixelRatio),
        });
        const canvas = this.element.ownerDocument.createElement('canvas');
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', pageLabel(this.pageLabelValue, number));
        await page.render({ canvas, canvasContext: canvas.getContext('2d'), viewport }).promise;

        return canvas;
    }

    showButtons(shown) {
        for (const button of this.openTargets) {
            button.hidden = !shown;
        }
    }
}
