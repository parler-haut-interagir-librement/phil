<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Override;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;

/**
 * The members whose name starts with "new" are new accounts.
 */
final readonly class Newcomers implements NewcomersInterface
{
    #[Override]
    public function isNewcomer(string $member): bool
    {
        return str_starts_with($member, 'new');
    }
}
