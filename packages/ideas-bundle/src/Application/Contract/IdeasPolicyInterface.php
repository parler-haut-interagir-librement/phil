<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application\Contract;

use Phil\IdeasBundle\Domain\Enum\IdeaAction;

/**
 * Who submits and supports ideas on a board, and who moderates it. The application implements it from its own roles,
 * groups or trust levels, and names the service in `phil_ideas.policy`.
 */
interface IdeasPolicyInterface
{
    /**
     * Null to allow the member the action on the board, or the reason shown when it is refused.
     */
    public function refusal(IdeaAction $action, string $member, string $board): ?string;

    /**
     * Whether the member moderates the board: changes statuses, responds, merges duplicates, revises and deletes any
     * idea, and opens and closes consultations.
     */
    public function moderates(string $member, string $board): bool;
}
