<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TasksBundle\Domain\Exception\InvalidTask;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_TEAM_LENGTH = 191;

    public const int MAX_TYPE_LENGTH = 64;

    public const int MAX_TARGET_ID_LENGTH = 191;

    public const int MAX_LABEL_LENGTH = 191;

    public const int MAX_BOARD_NAME_LENGTH = 100;

    public const int MAX_COLUMN_NAME_LENGTH = 50;

    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_DESCRIPTION_LENGTH = 10_000;

    public const int MAX_ITEM_LENGTH = 200;

    public const int MAX_TIMEZONE_LENGTH = 64;

    public const int MAX_RULE_LENGTH = 255;

    /** The most columns a board holds. */
    public const int MAX_COLUMNS = 20;

    /** The most members a task is assigned to. */
    public const int MAX_ASSIGNEES = 20;

    /** The most targets a task is linked to. */
    public const int MAX_LINKS = 20;

    /** The most items of a task's checklist. */
    public const int MAX_ITEMS = 50;

    /** The highest work-in-progress limit of a column. */
    public const int MAX_WIP = 999;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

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
            throw InvalidTask::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * A team, as the application names it: 1 to 191 bytes of printable UTF-8, without spaces.
     */
    public static function team(string $team): string
    {
        if ('' === $team || \strlen($team) > self::MAX_TEAM_LENGTH || !mb_check_encoding($team, 'UTF-8') || 1 === preg_match('/[\p{C}\p{Z}\s]/u', $team)) {
            throw InvalidTask::because(\sprintf('A team is 1 to %d bytes of printable UTF-8, without spaces.', self::MAX_TEAM_LENGTH));
        }

        return $team;
    }

    /**
     * The identifier the package gives a board, a column or a task: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidTask::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The type of a target, as the application names it — a session, a room, a supplier —: 1 to 64 lowercase ASCII
     * letters, digits, ".", "_" or "-", starting with a letter, never ":".
     */
    public static function type(string $type): string
    {
        if (1 !== preg_match(self::TYPE, $type)) {
            throw InvalidTask::because(\sprintf('A target type is 1 to %d lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter.', self::MAX_TYPE_LENGTH));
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
            throw InvalidTask::because(\sprintf('A target identifier is 1 to %d bytes of printable UTF-8, without spaces.', self::MAX_TARGET_ID_LENGTH));
        }

        return $id;
    }

    /**
     * A line of text — a label, a name, a title, an item —: printable UTF-8 on one line, trimmed, 1 to so many
     * characters.
     */
    public static function line(string $text, int $max, string $what): string
    {
        $text = trim($text);

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $max || 1 === preg_match('/\p{C}/u', $text)) {
            throw InvalidTask::because(\sprintf('A %s is 1 to %d characters of printable UTF-8 on one line.', $what, $max));
        }

        return $text;
    }

    /**
     * The label of a link, the title its target had: printable UTF-8 on one line, trimmed, cut to 191 characters.
     */
    public static function label(string $label): string
    {
        if (!mb_check_encoding($label, 'UTF-8')) {
            throw InvalidTask::because('A label is printable UTF-8 on one line, not empty.');
        }

        return self::line(mb_substr(trim($label), 0, self::MAX_LABEL_LENGTH), self::MAX_LABEL_LENGTH, 'label');
    }

    /**
     * The description of a task: printable UTF-8, line breaks allowed, trimmed, at most 10,000 characters; empty for
     * none.
     */
    public static function description(string $description): string
    {
        $description = trim(str_replace("\r\n", "\n", $description));

        if (!mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH || 1 === preg_match('/(?![\n\t])\p{C}/u', $description)) {
            throw InvalidTask::because(\sprintf('A description is at most %d characters of printable UTF-8, line breaks allowed.', self::MAX_DESCRIPTION_LENGTH));
        }

        return $description;
    }

    /**
     * The time zone of a board, by its IANA name: the wall clock its repeating tasks keep.
     */
    public static function timezone(string $timezone): string
    {
        if (!\in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw InvalidTask::because(\sprintf('A time zone is an IANA name such as "America/Toronto"; "%s" is not one.', mb_scrub(mb_substr($timezone, 0, 40))));
        }

        return $timezone;
    }

    /**
     * A work-in-progress limit: from 1 to 999 tasks, or null for none.
     */
    public static function wip(?int $limit): ?int
    {
        if (null !== $limit && ($limit < 1 || $limit > self::MAX_WIP)) {
            throw InvalidTask::because(\sprintf('A work-in-progress limit is 1 to %d tasks, or none.', self::MAX_WIP));
        }

        return $limit;
    }

    /**
     * An instant, kept in UTC to the second.
     */
    public static function instant(DateTimeImmutable $at): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$at->getTimestamp())->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        self::limit($limit);

        if ($offset < 0) {
            throw self::pageRefused();
        }
    }

    /**
     * A number of rows to list.
     */
    public static function limit(int $limit): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE) {
            throw self::pageRefused();
        }
    }

    private static function pageRefused(): InvalidTask
    {
        return InvalidTask::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
    }
}
