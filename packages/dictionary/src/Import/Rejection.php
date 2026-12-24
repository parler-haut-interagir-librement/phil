<?php

declare(strict_types=1);

namespace Phil\Dictionary\Import;

/**
 * A line an import left out, and why, to show the person who supplied the file before the rest is used.
 */
final readonly class Rejection
{
    /**
     * @param int    $line the line's number in the file, from one
     * @param string $text the line as read, without its end, invalid UTF-8 replaced and cut to TEXT_LENGTH characters
     */
    public function __construct(
        public int $line,
        public string $text,
        public string $reason,
    ) {
    }

    public const int TEXT_LENGTH = 200;

    public static function of(int $line, string $text, string $reason): self
    {
        return new self($line, mb_substr(mb_scrub(rtrim($text, "\r\n"), 'UTF-8'), 0, self::TEXT_LENGTH, 'UTF-8'), $reason);
    }
}
