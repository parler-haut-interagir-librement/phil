<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Security;

use Override;
use Phil\CarpoolBundle\Application\Contract\MemberIdentity;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The person signed in to the application, by the identifier of their user.
 */
final readonly class SignedInMember implements MemberIdentity
{
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        return $this->tokens?->getToken()?->getUser()?->getUserIdentifier();
    }
}
