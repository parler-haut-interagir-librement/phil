<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Unit\Domain;

use Phil\Ddd\Exception\DomainError;
use Phil\IdentityProviderGoogleBundle\Domain\Exception\InvalidSecurityEventToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidSecurityEventToken::class)]
final class DomainErrorsTest extends TestCase
{
    public function testARefusedTokenIsAnErrorOfTheDomain(): void
    {
        self::assertInstanceOf(DomainError::class, InvalidSecurityEventToken::signature());
    }
}
