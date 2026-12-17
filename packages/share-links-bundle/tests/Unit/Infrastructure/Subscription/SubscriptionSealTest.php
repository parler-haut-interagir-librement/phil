<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Subscription;

use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubscriptionSeal::class)]
final class SubscriptionSealTest extends TestCase
{
    private const string SECRET = 'a secret of at least thirty-two bytes';

    public function testASealGivesBackItsTokenAndAddress(): void
    {
        $seal = new SubscriptionSeal(self::SECRET);

        $sealed = $seal->seal('the-token', 'press-kit.the-token');

        self::assertSame(['the-token', 'press-kit.the-token'], $seal->open($sealed));
        self::assertNotSame($sealed, $seal->seal('the-token', 'press-kit.the-token'));
        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\z/', $sealed);
    }

    public function testOnlyTheFirstNulSeparatesTheTokenFromTheAddress(): void
    {
        $seal = new SubscriptionSeal(self::SECRET);

        self::assertSame(['token', "an\0address"], $seal->open($seal->seal('token', "an\0address")));
    }

    public function testAnotherSecretOpensNothing(): void
    {
        $sealed = new SubscriptionSeal(self::SECRET)->seal('the-token', 'address');

        self::assertNull(new SubscriptionSeal('another secret of thirty-two bytes!')->open($sealed));
    }

    public function testTheKeyIsDerivedForSubscriptionsAlone(): void
    {
        $nonce = str_repeat("\1", \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $raw = sodium_bin2base64($nonce.sodium_crypto_secretbox("token\0address", $nonce, hash_hkdf('sha256', self::SECRET, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'phil_share_links.subscription')), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        self::assertSame(['token', 'address'], new SubscriptionSeal(self::SECRET)->open($raw));
    }

    #[DataProvider('altered')]
    public function testAnAlteredSealOpensNothing(string $sealed): void
    {
        self::assertNull(new SubscriptionSeal(self::SECRET)->open($sealed));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function altered(): iterable
    {
        $nonce = str_repeat("\1", \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = hash_hkdf('sha256', self::SECRET, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'phil_share_links.subscription');

        yield 'not base64' => ['%%%'];
        yield 'empty' => [''];
        yield 'too short' => [sodium_bin2base64('short', \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield 'garbage' => [sodium_bin2base64(str_repeat('x', 80), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield 'no separator' => [sodium_bin2base64($nonce.sodium_crypto_secretbox('token', $nonce, $key), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
    }
}
