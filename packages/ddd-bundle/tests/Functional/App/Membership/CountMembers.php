<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\App\Membership;

use Phil\Ddd\Bus\Query;

/**
 * @implements Query<int>
 */
final readonly class CountMembers implements Query
{
}
