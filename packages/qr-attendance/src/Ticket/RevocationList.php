<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use Override;

/**
 * A revocation list held in memory, from the identifiers the application read: empty, it revokes nothing. Looked up
 * in constant time whatever its length.
 */
final readonly class RevocationList implements RevocationListInterface
{
    /**
     * @var array<string, true>
     */
    private array $revoked;

    /**
     * @param iterable<string> $credentialIds
     */
    public function __construct(iterable $credentialIds = [])
    {
        $revoked = [];
        foreach ($credentialIds as $credentialId) {
            $revoked[$credentialId] = true;
        }
        $this->revoked = $revoked;
    }

    #[Override]
    public function isRevoked(string $credentialId): bool
    {
        return isset($this->revoked[$credentialId]);
    }
}
