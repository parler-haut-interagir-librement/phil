<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Application\Contract;

use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The member a user of Symfony Security is, whoever makes the request: what `isGrantedForUser()` asks about. The service
 * of `phil_access.current_member` implements it next to `CurrentMember`; without it, that method refuses every user.
 */
interface UserMember
{
    public function of(UserInterface $user): ?MemberId;
}
