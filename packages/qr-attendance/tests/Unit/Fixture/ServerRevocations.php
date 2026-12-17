<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Fixture;

use Override;
use Phil\QrAttendance\Ticket\RevocationListInterface;
use RuntimeException;

/**
 * The revocation list the server keeps, read over the network until the test cuts it.
 */
final class ServerRevocations implements RevocationListInterface
{
    public bool $cut = false;

    /**
     * @param list<string> $revoked
     */
    public function __construct(
        public array $revoked = [],
    ) {
    }

    #[Override]
    public function isRevoked(string $credentialId): bool
    {
        if ($this->cut) {
            throw new RuntimeException('The network is cut.');
        }

        return \in_array($credentialId, $this->revoked, true);
    }
}
