<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Exception\InvalidTrustLevel;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A member is a stable identifier of the application, 1 to 191 bytes of printable UTF-8, never an email address. A name
 * — of a level, a privilege or a metric — is 1 to 64 lowercase letters, digits or `_`, starting with a letter. A context
 * names where a pseudonym is worn — `course:intro-php`, `forum/42` —: 1 to 100 letters, digits, `.`, `_`, `:`, `/` or
 * `-`, starting with a letter or a digit. A reason is 1 to 500 characters of UTF-8.
 */
final class Identifier
{
    public const int MAX_MEMBER_LENGTH = 191;

    public const int MAX_NAME_LENGTH = 64;

    public const int MAX_CONTEXT_LENGTH = 100;

    public const int MAX_REASON_LENGTH = 500;

    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    private function __construct()
    {
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidTrustLevel::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function name(string $name): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidTrustLevel::because(self::nameRule($name));
        }

        return $name;
    }

    /**
     * The same rule as name(), for a name read from the configuration of a ladder.
     */
    public static function ladderName(string $name): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidTrustLadder::because(self::nameRule($name));
        }

        return $name;
    }

    public static function context(string $context): string
    {
        if (1 !== preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,99}$#D', $context)) {
            throw InvalidTrustLevel::because(\sprintf('A context is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_CONTEXT_LENGTH));
        }

        return $context;
    }

    public static function reason(string $reason): string
    {
        if ('' === trim($reason) || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > self::MAX_REASON_LENGTH) {
            throw InvalidTrustLevel::because(\sprintf('A reason is 1 to %d characters of UTF-8, not only spaces.', self::MAX_REASON_LENGTH));
        }

        return $reason;
    }

    private static function nameRule(string $name): string
    {
        return \sprintf('The name "%s" is refused: a name is 1 to %d lowercase letters, digits or "_", starting with a letter.', mb_strimwidth(mb_scrub($name, 'UTF-8'), 0, 80, '…', 'UTF-8'), self::MAX_NAME_LENGTH);
    }
}
