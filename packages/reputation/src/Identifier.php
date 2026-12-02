<?php

declare(strict_types=1);

namespace Phil\Reputation;

use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\InvalidReputationRules;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member — who earns, who recognizes, who corrects — is a stable identifier of the application, 1 to 191 bytes of
 * printable UTF-8, never an email address. A name of a kind of recognition is 1 to 64 lowercase letters, digits or `_`,
 * starting with a letter. A subject names what was recognized — `answer:42`, `course/intro-php/review/7` —: 1 to 191
 * letters, digits, `.`, `_`, `:`, `/` or `-`, starting with a letter or a digit. A reason is 1 to 500 characters of UTF-8.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_NAME_LENGTH = 64;

    public const int MAX_SUBJECT_LENGTH = 191;

    public const int MAX_REASON_LENGTH = 500;

    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    private function __construct()
    {
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidReputation::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    /**
     * The name of a kind of recognition read from the configuration of the rules.
     */
    public static function kind(string $name): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidReputationRules::because(\sprintf('The kind "%s" is refused: a kind is 1 to %d lowercase letters, digits or "_", starting with a letter.', mb_strimwidth(mb_scrub($name, 'UTF-8'), 0, 80, '…', 'UTF-8'), self::MAX_NAME_LENGTH));
        }

        return $name;
    }

    public static function subject(string $subject): string
    {
        if (1 !== preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D', $subject)) {
            throw InvalidReputation::because(\sprintf('A subject is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_SUBJECT_LENGTH));
        }

        return $subject;
    }

    public static function reason(string $reason): string
    {
        if ('' === trim($reason) || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > self::MAX_REASON_LENGTH) {
            throw InvalidReputation::because(\sprintf('A reason is 1 to %d characters of UTF-8, not only spaces.', self::MAX_REASON_LENGTH));
        }

        return $reason;
    }
}
