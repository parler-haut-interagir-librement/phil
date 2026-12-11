<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\Document;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\DocumentPreviewRenderer;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;
use Phil\DocumentPreview\PageImage;
use Phil\DocumentPreview\PreviewAssets;
use Phil\DocumentPreview\PreviewLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentPreviewRenderer::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(ServedAddress::class)]
final class DocumentPreviewRendererTest extends TestCase
{
    public function testAPdfOpensInThePageWithItsLinkUnderIt(): void
    {
        $html = new DocumentPreviewRenderer()->render(new Document('/talks/slides.pdf', 'Slides', DocumentFormat::Pdf, 2_400_000));

        self::assertSame(<<<HTML
            <figure class="document-preview">
            <object class="document-preview__viewer" data="/talks/slides.pdf" type="application/pdf" aria-label="Slides">
            <p class="document-preview__unavailable">This browser does not show PDF documents in the page: the link below opens this one.</p>
            </object>
            <figcaption class="document-preview__link"><a href="/talks/slides.pdf" type="application/pdf">Download “Slides” (PDF, 2.4\u{00A0}MB)</a></figcaption>
            </figure>
            HTML, $html);
    }

    public function testThePdfOpensAtTheGivenPage(): void
    {
        $renderer = new DocumentPreviewRenderer();
        $document = new Document('/slides.pdf', 'Slides', DocumentFormat::Pdf);

        self::assertStringContainsString('data="/slides.pdf#page=12"', $renderer->render($document, 12));
        self::assertStringContainsString('data="/slides.pdf#page=2"', $renderer->render($document, 2));
        self::assertStringContainsString('data="/slides.pdf"', $renderer->render($document, 1));
    }

    public function testAPageBeforeTheFirstIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('A document opens at its first page or after; got page 0.');

