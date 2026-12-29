<?php

declare(strict_types=1);

namespace Phil\AiBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\AiBundle\Domain\Journal\JournalTotals;
use Phil\AiBundle\Domain\Model\JournalEntry;
use Phil\AiBundle\Domain\ValueObject\Subject;

/**
 * The journal of tasks.
 */
interface JournalRepository
{
    public function get(string $id): ?JournalEntry;

    /**
     * Writes the entry, new or decided since it was read.
     */
    public function save(JournalEntry $entry): void;

    /**
     * Writes how a task ended over the entry `save()` kept while it ran.
     *
     * One atomic step: when the entry is gone, its subject was erased while the task ran, and nothing is written.
     *
     * @return bool whether the entry was still there
     */
    public function finish(JournalEntry $entry): bool;

    /**
     * The subject's entries, those of the tasks still running included, started from `$from` included to `$before` excluded, oldest first.
     *
     * @return list<JournalEntry>
     */
    public function ofSubject(Subject $subject, DateTimeImmutable $from, DateTimeImmutable $before): array;

    /**
     * What the subject's tasks that ended, started from `$from` included to `$before` excluded, add up to, summed by the store
     * rather than read entry by entry.
     */
    public function totals(Subject $subject, DateTimeImmutable $from, DateTimeImmutable $before): JournalTotals;

    /**
     * Forgets every entry of the subject, when the account or project it names is erased.
     *
     * @return int how many entries were forgotten
     */
    public function eraseSubject(Subject $subject): int;
}
