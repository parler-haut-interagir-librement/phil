<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Infrastructure\Memory;

use Override;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * The roadmap in memory, for tests and for a site without a database: the same contract as the Doctrine store.
 */
final class InMemoryRoadmapRepository implements RoadmapRepositoryInterface
{
    /** @var array<string, RoadmapItem> */
    private array $items = [];

    /** @var array<string, IdeaLink> by idea */
    private array $links = [];

    #[Override]
    public function find(string $id): ?RoadmapItem
    {
        return $this->items[$id] ?? null;
    }

    #[Override]
    public function save(RoadmapItem $item): void
    {
        $this->items[$item->id()] = $item;
    }

    #[Override]
    public function remove(RoadmapItem $item): void
    {
        unset($this->items[$item->id()]);
        $this->links = array_filter($this->links, static fn (IdeaLink $link): bool => $link->itemId() !== $item->id());
    }

    #[Override]
    public function column(string $board, Horizon $horizon, int $limit, int $offset): array
    {
        $items = array_filter($this->items, static fn (RoadmapItem $item): bool => $item->board() === $board && $item->isOpen() && $item->horizon() === $horizon);
        usort($items, static fn (RoadmapItem $a, RoadmapItem $b): int => [$b->supports(), $a->createdAt(), $a->id()] <=> [$a->supports(), $b->createdAt(), $b->id()]);

        return \array_slice($items, $offset, $limit);
    }

    #[Override]
    public function closed(string $board, ItemState $state, int $limit, int $offset): array
    {
        $items = array_filter($this->items, static fn (RoadmapItem $item): bool => $item->board() === $board && $item->state() === $state);
        usort($items, static fn (RoadmapItem $a, RoadmapItem $b): int => [$b->closedAt(), $a->id()] <=> [$a->closedAt(), $b->id()]);

        return \array_slice($items, $offset, $limit);
    }

    #[Override]
    public function link(IdeaLink $link): bool
    {
        if (isset($this->links[$link->ideaId()])) {
            return false;
        }

        $this->links[$link->ideaId()] = $link;

        return true;
    }

    #[Override]
    public function unlink(string $itemId, string $ideaId): bool
    {
        if (($this->links[$ideaId] ?? null)?->itemId() !== $itemId) {
            return false;
        }

        unset($this->links[$ideaId]);

        return true;
    }

    #[Override]
    public function linkOf(string $ideaId): ?IdeaLink
    {
        return $this->links[$ideaId] ?? null;
    }

    #[Override]
    public function linksOf(string $itemId, int $limit): array
    {
        $links = array_filter($this->links, static fn (IdeaLink $link): bool => $link->itemId() === $itemId);
        usort($links, static fn (IdeaLink $a, IdeaLink $b): int => [$a->linkedAt(), $a->ideaId()] <=> [$b->linkedAt(), $b->ideaId()]);

        return \array_slice($links, 0, $limit);
    }

    #[Override]
    public function countLinks(string $itemId): int
    {
        return \count(array_filter($this->links, static fn (IdeaLink $link): bool => $link->itemId() === $itemId));
    }

    #[Override]
    public function linksAmong(array $ideaIds): array
    {
        return array_intersect_key($this->links, array_flip($ideaIds));
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ($this->items as $item) {
            $changed += $item->forget($member, $replacement);
        }

        foreach ($this->links as $link) {
            $changed += $link->forget($member, $replacement);
        }

        return $changed;
    }
}
