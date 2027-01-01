<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain;

use Normalizer;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_DISPLAY_NAME_LENGTH = 80;

    public const int MAX_PRONOUNS_LENGTH = 40;

    public const int MAX_BIO_LENGTH = 5_000;

    public const int MAX_FIELD_NAME_LENGTH = 64;

    /** The length of the key a display name sorts by, in characters. */
    public const int MAX_SORT_KEY_LENGTH = 2 * self::MAX_DISPLAY_NAME_LENGTH;

    /** The longest value a one-line field holds, in characters, whatever its definition says. */
    public const int MAX_LINE_LENGTH = 255;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 100;

    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidProfile::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a row of the history of names: a ULID in Crockford base 32.
     */
    public static function id(string $id): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidProfile::because(\sprintf('An identifier is a ULID of 26 characters; "%s" is not.', mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The name of a field: a lowercase letter, then up to 63 lowercase letters, digits or "_".
     */
    public static function fieldName(string $name): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidProfile::because(\sprintf('A field name is a lowercase letter then up to 63 lowercase letters, digits or "_"; "%s" is not.', mb_scrub(mb_substr($name, 0, 80))));
        }

        return $name;
    }

    /**
     * A one-line text — a display name, pronouns, a field — trimmed, of printable UTF-8, from one character to the
     * length given.
     */
    public static function line(string $text, int $max, string $what): string
    {
        $text = trim($text);

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $max || 1 === preg_match('/\p{C}/u', $text)) {
            throw InvalidProfile::because(\sprintf('A %s is 1 to %d characters of printable UTF-8 on one line.', $what, $max));
        }

        return $text;
    }

    /**
     * A text of several lines — a bio, a long field — trimmed UTF-8, line breaks and tabs allowed, from one character
     * to the length given, in bytes.
     */
    public static function text(string $text, int $max, string $what): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        if ('' === $text || \strlen($text) > $max || !mb_check_encoding($text, 'UTF-8') || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
            throw InvalidProfile::because(\sprintf('A %s is 1 to %d bytes of UTF-8, without control characters but line breaks and tabs.', $what, $max));
        }

        return $text;
    }

    /**
     * The key a text sorts and compares by: its lowercase form, whitespace collapsed, accents composed (Unicode NFC). A
     * few characters grow in lowercase or once composed: the key is cut to the length of its column.
     */
    public static function key(string $text, int $max = self::MAX_LINE_LENGTH): string
    {
        $lower = mb_strtolower((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr((string) Normalizer::normalize($lower, Normalizer::FORM_C), 0, $max);
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidProfile::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }
}
