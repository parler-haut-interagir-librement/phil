<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\App\Membership;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;

/**
 * Registered without any tag: the attribute puts it on the command bus.
 */
#[AsCommandHandler]
final readonly class RegisterMemberHandler
{
    public function __construct(
        private MemberRegistry $members,
    ) {
    }

    public function __invoke(RegisterMember $command): void
    {
        $this->members->add(MemberId::fromString($command->memberId), $command->email);
    }
}
