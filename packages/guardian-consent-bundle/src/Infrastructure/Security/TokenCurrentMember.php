<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Security;

use Override;
use Phil\GuardianConsent\Exception\InvalidIdentifier;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Application\Contract\CurrentMember;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The default: the member signed in is the identifier of their Symfony user. A user who signs in by email address is
 * nobody here, since the library refuses an address as a member: such an application gives its own `CurrentMember`.
 * Without Symfony Security, nobody is signed in.
 */
final readonly class TokenCurrentMember implements CurrentMember
{
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    #[Override]
    public function current(): ?MemberId
    {
        $identifier = $this->tokens?->getToken()?->getUserIdentifier();

        if (null === $identifier) {
            return null;
        }

        try {
            return new MemberId($identifier);
        } catch (InvalidIdentifier) {
            return null;
        }
    }
}
