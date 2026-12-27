<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use DateTimeImmutable;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;

/**
 * The lists and their entries in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryCuratedListsStore implements CuratedListsStoreInterface
{
    /** @var array<string, CuratedList> by identifier, in the order they were made */
    private array $lists = [];

    /** @var array<string, array<string, Entry>> by list, then by entry, in the order of the list */
    private array $entries = [];

    public function find(string $list): ?CuratedList
    {
        return $this->lists[$list] ?? null;
    }

    public function add(CuratedList $list, int $maxLists): void
    {
        if (\count($this->listsOf($list->owner)) >= $maxLists) {
            throw ListLimitReached::lists($list->owner, $maxLists);
        }

        $this->lists[$list->id] = [] === $list->collaborators && [] === $list->invited ? $list : $list->withCollaborators([], $list->updatedAt)->withInvited([]);
    }

    public function update(CuratedList $list): void
    {
        if (isset($this->lists[$list->id])) {
            $this->lists[$list->id] = $this->lists[$list->id]->withDefinition($list->definition, $list->updatedAt);
        }
    }

    public function invite(string $list, string $member, int $maxCollaborators, DateTimeImmutable $at): bool
    {
        $found = $this->lists[$list] ?? throw ListNotFound::for($list);

        if (\in_array($member, [...$found->collaborators, ...$found->invited], true)) {
            return false;
        }

        if (\count($found->collaborators) + \count($found->invited) >= $maxCollaborators) {
            throw ListLimitReached::collaborators($list, $maxCollaborators);
        }

        $this->lists[$list] = $found->withInvited([...$found->invited, $member]);

        return true;
    }

    public function acceptInvitation(string $list, string $member, DateTimeImmutable $at): bool
    {
        if (!$this->removeInvitation($list, $member)) {
            return false;
        }

        $found = $this->lists[$list];
        $this->lists[$list] = $found->withCollaborators([...$found->collaborators, $member], $at);

        return true;
    }

    public function removeInvitation(string $list, string $member): bool
    {
        $found = $this->lists[$list] ?? null;

        if (null === $found || !\in_array($member, $found->invited, true)) {
            return false;
        }

        $this->lists[$list] = $found->withInvited(array_values(array_diff($found->invited, [$member])));

        return true;
    }

    public function removeCollaborator(string $list, string $member, DateTimeImmutable $at): bool
    {
        $found = $this->lists[$list] ?? null;

        if (null === $found || !\in_array($member, $found->collaborators, true)) {
            return false;
        }

        $this->lists[$list] = $found->withCollaborators(array_values(array_diff($found->collaborators, [$member])), $at);

        return true;
    }

    public function delete(string $list): void
    {
        unset($this->lists[$list], $this->entries[$list]);
    }

    public function listsOf(string $owner): array
    {
        return array_values(array_filter($this->lists, static fn (CuratedList $list): bool => $list->owner === $owner));
    }

    public function listsWithCollaborator(string $member): array
    {
        return array_values(array_filter($this->lists, static fn (CuratedList $list): bool => \in_array($member, $list->collaborators, true)));
    }

    public function listsWithInvitation(string $member): array
    {
        return array_values(array_filter($this->lists, static fn (CuratedList $list): bool => \in_array($member, $list->invited, true)));
    }

    public function listsContaining(ItemRef $item): array
    {
        return array_values(array_filter($this->lists, fn (CuratedList $list): bool => $this->findEntryOfItem($list->id, $item) instanceof Entry));
    }

    public function addEntry(Entry $entry, int $maxEntries): void
    {
        if (!isset($this->lists[$entry->list])) {
            throw ListNotFound::for($entry->list);
        }

        if ($this->findEntryOfItem($entry->list, $entry->item) instanceof Entry) {
            throw InvalidCuratedList::because('The item is on this list already.');
        }

        if ($this->countEntries($entry->list) >= $maxEntries) {
            throw ListLimitReached::entries($entry->list, $maxEntries);
        }

        $this->entries[$entry->list][$entry->id] = $entry;
    }

    public function saveEntry(Entry $entry): void
    {
        if (isset($this->entries[$entry->list][$entry->id])) {
            $this->entries[$entry->list][$entry->id] = $entry;
        }
    }

    public function removeEntry(string $list, string $entry): void
    {
        unset($this->entries[$list][$entry]);
    }

    public function findEntry(string $list, string $entry): ?Entry
    {
        return $this->entries[$list][$entry] ?? null;
    }

    public function findEntryOfItem(string $list, ItemRef $item): ?Entry
    {
        foreach ($this->entries[$list] ?? [] as $entry) {
            if ($entry->item->equals($item)) {
                return $entry;
            }
        }

        return null;
    }

    public function entriesOf(string $list): array
    {
        return array_values($this->entries[$list] ?? []);
    }

    public function countEntries(string $list): int
    {
        return \count($this->entries[$list] ?? []);
    }

    public function reorder(string $list, array $entries): void
    {
        $current = $this->entries[$list] ?? [];
        $ordered = [];

        foreach ($entries as $entry) {
            if (isset($current[$entry])) {
                $ordered[$entry] = $current[$entry];
            }
        }

        $this->entries[$list] = $ordered + $current;
    }

    public function entriesAddedBy(string $member): array
    {
        $found = [];

        foreach ($this->entries as $entries) {
            foreach ($entries as $entry) {
                if ($entry->addedBy === $member) {
                    $found[] = $entry;
                }
            }
        }

        return $found;
    }

    public function forget(string $member): void
    {
        foreach ($this->listsOf($member) as $list) {
            $this->delete($list->id);
        }

        foreach ($this->listsWithCollaborator($member) as $list) {
            $this->lists[$list->id] = $list->withCollaborators(array_values(array_diff($list->collaborators, [$member])), $list->updatedAt);
        }

        foreach ($this->listsWithInvitation($member) as $list) {
            $this->removeInvitation($list->id, $member);
        }

        foreach ($this->entriesAddedBy($member) as $entry) {
            $this->removeEntry($entry->list, $entry->id);
        }

        foreach ($this->entries as $entries) {
            foreach ($entries as $entry) {
                if ($entry->noteBy === $member) {
                    $this->saveEntry($entry->withNote('', $entry->updatedAt, $member));
                }
            }
        }
    }

    public function forgetItem(ItemRef $item): void
    {
        foreach (array_keys($this->entries) as $list) {
            $entry = $this->findEntryOfItem($list, $item);

            if ($entry instanceof Entry) {
                $this->removeEntry($list, $entry->id);
            }
        }
    }
}
