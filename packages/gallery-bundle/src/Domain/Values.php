<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain;

use Phil\GalleryBundle\Domain\Exception\InvalidGallery;

/**
 * The rules of the values the gallery keeps: each is checked where it enters, and fits its column.
 */
final class Values
{
    public const int MAX_MEMBER_LENGTH = 190;

    public const int MAX_EVENT_LENGTH = 190;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_DESCRIPTION_LENGTH = 5_000;

    /** The length of the alternative text of a medium in phil/media-bundle, so that either may stand for the other. */
    public const int MAX_ALT_LENGTH = 500;

    public const int MAX_CAPTION_LENGTH = 500;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    private function __construct()
    {
    }

    /**
     * The identifier of an album or a photo: a lower-case UUID, as phil/media-bundle names its media.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::UUID, $id)) {
            throw InvalidGallery::because(\sprintf('The %s identifier is a lower-case UUID; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address, which changes and names the person.
     */
    public static function member(string $member): string
    {
        if ('' === $member || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}\s@]/u', $member)) {
            throw InvalidGallery::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8 without spaces, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier of an event of the calendar the album shows.
     */
    public static function event(string $event): string
    {
        if ('' === $event || \strlen($event) > self::MAX_EVENT_LENGTH || 1 === preg_match('/[\x00-\x20\x7F]/', $event)) {
            throw InvalidGallery::because(\sprintf('An event is identified by 1 to %d visible characters.', self::MAX_EVENT_LENGTH));
        }

        return $event;
    }

    public static function title(string $title): string
    {
        return self::line($title, self::MAX_TITLE_LENGTH, 'An album title') ?? throw InvalidGallery::because('An album title is not empty.');
    }

    /**
     * An album's description: trimmed UTF-8, line breaks and tabs allowed; blank is none.
     */
    public static function description(?string $description): ?string
    {
        $description = null === $description ? '' : trim(str_replace("\r\n", "\n", $description));

        if ('' === $description) {
            return null;
        }

        if (!mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $description)) {
            throw InvalidGallery::because(\sprintf('An album description is at most %d characters of UTF-8, without control characters but line breaks and tabs.', self::MAX_DESCRIPTION_LENGTH));
        }

        return $description;
    }

    /**
     * What a photo shows, for whoever cannot see it; blank is none, and the medium's own text then stands for it.
     */
    public static function alt(?string $alt): ?string
    {
        return self::line($alt ?? '', self::MAX_ALT_LENGTH, 'An alternative text');
    }

    public static function caption(?string $caption): ?string
    {
        return self::line($caption ?? '', self::MAX_CAPTION_LENGTH, 'A caption');
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidGallery::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }

    /**
     * Trimmed printable UTF-8 on one line, at most `$max` characters; blank is null.
     */
    private static function line(string $value, int $max, string $what): ?string
    {
        $value = trim($value);

        if ('' === $value) {
            return null;
        }

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max || 1 === preg_match('/\p{C}/u', $value)) {
            throw InvalidGallery::because(\sprintf('%s is at most %d characters of printable UTF-8 on one line.', $what, $max));
        }

        return $value;
    }
}
