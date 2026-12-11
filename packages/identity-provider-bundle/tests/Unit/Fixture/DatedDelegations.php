<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;

/**
 * Delegations in memory: who the signed-in account acts for, and each link with the moment it ends.
 */
final class DatedDelegations implements Delegations
{
    /** @var array<string, list<string>> */
    public array $acting = [];

    /** @var array<string, DateTimeImmutable> keyed by "actor>subject" */
    private array $links = [];

    public function allow(string $actorId, string $subjectId, DateTimeImmutable $until): self
    {
        $this->links[$actorId.'>'.$subjectId] = $until;

        return $this;
    }

    public function actingFor(string $accountId, ?string $sessionId): array
    {
        return $this->acting[$accountId] ?? [];
    }

    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool
    {
        $until = $this->links[$actorId.'>'.$subjectId] ?? null;

        return $until instanceof DateTimeImmutable && $at < $until;
    }
}
