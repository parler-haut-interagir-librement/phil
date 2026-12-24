<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Functional\App;

use Override;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The user provider of another way in, which knows every account, suspended or not.
 *
 * @implements UserProviderInterface<InMemoryUser>
 */
final class AnotherUserProvider implements UserProviderInterface
{
    #[Override]
    public function loadUserByIdentifier(string $identifier): InMemoryUser
    {
        return new InMemoryUser($identifier, null, ['ROLE_USER']);
    }

    #[Override]
    public function refreshUser(UserInterface $user): InMemoryUser
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    #[Override]
    public function supportsClass(string $class): bool
    {
        return InMemoryUser::class === $class;
    }
}
