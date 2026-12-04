<?php

declare(strict_types=1);

namespace Phil\Invitations;

use Phil\Invitations\Exception\InvalidInvitation;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A scope names what an invitation opens — `organization:42`, `course:intro-php`, `group/7` —: 1 to 100 letters,
 * digits, `.`, `_`, `:`, `/` or `-`, starting with a letter or a digit. A member is a stable identifier of the
 * application, 1 to 191 bytes of printable UTF-8, never an email address.
 */
final class Identifier
{
    public const int MAX_SCOPE_LENGTH = 100;

    public const int MAX_MEMBER_LENGTH = 191;

    private function __construct()
    {
    }

    public static function scope(string $scope): string
    {
        if (1 !== preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,99}$#D', $scope)) {
            throw InvalidInvitation::because(\sprintf('A scope is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', self::MAX_SCOPE_LENGTH));
        }

        return $scope;
    }

    public static function member(string $member): string
    {
        if ('' === trim($member) || \strlen($member) > self::MAX_MEMBER_LENGTH || !mb_check_encoding($member, 'UTF-8') || 1 === preg_match('/[\p{C}@]/u', $member)) {
            throw InvalidInvitation::because(\sprintf('A member is a stable identifier of 1 to %d bytes of printable UTF-8, never an email address.', self::MAX_MEMBER_LENGTH));
        }

        return $member;
    }

    public static function invitation(string $invitationId): string
    {
        if (1 !== preg_match('/^[0-9a-f]{32}$/D', $invitationId)) {
            throw InvalidInvitation::because('An invitation identifier is 32 lowercase hexadecimal digits.');
        }

        return $invitationId;
    }
}
