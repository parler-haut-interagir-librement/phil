<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Infrastructure\Security;

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * Whether someone acts as the member, with the `switch_user` of the firewall: an acceptance binds the person who gives
 * it, so nobody gives it in the place of another.
 */
final readonly class Impersonation
{
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->tokens?->getToken() instanceof SwitchUserToken;
    }
}
