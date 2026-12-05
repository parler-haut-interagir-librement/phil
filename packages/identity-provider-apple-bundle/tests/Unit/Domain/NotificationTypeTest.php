<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Domain;

use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationType::class)]
final class NotificationTypeTest extends TestCase
{
    public function testTheTypesAreApplesNames(): void
    {
        self::assertSame(['email-disabled', 'email-enabled', 'consent-revoked', 'account-delete'], array_map(static fn (NotificationType $type): string => $type->value, NotificationType::cases()));
    }

    public function testOnlyARevokedConsentAndADeletedAccountCloseTheSessions(): void
    {
        self::assertTrue(NotificationType::ConsentRevoked->closesSessions());
        self::assertTrue(NotificationType::AccountDelete->closesSessions());
        self::assertFalse(NotificationType::EmailDisabled->closesSessions());
        self::assertFalse(NotificationType::EmailEnabled->closesSessions());
    }
}
