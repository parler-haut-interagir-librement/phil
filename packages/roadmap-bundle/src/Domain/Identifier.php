<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain;

use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_BOARD_LENGTH = 191;

    public const int MIN_TITLE_LENGTH = 3;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_TEXT_LENGTH = 5_000;

    public const int MAX_RELEASE_LENGTH = 64;

    public const int MAX_URL_LENGTH = Url::MAX_LENGTH;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string BOARD = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidRoadmapItem::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier of an item, or of an idea of phil/ideas-bundle: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidRoadmapItem::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The key of a board — a product, as phil/ideas-bundle names it: letters, digits, ".", "_", ":", "/" or "-",
     * starting with a letter or a digit.
     */
    public static function board(string $board): string
    {
        if (1 !== preg_match(self::BOARD, $board)) {
            throw InvalidRoadmapItem::because(\sprintf('A board key is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_BOARD_LENGTH));
        }

        return $board;
    }

    /**
     * The title of an item: trimmed printable UTF-8 on one line, 3 to 150 characters.
     */
    public static function title(string $title): string
    {
        return self::line($title, self::MIN_TITLE_LENGTH, self::MAX_TITLE_LENGTH, 'An item title');
    }

    /**
     * The name of a release, as its notes give it: trimmed printable UTF-8 on one line, 1 to 64 characters.
     */
    public static function release(string $release): string
    {
        return self::line($release, 1, self::MAX_RELEASE_LENGTH, 'A release');
    }

    /**
     * The summary of an item, or the reason it was dropped: trimmed UTF-8, line breaks and tabs allowed, 1 to 5,000
     * characters.
     */
    public static function text(string $text, string $what): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX_TEXT_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
            throw InvalidRoadmapItem::because(\sprintf('%s is 1 to %d characters of UTF-8, without control characters but line breaks and tabs.', $what, self::MAX_TEXT_LENGTH));
        }

        return $text;
    }

    /**
     * The address of the notes of a release: an absolute HTTPS URL, read as a browser reads it by phil/url, without
     * credentials and naming a host, of 2,048 characters at most; kept in its canonical form.
     */
    public static function url(string $url): string
    {
        try {
            $address = Url::fromString($url);
        } catch (InvalidUrl) {
            $address = null;
        }

        if (!$address instanceof Url || 'https' !== $address->scheme) {
            throw InvalidRoadmapItem::because(\sprintf('The address of release notes is an HTTPS URL that names a host, without credentials, of %d characters at most.', self::MAX_URL_LENGTH));
        }

        return $address->toString();
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidRoadmapItem::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }

    private static function line(string $value, int $min, int $max, string $what): string
    {
        $value = trim($value);

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max || 1 === preg_match('/\p{C}/u', $value)) {
            throw InvalidRoadmapItem::because(\sprintf('%s is %d to %d characters of printable UTF-8 on one line.', $what, $min, $max));
        }

        return $value;
    }
}
