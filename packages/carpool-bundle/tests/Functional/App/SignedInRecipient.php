<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Functional\App;

use Override;
use Phil\NotificationsBundle\Application\Contract\CurrentRecipient;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The member signed in, whose user identifier is no email address here.
 */
final readonly class SignedInRecipient implements CurrentRecipient
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function id(): ?string
    {
        return $this->tokens->getToken()?->getUserIdentifier();
    }
}
