<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Override;
use Phil\CommerceReturnsBundle\Application\Contract\GuestContacts;
use Phil\CommerceReturnsBundle\Application\GuestReturnLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuestReturnLinks::class)]
final class GuestReturnLinksTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes ...';

    public function testATokenIsTheNumberTheExpiryAndTheKeyedDigestOfTheAddressUnderOneSignature(): void
    {
        $emailKey = hash_hkdf('sha256', self::SECRET, 32, 'phil_commerce_returns.guest_link.email');
        $email = $this->base64url(hash_hmac('sha256', hash('sha256', 'ana@example.com', true), $emailKey, true));
        $signed = 'QS0xPz4.1800000000.'.$email;
        $key = hash_hkdf('sha256', self::SECRET, 32, 'phil_commerce_returns.guest_link');

        self::assertSame(
            $signed.'.'.$this->base64url(hash_hmac('sha256', $signed, $key, true)),
            new GuestReturnLinks(self::SECRET)->sign('A-1?>', 'ana@example.com', new DateTimeImmutable('@1800000000')),
        );
        self::assertSame('phil_commerce_returns.guest_link', GuestReturnLinks::KEY_LABEL);
        self::assertSame('phil_commerce_returns.guest_link.email', GuestReturnLinks::EMAIL_KEY_LABEL);
    }

    public function testAnAddressIsDigestedTrimmedAndInLowerCase(): void
    {
        self::assertSame(hash('sha256', 'élise@exemple.ca', true), GuestReturnLinks::digest("\tÉLISE@Exemple.ca\n"));
        self::assertNotSame(GuestReturnLinks::digest('élise@exemple.ca'), GuestReturnLinks::digest('elise@exemple.ca'));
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
        $token = $links->sign($number, 'ana@example.com', new DateTimeImmutable('2026-12-06 11:00:00'));

        self::assertSame($number, $links->verify($token, $this->contacts('ana@example.com'), new DateTimeImmutable('2026-12-06 10:59:59')));
        self::assertNull($links->verify($token, $this->contacts('ana@example.com'), new DateTimeImmutable('2026-12-06 11:00:00')));
    }

    public function testATokenOfAnotherSecretOrTamperedNamesNothing(): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign('A-1', 'ana@example.com', $at->modify('+1 hour'));
        $contacts = $this->contacts('ana@example.com');
        [$number, $expiry, $email, $signature] = explode('.', $token);

        self::assertNull(new GuestReturnLinks(self::SECRET.'!')->verify($token, $contacts, $at));
        self::assertNull($links->verify('QS0y.'.$expiry.'.'.$email.'.'.$signature, $contacts, $at));
        self::assertNull($links->verify($number.'.'.((int) $expiry + 1).'.'.$email.'.'.$signature, $contacts, $at));
        self::assertNull($links->verify($number.'.'.$expiry.'.'.$email.'.'.strrev($signature), $contacts, $at));
    }

    public function testTheEmailDigestOfAnotherTokenDoesNotFitTheSignature(): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $links = new GuestReturnLinks(self::SECRET);
        [$number, $expiry, , $signature] = explode('.', $links->sign('A-1', 'bob@example.com', $at->modify('+1 hour')));
        $email = explode('.', $links->sign('A-1', 'ana@example.com', $at->modify('+1 hour')))[2];

        self::assertNull($links->verify($number.'.'.$expiry.'.'.$email.'.'.$signature, $this->contacts('ana@example.com'), $at));
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function addresses(): iterable
    {
        yield 'the same' => ['élise@exemple.ca', 'A-1'];
        yield 'the same in another case, with spaces around' => [" ÉLISE@Exemple.CA\n", 'A-1'];
        yield 'another' => ['elise@exemple.ca', null];
        yield 'an empty one' => ['', null];
        yield 'none' => [null, null];
    }

    #[DataProvider('addresses')]
    public function testATokenNamesItsOrderWhileTheAddressIsTheOneItWasSignedFor(?string $onFile, ?string $named): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign('A-1', 'élise@exemple.ca', $at->modify('+1 hour'));

        self::assertSame($named, $links->verify($token, $this->contacts($onFile), $at));
    }

    public function testATokenSignedForAnEmptyAddressOpensNoOrderWithoutOne(): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $links = new GuestReturnLinks(self::SECRET);

        self::assertNull($links->verify($links->sign('A-1', '', $at->modify('+1 hour')), $this->contacts(null), $at));
    }

    public function testOnlyATokenSignedHereAndNotExpiredHasItsAddressLookedUp(): void
    {
        $at = new DateTimeImmutable('2026-12-06 10:00:00');
        $contacts = $this->createMock(GuestContacts::class);
        $contacts->expects($this->never())->method('emailOf');
        $links = new GuestReturnLinks(self::SECRET);

        self::assertNull($links->verify(new GuestReturnLinks(self::SECRET.'!')->sign('A-1', 'ana@example.com', $at->modify('+1 hour')), $contacts, $at));
        self::assertNull($links->verify($links->sign('A-1', 'ana@example.com', $at), $contacts, $at));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shapes(): iterable
    {
        $signature = str_repeat('A', 43);
        $signatures = $signature.'.'.$signature;

        yield 'empty' => [''];
        yield 'a number too short' => ['Q.1800000000.'.$signatures];
        yield 'a number too long' => [str_repeat('A', 87).'.1800000000.'.$signatures];
        yield 'a padded number' => ['QQ==.1800000000.'.$signatures];
        yield 'an expiry from zero' => ['QQ.01800000000.'.$signatures];
        yield 'an expiry too long' => ['QQ.1000000000000.'.$signatures];
        yield 'a short signature' => ['QQ.1800000000.'.$signature.'.'.substr($signature, 1)];
        yield 'a long signature' => ['QQ.1800000000.'.$signatures.'A'];
        yield 'a short email digest' => ['QQ.1800000000.'.substr($signature, 1).'.'.$signature];
        yield 'a long email digest' => ['QQ.1800000000.A'.$signatures];
        yield 'no email digest' => ['QQ.1800000000.'.$signature];
        yield 'a trailing line' => ['QQ.1800000000.'.$signatures."\n"];
        yield 'something before' => [' QQ.1800000000.'.$signatures];
    }

    #[DataProvider('shapes')]
    public function testATokenOfAnotherShapeNamesNothing(string $token): void
    {
        self::assertNull(new GuestReturnLinks(self::SECRET)->verify($token, $this->contacts('ana@example.com'), new DateTimeImmutable('@1')));
    }

    public function testTheLongestTokenIsRead(): void
    {
        $links = new GuestReturnLinks(self::SECRET);
        $token = $links->sign(str_repeat('~', 64), 'ana@example.com', new DateTimeImmutable('@999999999999'));

        self::assertSame(str_repeat('~', 64), $links->verify($token, $this->contacts('ana@example.com'), new DateTimeImmutable('@1')));
    }

    public function testTheSecretIsThirtyTwoBytesOrMore(): void
    {
        new GuestReturnLinks(str_repeat('s', 32));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The secret of the guest return links is 32 bytes or more.');

        new GuestReturnLinks(str_repeat('s', 31));
    }

    private function base64url(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * The same address on file for every order.
     */
    private function contacts(?string $email): GuestContacts
    {
        return new readonly class($email) implements GuestContacts {
            public function __construct(private ?string $email)
            {
            }

            #[Override]
            public function emailOf(string $orderNumber): ?string
            {
                return $this->email;
            }
        };
    }
}
