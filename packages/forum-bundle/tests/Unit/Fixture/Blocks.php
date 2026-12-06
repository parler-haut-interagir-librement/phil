<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Override;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;

/**
 * "grumpy" takes replies from nobody.
 */
final readonly class Blocks implements InteractionsInterface
{
    #[Override]
    public function mayReply(string $actor, string $recipient): bool
    {
        return 'grumpy' !== $recipient;
    }
}
