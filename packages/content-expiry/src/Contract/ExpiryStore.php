<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Record\ExpiryRecord;

/**
 * Where the records are kept, one per content and language.
 */
interface ExpiryStore
{
    public function find(Publication $publication): ?ExpiryRecord;

    /**
     * The records of a content, ordered by language.
     *
     * @return list<ExpiryRecord>
     */
    public function findAll(ContentReference $reference): array;

    /**
     * Saves a record at the revision it was read, and returns it at the next one.
     *
     * @throws ContentChanged when another request saved it first
     */
    public function save(ExpiryRecord $record): ExpiryRecord;

    /**
     * The open records with a reminder to send: the first one from `remindAt`, the second from `nextReviewAt`; the
     * soonest verification first.
     *
     * @return list<ExpiryRecord>
     */
    public function dueForReminder(DateTimeImmutable $now, int $limit): array;

    /**
     * The open records after this one, in a stable order: how a run goes through all of them.
     *
     * @return list<ExpiryRecord>
     */
    public function openAfter(?Publication $after, int $limit): array;

    /**
     * The records a person reviews or verified.
     *
     * @return list<ExpiryRecord>
     */
    public function ofPerson(string $actor): array;

    /**
     * Takes a person's identifier out of every record.
     */
    public function forget(string $actor): void;

    /**
     * Runs the work whole or not at all, inside the caller's transaction when there is one.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function atomically(callable $work): mixed;
}
