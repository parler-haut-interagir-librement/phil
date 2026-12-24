<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Phil\NotificationsBundle\Application\WebPush\PushSubscription;
use Phil\NotificationsBundle\Infrastructure\WebPush\VapidKeys;
use ReflectionClass;

/**
 * Subscriptions as a browser makes them: a real P-256 public key, so that a message can be encrypted for it, and a
 * random authentication secret.
 */
final class Browser
{
    public const string AUTH = 'AAECAwQFBgcICQoLDA0ODw';

    private static ?string $key = null;

    public static function key(): string
    {
        return self::$key ??= VapidKeys::generate()['publicKey'];
    }

    public static function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc:123', string $encoding = PushSubscription::AES128GCM): PushSubscription
    {
        return PushSubscription::of($endpoint, self::key(), self::AUTH, $encoding);
    }

    /** A key of the right length that is no point of the curve: nothing can be encrypted for it. */
    public static function falseKey(): string
    {
        return sodium_bin2base64("\x04".str_repeat("\x01", 64), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * A subscription no message can be encrypted for, as a store of the application's could still give one.
     */
    public static function unusable(string $endpoint): PushSubscription
    {
        $class = new ReflectionClass(PushSubscription::class);
        $subscription = $class->newInstanceWithoutConstructor();
        $class->getConstructor()?->invoke($subscription, $endpoint, (string) parse_url($endpoint, \PHP_URL_HOST), self::falseKey(), self::AUTH, PushSubscription::AES128GCM);

        return $subscription;
    }

    public static function json(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc:123', ?string $encoding = null): string
    {
        return json_encode(['endpoint' => $endpoint, 'expirationTime' => null, 'keys' => ['p256dh' => self::key(), 'auth' => self::AUTH]] + (null === $encoding ? [] : ['contentEncoding' => $encoding]), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }
}
