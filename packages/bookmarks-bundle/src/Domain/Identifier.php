<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain;

use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_TYPE_LENGTH = 64;

    public const int MAX_TARGET_ID_LENGTH = 191;

    public const int MAX_LABEL_LENGTH = 191;

    public const int MAX_NOTE_LENGTH = 1_000;

    public const int MAX_LIST_NAME_LENGTH = 100;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    /** The most targets one `among()` call looks for. */
    public const int MAX_AMONG = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string TYPE = '/^[a-z][a-z0-9_.-]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidBookmark::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a bookmark or a list: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidBookmark::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The type of a target, as the application names it — a lesson, a forum topic, a wiki page —: 1 to 64 lowercase
     * ASCII letters, digits, ".", "_" or "-", starting with a letter, never ":".
     */
    public static function type(string $type): string
    {
        if (1 !== preg_match(self::TYPE, $type)) {
            throw InvalidBookmark::because(\sprintf('A target type is 1 to %d lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter.', self::MAX_TYPE_LENGTH));
        }

        return $type;
    }

    /**
     * The identifier of a target in its type, as the application gives it: 1 to 191 bytes of printable UTF-8, without
     * spaces.
     */
    public static function targetId(string $id): string
    {
        if ('' === $id || \strlen($id) > self::MAX_TARGET_ID_LENGTH || !mb_check_encoding($id, 'UTF-8') || 1 === preg_match('/[\p{C}\p{Z}\s]/u', $id)) {
            throw InvalidBookmark::because(\sprintf('A target identifier is 1 to %d bytes of printable UTF-8, without spaces.', self::MAX_TARGET_ID_LENGTH));
        }

        return $id;
    }

    /**
     * The label of a bookmark, the title its target had: printable UTF-8 on one line, trimmed, cut to 191 characters.
     */
    public static function label(string $label): string
    {
        $label = trim($label);

        if ('' === $label || !mb_check_encoding($label, 'UTF-8') || 1 === preg_match('/\p{C}/u', $label)) {
            throw InvalidBookmark::because('A label is printable UTF-8 on one line, not empty.');
        }

        return mb_substr($label, 0, self::MAX_LABEL_LENGTH);
    }

    /**
     * The member's note on a bookmark: printable UTF-8 on as many lines as it needs, trimmed, at most 1,000 characters;
     * empty for none. Every line break, Windows or classic Mac OS, is kept as "\n".
     */
    public static function note(string $note): string
    {
        $note = trim(str_replace(["\r\n", "\r"], "\n", $note));

        if (!mb_check_encoding($note, 'UTF-8') || mb_strlen($note) > self::MAX_NOTE_LENGTH || 1 === preg_match('/(?!\n)\p{C}/u', $note)) {
            throw InvalidBookmark::because(\sprintf('A note is at most %d characters of printable UTF-8, line breaks allowed.', self::MAX_NOTE_LENGTH));
        }

        return $note;
    }

    /**
     * The name of a list: printable UTF-8 on one line, trimmed, 1 to 100 characters.
     */
    public static function listName(string $name): string
    {
        $name = trim($name);

        if ('' === $name || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > self::MAX_LIST_NAME_LENGTH || 1 === preg_match('/\p{C}/u', $name)) {
            throw InvalidBookmark::because(\sprintf('A list name is 1 to %d characters of printable UTF-8 on one line.', self::MAX_LIST_NAME_LENGTH));
        }

        return $name;
    }

    /**
     * The key two names of the same list share whatever their case, as both MySQL and SQLite compare it.
     */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(self::listName($name));
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidBookmark::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }
}
