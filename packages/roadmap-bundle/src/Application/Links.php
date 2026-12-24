<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\RoadmapBundle\Domain\Event\IdeaLinked;
use Phil\RoadmapBundle\Domain\Event\IdeaUnlinked;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Identifier;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The ideas of phil/ideas-bundle behind each item: an editor links an idea of the same board to an open item, at most
 * 50 per item, each idea to one item; the item counts the supports of its ideas, so that the votes stay those of the
 * idea box. The count is read again from the ideas after each link, and when the ideas tell of a support, a merge or a
 * deletion. The service holds no state between calls.
 */
final readonly class Links
{
    public function __construct(
        private RoadmapDesk $desk,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Links an idea to an open item of the same board, and returns the item with its new count. Linking it again to
     * the same item changes nothing. An editor.
     *
     * @throws ActionNotAllowed when the member does not edit the board, the item is closed or full, the idea does not
     *                          exist, was merged, belongs to another board or to another item
     */
    public function link(string $member, string $itemId, string $ideaId): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'links an idea');
        $idea = $this->linkable($item, Identifier::id($ideaId, 'idea'));
        $this->desk->allowSync($member, $item);
        $current = $this->desk->repository->linkOf($idea->id());

        if ($current instanceof IdeaLink) {
            if ($current->itemId() === $item->id()) {
                return $item;
            }

            throw ActionNotAllowed::because('The idea is already linked to another item; unlink it first.');
        }

        if (!$this->desk->repository->link(new IdeaLink($idea->id(), $item->id(), $member, $this->clock->now()))) {
            throw ActionNotAllowed::because('The idea was linked to an item meanwhile.');
        }

        // The bound is counted once the link is in, so that two links added at once cannot pass it together: the one
        // that finds it passed takes itself back.
        if ($this->desk->repository->countLinks($item->id()) > RoadmapDesk::MAX_LINKS) {
            $this->desk->repository->unlink($item->id(), $idea->id());

            throw ActionNotAllowed::because(\sprintf('An item links %d ideas at most.', RoadmapDesk::MAX_LINKS));
        }

        $this->desk->recount($item);
        $this->desk->syncIdeas($member, $item, [$idea]);
        $this->events?->dispatch(new IdeaLinked($item->id(), $idea->id()));

        return $item;
    }

    /**
     * Unlinks an idea from an item, open or closed, and returns the item with its new count; the idea keeps its status.
     * Unlinking an idea the item does not hold changes nothing. An editor.
     *
     * @throws ActionNotAllowed|RoadmapItemNotFound
     */
    public function unlink(string $member, string $itemId, string $ideaId): RoadmapItem
    {
        $member = Identifier::member($member);
        $item = $this->desk->item($itemId);
        $this->desk->editor($member, $item->board(), 'unlinks an idea');

        if ($this->desk->repository->unlink($item->id(), Identifier::id($ideaId, 'idea'))) {
            $this->desk->recount($item);
            $this->events?->dispatch(new IdeaUnlinked($item->id(), $ideaId));
        }

        return $item;
    }

    /**
     * The ideas linked to an item, in the order they were linked.
     *
     * @return list<Idea>
     *
     * @throws RoadmapItemNotFound
     */
    public function ideasOf(string $itemId): array
    {
        return $this->desk->ideasOf($this->desk->item($itemId));
    }

    /**
     * The item an idea is linked to, or null.
     */
    public function itemOf(string $ideaId): ?RoadmapItem
    {
        $link = $this->desk->repository->linkOf(Identifier::id($ideaId, 'idea'));

        return $link instanceof IdeaLink ? $this->desk->repository->find($link->itemId()) : null;
    }

    /**
     * The items of the ideas given, by idea, for a list of ideas that shows where each stands on the roadmap; 200
     * ideas at most.
     *
     * @param list<string> $ideaIds
     *
     * @return array<string, RoadmapItem>
     */
    public function itemsOf(array $ideaIds): array
    {
        if (\count($ideaIds) > Identifier::MAX_PAGE) {
            throw ActionNotAllowed::because(\sprintf('The items of %d ideas at most are read at once.', Identifier::MAX_PAGE));
        }

        $items = [];

        foreach ($this->desk->repository->linksAmong(array_map(static fn (string $id): string => Identifier::id($id, 'idea'), $ideaIds)) as $ideaId => $link) {
            $item = $this->desk->repository->find($link->itemId());

            if ($item instanceof RoadmapItem) {
                $items[$ideaId] = $item;
            }
        }

        return $items;
    }

    /**
     * Reads again the count of an item from its ideas, and returns the item.
     *
     * @throws RoadmapItemNotFound
     */
    public function recount(string $itemId): RoadmapItem
    {
        $item = $this->desk->item($itemId);
        $this->desk->recount($item);

        return $item;
    }

    /**
     * The supports of an idea changed: the item it is linked to counts again.
     */
    public function supportsChanged(string $ideaId): void
    {
        $item = $this->itemOf($ideaId);

        if ($item instanceof RoadmapItem) {
            $this->desk->recount($item);
        }
    }

    /**
     * An idea was merged into another, which received its supports: the item of the duplicate takes the idea it was
     * merged into, unless that idea already belongs to an item, and both items count again.
     */
    public function merged(string $duplicateId, string $intoId): void
    {
        $link = $this->desk->repository->linkOf(Identifier::id($duplicateId, 'idea'));

        if ($link instanceof IdeaLink && $this->desk->repository->unlink($link->itemId(), $duplicateId)) {
            $this->events?->dispatch(new IdeaUnlinked($link->itemId(), $duplicateId));

            if ($this->desk->repository->link(new IdeaLink(Identifier::id($intoId, 'idea'), $link->itemId(), $link->linkedBy(), $this->clock->now()))) {
                $this->events?->dispatch(new IdeaLinked($link->itemId(), $intoId));
            }

            $item = $this->desk->repository->find($link->itemId());

            if ($item instanceof RoadmapItem) {
                $this->desk->recount($item);
            }
        }

        $this->supportsChanged($intoId);
    }

    /**
     * An idea was deleted: its link goes, and its item counts again.
     */
    public function deleted(string $ideaId): void
    {
        $link = $this->desk->repository->linkOf(Identifier::id($ideaId, 'idea'));

        if (!$link instanceof IdeaLink || !$this->desk->repository->unlink($link->itemId(), $ideaId)) {
            return;
        }

        $this->events?->dispatch(new IdeaUnlinked($link->itemId(), $ideaId));
        $item = $this->desk->repository->find($link->itemId());

        if ($item instanceof RoadmapItem) {
            $this->desk->recount($item);
        }
    }

    private function linkable(RoadmapItem $item, string $ideaId): Idea
    {
        if (!$item->isOpen()) {
            throw ActionNotAllowed::because('Ideas are linked to open items only.');
        }

        $idea = $this->desk->ideas->find($ideaId) ?? throw ActionNotAllowed::because(\sprintf('No idea "%s".', $ideaId));

        if (IdeaStatus::Merged === $idea->status()) {
            throw ActionNotAllowed::because('A merged idea is not linked; link the idea it was merged into.');
        }

        if ($idea->board() !== $item->board()) {
            throw ActionNotAllowed::because('An item links the ideas of its own board only.');
        }

        return $idea;
    }
}
