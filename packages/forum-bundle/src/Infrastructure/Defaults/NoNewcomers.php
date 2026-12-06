<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Defaults;

use Override;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;

/**
 * No member is new: the limits of new accounts never apply.
 */
final readonly class NoNewcomers implements NewcomersInterface
{
    #[Override]
    public function isNewcomer(string $member): bool
    {
        return false;
    }
}
