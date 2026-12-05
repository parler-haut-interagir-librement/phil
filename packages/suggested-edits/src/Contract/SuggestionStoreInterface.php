<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Contract;

use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;

/**
 * Where the suggestions live, one per identifier, the latest saved replacing the former.
 */
interface SuggestionStoreInterface
{
    public function find(string $id): ?Suggestion;

    public function save(Suggestion $suggestion): void;

    /**
     * Writes the decision — accepted, partly accepted, rejected or withdrawn — over the suggestion only while the stored
     * one still waits, in one atomic step: on a database, `UPDATE … WHERE id = :id AND status = 'pending'`. Of two
     * decisions taken at once, only the first is kept.
     *
     * @return bool false when the suggestion no longer waits, or is gone: another decision came first
     */
    public function decide(Suggestion $decided): bool;

    public function remove(string $id): void;

    /**
     * The suggestions waiting for this target, the oldest first.
     *
     * @return list<Suggestion>
     */
    public function pendingFor(Target $target): array;

    public function countPendingFor(Target $target): int;

    public function countPendingBy(string $author): int;

    /**
     * Up to `$limit` waiting suggestions whose identifier comes after `$after`, by identifier: the oldest first, since
     * identifiers are ULIDs.
     *
     * @param positive-int $limit
     *
     * @return list<Suggestion>
     */
    public function pending(int $limit, ?string $after = null): array;

    /**
     * Every suggestion this member wrote or reviewed.
     *
     * @return list<Suggestion>
     */
    public function involving(string $member): array;
}
