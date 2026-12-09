<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Exception\InvalidMark;

/**
 * The texts a person writes on a mark: a statement or the reason of a revocation. One line of printable UTF-8, trimmed,
 * of 1 to 200 characters.
 */
final class Text
{
    public const int MAX_LENGTH = 200;

    /**
     * Statements that say nothing of what was checked. A mark tells what is proven, "author of the book" or "press
     * officer of the city", never "verified" alone.
     */
    private const array VAGUE = ['verified', 'verified account', 'vérifié', 'vérifiée', 'compte vérifié', 'certified', 'certifié', 'certifiée', 'official', 'officiel', 'officielle'];

    private function __construct()
    {
    }

    public static function line(string $text, string $name): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw self::outOfBounds($name);
        }

        $text = trim($text);
        $length = mb_strlen($text, 'UTF-8');

        if (0 === $length || $length > self::MAX_LENGTH || 1 === preg_match('/\p{C}/u', $text)) {
            throw self::outOfBounds($name);
        }

        return $text;
    }

    public static function statement(string $statement): string
    {
        $statement = self::line($statement, 'A statement');

        if (\in_array(mb_strtolower(rtrim($statement, '.!'), 'UTF-8'), self::VAGUE, true)) {
            throw InvalidMark::because('A statement says what was checked, such as "author of the book", never "verified" alone.');
        }

        return $statement;
    }

    private static function outOfBounds(string $name): InvalidMark
    {
        return InvalidMark::because(\sprintf('%s is one line of 1 to %d printable characters.', $name, self::MAX_LENGTH));
    }
}
