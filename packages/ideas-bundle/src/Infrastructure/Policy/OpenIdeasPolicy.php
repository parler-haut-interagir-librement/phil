<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Infrastructure\Policy;

use Override;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaAction;

/**
 * Every member submits and supports ideas on every board. The moderators are the members listed for every board, and
 * those listed for a board.
 */
final readonly class OpenIdeasPolicy implements IdeasPolicyInterface
{
    /**
     * @param list<string>                $moderators      the members who moderate every board
     * @param array<string, list<string>> $boardModerators the members who moderate a board, by key
     */
    public function __construct(
        private array $moderators = [],
        private array $boardModerators = [],
    ) {
    }

    #[Override]
    public function refusal(IdeaAction $action, string $member, string $board): ?string
    {
        return null;
    }

    #[Override]
    public function moderates(string $member, string $board): bool
    {
        return \in_array($member, $this->moderators, true) || \in_array($member, $this->boardModerators[$board] ?? [], true);
    }
}
