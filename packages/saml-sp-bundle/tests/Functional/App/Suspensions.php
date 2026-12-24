<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Tests\Functional\App;

use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The user checker of the test application: it refuses everyone while `suspended` is set.
 */
final class Suspensions implements UserCheckerInterface
{
    public bool $suspended = false;

    #[Override]
    public function checkPreAuth(UserInterface $user): void
    {
        if ($this->suspended) {
            throw new DisabledException();
        }
    }

    #[Override]
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
