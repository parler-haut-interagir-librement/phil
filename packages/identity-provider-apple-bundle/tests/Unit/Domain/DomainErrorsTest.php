<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Domain;

use Phil\Ddd\Exception\DomainError;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidNotification::class)]
final class DomainErrorsTest extends TestCase
{
    public function testARefusedNotificationIsAnErrorOfTheDomain(): void
    {
        self::assertInstanceOf(DomainError::class, InvalidNotification::because('Too old.'));
    }
}
