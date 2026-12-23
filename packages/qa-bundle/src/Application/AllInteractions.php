<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Override;
use Phil\QaBundle\Application\Contract\InteractionsInterface;

/**
 * The interactions of an application that keeps no blocks: everything goes through.
 */
final readonly class AllInteractions implements InteractionsInterface
{
    #[Override]
    public function mayAnswer(string $member, string $author): bool
    {
        return true;
    }

    #[Override]
    public function mayVote(string $member, string $author): bool
    {
        return true;
    }
}
