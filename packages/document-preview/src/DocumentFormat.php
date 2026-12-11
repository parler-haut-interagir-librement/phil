<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

/**
 * The formats a document may be previewed in.
 *
 * Only a PDF opens in the page, by the browser's own viewer; a DOCX or an ODT is offered as a link until it is
 * converted to PDF.
 */
enum DocumentFormat: string
{
    case Pdf = 'pdf';
    case Docx = 'docx';
    case Odt = 'odt';

    /**
     * The format a file name's extension names, whatever its case, or null.
     */
    public static function fromFileName(string $fileName): ?self
    {
        $dot = strrpos($fileName, '.');

        return false === $dot ? null : self::tryFrom(strtolower(substr($fileName, $dot + 1)));
    }

    public function mediaType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Odt => 'application/vnd.oasis.opendocument.text',
        };
    }

    /**
     * The name a reader knows the format by, shown beside the link.
     */
    public function label(): string
    {
        return strtoupper($this->value);
    }

    public function opensInPage(): bool
    {
        return self::Pdf === $this;
    }
}
