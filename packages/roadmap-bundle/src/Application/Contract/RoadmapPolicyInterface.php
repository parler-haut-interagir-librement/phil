<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application\Contract;

/**
 * Who edits the roadmap of a board: plans, revises, moves, ships, drops, reopens and deletes its items, and links ideas
 * to them. Everyone reads it. The application implements it from its own roles or groups, and names the service in
 * `phil_roadmap.policy`.
 */
interface RoadmapPolicyInterface
{
    public function edits(string $member, string $board): bool;
}
