<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Phil\AnnouncementBar\Exception\InvalidAnnouncement;

/**
 * The checks shared by the texts and tokens of the library.
 *
 * @internal
 */
final class Text
{
    /**
     * Control characters, line breaks included, and the bidirectional embeddings, overrides and isolates, which can make
     * a text read differently from what it says.
     */
    private const string UNSAFE = '/[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    private function __construct()
    {
    }

    /**
     * A text on one line, trimmed of spaces and no-break spaces, of 1 to `$max` characters.
     *
     * @throws InvalidAnnouncement when it is empty, longer, not UTF-8, or holds an unsafe character
     */
    public static function line(string $text, int $max, string $what): string
    {
        $trimmed = mb_check_encoding($text, 'UTF-8') ? mb_trim($text, " \u{00A0}", 'UTF-8') : '';

        if ('' === $trimmed || mb_strlen($trimmed, 'UTF-8') > $max) {
            throw InvalidAnnouncement::because(\sprintf('The %s is UTF-8 text of 1 to %d characters.', $what, $max));
        }

        if (1 === preg_match(self::UNSAFE, $trimmed)) {
            throw InvalidAnnouncement::because(\sprintf('The %s is on one line, without control or bidirectional override characters.', $what));
        }

        return $trimmed;
    }

    /**
     * A token of visible ASCII, without spaces, of 1 to `$max` bytes, such as a role or a path.
     *
     * @throws InvalidAnnouncement when it is empty, longer, or holds another character
     */
    public static function token(string $token, int $max, string $what): string
    {
        if ('' === $token || \strlen($token) > $max || 1 !== preg_match('/^[\x21-\x7E]+$/D', $token)) {
            throw InvalidAnnouncement::because(\sprintf('The %s is 1 to %d visible ASCII characters, without spaces.', $what, $max));
        }

        return $token;
    }
}
