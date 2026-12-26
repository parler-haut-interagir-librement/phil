<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Tests\Fixtures;

use Override;
use Phil\AccessBundle\Application\Contract\CurrentMember;
use Phil\AccessBundle\Application\Contract\UserMember;
use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The member a test signs in, or nobody.
 */
final class FixedMember implements CurrentMember, UserMember
{
    public ?MemberId $member = null;

    #[Override]
    public function current(): ?MemberId
    {
        return $this->member;
    }

    #[Override]
    public function of(UserInterface $user): MemberId
    {
        return MemberId::of($user->getUserIdentifier());
    }

    public function signIn(?string $member): void
    {
        $this->member = null === $member ? null : MemberId::of($member);
    }
}
