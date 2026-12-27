<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use ZipArchive;

/**
 * The files of slides accepted, by their extension.
 */
enum SlidesType: string
{
    case Pdf = 'pdf';
    case PowerPoint = 'pptx';
    case OpenDocument = 'odp';

    private const string OPEN_DOCUMENT = 'application/vnd.oasis.opendocument.presentation';

    private const int MAX_ENTRIES = 20000;

    /**
     * The type of a file by its content; `null` for any other, and for a presentation that carries macros.
     */
    public static function of(string $path): ?self
    {
        $head = (string) file_get_contents($path, length: 5);

        if ('%PDF-' === $head) {
            return self::Pdf;
        }

        $archive = new ZipArchive();

        // An archive opens after any other content too: a page with a presentation behind it is no presentation.
        if (!str_starts_with($head, "PK\x03\x04") || true !== $archive->open($path, ZipArchive::RDONLY)) {
            return null;
        }

        return match (true) {
            self::hasMacros($archive) => null,
            false !== $archive->locateName('ppt/presentation.xml') => self::PowerPoint,
            self::OPEN_DOCUMENT === $archive->getFromName('mimetype', 100) => self::OpenDocument,
            default => null,
        };
    }

    /**
     * Whether an entry is a program: the VBA project of PowerPoint, the Basic libraries and the scripts of OpenDocument.
     * A folder of theirs left empty holds none. An archive of more entries than a presentation has is not read through, and counts as one.
     */
    private static function hasMacros(ZipArchive $archive): bool
    {
        if ($archive->numFiles > self::MAX_ENTRIES) {
            return true;
        }

        for ($index = 0; $index < $archive->numFiles; ++$index) {
            $name = $archive->getNameIndex($index);

            if (false === $name || 1 === preg_match('~(?:^|/)vbaProject\.bin$|^(?:Basic|Scripts)/.~i', $name)) {
                return true;
            }
        }

        return false;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::PowerPoint => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            self::OpenDocument => self::OPEN_DOCUMENT,
        };
    }
}
