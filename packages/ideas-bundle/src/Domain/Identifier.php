<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain;

use Phil\IdeasBundle\Domain\Exception\InvalidIdea;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_BOARD_LENGTH = 191;

    public const int MIN_TITLE_LENGTH = 10;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_BODY_LENGTH = 20_000;

    public const int MAX_RESPONSE_LENGTH = 5_000;

    public const int MAX_QUESTION_LENGTH = 200;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string BOARD = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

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
            throw InvalidIdea::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        if (str_ends_with($member, ' ')) {
            throw InvalidIdea::because('The identifier of a member never ends with a space.');
        }

        return $member;
    }

    /**
     * The identifier the package gives an idea, an update or a consultation: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidIdea::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The key of a board — a product, a course, a group — as the application names it: letters, digits, ".", "_",
     * ":", "/" or "-", starting with a letter or a digit.
     */
    public static function board(string $board): string
    {
        if (1 !== preg_match(self::BOARD, $board)) {
            throw InvalidIdea::because(\sprintf('A board key is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_BOARD_LENGTH));
        }

        return $board;
    }

    /**
     * The title of an idea: trimmed printable UTF-8 on one line, 10 to 150 characters.
     */
    public static function title(string $title): string
    {
        return self::line($title, self::MIN_TITLE_LENGTH, self::MAX_TITLE_LENGTH, 'An idea title');
    }

    /**
     * The question a consultation asks: trimmed printable UTF-8 on one line, 1 to 200 characters.
     */
    public static function question(string $question): string
    {
        return self::line($question, 1, self::MAX_QUESTION_LENGTH, 'A question');
    }

    /**
     * The text of an idea, in the format the application renders: trimmed UTF-8, line breaks and tabs allowed, 1 to
     * 20,000 characters.
     */
    public static function body(string $body): string
    {
        return self::text($body, self::MAX_BODY_LENGTH, 'The text of an idea');
    }

    /**
     * A response, or the reason of a status: trimmed UTF-8, line breaks and tabs allowed, 1 to 5,000 characters.
     */
    public static function response(string $response): string
    {
        return self::text($response, self::MAX_RESPONSE_LENGTH, 'A response');
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidIdea::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }

    private static function line(string $value, int $min, int $max, string $what): string
    {
        $value = trim($value);

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max || 1 === preg_match('/\p{C}/u', $value)) {
            throw InvalidIdea::because(\sprintf('%s is %d to %d characters of printable UTF-8 on one line.', $what, $min, $max));
        }

        return $value;
    }

    private static function text(string $value, int $max, string $what): string
    {
        $value = trim(str_replace("\r\n", "\n", $value));

        if ('' === $value || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max || 1 === preg_match('/[^\P{C}\n\t]/u', $value)) {
            throw InvalidIdea::because(\sprintf('%s is 1 to %d characters of UTF-8, without control characters but line breaks and tabs.', $what, $max));
        }

        return $value;
    }
}
