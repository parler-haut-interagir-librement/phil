<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Fixture;

use Override;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaAction;

/**
 * "mod" moderates every board, "lead" the board "product" only; "muted" may neither submit nor support, and nobody
 * submits to the board "closed".
 */
final class Policy implements IdeasPolicyInterface
{
    #[Override]
    public function refusal(IdeaAction $action, string $member, string $board): ?string
    {
        if ('muted' === $member) {
            return \sprintf('You may not %s.', $action->value);
        }

        return IdeaAction::Submit === $action && 'closed' === $board ? 'This board takes no ideas.' : null;
    }

    #[Override]
    public function moderates(string $member, string $board): bool
    {
        return 'mod' === $member || ('lead' === $member && 'product' === $board);
    }
}
