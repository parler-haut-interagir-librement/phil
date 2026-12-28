<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Security;

use Override;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The account of the Symfony user signed in, by its user identifier.
 *
 * Symfony makes private a page that read the tracked storage while a session is open. The other one is asked first, so
 * that the page of a visitor nobody signed in stays public, and that of an account does not.
 */
final readonly class TokenCurrentAccount implements CurrentAccount
{
    public function __construct(
        private TokenStorageInterface $untracked,
        private TokenStorageInterface $tracked,
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->untracked->getToken()?->getUser() instanceof UserInterface ? $this->tracked->getToken()?->getUserIdentifier() : null;
    }
}
