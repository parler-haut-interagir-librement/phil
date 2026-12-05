<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationSettings::class)]
final class NotificationSettingsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $settings = new NotificationSettings(['com.example.web']);

        self::assertSame(86_400, $settings->maxAge);
        self::assertFalse($settings->unlinkOnConsentRevoked);
        self::assertTrue($settings->unlinkOnAccountDeleted);
        self::assertSame(60, $settings->clockSkew);
    }

    public function testOnlyARevokedConsentAndADeletedAccountUnlinkAsConfigured(): void
    {
        $default = new NotificationSettings(['a']);
        $all = new NotificationSettings(['a'], unlinkOnConsentRevoked: true);
        $none = new NotificationSettings(['a'], unlinkOnAccountDeleted: false);

        self::assertFalse($default->unlinks(NotificationType::ConsentRevoked));
        self::assertTrue($default->unlinks(NotificationType::AccountDeleted));
        self::assertTrue($all->unlinks(NotificationType::ConsentRevoked));
        self::assertFalse($none->unlinks(NotificationType::AccountDeleted));

        foreach ([$all, $default] as $settings) {
            self::assertFalse($settings->unlinks(NotificationType::EmailDisabled));
            self::assertFalse($settings->unlinks(NotificationType::EmailEnabled));
            self::assertFalse($settings->unlinks(null));
        }
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame(60, new NotificationSettings([str_repeat('a', 255)], 60, clockSkew: 0)->maxAge);
        self::assertSame(2_592_000, new NotificationSettings(['a', 'b'], 2_592_000, clockSkew: 300)->maxAge);
    }

    /**
     * @param non-empty-list<string> $audiences
     */
    #[DataProvider('invalid')]
    public function testInvalidSettingsAreRefused(array $audiences, int $maxAge, int $clockSkew, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        new NotificationSettings($audiences, $maxAge, clockSkew: $clockSkew);
    }

    /**
     * @return iterable<string, array{non-empty-list<string>, int, int, string}>
     */
    public static function invalid(): iterable
    {
        $audience = 'An audience is 1 to 255 printable ASCII characters.';

        yield 'an empty audience' => [['a', ''], 60, 60, $audience];
        yield 'an audience too long' => [[str_repeat('a', 256)], 60, 60, $audience];
        yield 'an audience with a space' => [['a b'], 60, 60, $audience];
        yield 'an audience with a line break after it' => [["a\n"], 60, 60, $audience];
        yield 'an age too short' => [['a'], 59, 60, 'A notification may be 60 seconds to 30 days old.'];
        yield 'an age too long' => [['a'], 2_592_001, 60, 'A notification may be 60 seconds to 30 days old.'];
        yield 'a negative skew' => [['a'], 60, -1, 'The clock skew is 0 to 300 seconds.'];
        yield 'a skew too long' => [['a'], 60, 301, 'The clock skew is 0 to 300 seconds.'];
    }
}
