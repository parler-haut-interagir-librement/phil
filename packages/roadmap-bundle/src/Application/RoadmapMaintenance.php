<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Identifier;

/**
 * The upkeep of the roadmap: the counts of a board read again from the ideas, after supports changed without their
 * events, and an erased member forgotten. The service holds no state between calls.
 */
final readonly class RoadmapMaintenance
{
    /** The member the items and links of an erased account are given to, unless the configuration names another. */
    public const string STAND_IN = 'deleted-member';

    public function __construct(
        private RoadmapDesk $desk,
        private string $standIn = self::STAND_IN,
    ) {
        Identifier::member($standIn);
    }

    /**
     * Reads again the counts of the open items of a board, up to 200 per column, and returns how many changed.
     */
    public function recount(string $board): int
    {
        $board = Identifier::board($board);
        $changed = 0;

        foreach (Horizon::cases() as $horizon) {
            foreach ($this->desk->repository->column($board, $horizon, Identifier::MAX_PAGE, 0) as $item) {
                $before = $item->supports();
                $this->desk->recount($item);

                if ($before !== $item->supports()) {
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    /**
     * Gives the items created and the links made by an erased member to the stand-in, and returns how many changed.
     */
    public function forget(string $member): int
    {
        return $this->desk->repository->reassign(Identifier::member($member), $this->standIn);
    }
}
