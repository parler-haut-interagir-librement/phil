<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

/**
 * The format of an uploaded file, when its first bytes agree with its name.
 *
 * A file is shown in the page under the media type of its format: a `.pdf` that holds HTML must never reach the
 * browser as a PDF, nor a renamed archive as an ODT. The name chooses the format; the bytes confirm it or the file has
 * none.
 */
final class FormatSniffer
{
    /**
     * The bytes to read from the start of a file: enough for a PDF header that begins within its first 1024 bytes.
     */
    public const int HEAD_LENGTH = 1032;

    private const string ZIP_LOCAL_FILE = "PK\x03\x04";

    /**
     * @param string $head the first bytes of the file, HEAD_LENGTH of them or the whole file when it is shorter
     */
    public static function sniff(string $fileName, string $head): ?DocumentFormat
    {
        $format = DocumentFormat::fromFileName($fileName);
        if (!$format instanceof DocumentFormat) {
            return null;
        }
        $confirmed = match ($format) {
            DocumentFormat::Pdf => self::isPdf($head),
            DocumentFormat::Docx => str_starts_with($head, self::ZIP_LOCAL_FILE),
            DocumentFormat::Odt => self::isOpenDocument($head, DocumentFormat::Odt->mediaType()),
        };

        return $confirmed ? $format : null;
    }

    /**
     * ISO 32000 puts the `%PDF-1.n` or `%PDF-2.n` header at the start of the file; readers, and so we, accept it
     * anywhere in the first 1024 bytes.
     */
    private static function isPdf(string $head): bool
    {
        return 1 === preg_match('/%PDF-[12]\.[0-9]/', substr($head, 0, self::HEAD_LENGTH));
    }

    /**
     * ODF 1.2, part 3, 3.3: the first entry of the archive is `mimetype`, stored uncompressed with no extra field, so
     * its media type sits at byte 38. Its stored size tells an ODT from a template (`…text-template`) or a master
     * document (`…text-master`).
     */
    private static function isOpenDocument(string $head, string $mediaType): bool
    {
        $entryName = 'mimetype'.$mediaType;
        if (!str_starts_with($head, self::ZIP_LOCAL_FILE) || $entryName !== substr($head, 30, \strlen($entryName))) {
            return false;
        }
        /** @var array{method: int, size: int, nameLength: int, extraLength: int} $entry */
        $entry = unpack('@8/vmethod/@18/Vsize/@26/vnameLength/vextraLength', $head);

        return 0 === $entry['method']
            && \strlen($mediaType) === $entry['size']
            && 8 === $entry['nameLength']
            && 0 === $entry['extraLength'];
    }
}
