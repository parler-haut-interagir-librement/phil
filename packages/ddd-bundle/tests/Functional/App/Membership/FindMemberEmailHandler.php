<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\App\Membership;

use Phil\DddBundle\Application\Attribute\AsQueryHandler;

/**
 * The attribute on the method that answers, rather than on the class.
 */
final readonly class FindMemberEmailHandler
{
    public function __construct(
        private MemberRegistry $members,
    ) {
    }

    /**
     * @throws UnknownMember
     */
    #[AsQueryHandler]
    public function email(FindMemberEmail $query): string
    {
        return $this->members->email(MemberId::fromString($query->memberId));
    }
}
