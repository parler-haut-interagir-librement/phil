<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Security\Exception;

use Symfony\Component\Security\Core\Exception\BadCredentialsException;

/**
 * The refusal of a disabled account, by any method: to the page, the one of a wrong password — its message key is
 * `Invalid credentials.` —, so that it does not tell that the address has an account; to `PasswordSignInListener`,
 * a refusal that does not count towards the lock.
 */
final class DisabledAccountException extends BadCredentialsException
{
}
