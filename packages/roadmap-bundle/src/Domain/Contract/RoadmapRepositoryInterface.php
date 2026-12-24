<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Contract;

use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * Where the items and their links to ideas are kept. Each write is done when the method returns.
 */
interface RoadmapRepositoryInterface
{
    public function find(string $id): ?RoadmapItem;

    public function save(RoadmapItem $item): void;

    /**
     * Deletes the item and its links, in one transaction where the store has them.
     */
    public function remove(RoadmapItem $item): void;

    /**
     * The open items of a column, the most supported first, then the oldest, then by identifier.
     *
     * @return list<RoadmapItem>
     */
    public function column(string $board, Horizon $horizon, int $limit, int $offset): array;

    /**
     * The shipped or dropped items of a board, the latest closed first, then by identifier.
     *
     * @return list<RoadmapItem>
     */
    public function closed(string $board, ItemState $state, int $limit, int $offset): array;

    /**
     * Adds the link unless the idea is already linked, to this item or another: true when it was added. Two links of
     * the same idea at once add one.
     */
    public function link(IdeaLink $link): bool;

    /**
     * Deletes the link of the idea to the item: true when there was one.
     */
    public function unlink(string $itemId, string $ideaId): bool;

    /**
     * The link of the idea, to whichever item it belongs.
     */
    public function linkOf(string $ideaId): ?IdeaLink;

    /**
     * The links of an item, the oldest first.
     *
     * @return list<IdeaLink>
     */
    public function linksOf(string $itemId, int $limit): array;

    public function countLinks(string $itemId): int;

    /**
     * The links of the ideas given, by idea, in one query; the ideas linked to no item are left out.
     *
     * @param list<string> $ideaIds
     *
     * @return array<string, IdeaLink>
     */
    public function linksAmong(array $ideaIds): array;

    /**
     * Gives the items and the links of an erased member to a stand-in, and returns how many changed.
     */
    public function reassign(string $member, string $replacement): int;
}
