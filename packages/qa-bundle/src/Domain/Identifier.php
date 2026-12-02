<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain;

use Phil\QaBundle\Domain\Exception\InvalidQa;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_SECTION_LENGTH = 191;

    public const int MIN_TITLE_LENGTH = 10;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_BODY_LENGTH = 30_000;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string SECTION = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidQa::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a question or an answer: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidQa::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The section a question belongs to — a course, a group, a category — as the application names it: letters,
     * digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.
     */
    public static function section(string $section): string
    {
        if (1 !== preg_match(self::SECTION, $section)) {
            throw InvalidQa::because(\sprintf('A section is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_SECTION_LENGTH));
        }

        return $section;
    }

    /**
     * The title of a question: trimmed printable UTF-8 on one line, 10 to 150 characters.
     */
    public static function title(string $title): string
    {
        $title = trim($title);

        if (!mb_check_encoding($title, 'UTF-8') || mb_strlen($title) < self::MIN_TITLE_LENGTH || mb_strlen($title) > self::MAX_TITLE_LENGTH || 1 === preg_match('/\p{C}/u', $title)) {
            throw InvalidQa::because(\sprintf('A title is %d to %d characters of printable UTF-8 on one line.', self::MIN_TITLE_LENGTH, self::MAX_TITLE_LENGTH));
        }

        return $title;
    }

    /**
     * The body of a question or an answer, in the format the application renders: trimmed UTF-8, line breaks and tabs
     * allowed, 1 to 30,000 characters.
     */
    public static function body(string $body): string
    {
        $body = trim(str_replace("\r\n", "\n", $body));

        if ('' === $body || !mb_check_encoding($body, 'UTF-8') || mb_strlen($body) > self::MAX_BODY_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $body)) {
            throw InvalidQa::because(\sprintf('A body is 1 to %d characters of UTF-8, without control characters but line breaks and tabs.', self::MAX_BODY_LENGTH));
        }

        return $body;
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidQa::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }
}
