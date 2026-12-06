<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_TYPE_LENGTH = 64;

    public const int MAX_TARGET_ID_LENGTH = 191;

    public const int MAX_TITLE_LENGTH = 191;

    public const int MAX_DURATION_LENGTH = 32;

    /** The shortest cadence or drip interval, in seconds: one hour. */
    public const int SHORTEST_INTERVAL = 3_600;

    /** The longest cadence or drip interval, in seconds: 366 days. */
    public const int LONGEST_INTERVAL = 31_622_400;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string TYPE = '/^[a-z][a-z0-9_.-]{0,63}$/D';

    private const string DURATION = '/^P(?!$)(\d{1,4}Y)?(\d{1,4}M)?(\d{1,4}W)?(\d{1,4}D)?(T(?=\d)(\d{1,6}H)?(\d{1,6}M)?(\d{1,8}S)?)?$/D';

    /** The day a duration is measured from, to bound it: months and years have no fixed length. */
    private const string MEASURED_FROM = '2000-01-01 00:00:00';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidSeries::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a series, a season, an entry, a reading or a start: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidSeries::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The type of a target, as the application names it — an article, a lesson, an episode —: 1 to 64 lowercase ASCII
     * letters, digits, ".", "_" or "-", starting with a letter, never ":".
     */
    public static function type(string $type): string
    {
        if (1 !== preg_match(self::TYPE, $type)) {
            throw InvalidSeries::because(\sprintf('A target type is 1 to %d lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter.', self::MAX_TYPE_LENGTH));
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
            throw InvalidSeries::because(\sprintf('A target identifier is 1 to %d bytes of printable UTF-8, without spaces.', self::MAX_TARGET_ID_LENGTH));
        }

        return $id;
    }

    /**
     * The title of a series, a season or an entry: printable UTF-8 on one line, trimmed, 1 to 191 characters.
     */
    public static function title(string $title): string
    {
        $title = trim($title);

        if ('' === $title || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > self::MAX_TITLE_LENGTH || 1 === preg_match('/\p{C}/u', $title)) {
            throw InvalidSeries::because(\sprintf('A title is 1 to %d characters of printable UTF-8 on one line.', self::MAX_TITLE_LENGTH));
        }

        return $title;
    }

    /**
     * A cadence or a drip interval: an ISO 8601 duration of whole numbers, such as P1W or PT12H, from one hour to 366
     * days, measured from 1 January 2000.
     */
    public static function duration(string $duration, string $what): string
    {
        if (1 !== preg_match(self::DURATION, $duration)) {
            throw InvalidSeries::because(\sprintf('A %s is an ISO 8601 duration of whole numbers, such as P1W or PT12H.', $what));
        }

        $from = new DateTimeImmutable(self::MEASURED_FROM, new DateTimeZone('UTC'));
        $seconds = $from->add(new DateInterval($duration))->getTimestamp() - $from->getTimestamp();

        if ($seconds < self::SHORTEST_INTERVAL || $seconds > self::LONGEST_INTERVAL) {
            throw InvalidSeries::because(\sprintf('A %s lasts from one hour to 366 days.', $what));
        }

        return $duration;
    }
}
