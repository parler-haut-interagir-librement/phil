<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Store;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Record\ReminderStage;
use Throwable;

/**
 * Records kept for the time of a process: tests and demonstrations.
 */
final class InMemoryExpiryStore implements ExpiryStore
{
    /** @var array<string, ExpiryRecord> */
    private array $records = [];

    #[Override]
    public function find(Publication $publication): ?ExpiryRecord
    {
        return $this->records[Text::name($publication)] ?? null;
    }

    #[Override]
    public function findAll(ContentReference $reference): array
    {
        return $this->where(static fn (ExpiryRecord $record): bool => $record->publication->reference->equals($reference));
    }

    #[Override]
    public function save(ExpiryRecord $record): ExpiryRecord
    {
        $name = Text::name($record->publication);

        if (($this->records[$name]->revision ?? 0) !== $record->revision) {
            throw ContentChanged::record($name);
        }

        return $this->records[$name] = $record->saved();
    }

    #[Override]
    public function dueForReminder(DateTimeImmutable $now, int $limit): array
    {
        $due = $this->where(static fn (ExpiryRecord $record): bool => !$record->isClosed() && match ($record->reminded) {
            ReminderStage::None => $record->remindAt instanceof DateTimeImmutable && $record->remindAt <= $now,
            ReminderStage::Soon => $record->nextReviewAt instanceof DateTimeImmutable && $record->nextReviewAt <= $now,
            ReminderStage::Overdue => false,
        });
        usort($due, static fn (ExpiryRecord $a, ExpiryRecord $b): int => $a->nextReviewAt <=> $b->nextReviewAt);

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function openAfter(?Publication $after, int $limit): array
    {
        $key = $after instanceof Publication ? self::key($after) : null;

        return \array_slice($this->where(static fn (ExpiryRecord $record): bool => !$record->isClosed() && (null === $key || strcmp(self::key($record->publication), $key) > 0)), 0, $limit);
    }

    #[Override]
    public function ofPerson(string $actor): array
    {
        return $this->where(static fn (ExpiryRecord $record): bool => $actor === $record->reviewer || $actor === $record->verifiedBy);
    }

    #[Override]
    public function forget(string $actor): void
    {
        foreach ($this->ofPerson($actor) as $record) {
            $this->save($record->withoutPerson($actor));
        }
    }

    #[Override]
    public function atomically(callable $work): mixed
    {
        $before = $this->records;

        try {
            return $work();
        } catch (Throwable $throwable) {
            $this->records = $before;

            throw $throwable;
        }
    }

    /**
     * @param callable(ExpiryRecord): bool $condition
     *
     * @return list<ExpiryRecord>
     */
    private function where(callable $condition): array
    {
        $records = array_filter($this->records, $condition);
        usort($records, static fn (ExpiryRecord $a, ExpiryRecord $b): int => strcmp(self::key($a->publication), self::key($b->publication)));

        return $records;
    }

    private static function key(Publication $publication): string
    {
        return implode("\0", [$publication->reference->resourceKey, $publication->reference->resourceId, $publication->locale->value]);
    }
}
