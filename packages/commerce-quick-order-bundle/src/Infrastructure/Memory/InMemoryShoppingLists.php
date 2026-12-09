<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Domain\Exception\QuickOrderRefused;
use Phil\CommerceQuickOrderBundle\Domain\ShoppingList;

/**
 * Shopping lists kept in memory, for tests and demonstrations. Each list is kept as a copy, as a database keeps a row,
 * so that a list changed without being saved stays as stored and a stale copy is refused.
 */
final class InMemoryShoppingLists implements ShoppingListRepository
{
    /** @var array<string, array{owner: string, name: string, lines: array<string, int>, created: DateTimeImmutable, changed: DateTimeImmutable, version: int}> */
    private array $rows = [];

    #[Override]
    public function find(string $id): ?ShoppingList
    {
        $row = $this->rows[$id] ?? null;

        return null === $row ? null : $this->listOf($id, $row);
    }

    #[Override]
    public function listsOf(string $owner, int $limit = 100): array
    {
        $lists = [];

        foreach ($this->rows as $id => $row) {
            if ($row['owner'] === $owner) {
                $lists[] = $this->listOf($id, $row);
            }
        }

        usort($lists, static fn (ShoppingList $a, ShoppingList $b): int => [$a->createdAt, $a->id] <=> [$b->createdAt, $b->id]);

        return \array_slice($lists, 0, max(0, $limit));
    }

    #[Override]
    public function countOf(string $owner): int
    {
        return \count(array_filter($this->rows, static fn (array $row): bool => $row['owner'] === $owner));
    }

    #[Override]
    public function save(ShoppingList $list): void
    {
        if (($this->rows[$list->id]['version'] ?? 0) !== $list->version()) {
            throw QuickOrderRefused::changedMeanwhile($list->id);
        }

        $lines = [];

        foreach ($list->lines() as $line) {
            $lines[$line->reference->value()] = $line->quantity;
        }

        $this->rows[$list->id] = ['owner' => $list->owner, 'name' => $list->name(), 'lines' => $lines, 'created' => $list->createdAt, 'changed' => $list->changedAt(), 'version' => $list->version() + 1];
        $list->storedAs($list->version() + 1);
    }

    #[Override]
    public function remove(ShoppingList $list): void
    {
        unset($this->rows[$list->id]);
    }

    public function reset(): void
    {
        $this->rows = [];
    }

    /**
     * @param array{owner: string, name: string, lines: array<string, int>, created: DateTimeImmutable, changed: DateTimeImmutable, version: int} $row
     */
    private function listOf(string $id, array $row): ShoppingList
    {
        return ShoppingList::stored($id, $row['owner'], $row['name'], $row['lines'], $row['created'], $row['changed'], $row['version']);
    }
}
