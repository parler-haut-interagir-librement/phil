<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\CommerceReturnsBundle\Application\GuestReturnLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuestReturnLinks::class)]
final class GuestReturnLinksTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes ...';

    public function testATokenIsTheNumberTheExpiryAndTheirSignatureUnderTheDerivedKey(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $key = hash_hkdf('sha256', self::SECRET, 32, 'phil_commerce_returns.guest_link');
        $signature = sodium_bin2base64(hash_hmac('sha256', 'QS0xPz4.1800000000', $key, true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        self::assertSame('QS0xPz4.1800000000.'.$signature, new GuestReturnLinks(self::SECRET)->sign('A-1?>', $at));
        self::assertSame('phil_commerce_returns.guest_link', GuestReturnLinks::KEY_LABEL);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function numbers(): iterable
    {
        yield 'one character' => ['A'];
        yield 'signs of base64' => ['A-1?>~'];
        yield 'dots' => ['2026.11.A'];
        yield 'sixty-four characters' => [str_repeat('~', 64)];
    }

    #[DataProvider('numbers')]
    public function testATokenNamesItsOrderUntilItExpires(string $number): void
    {
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign($number, new DateTimeImmutable('2026-12-06 11:00:00'));

        self::assertSame($number, $links->verify($token, new DateTimeImmutable('2026-12-06 10:59:59')));
        self::assertNull($links->verify($token, new DateTimeImmutable('2026-12-06 11:00:00')));
    }

    public function testATokenOfAnotherSecretOrTamperedNamesNothing(): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign('A-1', $at->modify('+1 hour'));
        [$number, $expiry, $signature] = explode('.', $token);

        self::assertNull(new GuestReturnLinks(self::SECRET.'!')->verify($token, $at));
        self::assertNull($links->verify('QS0y.'.$expiry.'.'.$signature, $at));
        self::assertNull($links->verify($number.'.'.((int) $expiry + 1).'.'.$signature, $at));
        self::assertNull($links->verify($number.'.'.$expiry.'.'.strrev($signature), $at));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shapes(): iterable
    {
        $signature = str_repeat('A', 43);

        yield 'empty' => [''];
        yield 'a number too short' => ['Q.1800000000.'.$signature];
        yield 'a number too long' => [str_repeat('A', 87).'.1800000000.'.$signature];
        yield 'a padded number' => ['QQ==.1800000000.'.$signature];
        yield 'an expiry from zero' => ['QQ.01800000000.'.$signature];
        yield 'an expiry too long' => ['QQ.1000000000000.'.$signature];
        yield 'a short signature' => ['QQ.1800000000.'.substr($signature, 1)];
        yield 'a long signature' => ['QQ.1800000000.'.$signature.'A'];
        yield 'a trailing line' => ['QQ.1800000000.'.$signature."\n"];
        yield 'something before' => [' QQ.1800000000.'.$signature];
    }

    #[DataProvider('shapes')]
    public function testATokenOfAnotherShapeNamesNothing(string $token): void
    {
        self::assertNull(new GuestReturnLinks(self::SECRET)->verify($token, new DateTimeImmutable('@1')));
    }

    public function testTheLongestTokenIsRead(): void
    {
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign(str_repeat('~', 64), new DateTimeImmutable('@999999999999'));

        self::assertSame(str_repeat('~', 64), $links->verify($token, new DateTimeImmutable('@1')));
    }

    public function testTheSecretIsThirtyTwoBytesOrMore(): void
    {
        new GuestReturnLinks(str_repeat('s', 32));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The secret of the guest return links is 32 bytes or more.');

        new GuestReturnLinks(str_repeat('s', 31));
    }
}
