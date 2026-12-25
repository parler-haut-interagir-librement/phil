<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Saml\Exception;

use Phil\SamlSp\Exception\SamlException;
use RuntimeException;

/**
 * A person signed in at the identity provider with an authentication context below the required assurance level.
 */
final class SamlAssuranceNotReached extends RuntimeException implements SamlException
{
    public static function from(string $identityProvider): self
    {
        return new self(\sprintf('The authentication context stated by the identity provider "%s" does not reach the required assurance level.', $identityProvider));
    }
}
