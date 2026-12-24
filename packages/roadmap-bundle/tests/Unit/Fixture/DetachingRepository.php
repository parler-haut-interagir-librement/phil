<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Fixture;

use Override;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * A store that keeps and hands out copies, as a database would: a change that is never saved is lost.
 */
final readonly class DetachingRepository implements RoadmapRepositoryInterface
{
    public function __construct(
        private RoadmapRepositoryInterface $inner,
    ) {
    }

    #[Override]
    public function find(string $id): ?RoadmapItem
    {
        $item = $this->inner->find($id);

        return $item instanceof RoadmapItem ? clone $item : null;
    }

    #[Override]
    public function save(RoadmapItem $item): void
    {
        $this->inner->save(clone $item);
    }

    #[Override]
    public function remove(RoadmapItem $item): void
    {
        $this->inner->remove($item);
    }

    #[Override]
    public function column(string $board, Horizon $horizon, int $limit, int $offset): array
    {
        return array_map(static fn (RoadmapItem $item): RoadmapItem => clone $item, $this->inner->column($board, $horizon, $limit, $offset));
    }

    #[Override]
    public function closed(string $board, ItemState $state, int $limit, int $offset): array
    {
        return array_map(static fn (RoadmapItem $item): RoadmapItem => clone $item, $this->inner->closed($board, $state, $limit, $offset));
    }

    #[Override]
    public function link(IdeaLink $link): bool
    {
        return $this->inner->link(clone $link);
    }

    #[Override]
    public function unlink(string $itemId, string $ideaId): bool
    {
        return $this->inner->unlink($itemId, $ideaId);
    }

    #[Override]
    public function linkOf(string $ideaId): ?IdeaLink
    {
        $link = $this->inner->linkOf($ideaId);

        return $link instanceof IdeaLink ? clone $link : null;
    }

    #[Override]
    public function linksOf(string $itemId, int $limit): array
    {
        return array_map(static fn (IdeaLink $link): IdeaLink => clone $link, $this->inner->linksOf($itemId, $limit));
    }

    #[Override]
    public function countLinks(string $itemId): int
    {
        return $this->inner->countLinks($itemId);
    }

    #[Override]
    public function linksAmong(array $ideaIds): array
    {
        return array_map(static fn (IdeaLink $link): IdeaLink => clone $link, $this->inner->linksAmong($ideaIds));
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        return $this->inner->reassign($member, $replacement);
    }
}
