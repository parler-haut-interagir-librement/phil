<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Security;

use Override;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The account of the Symfony user signed in, by its user identifier.
 */
final readonly class TokenCurrentAccount implements CurrentAccount
{
    public function __construct(
        private TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->tokens->getToken()?->getUser()?->getUserIdentifier();
    }
}
