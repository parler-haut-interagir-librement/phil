<?php

declare(strict_types=1);

namespace Phil\ParticipantSafetyInfo\Memory;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ParticipantSafetyInfo\Contract\SafetyInfoStore;
use Phil\ParticipantSafetyInfo\SealedSafetyInfo;

/**
 * A store in memory, for tests and demonstrations: it keeps its records for the life of the object, so a long-running
 * worker never shares one between requests.
 */
final class InMemorySafetyInfoStore implements SafetyInfoStore
{
    /** @var array<string, SealedSafetyInfo> */
    private array $records = [];

    #[Override]
    public function get(string $event, string $participant): ?SealedSafetyInfo
    {
        return $this->records[$this->key($event, $participant)] ?? null;
    }

    #[Override]
    public function save(SealedSafetyInfo $info): void
    {
        $this->records[$this->key($info->event, $info->participant)] = $info;
    }

    #[Override]
    public function delete(string $event, string $participant): bool
    {
        $key = $this->key($event, $participant);
        $existed = isset($this->records[$key]);
        unset($this->records[$key]);

        return $existed;
    }

    #[Override]
    public function keepUntil(string $event, string $participant, DateTimeImmutable $until): bool
    {
        $record = $this->get($event, $participant);

        if (!$record instanceof SealedSafetyInfo) {
            return false;
        }

        $this->save(new SealedSafetyInfo($event, $participant, $record->sealed, $record->sealedAt, $until));

        return true;
    }

    #[Override]
    public function participantsKeptUntilBefore(string $event, DateTimeImmutable $before, int $limit, ?string $after = null): array
    {
        $participants = [];

        foreach ($this->records as $record) {
            if ($record->event === $event && $record->retainUntil < $before && (null === $after || strcmp($record->participant, $after) > 0)) {
                $participants[] = $record->participant;
            }
        }

        sort($participants, \SORT_STRING);

        return \array_slice($participants, 0, $limit);
    }

    #[Override]
    public function events(): array
    {
        $events = [];

        foreach ($this->records as $record) {
            if (!\in_array($record->event, $events, true)) {
                $events[] = $record->event;
            }
        }

        return $events;
    }

    #[Override]
    public function deleteOfEvent(string $event, int $limit): int
    {
        return $this->deleteWhere(static fn (SealedSafetyInfo $record): bool => $record->event === $event, $limit);
    }

    #[Override]
    public function deleteRetainedUntilBefore(DateTimeImmutable $before, int $limit): int
    {
        return $this->deleteWhere(static fn (SealedSafetyInfo $record): bool => $record->retainUntil < $before, $limit);
    }

    /**
     * @param Closure(SealedSafetyInfo): bool $matches
     */
    private function deleteWhere(Closure $matches, int $limit): int
    {
        $deleted = 0;

        foreach ($this->records as $key => $record) {
            if ($deleted >= $limit) {
                break;
            }

            if ($matches($record)) {
                unset($this->records[$key]);
                ++$deleted;
            }
        }

        return $deleted;
    }

    private function key(string $event, string $participant): string
    {
        return $event."\x1F".$participant;
    }
}
