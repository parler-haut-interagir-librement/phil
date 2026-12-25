<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;

/**
 * The elections in memory, for tests and demonstrations: each one kept and read as a copy, so that two readers of the
 * same election hold two objects and the revision decides between their writes, as in the Doctrine store.
 */
final class InMemoryElectionRepository implements ElectionRepository
{
    /** @var array<string, Election> */
    private array $elections = [];

    /** @var array<string, Candidacy> */
    private array $candidacies = [];

    /** @var array<string, list<Decision>> */
    private array $decisions = [];

    #[Override]
    public function find(string $id): ?Election
    {
        return isset($this->elections[$id]) ? clone $this->elections[$id] : null;
    }

    #[Override]
    public function insert(Election $election): void
    {
        $this->journal($election);
        $this->elections[$election->id()] = clone $election;
    }

    #[Override]
    public function update(Election $election): bool
    {
        if (!$this->current($election)) {
            return false;
        }

        $this->journal($election);
        $election->revisionSaved();
        $this->elections[$election->id()] = clone $election;

        return true;
    }

    #[Override]
    public function remove(Election $election): void
    {
        unset($this->elections[$election->id()], $this->decisions[$election->id()]);

        foreach ($this->candidacies as $id => $candidacy) {
            if ($candidacy->electionId() === $election->id()) {
                unset($this->candidacies[$id]);
            }
        }
    }

    #[Override]
    public function ofScope(string $scope, int $limit, int $offset): array
    {
        $elections = array_filter($this->elections, static fn (Election $election): bool => $election->scope() === $scope);
        usort($elections, static fn (Election $a, Election $b): int => [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()]);

        return array_map(static fn (Election $election): Election => clone $election, \array_slice($elections, $offset, $limit));
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        $due = array_filter($this->elections, static fn (Election $election): bool => $election->isDueAt($now));
        ksort($due, \SORT_STRING);
        usort($due, static fn (Election $a, Election $b): int => $a->nextPhaseAt() <=> $b->nextPhaseAt());

        return array_map(static fn (Election $election): Election => clone $election, \array_slice($due, 0, $limit));
    }

    #[Override]
    public function candidacy(string $id): ?Candidacy
    {
        return isset($this->candidacies[$id]) ? clone $this->candidacies[$id] : null;
    }

    #[Override]
    public function candidacyOf(string $electionId, string $member): ?Candidacy
    {
        foreach ($this->candidacies as $candidacy) {
            if ($candidacy->electionId() === $electionId && $candidacy->member() === $member) {
                return clone $candidacy;
            }
        }

        return null;
    }

    #[Override]
    public function candidacies(string $electionId): array
    {
        $candidacies = array_filter($this->candidacies, static fn (Candidacy $candidacy): bool => $candidacy->electionId() === $electionId);
        ksort($candidacies, \SORT_STRING);
        usort($candidacies, static fn (Candidacy $a, Candidacy $b): int => $a->createdAt() <=> $b->createdAt());

        return array_map(static fn (Candidacy $candidacy): Candidacy => clone $candidacy, $candidacies);
    }

    #[Override]
    public function addCandidacy(Election $election, Candidacy $candidacy): bool
    {
        if ($this->candidacyOf($candidacy->electionId(), $candidacy->member()) instanceof Candidacy || isset($this->candidacies[$candidacy->id()])) {
            return false;
        }

        if (!$this->update($election)) {
            return false;
        }

        $this->candidacies[$candidacy->id()] = clone $candidacy;

        return true;
    }

    #[Override]
    public function updateCandidacies(Election $election, Candidacy ...$candidacies): bool
    {
        foreach ($candidacies as $candidacy) {
            if (!isset($this->candidacies[$candidacy->id()])) {
                return false;
            }
        }

        if (!$this->update($election)) {
            return false;
        }

        foreach ($candidacies as $candidacy) {
            $this->candidacies[$candidacy->id()] = clone $candidacy;
        }

        return true;
    }

    #[Override]
    public function decisions(string $electionId): array
    {
        return $this->decisions[$electionId] ?? [];
    }

    #[Override]
    public function createdBy(string $member, int $limit, ?string $after = null): array
    {
        $elections = array_filter($this->elections, static fn (Election $election): bool => $election->createdBy() === $member);

        return array_map(static fn (Election $election): Election => clone $election, $this->after($elections, $limit, $after));
    }

    #[Override]
    public function candidaciesOf(string $member, int $limit, ?string $after = null): array
    {
        $candidacies = array_filter($this->candidacies, static fn (Candidacy $candidacy): bool => $candidacy->member() === $member);

        return array_map(static fn (Candidacy $candidacy): Candidacy => clone $candidacy, $this->after($candidacies, $limit, $after));
    }

    #[Override]
    public function decidedBy(string $member, int $limit, ?string $after = null): array
    {
        $decided = array_filter($this->decisions, static fn (array $decisions): bool => array_any($decisions, static fn (Decision $decision): bool => $decision->actor === $member));

        return $this->after(array_combine(array_keys($decided), array_keys($decided)), $limit, $after);
    }

    #[Override]
    public function forget(string $member, string $standIn, string $standInName): int
    {
        $changed = 0;

        foreach ($this->elections as $election) {
            if ($election->reassign($member, $standIn)) {
                $election->revisionSaved();
                ++$changed;
            }
        }

        $touched = [];

        foreach ($this->candidacies as $candidacy) {
            if ($candidacy->forget($member, $standIn, $standInName)) {
                $touched[$candidacy->electionId()] = $candidacy->electionId();
                ++$changed;
            }
        }

        foreach ($this->elections as $id => $election) {
            if (isset($touched[$id])) {
                $election->revisionSaved();
            }
        }

        foreach ($this->decisions as $id => $decisions) {
            $this->decisions[$id] = array_map(static fn (Decision $decision): Decision => $decision->forgetting($member, $standIn), $decisions);
        }

        return $changed;
    }

    /**
     * Forgets every election, between two tests or two requests of a worker.
     */
    public function reset(): void
    {
        $this->elections = [];
        $this->candidacies = [];
        $this->decisions = [];
    }

    /**
     * @template T
     *
     * @param array<string, T> $rows
     *
     * @return list<T>
     */
    private function after(array $rows, int $limit, ?string $after): array
    {
        $rows = array_filter($rows, static fn (string $id): bool => $id > ($after ?? ''), \ARRAY_FILTER_USE_KEY);
        ksort($rows, \SORT_STRING);

        return \array_slice(array_values($rows), 0, $limit);
    }

    private function journal(Election $election): void
    {
        foreach ($election->pendingDecisions() as $decision) {
            $this->decisions[$election->id()][] = $decision;
        }

        $election->decisionsSaved();
    }

    private function current(Election $election): bool
    {
        return isset($this->elections[$election->id()]) && $this->elections[$election->id()]->revision() === $election->revision();
    }
}
