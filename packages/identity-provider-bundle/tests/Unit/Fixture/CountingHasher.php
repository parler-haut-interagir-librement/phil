<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\PasswordHasher\Exception\InvalidPasswordException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * A plaintext hasher that keeps the passwords it hashed and the ones it checked, for the tests of the work done to
 * answer an unknown or a known address, or a locked account, in the same time. Past `MAX_PASSWORD_LENGTH` it refuses,
 * as the hashers of Symfony do.
 */
final class CountingHasher implements PasswordHasherInterface
{
    /** @var list<string> */
    public array $hashed = [];

    /** @var list<array{string, string}> the stored hash and the password checked against it */
    public array $verified = [];

    #[Override]
    public function hash(string $plainPassword): string
    {
        if (\strlen($plainPassword) > self::MAX_PASSWORD_LENGTH) {
            throw new InvalidPasswordException();
        }

        $this->hashed[] = $plainPassword;

        return $plainPassword;
    }

    #[Override]
    public function verify(string $hashedPassword, string $plainPassword): bool
    {
        $this->verified[] = [$hashedPassword, $plainPassword];

        return $hashedPassword === $plainPassword;
    }

    #[Override]
    public function needsRehash(string $hashedPassword): bool
    {
        return false;
    }

    /**
     * @param class-string $userClass
     */
    public function factory(string $userClass): PasswordHasherFactory
    {
        return new PasswordHasherFactory([$userClass => ['instance' => $this]]);
    }
}
