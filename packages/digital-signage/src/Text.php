<?php

declare(strict_types=1);

namespace Phil\DigitalSignage;

/**
 * The one-line text a screen shows, from a document or the application: valid UTF-8, its runs of white space and
 * control characters made one space, trimmed, measured in characters.
 *
 * @internal
 */
final class Text
{
    /**
     * @return ?string null when the text is not UTF-8 or is longer than $maxLength once normalized
     */
    public static function line(string $text, int $maxLength): ?string
    {
        $line = preg_replace('/[\s\p{Cc}\p{Zs}]+/u', ' ', $text);

        if (null === $line) {
            return null;
        }

        $line = trim($line);

        return mb_strlen($line) > $maxLength ? null : $line;
    }
}
