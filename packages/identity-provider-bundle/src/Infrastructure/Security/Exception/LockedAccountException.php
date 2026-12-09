<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Security\Exception;

use Symfony\Component\Security\Core\Exception\BadCredentialsException;

/**
 * The refusal of a locked account's password: to the page, the one of a wrong password — its message key is
 * `Invalid credentials.` —, so that a guesser cannot tell the lock is on; to `PasswordSignInListener`, a refusal that
 * does not count towards the lock.
 */
final class LockedAccountException extends BadCredentialsException
{
}
