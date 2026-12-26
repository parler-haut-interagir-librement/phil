<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

/**
 * @internal a text on one line, without the characters that show nothing and change how the others read: controls, and
 *           the overrides of the writing direction. The joiners of emojis and of several scripts stay.
 */
final readonly class PlainText
{
    public static function of(string $text): string
    {
        $line = preg_replace('/[\s\p{Z}]+/u', ' ', mb_scrub($text, 'UTF-8')) ?? '';
        $visible = preg_replace('/[\p{Cc}\x{200B}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}]+/u', '', $line) ?? '';

        return trim($visible);
    }
}
