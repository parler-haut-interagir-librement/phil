<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\Event\CollaboratorAdded;
use Phil\CuratedLists\Event\CollaboratorInvited;
use Phil\CuratedLists\Event\CollaboratorRemoved;
use Phil\CuratedLists\Event\EntryAdded;
use Phil\CuratedLists\Event\EntryRemoved;
use Phil\CuratedLists\Event\EntryUpdated;
use Phil\CuratedLists\Event\InvitationRemoved;
use Phil\CuratedLists\Event\ListCreated;
use Phil\CuratedLists\Event\ListDeleted;
use Phil\CuratedLists\Event\ListUpdated;
use Phil\CuratedLists\Exception\ContributionRefused;
use Phil\CuratedLists\Exception\EntryNotFound;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Hand-picked lists of the application's content, each entry with its note: books for a first campaign, the articles to
 * read before a talk, the best games of a year. The content is pointed to, never copied: one item stands in many lists.
 *
 * The owner changes a list and invites its collaborators, who answer: nobody curates a list without having accepted. Its
 * curators — the owner and the collaborators — add, annotate, move and remove its entries. A list is private, closed (anyone sees it, its curators add) or open (anyone sees it, any
 * member the contribution policy accepts adds, and changes or removes what they added; the default policy accepts
 * nobody). A private list the member does not curate reads as no list at all. A list may be ranked: its order is then a rank, numbered in an export.
 *
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class CuratedLists
{
    /** The most lists one member owns. */
    public const int MAX_LISTS = 200;

    /** The most entries one list holds. */
    public const int MAX_ENTRIES = 1000;

    /** The most collaborators one list has, the members invited counted with them. */
    public const int MAX_COLLABORATORS = 20;

    private ContributionPolicyInterface $policy;

    public function __construct(
        private CuratedListsStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?ContributionPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new CuratorsOnlyPolicy();
    }

    /**
     * Makes a list for the owner, without collaborators or entries.
     *
     * @throws ListLimitReached when the owner owns `MAX_LISTS` lists already
     */
    public function create(string $owner, ListDefinition $definition): CuratedList
    {
        $owner = Identifier::member($owner);
        $now = $this->clock->now();
        $list = new CuratedList(new Ulid()->toBase32(), $owner, $definition, [], $now, $now);
        $this->store->add($list, self::MAX_LISTS);
        $this->events?->dispatch(new ListCreated($owner, $list->id));

        return $list;
    }

    /**
     * Replaces the title, description, access and rank of one of the owner's lists; its entries and collaborators stay.
     *
     * @throws ListNotFound when the owner has no such list
     */
    public function update(string $owner, string $list, ListDefinition $definition): CuratedList
    {
        $updated = $this->owned($owner, $list)->withDefinition($definition, $this->clock->now());
        $this->store->update($updated);
        $this->events?->dispatch(new ListUpdated($updated->owner, $updated->id));

        return $updated;
    }

    /**
     * Deletes one of the owner's lists and its entries, and says whether there was one.
     */
    public function delete(string $owner, string $list): bool
    {
        $owner = Identifier::member($owner);
        $found = $this->store->find(Identifier::list($list));

        if (!$found instanceof CuratedList || $found->owner !== $owner) {
            return false;
        }

        $this->store->delete($found->id);
        $this->events?->dispatch(new ListDeleted($owner, $found->id));

        return true;
    }

    /**
     * A list as the viewer may see it: a public one, or one they curate. Nobody signed in is a null viewer.
     *
     * @throws ListNotFound when there is no such list, or it is a private list the viewer does not curate
     */
    public function get(?string $viewer, string $list): CuratedList
    {
        $found = $this->store->find(Identifier::list($list));

        if (!$found instanceof CuratedList || !$found->isVisibleTo($this->viewer($viewer))) {
            throw ListNotFound::for($list);
        }

        return $found;
    }

    /**
     * The lists the member owns, in the order they were made: for their own page.
     *
     * @return list<CuratedList>
     */
    public function listsOf(string $owner): array
    {
        return $this->store->listsOf(Identifier::member($owner));
    }

    /**
     * The public lists a member owns, in the order they were made: what others see on the member's profile.
     *
     * @return list<CuratedList>
     */
    public function publicListsOf(string $owner): array
    {
        return array_values(array_filter($this->listsOf($owner), static fn (CuratedList $list): bool => $list->isPublic()));
    }

    /**
     * The lists the member curates as a collaborator, in the order they were made.
     *
     * @return list<CuratedList>
     */
    public function listsCuratedBy(string $member): array
    {
        return $this->store->listsWithCollaborator(Identifier::member($member));
    }

    /**
     * The lists that hold an item and that the viewer may see, in the order they were made: "in these lists", on the
     * item's page.
     *
     * @return list<CuratedList>
     */
    public function listsContaining(?string $viewer, ItemRef $item): array
    {
        $viewer = $this->viewer($viewer);

        return array_values(array_filter($this->store->listsContaining($item), static fn (CuratedList $list): bool => $list->isVisibleTo($viewer)));
    }

    /**
     * The lists the member is invited to curate and has not answered, in the order they were made: for their own page. A
     * private list is given too, its title and its description being what the member answers about; not its entries.
     *
     * @return list<CuratedList>
     */
    public function invitationsOf(string $member): array
    {
        return $this->store->listsWithInvitation(Identifier::member($member));
    }

    /**
     * Invites a member to curate one of the owner's lists, and says whether they were neither invited nor a collaborator
     * yet. They have no right on the list before `acceptInvitation()`.
     *
     * @throws ListNotFound       when the owner has no such list, or it was deleted meanwhile
     * @throws InvalidCuratedList when the owner names themselves
     * @throws ListLimitReached   when the list has `MAX_COLLABORATORS` collaborators and invited members already
     */
    public function inviteCollaborator(string $owner, string $list, string $member): bool
    {
        $found = $this->owned($owner, $list);
        $member = Identifier::member($member);

        if ($member === $found->owner) {
            throw InvalidCuratedList::because('The owner of a list is not one of its collaborators.');
        }

        if (!$this->store->invite($found->id, $member, self::MAX_COLLABORATORS, $this->clock->now())) {
            return false;
        }

        $this->events?->dispatch(new CollaboratorInvited($found->owner, $found->id, $member));

        return true;
    }

    /**
     * Makes the invited member a collaborator of the list, by their own answer. Accepting again changes nothing.
     *
     * @throws ListNotFound when the member is not invited, or the owner withdrew the invitation or deleted the list
     */
    public function acceptInvitation(string $member, string $list): CuratedList
    {
        $member = Identifier::member($member);
        $list = Identifier::list($list);
        $accepted = $this->store->acceptInvitation($list, $member, $this->clock->now());
        $found = $this->store->find($list);

        if (!$found instanceof CuratedList || !$found->isCurator($member)) {
            throw ListNotFound::for($list);
        }

        if ($accepted) {
            $this->events?->dispatch(new CollaboratorAdded($found->owner, $found->id, $member));
        }

        return $found;
    }

    /**
     * Refuses an invitation, and says whether there was one. The owner may invite the member again.
     */
    public function declineInvitation(string $member, string $list): bool
    {
        $member = Identifier::member($member);
        $found = $this->store->find(Identifier::list($list));

        if (!$found instanceof CuratedList || !$this->store->removeInvitation($found->id, $member)) {
            return false;
        }

        $this->events?->dispatch(new InvitationRemoved($found->owner, $found->id, $member, $member));

        return true;
    }

    /**
     * Takes a collaborator off a list, or withdraws an invitation, and says whether there was one or the other: the owner
     * takes off anyone, a collaborator takes off themselves only. Their entries stay.
     *
     * @throws ListNotFound when the actor is neither the owner nor the collaborator taken off
     */
    public function removeCollaborator(string $actor, string $list, string $member): bool
    {
        $actor = Identifier::member($actor);
        $member = Identifier::member($member);
        $found = $this->store->find(Identifier::list($list));

        if (!$found instanceof CuratedList || ($actor !== $found->owner && ($actor !== $member || !$found->isCurator($actor)))) {
            throw ListNotFound::for($list);
        }

        // The invitation first: a member who accepts meanwhile is then found among the collaborators.
        if ($actor === $found->owner && $this->store->removeInvitation($found->id, $member)) {
            $this->events?->dispatch(new InvitationRemoved($found->owner, $found->id, $member, $actor));

            return true;
        }

        if (!$this->store->removeCollaborator($found->id, $member, $this->clock->now())) {
            return false;
        }

        $this->events?->dispatch(new CollaboratorRemoved($found->owner, $found->id, $member));

        return true;
    }

    /**
     * Puts an item last on a list, with its note: a curator adds to any list they curate; on an open list, any member
     * the contribution policy accepts.
     *
     * @throws ListNotFound        when the member may not see the list, or it was deleted meanwhile
     * @throws ContributionRefused when the member may see the list but not add to it
     * @throws InvalidCuratedList  when the note is refused, or the item is on the list already
     * @throws ListLimitReached    when the list holds `MAX_ENTRIES` entries already
     */
    public function add(string $member, string $list, ItemRef $item, string $note = ''): Entry
    {
        $member = Identifier::member($member);
        $found = $this->get($member, $list);
        $note = Entry::note($note);

        if (!$found->isCurator($member) && (Access::Open !== $found->definition->access || !$this->policy->mayContribute($member, $found))) {
            throw ContributionRefused::on($found->id);
        }

        $now = $this->clock->now();
        $entry = new Entry(new Ulid()->toBase32(), $found->id, $item, $note, $member, $now, $now);
        $this->store->addEntry($entry, self::MAX_ENTRIES);
        $this->events?->dispatch(new EntryAdded($found->id, $entry->id, $member));

        return $entry;
    }

    /**
     * Replaces the note of an entry: a curator changes any note, a contributor only those of the entries they added.
     *
     * @throws ListNotFound        when the member may not see the list
     * @throws EntryNotFound       when the list has no such entry
     * @throws ContributionRefused when the member neither curates the list nor added the entry
     * @throws InvalidCuratedList  when the note is refused
     */
    public function annotate(string $member, string $list, string $entry, string $note): Entry
    {
        [$member, $current] = $this->editable($member, $list, $entry);
        $updated = $current->withNote($note, $this->clock->now(), $member);
        $this->store->saveEntry($updated);
        $this->events?->dispatch(new EntryUpdated($updated->list, $updated->id, $member));

        return $updated;
    }

    /**
     * Takes an entry off a list: a curator takes off any entry, a contributor only the entries they added.
     *
     * @throws ListNotFound        when the member may not see the list
     * @throws EntryNotFound       when the list has no such entry
     * @throws ContributionRefused when the member neither curates the list nor added the entry
     */
    public function remove(string $member, string $list, string $entry): void
    {
        [$member, $current] = $this->editable($member, $list, $entry);
        $this->store->removeEntry($current->list, $current->id);
        $this->events?->dispatch(new EntryRemoved($current->list, $current->id, $member));
    }

    /**
     * Moves an entry to a place among the list's entries, counted from 1: its rank on a ranked list. Curators only.
     *
     * @throws ListNotFound        when the member may not see the list
     * @throws ContributionRefused when the member does not curate the list
     * @throws EntryNotFound       when the list has no such entry
     * @throws InvalidCuratedList  when the place is not between 1 and the number of entries
     */
    public function move(string $member, string $list, string $entry, int $place): void
    {
        $member = Identifier::member($member);
        $found = $this->get($member, $list);

        if (!$found->isCurator($member)) {
            throw ContributionRefused::on($found->id);
        }

        $entry = Identifier::entry($entry);
        $order = array_map(static fn (Entry $each): string => $each->id, $this->store->entriesOf($found->id));
        $from = array_search($entry, $order, true);

        if (false === $from) {
            throw EntryNotFound::for($entry);
        }

        if ($place < 1 || $place > \count($order)) {
            throw InvalidCuratedList::because(\sprintf('The place of an entry is between 1 and %d.', \count($order)));
        }

        array_splice($order, $from, 1);
        array_splice($order, $place - 1, 0, [$entry]);
        $this->store->reorder($found->id, $order);
        $this->events?->dispatch(new EntryUpdated($found->id, $entry, $member));
    }

    /**
     * The entries of a list the viewer may see, in their order.
     *
     * @return list<Entry>
     *
     * @throws ListNotFound when there is no such list, or it is a private list the viewer does not curate
     */
    public function entries(?string $viewer, string $list): array
    {
        return $this->store->entriesOf($this->get($viewer, $list)->id);
    }

    /**
     * The entry of an item on a list the viewer may see, or null: whether "add to this list" shows, beside an item.
     *
     * @throws ListNotFound when there is no such list, or it is a private list the viewer does not curate
     */
    public function entryOf(?string $viewer, string $list, ItemRef $item): ?Entry
    {
        return $this->store->findEntryOfItem($this->get($viewer, $list)->id, $item);
    }

    /**
     * The lists the member owns with their entries, and the entries they added to other lists, for the export of their
     * data. The note of such an entry is left out when another member wrote it, or when its author is not known.
     *
     * @return array{lists: list<array<string, mixed>>, contributions: list<array<string, mixed>>}
     */
    public function exportOf(string $member): array
    {
        $member = Identifier::member($member);
        $lists = [];
        $owned = [];

        foreach ($this->store->listsOf($member) as $list) {
            $lists[] = $list->toArray() + ['entries' => array_map(static fn (Entry $entry): array => $entry->toArray(), $this->store->entriesOf($list->id))];
            $owned[$list->id] = $list;
        }

        $contributions = [];

        foreach ($this->store->entriesAddedBy($member) as $entry) {
            if (!isset($owned[$entry->list])) {
                $contribution = ['list' => $entry->list] + $entry->toArray();

                if ('' !== $entry->note && $entry->noteBy !== $member) {
                    unset($contribution['note']);
                }

                $contributions[] = $contribution;
            }
        }

        return ['lists' => $lists, 'contributions' => $contributions];
    }

    /**
     * Erases a member: the lists they own, with their entries, their place among collaborators and the invitations made to them, every entry they
     * added, and the notes they wrote on the entries of others. Nothing is dispatched.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forget(Identifier::member($member));
    }

    /**
     * Takes a content off every list, when the application deletes it. Nothing is dispatched.
     */
    public function forgetItem(ItemRef $item): void
    {
        $this->store->forgetItem($item);
    }

    private function viewer(?string $viewer): ?string
    {
        return null === $viewer ? null : Identifier::member($viewer);
    }

    private function owned(string $owner, string $list): CuratedList
    {
        $owner = Identifier::member($owner);
        $found = $this->store->find(Identifier::list($list));

        return $found instanceof CuratedList && $found->owner === $owner ? $found : throw ListNotFound::for($list);
    }

    /**
     * The member, checked, and the entry they may change.
     *
     * @return array{string, Entry}
     */
    private function editable(string $member, string $list, string $entry): array
    {
        $member = Identifier::member($member);
        $found = $this->get($member, $list);
        $current = $this->store->findEntry($found->id, Identifier::entry($entry)) ?? throw EntryNotFound::for($entry);

        if (!$found->isCurator($member) && $current->addedBy !== $member) {
            throw ContributionRefused::on($found->id);
        }

        return [$member, $current];
    }
}
