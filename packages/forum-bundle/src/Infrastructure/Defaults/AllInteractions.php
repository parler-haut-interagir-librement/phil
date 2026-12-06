<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Defaults;

use Override;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;

/**
 * Every member may reply to every other.
 */
final readonly class AllInteractions implements InteractionsInterface
{
    #[Override]
    public function mayReply(string $actor, string $recipient): bool
    {
        return true;
    }
}
