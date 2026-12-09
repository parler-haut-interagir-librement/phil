<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Infrastructure\Memory;

use Override;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The entries written by hand, kept in memory for the life of the process: for tests and demonstrations.
 */
final class InMemoryEntryStore implements EntryStoreInterface, ResetInterface
{
    /** @var array<string, array<string, Entry>> */
    private array $entries = [];

    #[Override]
    public function save(string $timeline, Entry $entry): void
    {
        $this->entries[$timeline][$entry->id] = $entry;
    }

    #[Override]
    public function remove(string $timeline, string $id): bool
    {
        if (!isset($this->entries[$timeline][$id])) {
            return false;
        }

        unset($this->entries[$timeline][$id]);

        return true;
    }

    #[Override]
    public function find(string $timeline, string $id): ?Entry
    {
        return $this->entries[$timeline][$id] ?? null;
    }

    #[Override]
    public function entries(string $timeline, int $limit): array
    {
        $entries = $this->entries[$timeline] ?? [];
        usort($entries, static function (Entry $a, Entry $b): int {
            $order = $a->date->sortKey() <=> $b->date->sortKey();

            return 0 === $order ? strcmp($a->id, $b->id) : $order;
        });

        return \array_slice($entries, 0, $limit);
    }

    #[Override]
    public function clear(string $timeline): int
    {
        $count = \count($this->entries[$timeline] ?? []);
        unset($this->entries[$timeline]);

        return $count;
    }

    #[Override]
    public function reset(): void
    {
        $this->entries = [];
    }
}
