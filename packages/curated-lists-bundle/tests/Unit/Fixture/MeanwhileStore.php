<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;

/**
 * The store in memory, where another request may pass just before a call: `before('add', …)` runs once, before the next
 * call of that method.
 */
final class MeanwhileStore implements CuratedListsStoreInterface
{
    /** @var array<string, array{int, Closure(InMemoryCuratedListsStore): void}> */
    private array $others = [];

    public function __construct(
        private readonly InMemoryCuratedListsStore $store = new InMemoryCuratedListsStore(),
    ) {
    }

    /**
     * @param Closure(InMemoryCuratedListsStore): void $other
     * @param int                                      $calls how many calls of the method pass first
     */
    public function before(string $method, Closure $other, int $calls = 0): void
    {
        $this->others[$method] = [$calls, $other];
    }

    #[Override]
    public function find(string $list): ?CuratedList
    {
        return $this->after(__FUNCTION__)->find($list);
    }

    #[Override]
    public function add(CuratedList $list, int $maxLists): void
    {
        $this->after(__FUNCTION__)->add($list, $maxLists);
    }

    #[Override]
    public function update(CuratedList $list): void
    {
        $this->after(__FUNCTION__)->update($list);
    }

    #[Override]
    public function invite(string $list, string $member, int $maxCollaborators, DateTimeImmutable $at): bool
    {
        return $this->after(__FUNCTION__)->invite($list, $member, $maxCollaborators, $at);
    }

    #[Override]
    public function acceptInvitation(string $list, string $member, DateTimeImmutable $at): bool
    {
        return $this->after(__FUNCTION__)->acceptInvitation($list, $member, $at);
    }

    #[Override]
    public function removeInvitation(string $list, string $member): bool
    {
        return $this->after(__FUNCTION__)->removeInvitation($list, $member);
    }

    #[Override]
    public function removeCollaborator(string $list, string $member, DateTimeImmutable $at): bool
    {
        return $this->after(__FUNCTION__)->removeCollaborator($list, $member, $at);
    }

    #[Override]
    public function delete(string $list): void
    {
        $this->after(__FUNCTION__)->delete($list);
    }

    #[Override]
    public function listsOf(string $owner): array
    {
        return $this->after(__FUNCTION__)->listsOf($owner);
    }

    #[Override]
    public function listsWithCollaborator(string $member): array
    {
        return $this->after(__FUNCTION__)->listsWithCollaborator($member);
    }

    #[Override]
    public function listsWithInvitation(string $member): array
    {
        return $this->after(__FUNCTION__)->listsWithInvitation($member);
    }

    #[Override]
    public function listsContaining(ItemRef $item): array
    {
        return $this->after(__FUNCTION__)->listsContaining($item);
    }

    #[Override]
    public function addEntry(Entry $entry, int $maxEntries): void
    {
        $this->after(__FUNCTION__)->addEntry($entry, $maxEntries);
    }

    #[Override]
    public function saveEntry(Entry $entry): void
    {
        $this->after(__FUNCTION__)->saveEntry($entry);
    }

    #[Override]
    public function removeEntry(string $list, string $entry): void
    {
        $this->after(__FUNCTION__)->removeEntry($list, $entry);
    }

    #[Override]
    public function findEntry(string $list, string $entry): ?Entry
    {
        return $this->after(__FUNCTION__)->findEntry($list, $entry);
    }

    #[Override]
    public function findEntryOfItem(string $list, ItemRef $item): ?Entry
    {
        return $this->after(__FUNCTION__)->findEntryOfItem($list, $item);
    }

    #[Override]
    public function entriesOf(string $list): array
    {
        return $this->after(__FUNCTION__)->entriesOf($list);
    }

    #[Override]
    public function countEntries(string $list): int
    {
        return $this->after(__FUNCTION__)->countEntries($list);
    }

    #[Override]
    public function reorder(string $list, array $entries): void
    {
        $this->after(__FUNCTION__)->reorder($list, $entries);
    }

    #[Override]
    public function entriesAddedBy(string $member): array
    {
        return $this->after(__FUNCTION__)->entriesAddedBy($member);
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->after(__FUNCTION__)->forget($member);
    }

    #[Override]
    public function forgetItem(ItemRef $item): void
    {
        $this->after(__FUNCTION__)->forgetItem($item);
    }

    private function after(string $method): InMemoryCuratedListsStore
    {
        if (isset($this->others[$method])) {
            [$calls, $other] = $this->others[$method];

            if (0 === $calls) {
                unset($this->others[$method]);
                $other($this->store);
            } else {
                $this->others[$method][0] = $calls - 1;
            }
        }

        return $this->store;
    }
}
