<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain;

use Phil\GroupsBundle\Domain\Exception\InvalidGroup;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_SLUG_LENGTH = 64;

    public const int MAX_NAME_LENGTH = 120;

    public const int MAX_DESCRIPTION_LENGTH = 10_000;

    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_LOCATION_LENGTH = 200;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string SLUG = '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D';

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
            throw InvalidGroup::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a group or a meeting: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidGroup::because(\sprintf('A %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * A slug: lowercase letters, digits and inner hyphens, at most 64.
     */
    public static function slug(string $slug): string
    {
        if (1 !== preg_match(self::SLUG, $slug)) {
            throw InvalidGroup::because(\sprintf('A slug is 1 to %d lowercase letters, digits or inner "-"; "%s" is not.', self::MAX_SLUG_LENGTH, mb_scrub(mb_substr($slug, 0, 80))));
        }

        return $slug;
    }

    /**
     * A one-line text — a name, a title, a place — trimmed, of printable UTF-8, from one character to the length given.
     */
    public static function line(string $text, int $max, string $what): string
    {
        $text = trim($text);

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $max || 1 === preg_match('/\p{C}/u', $text)) {
            throw InvalidGroup::because(\sprintf('A %s is 1 to %d characters of printable UTF-8 on one line.', $what, $max));
        }

        return $text;
    }

    /**
     * A description: trimmed UTF-8, line breaks allowed, at most 10,000 bytes.
     */
    public static function description(string $text): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        if (\strlen($text) > self::MAX_DESCRIPTION_LENGTH || !mb_check_encoding($text, 'UTF-8') || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
            throw InvalidGroup::because(\sprintf('A description is at most %d bytes of UTF-8, without control characters but line breaks and tabs.', self::MAX_DESCRIPTION_LENGTH));
        }

        return $text;
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidGroup::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }
}
