<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;

/**
 * The values the library takes from the application, checked once at its door.
 *
 * A member — who suggests, who reviews — is a stable identifier of the application, 1 to 191 bytes of printable UTF-8,
 * never an email address. A summary of a suggestion and a reason for a refusal are 1 to 500 printable characters, not
 * only spaces, where a line ends with `\n`: `\r\n` and `\r` are read as `\n`.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_NOTE_LENGTH = 500;

    private function __construct()
    {
    }

    /**
     * @throws InvalidSuggestion when the member is empty, too long, not printable UTF-8 or an email address
     */
    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidSuggestion::because(\sprintf('a member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The summary of a suggestion, its line ends read as `\n`.
     *
     * @throws InvalidSuggestion when it is empty, only spaces, longer than 500 characters or not printable
     */
    public static function summary(string $summary): string
    {
        return self::note($summary, 'summary');
    }

    /**
     * The reason given for a refusal, its line ends read as `\n`.
     *
     * @throws InvalidSuggestion when it is empty, only spaces, longer than 500 characters or not printable
     */
    public static function reason(string $reason): string
    {
        return self::note($reason, 'reason');
    }

    private static function note(string $note, string $what): string
    {
        $note = str_replace(["\r\n", "\r"], "\n", $note);

        if ('' === trim($note) || !mb_check_encoding($note, 'UTF-8') || mb_strlen($note, 'UTF-8') > self::MAX_NOTE_LENGTH || 1 === preg_match('/[^\P{C}\n]/u', $note)) {
            throw InvalidSuggestion::because(\sprintf('a %s is 1 to %d printable characters, not only spaces', $what, self::MAX_NOTE_LENGTH));
        }

        return $note;
    }
}
