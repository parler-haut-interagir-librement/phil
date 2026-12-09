<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\ValueObject;

/**
 * Text read from another site, made safe to keep: invalid UTF-8 replaced, control characters dropped, every run of
 * white space made one space, cut to a number of characters.
 */
final readonly class Text
{
    private function __construct()
    {
    }

    public static function line(string $text, int $max): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = (string) preg_replace('/[\s\x{00A0}\x{2028}\x{2029}]++/u', ' ', $text);
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}]++/u', '', $text);

        return trim(mb_substr(trim($text), 0, $max, 'UTF-8'));
    }
}
