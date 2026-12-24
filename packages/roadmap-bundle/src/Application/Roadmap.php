<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Event\ItemDeleted;
use Phil\RoadmapBundle\Domain\Event\ItemDropped;
use Phil\RoadmapBundle\Domain\Event\ItemMoved;
use Phil\RoadmapBundle\Domain\Event\ItemPlanned;
use Phil\RoadmapBundle\Domain\Event\ItemReopened;
use Phil\RoadmapBundle\Domain\Event\ItemRevised;
use Phil\RoadmapBundle\Domain\Event\ItemShipped;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Identifier;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What editors do with the items of a roadmap: plan them in a column, revise them, move them, ship them in a release,
 * drop them with a reason, reopen and delete them. When the statuses of the linked ideas follow the roadmap, each
 * change gives them theirs, after the member is checked to moderate them. The service holds no state between calls.
 */
final readonly class Roadmap
{
    public function __construct(
        private RoadmapDesk $desk,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Puts an item on the roadmap of a board, in a column, "later" unless another is given. An editor.
     *
     * @throws ActionNotAllowed   when the member does not edit the board
     * @throws InvalidRoadmapItem when a value breaks its rules
     */
    public function plan(string $member, string $board, string $title, ?string $summary = null, Horizon $horizon = Horizon::Later): RoadmapItem
    {
        $member = Identifier::member($member);
        $board = Identifier::board($board);
        $this->desk->editor($member, $board, 'plans an item');
        $item = new RoadmapItem(new Ulid()->toBase32(), $board, $title, $summary, $horizon, $member, $this->clock->now());
        $this->desk->repository->save($item);
        $this->events?->dispatch(new ItemPlanned($item->id(), $board, $horizon->value));

        return $item;
    }

    /**
     * Gives an item another title and summary, open or closed; a null or blank summary removes it. An editor.
     *
     * @throws ActionNotAllowed|RoadmapItemNotFound
     */
    public function revise(string $member, string $itemId, string $title, ?string $summary = null): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'revises an item');
        $item->revise($title, $summary, $this->clock->now());
        $this->desk->repository->save($item);
        $this->events?->dispatch(new ItemRevised($item->id()));

        return $item;
    }

    /**
     * Moves an open item to another column. An editor.
     *
     * @throws ActionNotAllowed when the member does not edit the board, the item is closed or already in that column
     */
    public function move(string $member, string $itemId, Horizon $horizon): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'moves an item');
        $this->desk->allowSync($member, $item);

        $from = $item->horizon();
        $item->moveTo($horizon, $this->clock->now());
        $this->desk->repository->save($item);
        $this->desk->syncIdeas($member, $item, $this->desk->ideasOf($item));
        $this->events?->dispatch(new ItemMoved($item->id(), $from->value, $horizon->value));

        return $item;
    }

    /**
     * Closes an open item as shipped in a release, with the address of its notes when there is one; the ideas linked
     * to it are named in the event, so that their supporters are told. An editor.
     *
     * @throws ActionNotAllowed   when the member does not edit the board, or the item is closed
     * @throws InvalidRoadmapItem when the release or its address breaks its rules
     */
    public function ship(string $member, string $itemId, string $release, ?string $releaseUrl = null): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'ships an item');
        $this->desk->allowSync($member, $item);

        $item->ship($release, $releaseUrl, $this->clock->now());
        $this->desk->repository->save($item);
        $ideas = $this->desk->ideasOf($item);
        $this->desk->syncIdeas($member, $item, $ideas);
        $this->events?->dispatch(new ItemShipped($item->id(), array_map(static fn (Idea $idea): string => $idea->id(), $ideas)));

        return $item;
    }

    /**
     * Closes an open item as dropped, with its public reason; its ideas keep their statuses. An editor.
     *
     * @throws ActionNotAllowed   when the member does not edit the board, or the item is closed
     * @throws InvalidRoadmapItem when the reason is blank or too long
     */
    public function drop(string $member, string $itemId, string $reason): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'drops an item');
        $item->drop($reason, $this->clock->now());
        $this->desk->repository->save($item);
        $this->events?->dispatch(new ItemDropped($item->id(), array_map(static fn (Idea $idea): string => $idea->id(), $this->desk->ideasOf($item))));

        return $item;
    }

    /**
     * Brings a shipped or dropped item back to a column, the one it left when none is given. An editor.
     *
     * @throws ActionNotAllowed when the member does not edit the board, or the item is open
     */
    public function reopen(string $member, string $itemId, ?Horizon $horizon = null): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'reopens an item');
        $this->desk->allowSync($member, $item);

        $item->reopen($horizon, $this->clock->now());
        $this->desk->repository->save($item);
        $this->desk->syncIdeas($member, $item, $this->desk->ideasOf($item));
        $this->events?->dispatch(new ItemReopened($item->id(), $item->horizon()->value));

        return $item;
    }

    /**
     * Deletes an item and its links; the ideas stay, with their statuses. An editor.
     *
     * @throws ActionNotAllowed|RoadmapItemNotFound
     */
    public function delete(string $member, string $itemId): void
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'deletes an item');
        $this->desk->repository->remove($item);
        $this->events?->dispatch(new ItemDeleted($item->id(), $item->board()));
    }
}
