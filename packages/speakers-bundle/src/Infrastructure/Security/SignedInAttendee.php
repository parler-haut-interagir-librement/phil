<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Security;

use Override;
use Phil\SpeakersBundle\Application\Contract\AttendeeIdentity;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The person signed in to the application, by the identifier of their user.
 */
final readonly class SignedInAttendee implements AttendeeIdentity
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
