<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * Gives the linked ideas the status their item says, through the statuses of phil/ideas-bundle, when
 * `phil_roadmap.sync_idea_statuses` is on: an item in the column "now" puts its ideas in progress, one in "next" or
 * "later" plans them, a shipped item makes them done. A dropped item leaves them as they are, and only the ideas still
 * considered change: a done, declined or merged idea is never brought back. The member must moderate the ideas of the
 * board, which is checked before anything is written. The service holds no state between calls.
 */
final readonly class IdeaStatusSync
{
    public function __construct(
        private Statuses $statuses,
        private IdeasPolicyInterface $policy,
    ) {
    }

    /**
     * @throws ActionNotAllowed when the member does not moderate the ideas of the board
     */
    public function allow(string $member, string $board): void
    {
        if (!$this->policy->moderates($member, $board)) {
            throw ActionNotAllowed::because('The member does not moderate the ideas of the board, whose statuses follow the roadmap.');
        }
    }

    /**
     * The status the ideas of the item take, or null when they keep theirs.
     */
    public static function target(RoadmapItem $item): ?IdeaStatus
    {
        return match ($item->state()) {
            ItemState::Open => Horizon::Now === $item->horizon() ? IdeaStatus::InProgress : IdeaStatus::Planned,
            ItemState::Shipped => IdeaStatus::Done,
            ItemState::Dropped => null,
        };
    }

    /**
     * Gives the ideas the status of the item.
     *
     * @param list<Idea> $ideas
     */
    public function apply(string $member, RoadmapItem $item, array $ideas): void
    {
        $target = self::target($item);

        foreach ($ideas as $idea) {
            if ($target instanceof IdeaStatus && $idea->status()->isConsidered() && $target !== $idea->status()) {
                $this->statuses->change($member, $idea->id(), $target);
            }
        }
    }
}
