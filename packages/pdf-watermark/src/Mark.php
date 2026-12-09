<?php

declare(strict_types=1);

namespace Phil\PdfWatermark;

use Phil\PdfWatermark\Exception\InvalidMark;

/**
 * The one discreet line stamped on each page and kept in the document's information: who bought the copy, and which
 * order it came from. Runs of whitespace become one space; the text holds 1 to 200 characters.
 */
final readonly class Mark
{
    public const int MAX_LENGTH = 200;

    private function __construct(
        public string $text,
    ) {
    }

    /**
     * @throws InvalidMark when the text is not UTF-8, holds a control character, or has no character or more than 200
     */
    public static function of(string $text): self
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidMark::because('The text of a mark is not UTF-8.');
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (1 === preg_match('/[\p{Cc}\p{Cf}\p{Co}\p{Cs}\p{Zl}\p{Zp}]/u', $text)) {
            throw InvalidMark::because('The text of a mark holds a control character.');
        }

        if ('' === $text || mb_strlen($text) > self::MAX_LENGTH) {
            throw InvalidMark::because(\sprintf('The text of a mark holds 1 to %d characters.', self::MAX_LENGTH));
        }

        return new self($text);
    }

    /**
     * The mark of a sold copy: the buyer's name and the order number, joined by a middle dot.
     */
    public static function forBuyer(string $name, string $order): self
    {
        return self::of($name.' · '.$order);
    }

    /**
     * The text in Windows-1252, the encoding of the standard font that draws it; a character outside it becomes `?`.
     */
    public function latin(): string
    {
        $latin = '';

        foreach (mb_str_split($this->text) as $character) {
            $converted = mb_convert_encoding($character, 'Windows-1252', 'UTF-8');
            $latin .= mb_convert_encoding($converted, 'UTF-8', 'Windows-1252') === $character ? $converted : '?';
        }

        return $latin;
    }

    /**
     * The text in UTF-16 with its byte order mark, as the document's information keeps a text string.
     */
    public function utf16(): string
    {
        return "\xFE\xFF".mb_convert_encoding($this->text, 'UTF-16BE', 'UTF-8');
    }
}
