<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Infrastructure\Security;

use Override;
use Phil\ApiKeysBundle\Application\Contract\CurrentMember;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The user identifier of the security token, for a site whose user identifiers are stable. A site that signs its
 * members in by e-mail address or by a name they can change names its own `CurrentMember` in
 * `phil_api_keys.current_member`.
 */
final readonly class TokenCurrentMember implements CurrentMember
{
    public function __construct(
        private ?TokenStorageInterface $tokens,
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        $user = $this->tokens?->getToken()?->getUser();

        return $user instanceof UserInterface ? $user->getUserIdentifier() : null;
    }
}
