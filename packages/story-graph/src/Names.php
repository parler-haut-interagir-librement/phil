<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

/**
 * The shapes of the names and texts of a story, shared by the model and its readers.
 *
 * A node identifier is the name of a passage: up to 200 bytes of UTF-8 without control characters, without leading or
 * trailing white space, and without the characters that Twee gives a meaning in a passage header or a link
 * (`[`, `]`, `{`, `}`, `|`, `\`, `->`, `<-`), so that every story writes to Twee and reads back to itself.
 *
 * @internal
 */
final class Names
{
    public const int NODE_BYTES = 200;

    public const int TEXT_BYTES = 1_024;

    /**
     * The largest magnitude of an integer variable: the largest integer a JSON number holds exactly.
     */
    public const int INTEGER_BOUND = 9_007_199_254_740_991;

    public static function isNode(string $name): bool
    {
        return \strlen($name) <= self::NODE_BYTES
            && 1 === preg_match('/^(?![\s\x{85}\x{A0}])(?!.*[\s\x{85}\x{A0}]$)(?!.*(?:->|<-))[^\p{Cc}\[\]{}|\\\\]+$/u', $name);
    }

    /**
     * A choice identifier, a variable name or an ending outcome: a letter, then up to 63 letters, digits, `_`, `.`
     * or `-`.
     */
    public static function isSymbol(string $name): bool
    {
        return 1 === preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $name);
    }

    public static function isTag(string $tag): bool
    {
        return \strlen($tag) <= 64 && 1 === preg_match('/^[^\s\p{Cc}\[\]{}\\\\]+$/u', $tag);
    }

    /**
     * A story identifier: a letter or a digit, then up to 127 letters, digits, `_`, `.`, `:` or `-` — a UUID, such as
     * the IFID of a Twine story, fits.
     */
    public static function isStory(string $id): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $id);
    }

    /**
     * A revision: 1 to 64 printable ASCII characters without space.
     */
    public static function isRevision(string $revision): bool
    {
        return 1 === preg_match('/^[\x21-\x7E]{1,64}$/D', $revision);
    }

    /**
     * A title or a label: 1 to 1,024 bytes of UTF-8 on one line, without control characters.
     */
    public static function isLine(string $text): bool
    {
        return '' !== $text && \strlen($text) <= self::TEXT_BYTES && 1 === preg_match('/^[^\p{Cc}]+$/u', $text);
    }

    /**
     * A body: UTF-8, any length the limits allow, lines and tabulations kept, no other control character.
     */
    public static function isBody(string $text): bool
    {
        return 1 === preg_match('/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*$/u', $text);
    }

    /**
     * The value of a variable: an integer within the bound, a boolean, or a text of up to 1,024 bytes of UTF-8.
     */
    public static function isValue(mixed $value): bool
    {
        return match (true) {
            \is_bool($value) => true,
            \is_int($value) => $value >= -self::INTEGER_BOUND && $value <= self::INTEGER_BOUND,
            \is_string($value) => \strlen($value) <= self::TEXT_BYTES && 1 === preg_match('//u', $value),
            default => false,
        };
    }

    /**
     * The kind of a value, for messages that never repeat it.
     */
    public static function kindOf(bool|int|string $value): string
    {
        return get_debug_type($value);
    }
}