        new DocumentPreviewRenderer()->render(new Document('/slides.pdf', 'Slides', DocumentFormat::Pdf), 0);
    }

    public function testADocumentThatDoesNotOpenInThePageGetsItsLinkAlone(): void
    {
        $html = new DocumentPreviewRenderer(PreviewLabels::french())->render(new Document('/lettre.odt', 'Lettre', DocumentFormat::Odt), 3);

        self::assertSame(
            "<p class=\"document-preview document-preview__link\"><a href=\"/lettre.odt\" type=\"application/vnd.oasis.opendocument.text\">Télécharger «\u{00A0}Lettre\u{00A0}» (ODT)</a></p>",
            $html,
        );
    }

    public function testEveryTextAndAddressIsEscaped(): void
    {
        $labels = new PreviewLabels('<b>{title}</b> ({details})', '<i>No viewer</i>', ['B', 'kB', 'MB', 'GB'], '.', '<u>{page}</u> {title}', '<s>Open</s>');
        $html = new DocumentPreviewRenderer($labels)->render(new Document('/a.pdf?x="1"&y=<2>', "\"Talk\" <b>\xFF", DocumentFormat::Pdf));

        self::assertSame(<<<HTML
            <figure class="document-preview">
            <object class="document-preview__viewer" data="/a.pdf?x=&quot;1&quot;&amp;y=&lt;2&gt;" type="application/pdf" aria-label="&quot;Talk&quot; &lt;b&gt;\u{FFFD}">
            <p class="document-preview__unavailable">&lt;i&gt;No viewer&lt;/i&gt;</p>
            </object>
            <figcaption class="document-preview__link"><a href="/a.pdf?x=&quot;1&quot;&amp;y=&lt;2&gt;" type="application/pdf">&lt;b&gt;&quot;Talk&quot; &lt;b&gt;\u{FFFD}&lt;/b&gt; (PDF)</a></figcaption>
            </figure>
            HTML, $html);
    }

    public function testAConvertedDocumentOpensItsPdfInThePageAndLinksToItself(): void
    {
        $assets = new PreviewAssets('/media/7/document.pdf', [new PageImage('/media/7/page-1.png', 1, 612, 792), new PageImage('/media/7/page-2.png', 2, 612, 792)]);
        $html = new DocumentPreviewRenderer()->render(new Document('/files/letter.docx', 'Letter', DocumentFormat::Docx, 12_000), 2, $assets);

        self::assertSame(<<<HTML
            <figure class="document-preview">
            <object class="document-preview__viewer" data="/media/7/document.pdf#page=2" type="application/pdf" aria-label="Letter">
            <div class="document-preview__pages">
            <img src="/media/7/page-1.png" alt="Page 1 of “Letter”" width="612" height="792" loading="lazy" decoding="async">
            <img src="/media/7/page-2.png" alt="Page 2 of “Letter”" width="612" height="792" loading="lazy" decoding="async">
            </div>
            <p class="document-preview__unavailable">This browser does not show PDF documents in the page: the link below opens this one.</p>
            </object>
            <figcaption class="document-preview__link"><a href="/files/letter.docx" type="application/vnd.openxmlformats-officedocument.wordprocessingml.document">Download “Letter” (DOCX, 12.0\u{00A0}kB)</a></figcaption>
            </figure>
            HTML, $html);
    }

    public function testAPdfWithPageImagesKeepsItsOwnAddress(): void
    {
        $html = new DocumentPreviewRenderer()->render(new Document('/slides.pdf', 'Slides', DocumentFormat::Pdf), 1, new PreviewAssets(null, [new PageImage('/p1.png', 1, 6, 8)]));

        self::assertStringContainsString('data="/slides.pdf" type="application/pdf"', $html);
        self::assertStringContainsString('<img src="/p1.png" alt="Page 1 of “Slides”" width="6" height="8"', $html);
    }

    public function testADocumentWithPageImagesButNoPdfShowsThemAboveItsLink(): void
    {
        $html = new DocumentPreviewRenderer()->render(new Document('/notes.odt', 'Notes', DocumentFormat::Odt), 1, new PreviewAssets(null, [new PageImage('/p1.png', 1, 6, 8)]));

        self::assertSame(<<<HTML
            <figure class="document-preview">
            <div class="document-preview__pages">
            <img src="/p1.png" alt="Page 1 of “Notes”" width="6" height="8" loading="lazy" decoding="async">
            </div>
            <figcaption class="document-preview__link"><a href="/notes.odt" type="application/vnd.oasis.opendocument.text">Download “Notes” (ODT)</a></figcaption>
            </figure>
            HTML, $html);
    }

    public function testADocumentWithoutPdfOrPageImagesGetsItsLinkAloneEvenWithTheScriptedViewer(): void
    {
        $html = new DocumentPreviewRenderer(null, '/pdf.worker.min.mjs')->render(new Document('/notes.odt', 'Notes', DocumentFormat::Odt), 1, new PreviewAssets());

        self::assertSame('<p class="document-preview document-preview__link"><a href="/notes.odt" type="application/vnd.oasis.opendocument.text">Download “Notes” (ODT)</a></p>', $html);
    }

    public function testTheScriptedViewerIsWiredToTheFigureAndOfferedByAHiddenButton(): void
    {
        $assets = new PreviewAssets('/m/document.pdf', [new PageImage('/m/page-1.png', 1, 6, 8)]);
        $html = new DocumentPreviewRenderer(PreviewLabels::french(), '/assets/pdf.worker.min.mjs')->render(new Document('/m/lettre.odt', 'Lettre', DocumentFormat::Odt), 3, $assets);

        self::assertSame(<<<HTML
            <figure class="document-preview" data-controller="phil--document-preview--pdf-viewer" data-phil--document-preview--pdf-viewer-src-value="/m/document.pdf" data-phil--document-preview--pdf-viewer-worker-value="/assets/pdf.worker.min.mjs" data-phil--document-preview--pdf-viewer-page-value="3" data-phil--document-preview--pdf-viewer-page-label-value="Page {page} de «\u{00A0}Lettre\u{00A0}»">
            <object class="document-preview__viewer" data="/m/document.pdf#page=3" type="application/pdf" aria-label="Lettre">
            <div class="document-preview__pages" data-phil--document-preview--pdf-viewer-target="pages">
            <img src="/m/page-1.png" alt="Page 1 de «\u{00A0}Lettre\u{00A0}»" width="6" height="8" loading="lazy" decoding="async">
            </div>
            <p class="document-preview__unavailable">Ce navigateur n’affiche pas les documents PDF dans la page\u{00A0}: le lien ci-dessous ouvre celui-ci.</p>
            <button type="button" class="document-preview__open" data-phil--document-preview--pdf-viewer-target="open" data-action="phil--document-preview--pdf-viewer#open" hidden>Afficher le document dans la page</button>
            </object>
            <figcaption class="document-preview__link"><a href="/m/lettre.odt" type="application/vnd.oasis.opendocument.text">Télécharger «\u{00A0}Lettre\u{00A0}» (ODT)</a></figcaption>
            </figure>
            HTML, $html);
    }

    public function testTheScriptedViewerDrawsInAnEmptyBlockWhenThereAreNoPageImages(): void
    {
        $html = new DocumentPreviewRenderer(null, 'https://cdn.example/pdf.worker.min.mjs')->render(new Document('/slides.pdf', 'Slides', DocumentFormat::Pdf));

        self::assertStringContainsString("<div class=\"document-preview__pages\" data-phil--document-preview--pdf-viewer-target=\"pages\">\n</div>", $html);
        self::assertStringContainsString('data-phil--document-preview--pdf-viewer-page-value="1"', $html);
    }

    public function testTheScriptedViewerValuesAndPageImagesAreEscaped(): void
    {
        $labels = new PreviewLabels('{title} ({details})', 'No viewer', ['B', 'kB', 'MB', 'GB'], '.', '<u>{page}</u> {title}', '<s>Open</s>');
        $assets = new PreviewAssets('/d.pdf?a="1"&b=<2>', [new PageImage('/p.png?a="1"', 1, 6, 8)]);
        $html = new DocumentPreviewRenderer($labels, '/w.mjs?v="2"')->render(new Document('/a.odt', '"T" <b>', DocumentFormat::Odt), 1, $assets);

        self::assertStringContainsString('src-value="/d.pdf?a=&quot;1&quot;&amp;b=&lt;2&gt;"', $html);
        self::assertStringContainsString('worker-value="/w.mjs?v=&quot;2&quot;"', $html);
        self::assertStringContainsString('page-label-value="&lt;u&gt;{page}&lt;/u&gt; &quot;T&quot; &lt;b&gt;"', $html);
        self::assertStringContainsString('<img src="/p.png?a=&quot;1&quot;" alt="&lt;u&gt;1&lt;/u&gt; &quot;T&quot; &lt;b&gt;"', $html);
        self::assertStringContainsString('hidden>&lt;s&gt;Open&lt;/s&gt;</button>', $html);
    }

    public function testAWorkerAtAScriptAddressIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('PDF.js\'s worker is served at an http(s) address or a path of the site; got "javascript:alert(1)".');

        new DocumentPreviewRenderer(null, 'javascript:alert(1)');
    }
}
