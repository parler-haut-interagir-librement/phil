<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;

/**
 * Where the mentions are kept: one by pair of source and target, found by its identifier or its pair.
 */
interface MentionStore
{
    public function find(string $id): ?Mention;

    public function findPair(Url $source, Url $target): ?Mention;

    /**
     * Adds the mention, or replaces the one of the same identifier.
     */
    public function save(Mention $mention): void;

    /**
     * The mentions due for verification, the oldest received first.
     *
     * @param positive-int $limit
     *
     * @return list<Mention>
     */
    public function due(int $limit): array;

    public function countDue(): int;

    /**
     * Saves the mention, due, only while the mentions due are fewer than `$maxDue`, in one operation that concurrent
     * admissions cannot both pass; says whether it was saved.
     *
     * @param positive-int $maxDue
     */
    public function admit(Mention $mention, int $maxDue): bool;

    /**
     * The mentions of a target in these statuses, the oldest received first.
     *
     * @param non-empty-list<MentionStatus> $statuses
     *
     * @return list<Mention>
     */
    public function forTarget(Url $target, array $statuses): array;

    /**
     * The mentions of a status, of every target, the oldest received first.
     *
     * @param positive-int $limit
     *
     * @return list<Mention>
     */
    public function withStatus(MentionStatus $status, int $limit): array;

    public function remove(string $id): void;

    /**
     * Erases the discarded mentions — rejected, or gone — that settled before this moment and are not due again.
     *
     * @return int how many were erased
     */
    public function purge(DateTimeImmutable $before): int;
}
