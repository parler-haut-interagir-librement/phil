<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Security;

use Override;
use Phil\TimezoneDisplayBundle\Application\Contract\CurrentAccountInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The account of the Symfony user signed in, by its user identifier; none without Symfony Security.
 */
final readonly class TokenCurrentAccount implements CurrentAccountInterface
{
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->tokens?->getToken()?->getUser()?->getUserIdentifier();
    }
}
