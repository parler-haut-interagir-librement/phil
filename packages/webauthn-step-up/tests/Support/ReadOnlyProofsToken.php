<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use LogicException;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A token that reads its authentication proofs but cannot keep new ones: half of what Symfony 9 requires.
 */
final class ReadOnlyProofsToken implements TokenInterface
{
    #[Override]
    public function __toString(): string
    {
        return 'ReadOnlyProofsToken';
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        return 'ada';
    }

    #[Override]
    public function getRoleNames(): array
    {
        return [];
    }

    #[Override]
    public function getUser(): ?UserInterface
    {
        return null;
    }

    #[Override]
    public function setUser(UserInterface $user): void
    {
        throw new LogicException('Not kept.');
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getAttributes(): array
    {
        return [];
    }

    /**
     * @param array<mixed> $attributes
     */
    #[Override]
    public function setAttributes(array $attributes): void
    {
        throw new LogicException('Not kept.');
    }

    #[Override]
    public function hasAttribute(string $name): bool
    {
        return false;
    }

    #[Override]
    public function getAttribute(string $name): mixed
    {
        throw new LogicException('No attribute.');
    }

    #[Override]
    public function setAttribute(string $name, mixed $value): void
    {
        throw new LogicException('Not kept.');
    }

    /**
     * @return array<string, int>
     */
    public function getAuthenticationProofs(): array
    {
        return [];
    }

    #[Override]
    public function __serialize(): array
    {
        return [];
    }

    /**
     * @param array<mixed> $data
     */
    #[Override]
    public function __unserialize(array $data): void
    {
    }
}
