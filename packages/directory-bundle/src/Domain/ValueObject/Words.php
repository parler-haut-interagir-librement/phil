<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\ValueObject;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * What a person writes to another about a listing: why a draft is refused, what proves that a listing is theirs. Plain
 * text, on as many lines as it takes.
 */
final readonly class Words
{
    public const int MAX_LENGTH = 2000;

    private function __construct(
        public string $text,
    ) {
    }

    /**
     * @throws ListingRefused when it is empty, too long, or holds what a database or a page refuses
     */
    public static function of(string $text): self
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $problem = self::problem($text);

        return null === $problem ? new self($text) : throw ListingRefused::because(\sprintf('What is written is 1 to %d characters of plain text; this is %s.', self::MAX_LENGTH, $problem));
    }

    /**
     * What is wrong with a text — `empty`, `long` or `unreadable` —, for a form to say on its field; `null` when it is
     * accepted.
     */
    public static function problem(string $text): ?string
    {
        // Tabs and line breaks are kept; the other control characters, NUL first, are refused by PostgreSQL or by XML.
        return match (true) {
            1 !== preg_match('/\A[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*\z/u', $text) => 'unreadable',
            '' === trim($text) => 'empty',
            mb_strlen(str_replace("\r\n", "\n", trim($text)), 'UTF-8') > self::MAX_LENGTH => 'long',
            default => null,
        };
    }
}
