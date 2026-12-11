<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * A preview kept with its media: the names of its files in the store, which the application serves at the addresses
 * it chooses (PreviewAssets).
 */
final readonly class StoredPreview
{
    public const string PDF_NAME = 'document.pdf';

    /**
     * @param string|null     $pdf   the name of the converted PDF; null when the document is a PDF, served as it is
     * @param list<Thumbnail> $pages in page order
     */
    public function __construct(
        public PreviewKey $key,
        public int $pageCount,
        public ?string $pdf,
        public array $pages,
    ) {
    }

    /**
     * The names every store gives a preview's files: `document.pdf`, then `page-1.png` and on.
     */
    public static function named(PreviewKey $key, GeneratedPreview $preview): self
    {
        return new self(
            $key,
            $preview->pageCount,
            null === $preview->pdf ? null : self::PDF_NAME,
            array_map(
                static fn (RenderedPage $page): Thumbnail => new Thumbnail($page->page, self::pageName($page), $page->size->format, $page->size->width, $page->size->height),
                $preview->pages,
            ),
        );
    }

    /**
     * The bytes of each file, by name.
     *
     * @return array<string, string>
     */
    public static function files(GeneratedPreview $preview): array
    {
        $files = null === $preview->pdf ? [] : [self::PDF_NAME => $preview->pdf];
        foreach ($preview->pages as $page) {
            $files[self::pageName($page)] = $page->bytes;
        }

        return $files;
    }

    /**
     * @return array{pageCount: int, pdf: string|null, pages: list<array{page: int, name: string, format: string, width: int, height: int}>}
     */
    public function toArray(): array
    {
        return [
            'pageCount' => $this->pageCount,
            'pdf' => $this->pdf,
            'pages' => array_map(
                static fn (Thumbnail $page): array => ['page' => $page->page, 'name' => $page->name, 'format' => $page->format->value, 'width' => $page->width, 'height' => $page->height],
                $this->pages,
            ),
        ];
    }

    /**
     * @throws PreviewFailed when the description is not one toArray() writes
     */
    public static function fromArray(PreviewKey $key, mixed $data): self
    {
        if (!\is_array($data) || !\is_int($data['pageCount'] ?? null) || !\array_key_exists('pdf', $data) || (null !== $data['pdf'] && self::PDF_NAME !== $data['pdf']) || !\is_array($data['pages'] ?? null) || !array_is_list($data['pages'])) {
            throw self::damaged($key);
        }
        $pages = [];
        foreach ($data['pages'] as $page) {
            if (!\is_array($page) || !\is_int($page['page'] ?? null) || !\is_string($page['format'] ?? null) || !\is_int($page['width'] ?? null) || !\is_int($page['height'] ?? null)) {
                throw self::damaged($key);
            }
            $format = ImageFormat::tryFrom($page['format']);
            if (!$format instanceof ImageFormat || ($page['name'] ?? null) !== self::thumbnailName($page['page'], $format)) {
                throw self::damaged($key);
            }
            $pages[] = new Thumbnail($page['page'], $page['name'], $format, $page['width'], $page['height']);
        }

        return new self($key, $data['pageCount'], $data['pdf'], $pages);
    }

    /**
     * Whether a file of this name belongs to the preview: a store reads no other.
     */
    public function holds(string $name): bool
    {
        return $name === $this->pdf || [] !== array_filter($this->pages, static fn (Thumbnail $page): bool => $name === $page->name);
    }

    private static function pageName(RenderedPage $page): string
    {
        return self::thumbnailName($page->page, $page->size->format);
    }

    private static function thumbnailName(int $page, ImageFormat $format): string
    {
        return 'page-'.$page.'.'.$format->extension();
    }

    private static function damaged(PreviewKey $key): PreviewFailed
    {
        return PreviewFailed::because(\sprintf('The preview "%s" of the media "%s" is damaged.', $key->name(), $key->mediaId));
    }
}
