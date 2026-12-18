<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Domain;

use Phil\Ddd\Exception\DomainError;
use Phil\IdentityProviderBundle\Domain\Exception\AuthorizationError;
use Phil\IdentityProviderBundle\Domain\Exception\IdentityProviderException;
use Phil\IdentityProviderBundle\Domain\Exception\MalformedInput;
use Phil\IdentityProviderBundle\Domain\Exception\VerificationFailed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VerificationFailed::class)]
#[CoversClass(AuthorizationError::class)]
#[CoversClass(MalformedInput::class)]
final class DomainErrorsTest extends TestCase
{
    public function testARefusedProofOrRequestIsAnErrorOfTheDomain(): void
    {
        self::assertInstanceOf(DomainError::class, VerificationFailed::because('The signature does not hold.'));
        self::assertInstanceOf(DomainError::class, AuthorizationError::shown('invalid_request', 'No client.'));
        self::assertInstanceOf(IdentityProviderException::class, VerificationFailed::because('The signature does not hold.'));
    }

    public function testUnreadableBytesAreNotAnErrorOfTheDomain(): void
    {
        $malformed = MalformedInput::because('A CBOR item out of bounds.');

        self::assertNotInstanceOf(DomainError::class, $malformed);
        self::assertInstanceOf(IdentityProviderException::class, $malformed);
    }
}
