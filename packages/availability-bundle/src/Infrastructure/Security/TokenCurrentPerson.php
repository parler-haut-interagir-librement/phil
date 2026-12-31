<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Security;

use Override;
use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The person signed in through Symfony Security, by the identifier of their user.
 */
final readonly class TokenCurrentPerson implements CurrentPerson
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        $identifier = $this->tokens->getToken()?->getUserIdentifier();

        return null === $identifier || '' === $identifier ? null : $identifier;
    }
}
