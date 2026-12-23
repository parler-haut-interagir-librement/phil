<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

/**
 * The file of a medium: its name, its media type and its bytes.
 */
final readonly class KitFile
{
    /** The images a browser shows without running anything in them; any other file is downloaded. */
    public const array IMAGES = ['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'image/gif'];

    public function __construct(
        public string $filename,
        public string $mimeType,
        public string $contents,
    ) {
    }

    /**
     * Whether a browser may show the file inline: a raster image.
     */
    public function isInline(): bool
    {
        return \in_array($this->mimeType, self::IMAGES, true);
    }

    /**
     * The name of the file in an archive: its letters, digits, dots, hyphens and underscores, other characters made
     * hyphens, without a leading dot, 100 characters at most; `file` when nothing is left.
     */
    public function safeName(): string
    {
        $name = ltrim(substr((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->filename), -100), '.-');

        return '' === $name ? 'file' : $name;
    }
}
