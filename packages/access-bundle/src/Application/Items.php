<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Application;

use Phil\AccessBundle\Application\Contract\AccessibleItem;
use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\AccessBundle\Domain\Status\Visibility;
use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Phil\AccessBundle\Domain\ValueObject\SharingLevels;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Contract\TupleStore;
use Phil\ResourcePermissions\Model\SubjectType;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\RelationWriter;
use Phil\ResourcePermissions\Subject;

/**
 * The owner, space and visibility of items, written as tuples.
 *
 * A visibility is tuples on the narrowest level: every member and every visitor for `Everyone`, the members of the
 * space for `Members`, its admins for `Admins`, none for `Owner` — the owner holds the widest level, so always sees.
 * A tuple `item#visibility@visibility:<value>` keeps which one it is. Each change replaces what the store holds then,
 * not what was read before, so that two people changing an item at once never add up their choices.
 */
final readonly class Items
{
    public function __construct(
        private RelationWriter $writer,
        private TupleStore $store,
        private SharingLevels $levels,
        private Spaces $spaces,
        private Visibility $default = Visibility::Owner,
    ) {
    }

    /**
     * Gives an item its owner, its space — the site's, unless named — and its visibility, private to its owner unless
     * given.
     */
    public function register(AccessibleItem|ResourceReference $item, MemberId $owner, ?Visibility $visibility = null, ?string $space = null): void
    {
        $item = $this->reference($item);
        $space = $this->spaces->space($space);

        $this->writer->replace($item, ['owner' => null, 'space' => null, ...$this->visibilityCleared()], [
            new RelationTuple($item, 'owner', Subject::of($owner->reference())),
            new RelationTuple($item, 'space', Subject::of($space)),
            ...$this->visibilityTuples($item, $space, $visibility ?? $this->default),
        ]);
    }

    public function changeVisibility(AccessibleItem|ResourceReference $item, Visibility $visibility): void
    {
        $item = $this->reference($item);
        $space = $this->space($item);

        // An item registered in another space meanwhile takes the visibility there, not in the space it left.
        do {
            $written = $space;
            $this->writer->replace($item, $this->visibilityCleared(), $this->visibilityTuples($item, $written, $visibility));
            $space = $this->space($item);
        } while (!$space->equals($written));
    }

    public function visibility(AccessibleItem|ResourceReference $item): ?Visibility
    {
        $marker = $this->store->subjects($this->reference($item), AccessModel::VISIBILITY, 1)[0] ?? null;

        return null === $marker ? null : Visibility::tryFrom($marker->subject->reference->id);
    }

    public function owner(AccessibleItem|ResourceReference $item): ?MemberId
    {
        $owner = $this->store->subjects($this->reference($item), 'owner', 1)[0] ?? null;

        return null === $owner ? null : MemberId::of($owner->subject->reference->id);
    }

    public function transfer(AccessibleItem|ResourceReference $item, MemberId $owner): void
    {
        $item = $this->reference($item);

        $this->writer->replace($item, ['owner' => null], [new RelationTuple($item, 'owner', Subject::of($owner->reference()))]);
    }

    /**
     * Deletes every tuple of a deleted item: its owner, space, visibility and shares.
     */
    public function forget(AccessibleItem|ResourceReference $item): int
    {
        return $this->writer->forget($this->reference($item));
    }

    private function reference(AccessibleItem|ResourceReference $item): ResourceReference
    {
        return $item instanceof AccessibleItem ? $item->accessReference() : $item;
    }

    private function space(ResourceReference $item): ResourceReference
    {
        $tuple = $this->store->subjects($item, 'space', 1)[0] ?? throw InvalidAccess::because(\sprintf('%s has no space: register it first.', $item->toString()));

        return $tuple->subject->reference;
    }

    /**
     * What a visibility may have written, in any space: its marker, and the tuples of the narrowest level given to
     * everyone or to a space. The shares, given to a member or to an access group, stay.
     *
     * @return array<string, list<SubjectType>|null>
     */
    private function visibilityCleared(): array
    {
        return [
            AccessModel::VISIBILITY => null,
            $this->levels->narrowest() => array_map(SubjectType::fromString(...), ['member:*', 'visitor:*', 'space#member', 'space#admin']),
        ];
    }

    /**
     * @return list<RelationTuple>
     */
    private function visibilityTuples(ResourceReference $item, ResourceReference $space, Visibility $visibility): array
    {
        $level = $this->levels->narrowest();
        $tuples = [new RelationTuple($item, AccessModel::VISIBILITY, Subject::of(ResourceReference::of(AccessModel::VISIBILITY, $visibility->value)))];
        $subjects = match ($visibility) {
            Visibility::Everyone => [Subject::every('member'), Subject::every(AccessModel::VISITOR)],
            Visibility::Members => [Subject::set($space, 'member')],
            Visibility::Admins => [Subject::set($space, 'admin')],
            Visibility::Owner => [],
        };

        foreach ($subjects as $subject) {
            $tuples[] = new RelationTuple($item, $level, $subject);
        }

        return $tuples;
    }
}
