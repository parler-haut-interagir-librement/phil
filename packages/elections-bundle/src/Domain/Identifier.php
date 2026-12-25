<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain;

use Phil\ElectionsBundle\Domain\Exception\InvalidElection;

/**
 * The rules of the values the package keeps: each is checked where it enters, and fits its column.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_SCOPE_LENGTH = 191;

    public const int MIN_TITLE_LENGTH = 3;

    public const int MAX_TITLE_LENGTH = 150;

    public const int MAX_NAME_LENGTH = 100;

    public const int MAX_TEXT_LENGTH = 5_000;

    public const int MIN_QUESTION_LENGTH = 3;

    public const int MAX_QUESTION_LENGTH = 500;

    public const int MAX_QUESTIONS = 10;

    public const int MAX_SEATS = 20;

    /** The candidacies an election holds at most, standing or not: a ballot names at most 100 options. */
    public const int MAX_CANDIDACIES = 100;

    /** The most rows one listing returns. */
    public const int MAX_PAGE = 200;

    private const string ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';

    private const string SCOPE = '#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D';

    private function __construct()
    {
    }

    /**
     * A member: a stable identifier of printable UTF-8, never an email address.
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidElection::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The stand-in of one erased candidate: the stand-in and the identifier of the candidacy, since an election holds
     * one candidacy per member. A long stand-in is cut, never the identifier.
     */
    public static function candidateStandIn(string $standIn, string $candidacyId): string
    {
        $suffix = '-'.$candidacyId;

        return mb_strcut(self::member($standIn), 0, self::MAX_MEMBER_LENGTH - \strlen($suffix), 'UTF-8').$suffix;
    }

    /**
     * The identifier of an election or of a candidacy: a ULID in Crockford base 32.
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ULID, $id)) {
            throw InvalidElection::because(\sprintf('The %s identifier is a ULID of 26 characters; "%s" is not.', $what, mb_scrub(mb_substr($id, 0, 40))));
        }

        return $id;
    }

    /**
     * The scope of an election — a community, a forum, a team: letters, digits, ".", "_", ":", "/" or "-", starting
     * with a letter or a digit.
     */
    public static function scope(string $scope): string
    {
        if (1 !== preg_match(self::SCOPE, $scope)) {
            throw InvalidElection::because(\sprintf('A scope is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_SCOPE_LENGTH));
        }

        return $scope;
    }

    /**
     * The title of an election: trimmed printable UTF-8 on one line, 3 to 150 characters.
     */
    public static function title(string $title): string
    {
        return self::line($title, self::MIN_TITLE_LENGTH, self::MAX_TITLE_LENGTH, 'An election title');
    }

    /**
     * The name a candidate stands under, shown on the ballot: trimmed printable UTF-8 on one line, 1 to 100
     * characters.
     */
    public static function name(string $name): string
    {
        return self::line($name, 1, self::MAX_NAME_LENGTH, 'The name of a candidate');
    }

    /**
     * A question of the questionnaire: trimmed printable UTF-8 on one line, 3 to 500 characters.
     */
    public static function question(string $question): string
    {
        return self::line($question, self::MIN_QUESTION_LENGTH, self::MAX_QUESTION_LENGTH, 'A question');
    }

    /**
     * The questions of an election: at most 10, each checked, none twice.
     *
     * @param array<mixed> $questions
     *
     * @return list<string>
     */
    public static function questions(array $questions): array
    {
        if (!array_is_list($questions) || \count($questions) > self::MAX_QUESTIONS) {
            throw InvalidElection::because(\sprintf('An election asks its candidates a list of at most %d questions.', self::MAX_QUESTIONS));
        }

        $checked = [];

        foreach ($questions as $question) {
            if (!\is_string($question)) {
                throw InvalidElection::because('A question is a text.');
            }

            $question = self::question($question);

            if (\in_array($question, $checked, true)) {
                throw InvalidElection::because('An election asks each question once.');
            }

            $checked[] = $question;
        }

        return $checked;
    }

    /**
     * The seats an election fills: 1 to 20.
     */
    public static function seats(int $seats): int
    {
        if ($seats < 1 || $seats > self::MAX_SEATS) {
            throw InvalidElection::because(\sprintf('An election fills 1 to %d seats, not %d.', self::MAX_SEATS, $seats));
        }

        return $seats;
    }

    /**
     * A description, a statement, an answer or a reason: trimmed UTF-8, line breaks and tabs allowed, 1 to 5,000
     * characters.
     */
    public static function text(string $text, string $what): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX_TEXT_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
            throw InvalidElection::because(\sprintf('%s is 1 to %d characters of UTF-8, without control characters but line breaks and tabs.', $what, self::MAX_TEXT_LENGTH));
        }

        return $text;
    }

    /**
     * A text that may be left out: null, or blank, removes it.
     */
    public static function optionalText(?string $text, string $what): ?string
    {
        return null === $text || '' === trim($text) ? null : self::text($text, $what);
    }

    /**
     * A number of rows to list, and the rows to skip first.
     */
    public static function page(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidElection::because(\sprintf('A listing returns 1 to %d rows from an offset of 0 or more.', self::MAX_PAGE));
        }
    }

    private static function line(string $value, int $min, int $max, string $what): string
    {
        $value = trim($value);

        if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max || 1 === preg_match('/\p{C}/u', $value)) {
            throw InvalidElection::because(\sprintf('%s is %d to %d characters of printable UTF-8 on one line.', $what, $min, $max));
        }

        return $value;
    }
}
