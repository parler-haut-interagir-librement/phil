<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use DateTimeImmutable;
use Override;
use Phil\DelegatedAccounts\Contract\DelegationStore;

/**
 * A store for tests and for a script that runs once and exits.
 */
final class InMemoryDelegationStore implements DelegationStore
{
    /** @var array<string, Delegation> by id */
    private array $delegations = [];

    #[Override]
    public function get(string $id): ?Delegation
    {
        return $this->delegations[$id] ?? null;
    }

    #[Override]
    public function save(Delegation $delegation): void
    {
        $this->delegations[$delegation->id] = $delegation;
    }

    #[Override]
    public function ofActor(string $actorId): array
    {
        return array_values(array_filter($this->delegations, static fn (Delegation $delegation): bool => $delegation->actorId === $actorId));
    }

    #[Override]
    public function ofSubject(string $subjectId): array
    {
        return array_values(array_filter($this->delegations, static fn (Delegation $delegation): bool => $delegation->subjectId === $subjectId));
    }

    #[Override]
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return array_values(array_filter($this->delegations, static function (Delegation $delegation) use ($from, $until): bool {
            $end = $delegation->effectiveEnd();

            return $end instanceof DateTimeImmutable && $from <= $end && $end < $until;
        }));
    }
}
