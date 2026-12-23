<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Identifier;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * What the public reads of a roadmap: its three columns, each the most supported first, the items shipped and dropped,
 * the latest first, and one item. Everyone reads it; the service holds no state between calls.
 */
final readonly class RoadmapPages
{
    public function __construct(
        private RoadmapDesk $desk,
    ) {
    }

    /**
     * The three columns of a board, "now", "next" and "later", each of up to $limit items.
     *
     * @return array{now: list<RoadmapItem>, next: list<RoadmapItem>, later: list<RoadmapItem>}
     */
    public function columns(string $board, int $limit = 50): array
    {
        return [
            'now' => $this->column($board, Horizon::Now, $limit),
            'next' => $this->column($board, Horizon::Next, $limit),
            'later' => $this->column($board, Horizon::Later, $limit),
        ];
    }

    /**
     * The open items of one column, the most supported first, then the oldest.
     *
     * @return list<RoadmapItem>
     */
    public function column(string $board, Horizon $horizon, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->desk->repository->column(Identifier::board($board), $horizon, $limit, $offset);
    }

    /**
     * The items shipped, the latest first: the changelog of the roadmap.
     *
     * @return list<RoadmapItem>
     */
    public function shipped(string $board, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->desk->repository->closed(Identifier::board($board), ItemState::Shipped, $limit, $offset);
    }

    /**
     * The items dropped, the latest first, each with its reason.
     *
     * @return list<RoadmapItem>
     */
    public function dropped(string $board, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->desk->repository->closed(Identifier::board($board), ItemState::Dropped, $limit, $offset);
    }

    /**
     * @throws RoadmapItemNotFound
     */
    public function get(string $itemId): RoadmapItem
    {
        return $this->desk->item($itemId);
    }

    /**
     * Whether the member edits the roadmap of the board, to show the controls of an editor.
     */
    public function edits(string $member, string $board): bool
    {
        return $this->desk->edits(Identifier::member($member), Identifier::board($board));
    }
}
