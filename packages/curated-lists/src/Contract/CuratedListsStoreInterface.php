<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Contract;

use DateTimeImmutable;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\ItemRef;

/**
 * Where the lists and their entries are kept. An item is on a list once at most; the entries of a list keep an order.
 * The library checks every identifier before it calls the store.
 *
 * The store holds the bounds itself: it counts and writes as one step, so that two requests at once never take an owner
 * past their lists, or a list past its entries or its collaborators, and never put an item twice on a list.
 */
interface CuratedListsStoreInterface
{
    public function find(string $list): ?CuratedList;

    /**
     * Records a new list, unless its owner owns `$maxLists` lists already. Its collaborators come apart, by `invite()` and
     * `acceptInvitation()`.
     *
     * @throws ListLimitReached
     */
    public function add(CuratedList $list, int $maxLists): void;

    /**
     * Records the new definition of a list and when it changed; its collaborators and entries stay, and a list deleted
     * meanwhile stays deleted.
     */
    public function update(CuratedList $list): void;

    /**
     * Invites a member to curate a list, last, unless the list has `$maxCollaborators` collaborators and invited members
     * already, and says whether they were neither yet. When the list changed stays as it is: it has not.
     *
     * @throws ListNotFound     when the list is gone
     * @throws ListLimitReached
     */
    public function invite(string $list, string $member, int $maxCollaborators, DateTimeImmutable $at): bool;

    /**
     * Makes an invited member a collaborator of a list, last, and says whether they were invited.
     */
    public function acceptInvitation(string $list, string $member, DateTimeImmutable $at): bool;

    /**
     * Removes an invitation that has no answer, and says whether there was one: a collaborator stays.
     */
    public function removeInvitation(string $list, string $member): bool;

    /**
     * Takes a collaborator off a list, and says whether they were one: an invited member stays invited.
     */
    public function removeCollaborator(string $list, string $member, DateTimeImmutable $at): bool;

    /**
     * Removes a list and its entries.
     */
    public function delete(string $list): void;

    /**
     * The lists the member owns, in the order they were made.
     *
     * @return list<CuratedList>
     */
    public function listsOf(string $owner): array;

    /**
     * The lists the member curates as a collaborator, in the order they were made.
     *
     * @return list<CuratedList>
     */
    public function listsWithCollaborator(string $member): array;

    /**
     * The lists the member is invited to curate, without an answer yet, in the order they were made.
     *
     * @return list<CuratedList>
     */
    public function listsWithInvitation(string $member): array;

    /**
     * The lists that hold the item, in the order they were made.
     *
     * @return list<CuratedList>
     */
    public function listsContaining(ItemRef $item): array;

    /**
     * Puts an entry last on its list, unless its item is on the list already or the list holds `$maxEntries` entries.
     *
     * @throws ListNotFound       when the list is gone
     * @throws InvalidCuratedList when the item is on the list already
     * @throws ListLimitReached
     */
    public function addEntry(Entry $entry, int $maxEntries): void;

    /**
     * Records the note of an entry and who wrote it; its place stays, and an entry removed meanwhile stays removed.
     */
    public function saveEntry(Entry $entry): void;

    public function removeEntry(string $list, string $entry): void;

    public function findEntry(string $list, string $entry): ?Entry;

    public function findEntryOfItem(string $list, ItemRef $item): ?Entry;

    /**
     * The entries of a list, in their order.
     *
     * @return list<Entry>
     */
    public function entriesOf(string $list): array;

    public function countEntries(string $list): int;

    /**
     * Gives the entries of a list a new order: every identifier of the list's entries, each once, in that order. An
     * entry added meanwhile stays last; one removed meanwhile stays removed.
     *
     * @param list<string> $entries
     */
    public function reorder(string $list, array $entries): void;

    /**
     * The entries the member added, on any list, in no set order.
     *
     * @return list<Entry>
     */
    public function entriesAddedBy(string $member): array;

    /**
     * Removes every list the member owns, with their entries; takes the member off the collaborators and the
     * invited members of every list; removes every entry the member added; and empties the notes they wrote on the other entries.
     */
    public function forget(string $member): void;

    /**
     * Removes the item's entry from every list.
     */
    public function forgetItem(ItemRef $item): void;
}
