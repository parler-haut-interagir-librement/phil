<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain;

use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_FORUM_LENGTH = 191;

    public const int MAX_FORUM_TITLE_LENGTH = 100;

    public const int MAX_DESCRIPTION_LENGTH = 500;

    public const int MIN_TITLE_LENGTH = 3;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_BODY_LENGTH = 50_000;

    public const int MAX_LINK_LENGTH = 2048;

    public const int MAX_TAG_LENGTH = 32;

    /** The most tags a thread carries. */
    public const int MAX_TAGS_PER_THREAD = 5;

    /** The most tags a forum offers. */
    public const int MAX_TAGS_PER_FORUM = 50;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string FORUM = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

    private const string TAG = '/^[a-z0-9][a-z0-9-]{0,31}$/D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address. A final space is refused: MySQL and
     * MariaDB ignore it, and would take two members for one.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidForum::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        if (str_ends_with($member, ' ')) {
            throw InvalidForum::because('The identifier of a member never ends with a space.');
        }

        return $member;
    }

    /**
     * The identifier the package gives a thread or a post: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidForum::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The key of a forum — a course, a group, a category — as the application names it: letters, digits, ".", "_",
     * ":", "/" or "-", starting with a letter or a digit.
     */
    public static function forum(string $forum): string
    {
        if (1 !== preg_match(self::FORUM, $forum)) {
            throw InvalidForum::because(\sprintf('A forum key is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_FORUM_LENGTH));
        }

        return $forum;
    }

    /**
     * The title of a forum: trimmed printable UTF-8 on one line, 1 to 100 characters.
     */
    public static function forumTitle(string $title): string
    {
        return self::line($title, 1, self::MAX_FORUM_TITLE_LENGTH, 'A forum title');
    }

    /**
     * The title of a thread: trimmed printable UTF-8 on one line, 3 to 150 characters.
     */
    public static function title(string $title): string
    {
        return self::line($title, self::MIN_TITLE_LENGTH, self::MAX_TITLE_LENGTH, 'A thread title');
    }

    /**
     * The description of a forum: trimmed UTF-8 of up to 500 characters, line breaks allowed; empty is none.
     */
    public static function description(?string $description): ?string
    {
        return self::text($description, self::MAX_DESCRIPTION_LENGTH, 'A description');
    }

    /**
     * The body of a post, in the format the application renders: trimmed UTF-8, line breaks and tabs allowed, 1 to
     * 50,000 characters.
     */
    public static function body(string $body): string
    {
        return self::text($body, self::MAX_BODY_LENGTH, 'A body') ?? throw InvalidForum::because('A body is not empty.');
    }

    /**
     * The body of a thread, which may hold none when it holds a link.
     */
    public static function optionalBody(?string $body): ?string
    {
        return self::text($body, self::MAX_BODY_LENGTH, 'A body');
    }

    /**
     * A link a thread holds: an absolute http or https address, normalised by phil/url; empty is none.
     */
    public static function link(?string $link): ?string
    {
        $link = null === $link ? '' : trim($link);

        if ('' === $link) {
            return null;
        }

        try {
            $normalised = \strlen($link) > self::MAX_LINK_LENGTH ? null : Url::fromString($link)->toString();
        } catch (UrlException) {
            $normalised = null;
        }

        if (null === $normalised || \strlen($normalised) > self::MAX_LINK_LENGTH) {
            throw InvalidForum::because(\sprintf('A link is an absolute http or https address of up to %d bytes.', self::MAX_LINK_LENGTH));
        }

        return $normalised;
    }

    /**
     * A tag: a lowercase letter or digit, then up to 31 lowercase letters, digits or "-".
     */
    public static function tag(string $tag): string
    {
        if (1 !== preg_match(self::TAG, $tag)) {
            throw InvalidForum::because(\sprintf('A tag is 1 to %d lowercase letters, digits or "-", starting with a letter or a digit.', self::MAX_TAG_LENGTH));
        }

        return $tag;
    }

    /**
     * Tags without repeats, in the order given, at most so many.
     *
     * @param iterable<mixed> $tags
     *
     * @return list<string>
     */
    public static function tags(iterable $tags, int $max): array
    {
        $kept = [];

        foreach ($tags as $tag) {
            $tag = self::tag(\is_string($tag) ? $tag : '');
            $kept[$tag] = $tag;
        }

        if (\count($kept) > $max) {
            throw InvalidForum::because(\sprintf('At most %d tags.', $max));
        }

        return array_values($kept);
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidForum::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }

    private static function line(string $value, int $min, int $max, string $what): string
    {
        $value = trim($value);

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max || 1 === preg_match('/\p{C}/u', $value)) {
            throw InvalidForum::because(\sprintf('%s is %d to %d characters of printable UTF-8 on one line.', $what, $min, $max));
        }

        return $value;
    }

    private static function text(?string $value, int $max, string $what): ?string
    {
        $value = null === $value ? '' : trim(str_replace("\r\n", "\n", $value));

        if ('' === $value) {
            return null;
        }

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max || 1 === preg_match('/[^\P{C}\n\t]/u', $value)) {
            throw InvalidForum::because(\sprintf('%s is up to %d characters of UTF-8, without control characters but line breaks and tabs.', $what, $max));
        }

        return $value;
    }
}
