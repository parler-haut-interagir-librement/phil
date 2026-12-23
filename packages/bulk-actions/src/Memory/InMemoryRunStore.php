<?php

declare(strict_types=1);

namespace Phil\BulkActions\Memory;

use DateTimeImmutable;
use Phil\BulkActions\Contract\RunStore;
use Phil\BulkActions\Exception\RunChanged;
use Phil\BulkActions\Run\BulkRun;
use Phil\BulkActions\Run\RunId;

/**
 * A run store in an array, for tests and for a single process. It keeps what toArray() gives and rebuilds the run on
 * each read, as a real store would.
 */
final class InMemoryRunStore implements RunStore
{
    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    public function save(BulkRun $run): void
    {
        if (($this->get($run->id)->revision ?? 0) !== $run->revision - 1) {
            throw RunChanged::withId($run->id->value);
        }

        $this->rows[$run->id->value] = $run->toArray();
    }

    public function get(RunId $id): ?BulkRun
    {
        $row = $this->rows[$id->value] ?? null;

        return null === $row ? null : BulkRun::fromArray($row);
    }

    public function idle(DateTimeImmutable $since, int $limit): array
    {
        $idle = array_filter(
            array_map(BulkRun::fromArray(...), $this->rows),
            static fn (BulkRun $run): bool => !$run->status->isOver() && $run->activeAt <= $since,
        );
        usort($idle, static fn (BulkRun $a, BulkRun $b): int => $a->activeAt <=> $b->activeAt);

        return array_map(static fn (BulkRun $run): RunId => $run->id, \array_slice($idle, 0, $limit));
    }
}
