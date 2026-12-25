<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;

/**
 * A memory store whose writes of an election fail while `$racing` says another writer got there first.
 */
final class RacingRepository implements ElectionRepository
{
    /** @var (Closure(Election): bool)|null */
    public ?Closure $racing = null;

    private readonly InMemoryElectionRepository $inner;

    public function __construct()
    {
        $this->inner = new InMemoryElectionRepository();
    }

    #[Override]
    public function find(string $id): ?Election
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function insert(Election $election): void
    {
        $this->inner->insert($election);
    }

    #[Override]
    public function update(Election $election): bool
    {
        return !$this->races($election) && $this->inner->update($election);
    }

    #[Override]
    public function remove(Election $election): void
    {
        $this->inner->remove($election);
    }

    #[Override]
    public function ofScope(string $scope, int $limit, int $offset): array
    {
        return $this->inner->ofScope($scope, $limit, $offset);
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->inner->due($now, $limit);
    }

    #[Override]
    public function candidacy(string $id): ?Candidacy
    {
        return $this->inner->candidacy($id);
    }

    #[Override]
    public function candidacyOf(string $electionId, string $member): ?Candidacy
    {
        return $this->inner->candidacyOf($electionId, $member);
    }

    #[Override]
    public function candidacies(string $electionId): array
    {
        return $this->inner->candidacies($electionId);
    }

    #[Override]
    public function addCandidacy(Election $election, Candidacy $candidacy): bool
    {
        return !$this->races($election) && $this->inner->addCandidacy($election, $candidacy);
    }

    #[Override]
    public function updateCandidacies(Election $election, Candidacy ...$candidacies): bool
    {
        return !$this->races($election) && $this->inner->updateCandidacies($election, ...$candidacies);
    }

    #[Override]
    public function decisions(string $electionId): array
    {
        return $this->inner->decisions($electionId);
    }

    #[Override]
    public function createdBy(string $member, int $limit, ?string $after = null): array
    {
        return $this->inner->createdBy($member, $limit, $after);
    }

    #[Override]
    public function candidaciesOf(string $member, int $limit, ?string $after = null): array
    {
        return $this->inner->candidaciesOf($member, $limit, $after);
    }

    #[Override]
    public function decidedBy(string $member, int $limit, ?string $after = null): array
    {
        return $this->inner->decidedBy($member, $limit, $after);
    }

    #[Override]
    public function forget(string $member, string $standIn, string $standInName): int
    {
        return $this->inner->forget($member, $standIn, $standInName);
    }

    private function races(Election $election): bool
    {
        return $this->racing instanceof Closure && ($this->racing)($election);
    }
}
