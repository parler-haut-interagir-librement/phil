<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Application\Exception;

use Override;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * The session reached the end the identity provider gave it, `SessionNotOnOrAfter`.
 */
final class SamlSessionExpired extends AuthenticationException
{
    #[Override]
    public function getMessageKey(): string
    {
        return 'The session of the identity provider is over.';
    }
}
