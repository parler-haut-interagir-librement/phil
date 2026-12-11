<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\LinkedRoles;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * What the site says of one member to the service's linked roles. Built by RoleConnectionSchema::connection(), which
 * checks each value against its criterion.
 */
final readonly class RoleConnection
{
    /**
     * @param array<string, bool|int|DateTimeImmutable> $values
     * @param string|null                               $platformName     shown on the member's profile, 50 characters at most
     * @param string|null                               $platformUsername the member's name on the site, 100 characters at most
     */
    public function __construct(
        public array $values,
        public ?string $platformName = null,
        public ?string $platformUsername = null,
    ) {
        if (null !== $platformName && mb_strlen($platformName) > 50) {
            throw new InvalidArgumentException('A platform name is 50 characters at most.');
        }

        if (null !== $platformUsername && mb_strlen($platformUsername) > 100) {
            throw new InvalidArgumentException('A platform username is 100 characters at most.');
        }
    }
}
