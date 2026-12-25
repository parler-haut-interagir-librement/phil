<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Override;
use Phil\CarpoolBundle\Application\Contract\EventAccess;
use Phil\CarpoolBundle\Application\Contract\MemberIdentity;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;

/**
 * Who reads, and what they may: the member `organiser` is of the team of every event, and `outsider` takes part in none.
 */
final class Access implements EventAccess, MemberIdentity
{
    public ?string $member = 'ada';

    #[Override]
    public function current(): ?string
    {
        return $this->member;
    }

    #[Override]
    public function takesPart(CarpoolEvent $event, string $member): bool
    {
        return !\in_array($member, ['outsider', 'organiser'], true);
    }

    #[Override]
    public function isTeam(CarpoolEvent $event, string $member): bool
    {
        return 'organiser' === $member;
    }
}
