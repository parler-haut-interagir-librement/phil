<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Record\ExpiryRecord;

/**
 * A store another request writes to just before one of the saves.
 */
final class Interrupted implements ExpiryStore
{
    private int $saves = 0;

    /**
     * @param Closure(ExpiryRecord): ExpiryRecord $other what the other request does to the record kept
     * @param int                                 $at    before which save, from 1
     */
    public function __construct(
        private readonly ExpiryStore $store,
        private readonly Closure $other,
        private readonly int $at,
    ) {
    }

    #[Override]
    public function find(Publication $publication): ?ExpiryRecord
    {
        return $this->store->find($publication);
    }

    #[Override]
    public function findAll(ContentReference $reference): array
    {
        return $this->store->findAll($reference);
    }

    #[Override]
    public function save(ExpiryRecord $record): ExpiryRecord
    {
        $kept = $this->store->find($record->publication);

        if (++$this->saves === $this->at && $kept instanceof ExpiryRecord) {
            ($this->other)($kept);
        }

        return $this->store->save($record);
    }

    #[Override]
    public function dueForReminder(DateTimeImmutable $now, int $limit): array
    {
        return $this->store->dueForReminder($now, $limit);
    }

    #[Override]
    public function openAfter(?Publication $after, int $limit): array
    {
        return $this->store->openAfter($after, $limit);
    }

    #[Override]
    public function ofPerson(string $actor): array
    {
        return $this->store->ofPerson($actor);
    }

    #[Override]
    public function forget(string $actor): void
    {
        $this->store->forget($actor);
    }

    #[Override]
    public function atomically(callable $work): mixed
    {
        return $work();
    }
}
