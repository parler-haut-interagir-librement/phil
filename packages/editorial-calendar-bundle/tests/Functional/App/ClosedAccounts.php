<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Functional\App;

use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The checker of a firewall: the account of Eve is disabled.
 */
final class ClosedAccounts implements UserCheckerInterface
{
    #[Override]
    public function checkPreAuth(UserInterface $user): void
    {
        if ('eve' === $user->getUserIdentifier()) {
            throw new DisabledException();
        }
    }

    #[Override]
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
