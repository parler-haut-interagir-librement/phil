<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Gotenberg;

use Closure;
use Override;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\PreviewGenerator;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use Phil\PagedMedia\Gotenberg\Exception\GotenbergException;
use Phil\PagedMedia\Gotenberg\Files;
use Phil\PagedMedia\Gotenberg\Gotenberg;
use Phil\PagedMedia\Gotenberg\InputFile;
use Phil\PagedMedia\Gotenberg\LibreOffice\LibreOfficeOptions;
use Phil\PagedMedia\Gotenberg\Pipeline;
use Phil\PagedMedia\Gotenberg\Result;
use Phil\PagedMedia\Gotenberg\Stage\ImageFormat as GotenbergImageFormat;
use Phil\PagedMedia\Gotenberg\Stage\Render;
use ZipArchive;

/**
 * Previews through Gotenberg 9, with the client of phil/paged-media: LibreOffice converts a DOCX or an ODT to PDF, the
 * PDF's pages are counted, then the first ones drawn. Three requests rather than one, since Gotenberg refuses to draw a
 * page past the last and the count is not known before the conversion.
 */
final readonly class GotenbergPreviewGenerator implements PreviewGenerator
{
    public function __construct(
        private Gotenberg $gotenberg,
        private LibreOfficeOptions $conversion = new LibreOfficeOptions(),
    ) {
    }

    /**
     * @throws PreviewFailed also when the document cannot be read: the client refuses it before sending anything
     */
    #[Override]
    public function generate(string $path, DocumentFormat $format, ThumbnailOptions $thumbnails): GeneratedPreview
    {
        try {
            $pdf = $format->opensInPage() ? null : $this->gotenberg->convert(Files::of(InputFile::fromPath($path, 'document.'.$format->value)), $this->conversion)->contents();
            $source = Files::of(null === $pdf ? InputFile::fromPath($path, 'document.pdf') : InputFile::fromContents('document.pdf', $pdf));
            $info = array_first($this->gotenberg->info($source));
            if (null === $info || $info->pages < 1) {
                throw PreviewFailed::because(\sprintf('The document "%s" has no page to preview.', $path));
            }
            $last = min($info->pages, $thumbnails->pages);
            $drawn = $this->gotenberg->pipe($source, new Pipeline(new Render(
                '1-'.$last,
                $thumbnails->dpi,
                GotenbergImageFormat::from($thumbnails->format->value),
                $thumbnails->quality,
            )));

            return new GeneratedPreview($info->pages, $pdf, $this->pages($drawn, $last, $thumbnails->format));
        } catch (GotenbergException $gotenbergException) {
            throw PreviewFailed::because(\sprintf('Gotenberg could not preview "%s": %s', $path, $gotenbergException->getMessage()), $gotenbergException);
        }
    }

    /**
     * One page comes back as an image, several in a ZIP; each is named after the PDF, its page and its format
     * (`document_2.png`).
     *
     * @return list<RenderedPage>
     */
    private function pages(Result $drawn, int $last, ImageFormat $format): array
    {
        if (!$drawn->isZip()) {
            return $this->collect($last, $format, static fn (string $name): string|false => $name === $drawn->filename ? $drawn->contents() : false);
        }
        // ZipArchive reads only files: the answer is streamed to one, removed once its images are read. tempnam()
        // creates it readable by its owner only, whatever the umask, before Gotenberg's bytes reach it.
        $file = @tempnam(sys_get_temp_dir(), 'document-preview-');

        if (false === $file) {
            throw PreviewFailed::because('Gotenberg answered with a ZIP that cannot be kept for reading.');
        }

        try {
            $drawn->saveTo($file);
            $archive = new ZipArchive();
            if (true !== $archive->open($file, ZipArchive::RDONLY)) {
                throw PreviewFailed::because('Gotenberg answered with a ZIP that cannot be opened.');
            }

            return $this->collect($last, $format, $archive->getFromName(...));
        } finally {
            @unlink($file);
        }
    }

    /**
     * @param Closure(string): (string|false) $image the bytes of an image by its name, false when there is none
     *
     * @return list<RenderedPage>
     */
    private function collect(int $last, ImageFormat $format, Closure $image): array
    {
        $pages = [];
        for ($page = 1; $page <= $last; ++$page) {
            $bytes = $image(\sprintf('document_%d.%s', $page, $format->value));
            if (false === $bytes) {
                throw PreviewFailed::because(\sprintf('Gotenberg left page %d out of its answer.', $page));
            }
            $pages[] = new RenderedPage($page, $bytes);
        }

        return $pages;
    }
}
