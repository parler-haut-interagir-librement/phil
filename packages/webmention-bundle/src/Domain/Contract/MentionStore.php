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
     * Reads the mention again, locked, applies the change to it and keeps the result, in one operation: what another
     * process decided or erased meanwhile stands. Never adds a mention.
     *
     * @param callable(Mention): Mention $change makes no request and waits for nothing: the row is locked meanwhile
     *
     * @return ?Mention the mention as kept, or null when the store no longer has it
     */
    public function change(string $id, callable $change): ?Mention;

    /**
     * The mentions due for verification, the oldest first: by their last attempt, or their reception before any.
     *
     * @param positive-int $limit
     *
     * @return list<Mention>
     */
    public function due(int $limit): array;

    public function countDue(): int;

    /**
     * Writes that a verification of the mention starts now, before its source is read: one that kills the process is
     * then counted, and its mention passes behind the others. In one operation, so that two passes never both start.
     *
     * The attempts are forgotten once the mention is saved and no longer due.
     *
     * @param DateTimeImmutable $expired an attempt started after this moment is still under way
     *
     * @return int the attempts since the mention is due, this one included, 1 for a mention the store does not have; 0
     *             when another is under way, and this one must not start
     */
    public function attempt(string $id, DateTimeImmutable $now, DateTimeImmutable $expired): int;

    /**
     * Makes the mention due, only while the mentions due are fewer than `$maxDue`, in one operation that concurrent
     * admissions cannot both pass; says whether it is due. Of a mention the store has, what it holds is kept, not the
     * one given; one it does not have is added as just received, so that nothing erased meanwhile comes back.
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

    /**
     * Every mention, by identifier, a page at a time.
     *
     * @param ?string      $id    the last one of the page before, null for the first page
     * @param positive-int $limit
     *
     * @return list<Mention>
     */
    public function after(?string $id, int $limit): array;

    /**
     * Erases the mention, even one that cannot be read back.
     *
     * @return ?Mention the mention as it was when erased, null when there was none or it could not be read
     */
    public function remove(string $id): ?Mention;

    /**
     * Erases the discarded mentions — rejected, or gone — that settled before this moment and are not due again.
     *
     * @return int how many were erased
     */
    public function purge(DateTimeImmutable $before): int;
}
