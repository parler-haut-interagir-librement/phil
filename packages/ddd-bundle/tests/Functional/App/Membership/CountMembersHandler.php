<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\App\Membership;

use Phil\DddBundle\Application\Attribute\AsQueryHandler;

/**
 * Registered without any tag: the attribute puts it on the query bus.
 */
#[AsQueryHandler]
final readonly class CountMembersHandler
{
    public function __construct(
        private MemberRegistry $members,
    ) {
    }

    public function __invoke(CountMembers $query): int
    {
        return $this->members->count();
    }
}
