<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;

/**
 * Where the elections, their candidacies and their journals are kept. Every write of an election, or of its
 * candidacies, is conditional on the revision of the election read before it, and raises it: of two writes that read
 * the same election, the second writes nothing and answers `false`. The decisions the election recorded since it was
 * read are added to its journal in the same write. Each write is done before the method returns.
 */
interface ElectionRepository
{
    public function find(string $id): ?Election;

    /**
     * Keeps a new election, at its first revision, with the decisions it recorded.
     */
    public function insert(Election $election): void;

    /**
     * Writes the election if its revision is still the one read, and raises it.
     */
    public function update(Election $election): bool;

    /**
     * Deletes the election, its candidacies and its journal.
     */
    public function remove(Election $election): void;

    /**
     * The elections of a scope, the latest created first.
     *
     * @return list<Election>
     */
    public function ofScope(string $scope, int $limit, int $offset): array;

    /**
     * The elections the schedule moves to their next phase by this instant, the most overdue first.
     *
     * @return list<Election>
     */
    public function due(DateTimeImmutable $now, int $limit): array;

    public function candidacy(string $id): ?Candidacy;

    public function candidacyOf(string $electionId, string $member): ?Candidacy;

    /**
     * The candidacies of an election, standing or not, the earliest submitted first.
     *
     * @return list<Candidacy>
     */
    public function candidacies(string $electionId): array;

    /**
     * Keeps a new candidacy and writes its election with it, if the revision of the election is still the one read.
     */
    public function addCandidacy(Election $election, Candidacy $candidacy): bool;

    /**
     * Writes candidacies and their election with them, if the revision of the election is still the one read.
     */
    public function updateCandidacies(Election $election, Candidacy ...$candidacies): bool;

    /**
     * The journal of an election, the earliest decision first.
     *
     * @return list<Decision>
     */
    public function decisions(string $electionId): array;

    /**
     * The elections a member created, by identifier, from the one after `$after`.
     *
     * @return list<Election>
     */
    public function createdBy(string $member, int $limit, ?string $after = null): array;

    /**
     * The candidacies of a member, standing or not, by identifier, from the one after `$after`.
     *
     * @return list<Candidacy>
     */
    public function candidaciesOf(string $member, int $limit, ?string $after = null): array;

    /**
     * The identifiers of the elections whose journal holds a decision of a member, in order, from the one after
     * `$after`.
     *
     * @return list<string>
     */
    public function decidedBy(string $member, int $limit, ?string $after = null): array;

    /**
     * Gives the elections an erased member created to the stand-in, forgets the member in the candidacies, each
     * given to a stand-in of its own by `Identifier::candidateStandIn()` under the stand-in's name, and in the journals; returns how many elections and candidacies changed.
     */
    public function forget(string $member, string $standIn, string $standInName): int;
}
