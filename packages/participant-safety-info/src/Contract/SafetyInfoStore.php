<?php

declare(strict_types=1);

namespace Phil\ParticipantSafetyInfo\Contract;

use DateTimeImmutable;
use Phil\ParticipantSafetyInfo\SealedSafetyInfo;

/**
 * The sealed safety information, one record per event and participant. The store never sees a plaintext.
 */
interface SafetyInfoStore
{
    public function get(string $event, string $participant): ?SealedSafetyInfo;

    /**
     * Saves the record, replacing the one of the same event and participant.
     */
    public function save(SealedSafetyInfo $info): void;

    /**
     * Deletes the record of the event and participant; whether there was one.
     */
    public function delete(string $event, string $participant): bool;

    /**
     * Changes the date a record is kept until, and nothing else of it: written alone, never over a record read before,
     * which its participant may have replaced or erased since.
     *
     * @return bool whether there was a record
     */
    public function keepUntil(string $event, string $participant, DateTimeImmutable $until): bool;

    /**
     * The participants whose record for the event is kept until before `$before`, sorted by identifier.
     *
     * @param string|null $after the last participant of the page before
     *
     * @return list<string> at most `$limit`
     */
    public function participantsKeptUntilBefore(string $event, DateTimeImmutable $before, int $limit, ?string $after = null): array;

    /**
     * The events that have at least one record.
     *
     * @return list<string>
     */
    public function events(): array;

    /**
     * Deletes up to `$limit` records of an event, whatever the date they are kept until.
     *
     * @return int how many were deleted
     */
    public function deleteOfEvent(string $event, int $limit): int;

    /**
     * Deletes up to `$limit` records kept until before `$before`.
     *
     * @return int how many were deleted
     */
    public function deleteRetainedUntilBefore(DateTimeImmutable $before, int $limit): int;
}
