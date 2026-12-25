<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\Sites;

use Override;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\RememberMe\AbstractRememberMeHandler;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

/**
 * A handler of the application, whose value holds the delimiter of the cookie, and which never renews it.
 */
final class PlainRememberMeHandler extends AbstractRememberMeHandler
{
    private const string VALUE = 'desk:1';

    #[Override]
    public function createRememberMeCookie(UserInterface $user): void
    {
        $this->createCookie(new RememberMeDetails($user->getUserIdentifier(), 2_000_000_000, self::VALUE));
    }

    #[Override]
    protected function processRememberMe(RememberMeDetails $rememberMeDetails, UserInterface $user): void
    {
        if (self::VALUE !== $rememberMeDetails->getValue()) {
            throw new AuthenticationException('Not the value of this handler.');
        }
    }
}
