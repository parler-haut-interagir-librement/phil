<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Application\Exception;

use Override;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Someone acts for the user, which the application does not accept, or the provider does not say who.
 */
final class DelegatedSignInRefusedException extends AuthenticationException
{
    #[Override]
    public function getMessageKey(): string
    {
        return 'Signing in on behalf of someone else is not accepted.';
    }
}
