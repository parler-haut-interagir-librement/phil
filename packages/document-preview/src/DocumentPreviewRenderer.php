<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;

/**
 * The HTML of a document's preview, readable without JavaScript.
 *
 * A PDF, or the PDF a DOCX or an ODT was converted to, opens in the page in the browser's own viewer, an `object`
 * named by the document's title. A browser that has none, as on most phones, shows in its place the first pages as
 * images, when the preview has them, and a message. With PDF.js configured, the Stimulus controller of the package
 * offers there a button that loads PDF.js, only then, and draws the document in the page. The link to the document
 * itself stays under it in every case, with its format and size, and is all a document without a PDF gets.
 */
final readonly class DocumentPreviewRenderer
{
    private const string CONTROLLER = 'phil--document-preview--pdf-viewer';

    private PreviewLabels $labels;

    /**
     * @param string|null $pdfJsWorker the address of PDF.js's worker module (`pdf.worker.min.mjs`); without it, the
     *                                 page has no scripted viewer
     *
     * @throws InvalidDocument with a worker address the page cannot carry
     */
    public function __construct(
        ?PreviewLabels $labels = null,
        private ?string $pdfJsWorker = null,
    ) {
        $this->labels = $labels ?? PreviewLabels::english();
        if (null !== $pdfJsWorker) {
            ServedAddress::check($pdfJsWorker, "PDF.js's worker");
        }
    }

    /**
     * @param int                $page   the page the viewer opens at, the first one by default
     * @param PreviewAssets|null $assets the converted PDF and the page images kept with the media, when there are some
     *
     * @throws InvalidDocument with a page before the first
     */
    public function render(Document $document, int $page = 1, ?PreviewAssets $assets = null): string
    {
        if ($page < 1) {
            throw InvalidDocument::because(\sprintf('A document opens at its first page or after; got page %d.', $page));
        }

        $link = \sprintf(
            '<a href="%s" type="%s">%s</a>',
            $this->escape($document->url),
            $document->format->mediaType(),
            $this->escape($this->labels->link($document->format, $document->title, $document->byteSize)),
        );
        $pdf = $assets->pdfUrl ?? ($document->format->opensInPage() ? $document->url : null);

        if (null === $pdf) {
            $images = $this->pageImages($document, $assets->pages ?? [], false);

            return [] === $images
                ? '<p class="document-preview document-preview__link">'.$link.'</p>'
                : implode("\n", ['<figure class="document-preview">', ...$images, '<figcaption class="document-preview__link">'.$link.'</figcaption>', '</figure>']);
        }

        $worker = $this->pdfJsWorker;
        $scripted = null !== $worker;

        return implode("\n", [
            '<figure class="document-preview"'.($scripted ? $this->controller($document, $pdf, $page, $worker) : '').'>',
            // RFC 8118: `#page=` opens the PDF at that page; the browsers' viewers read it.
            \sprintf(
                '<object class="document-preview__viewer" data="%s" type="application/pdf" aria-label="%s">',
                $this->escape($pdf).($page > 1 ? '#page='.$page : ''),
                $this->escape($document->title),
            ),
            ...$this->pageImages($document, $assets->pages ?? [], $scripted),
            '<p class="document-preview__unavailable">'.$this->escape($this->labels->unavailable).'</p>',
            ...($scripted ? [$this->openButton()] : []),
            '</object>',
            '<figcaption class="document-preview__link">'.$link.'</figcaption>',
            '</figure>',
        ]);
    }

    /**
     * @param list<PageImage> $images
     *
     * @return list<string> the lines of the images' block; none without images, unless the scripted viewer draws there
     */
    private function pageImages(Document $document, array $images, bool $scripted): array
    {
        if ([] === $images && !$scripted) {
            return [];
        }
        $lines = ['<div class="document-preview__pages"'.($scripted ? ' data-'.self::CONTROLLER.'-target="pages"' : '').'>'];
        foreach ($images as $image) {
            $lines[] = \sprintf(
                '<img src="%s" alt="%s" width="%d" height="%d" loading="lazy" decoding="async">',
                $this->escape($image->url),
                $this->escape($this->labels->pageImage($document->title, $image->page)),
                $image->width,
                $image->height,
            );
        }
        $lines[] = '</div>';

        return $lines;
    }

    private function controller(Document $document, string $pdf, int $page, string $worker): string
    {
        $values = [
            'src' => $pdf,
            'worker' => $worker,
            'page' => (string) $page,
            'page-label' => $this->labels->pageTemplate($document->title),
        ];
        $attributes = ' data-controller="'.self::CONTROLLER.'"';
        foreach ($values as $name => $value) {
            $attributes .= \sprintf(' data-%s-%s-value="%s"', self::CONTROLLER, $name, $this->escape($value));
        }

        return $attributes;
    }

    /**
     * Hidden until the controller finds a browser without a PDF viewer: without JavaScript, it never shows.
     */
    private function openButton(): string
    {
        return \sprintf(
            '<button type="button" class="document-preview__open" data-%1$s-target="open" data-action="%1$s#open" hidden>%2$s</button>',
            self::CONTROLLER,
            $this->escape($this->labels->openViewer),
        );
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
