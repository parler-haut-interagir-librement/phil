<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_WIKI_LENGTH = 191;

    public const int MAX_TITLE_LENGTH = 191;

    public const int MAX_SLUG_LENGTH = 191;

    public const int MAX_SUMMARY_LENGTH = 500;

    public const int MAX_CATEGORY_LENGTH = 100;

    /** The most categories one page is filed under. */
    public const int MAX_CATEGORIES = 30;

    /** The longest content of one revision, in bytes of UJO JSON. */
    public const int MAX_CONTENT_BYTES = 1_048_576;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    /** The characters a title never holds: they would break the `[[Title|label]]` syntax or an address. */
    public const string FORBIDDEN_IN_TITLE = '[]{}|#<>';

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string WIKI = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

    /** The rule of an audit identifier of phil/audit-bundle, so that a reference is recorded as it is given. */
    private const string REFERENCE = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D';

    private const string SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidWiki::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The identifier the package gives a page or a revision: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidWiki::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The reference of a request, such as an erasure request: letters, digits, ".", "_", ":" or "-", starting with a
     * letter or a digit, 128 at most.
     */
    public static function reference(string $reference): string
    {
        if (1 !== preg_match(self::REFERENCE, $reference)) {
            throw InvalidWiki::because('A request reference is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.');
        }

        return $reference;
    }

    /**
     * The wiki a page belongs to — a course, a group, a space — as the application names it: letters, digits, ".",
     * "_", ":", "/" or "-", starting with a letter or a digit.
     */
    public static function wiki(string $wiki): string
    {
        if (1 !== preg_match(self::WIKI, $wiki)) {
            throw InvalidWiki::because(\sprintf('A wiki is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_WIKI_LENGTH));
        }

        return $wiki;
    }

    /**
     * The title of a page: trimmed printable UTF-8 on one line, 1 to 191 characters, without any of `[]{}|#<>`.
     */
    public static function title(string $title): string
    {
        $title = trim($title);

        if ('' === $title || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > self::MAX_TITLE_LENGTH || 1 === preg_match('/\p{C}/u', $title) || \strlen($title) !== strcspn($title, self::FORBIDDEN_IN_TITLE)) {
            throw InvalidWiki::because(\sprintf('A title is 1 to %d characters of printable UTF-8 on one line, without any of "%s".', self::MAX_TITLE_LENGTH, self::FORBIDDEN_IN_TITLE));
        }

        return $title;
    }

    /**
     * The address of a page in its wiki: lowercase ASCII letters and digits in words joined by single hyphens.
     */
    public static function slug(string $slug): string
    {
        if (\strlen($slug) > self::MAX_SLUG_LENGTH || 1 !== preg_match(self::SLUG, $slug)) {
            throw InvalidWiki::because(\sprintf('A slug is 1 to %d lowercase ASCII letters and digits in words joined by single hyphens.', self::MAX_SLUG_LENGTH));
        }

        return $slug;
    }

    /**
     * What an author says of a revision: trimmed printable UTF-8 on one line, at most 500 characters, empty allowed.
     */
    public static function summary(string $summary): string
    {
        $summary = trim($summary);

        if (!mb_check_encoding($summary, 'UTF-8') || mb_strlen($summary) > self::MAX_SUMMARY_LENGTH || 1 === preg_match('/\p{C}/u', $summary)) {
            throw InvalidWiki::because(\sprintf('A summary is at most %d characters of printable UTF-8 on one line.', self::MAX_SUMMARY_LENGTH));
        }

        return $summary;
    }

    /**
     * A category a page is filed under: trimmed printable UTF-8 on one line, 1 to 100 characters, without any of
     * `[]{}|#<>`.
     */
    public static function category(string $category): string
    {
        $category = trim($category);

        if ('' === $category || !mb_check_encoding($category, 'UTF-8') || mb_strlen($category) > self::MAX_CATEGORY_LENGTH || 1 === preg_match('/\p{C}/u', $category) || \strlen($category) !== strcspn($category, self::FORBIDDEN_IN_TITLE)) {
            throw InvalidWiki::because(\sprintf('A category is 1 to %d characters of printable UTF-8 on one line, without any of "%s".', self::MAX_CATEGORY_LENGTH, self::FORBIDDEN_IN_TITLE));
        }

        return $category;
    }

    /**
     * The categories of a page, each checked, the duplicates dropped, in the order given.
     *
     * @param list<string> $categories
     *
     * @return list<string>
     */
    public static function categories(array $categories): array
    {
        $kept = [];

        foreach ($categories as $category) {
            $category = self::category($category);
            $kept[mb_strtolower($category)] ??= $category;
        }

        if (\count($kept) > self::MAX_CATEGORIES) {
            throw InvalidWiki::because(\sprintf('A page is filed under at most %d categories.', self::MAX_CATEGORIES));
        }

        return array_values($kept);
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidWiki::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }
}
