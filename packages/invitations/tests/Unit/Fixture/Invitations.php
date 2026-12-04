<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\Invitations\Grant;
use Phil\Invitations\Invitation;
use Phil\Invitations\InvitationKind;

/**
 * Invitations built with every value but the one a test looks at.
 */
final class Invitations
{
    public const string HASH = '$hmac-sha256$v=1$0000000000000000000000000000000000000000000000000000000000000000';

    private function __construct()
    {
    }

    /**
     * @param list<string> $allowedDomains
     */
    public static function make(
        string $id = '0123456789abcdef0123456789abcdef',
        InvitationKind $kind = InvitationKind::Personal,
        string $scope = 'course:intro',
        string $inviter = 'member-1',
        string $created = '2026-12-01 10:00:00',
        string $expires = '2026-12-08 10:00:00',
        ?string $addressHash = self::HASH,
        int $maxUses = 1,
        array $allowedDomains = [],
        int $uses = 0,
        int $resends = 0,
        ?string $revoked = null,
        ?string $declined = null,
    ): Invitation {
        return new Invitation(
            $id,
            $kind,
            $scope,
            $inviter,
            new Grant('learner'),
            new DateTimeImmutable($created),
            new DateTimeImmutable($expires),
            InvitationKind::Shared === $kind && self::HASH === $addressHash ? null : $addressHash,
            $maxUses,
            $allowedDomains,
            $uses,
            $resends,
            null === $revoked ? null : new DateTimeImmutable($revoked),
            null === $declined ? null : new DateTimeImmutable($declined),
        );
    }
}
