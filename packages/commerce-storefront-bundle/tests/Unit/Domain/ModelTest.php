<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A cart, which holds a token's hash and its moments, and a checkout, which holds a buyer's details until it forgets
 * them, placed once and claimed once.
 */
#[CoversClass(Cart::class)]
#[CoversClass(Checkout::class)]
final class ModelTest extends TestCase
{
    public function testACartIsTouchedForward(): void
    {
        $opened = new DateTimeImmutable('2026-11-21 10:00');
        $cart = Cart::open(hash('sha256', 't'), 'W-1', 'web', $opened);

        self::assertSame($opened, $cart->touchedAt());
        self::assertSame($opened, $cart->createdAt);
        $cart->touch(new DateTimeImmutable('2026-11-21 09:00'));
        self::assertSame($opened, $cart->touchedAt(), 'An earlier moment does not move it back.');
        $cart->touch($opened);
        self::assertSame($opened, $cart->touchedAt());
        $later = new DateTimeImmutable('2026-11-21 11:00');
        $cart->touch($later);
        self::assertSame($later, $cart->touchedAt());
    }

    public function testACartGoesToCheckoutOnce(): void
    {
        $cart = Cart::open(hash('sha256', 't'), 'W-1', 'web', new DateTimeImmutable('2026-11-21 10:00'));
        $first = new DateTimeImmutable('2026-11-21 11:00');
        $cart->startCheckout($first);
        $cart->startCheckout(new DateTimeImmutable('2026-11-21 12:00'));

        self::assertSame($first, $cart->checkoutStartedAt());
        self::assertSame('2026-11-21 12:00', $cart->touchedAt()->format('Y-m-d H:i'));
    }

    public function testACartIsFoundByAHashOnly(): void
    {
        $this->expectException(StorefrontRefused::class);

        Cart::open('the token itself', 'W-1', 'web', new DateTimeImmutable());
    }

    public function testACheckoutHoldsTheDetailsUntilPlaced(): void
    {
        $checkout = Checkout::start('W-1', new DateTimeImmutable('2026-11-21 10:00'));
        self::assertFalse($checkout->isDescribed());
        self::assertNull($checkout->email());
        self::assertNull($checkout->address());

        $checkout->describe(EmailAddress::of('a@example.com'), $this->address(), true);
        self::assertTrue($checkout->isDescribed());
        self::assertTrue($checkout->wantsAccount());
        self::assertSame('a@example.com', $checkout->email()?->value);
        self::assertSame('Ada', $checkout->address()?->name);

        $at = new DateTimeImmutable('2026-11-21 11:00');
        $checkout->place('key-0123456789abcdef', 'card', $at);
        self::assertTrue($checkout->isPlacedUnder('key-0123456789abcdef'));
        self::assertFalse($checkout->isPlacedUnder('key-0123456789abcdeX'));
        self::assertSame($at, $checkout->placedAt());
        self::assertSame('card', $checkout->paymentMethod());

        $this->expectException(StorefrontRefused::class);
        $checkout->describe(EmailAddress::of('b@example.com'), $this->address(), false);
    }

    public function testACheckoutIsPlacedOnce(): void
    {
        $checkout = $this->described();
        $checkout->place('key-0123456789abcdef', 'card', new DateTimeImmutable());

        $this->expectException(StorefrontRefused::class);
        $checkout->place('key-0123456789abcdef', 'card', new DateTimeImmutable());
    }

    public function testACheckoutWithoutDetailsIsNotPlaced(): void
    {
        $checkout = Checkout::start('W-1', new DateTimeImmutable());

        self::assertFalse($checkout->isPlacedUnder('key-0123456789abcdef'));
        $this->expectException(StorefrontRefused::class);
        $checkout->place('key-0123456789abcdef', 'card', new DateTimeImmutable());
    }

    public function testAnIdempotencyKeyIsBounded(): void
    {
        Checkout::checkKey(str_repeat('a', 16));
        Checkout::checkKey(str_repeat('a', 64));
        $refused = 0;

        foreach ([str_repeat('a', 15), str_repeat('a', 65), str_repeat('a', 15).'!'] as $key) {
            try {
                Checkout::checkKey($key);
            } catch (StorefrontRefused) {
                ++$refused;
            }
        }

        self::assertSame(3, $refused);
    }

    public function testAPlacedCheckoutIsClaimedOnce(): void
    {
        $checkout = $this->described();

        try {
            $checkout->claim('customer-1', new DateTimeImmutable());
            self::fail('An order not placed is not claimed.');
        } catch (StorefrontRefused) {
        }

        $checkout->place('key-0123456789abcdef', 'card', new DateTimeImmutable());
        $at = new DateTimeImmutable('2026-11-21 12:00');
        $checkout->claim('customer-1', $at);
        self::assertSame('customer-1', $checkout->claimedBy());
        self::assertSame($at, $checkout->claimedAt());

        $this->expectException(StorefrontRefused::class);
        $checkout->claim('customer-2', new DateTimeImmutable());
    }

    public function testACustomerIsNamed(): void
    {
        $checkout = $this->described();
        $checkout->place('key-0123456789abcdef', 'card', new DateTimeImmutable());
        $checkout->claim(str_repeat('c', 255), new DateTimeImmutable());
        self::assertSame(255, \strlen((string) $checkout->claimedBy()));

        $other = $this->described();
        $other->place('key-0123456789abcdef', 'card', new DateTimeImmutable());

        $refused = 0;

        foreach (['', str_repeat('c', 256)] as $customer) {
            try {
                $other->claim($customer, new DateTimeImmutable());
            } catch (StorefrontRefused) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused);
        self::assertNull($other->claimedBy());
    }

    public function testACheckoutForgetsTheDetailsOnce(): void
    {
        $checkout = $this->described();
        $first = new DateTimeImmutable('2026-11-21 10:00');
        $checkout->forget($first);
        $checkout->forget(new DateTimeImmutable('2026-11-22 10:00'));

        self::assertNull($checkout->email());
        self::assertNull($checkout->address());
        self::assertFalse($checkout->wantsAccount());
        self::assertFalse($checkout->isDescribed());
        self::assertSame($first, $checkout->forgottenAt());
    }

    private function described(): Checkout
    {
        $checkout = Checkout::start('W-1', new DateTimeImmutable());
        $checkout->describe(EmailAddress::of('a@example.com'), $this->address(), false);

        return $checkout;
    }

    private function address(): ShippingAddress
    {
        return ShippingAddress::of('Ada', '1 Main', null, 'Montreal', 'QC', 'H2X', 'CA');
    }

    public function testACartIsTouchedOnlyByALaterMoment(): void
    {
        $opened = new DateTimeImmutable('2026-11-21 10:00');
        $cart = Cart::open(hash('sha256', 't'), 'W-1', 'web', $opened);
        $cart->touch(new DateTimeImmutable('2026-11-21 10:00'));

        self::assertSame($opened, $cart->touchedAt(), 'The same moment changes nothing.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badHashes(): iterable
    {
        yield 'a digit before' => ['z'.str_repeat('a', 64)];
        yield 'a digit after' => [str_repeat('a', 64).'z'];
        yield 'a line break after' => [str_repeat('a', 64)."\n"];
        yield 'an uppercase digit' => [str_repeat('A', 64)];
        yield 'too short' => [str_repeat('a', 63)];
    }

    #[DataProvider('badHashes')]
    public function testACartRefusesWhatIsNotAHash(string $hash): void
    {
        $this->expectException(StorefrontRefused::class);

        Cart::open($hash, 'W-1', 'web', new DateTimeImmutable());
    }

    public function testACheckoutNeedsItsKeyToBePlaced(): void
    {
        $checkout = $this->described();

        try {
            $checkout->place('short', 'card', new DateTimeImmutable());
            self::fail('A malformed key is refused.');
        } catch (StorefrontRefused $storefrontRefused) {
            self::assertStringContainsString('idempotency key', $storefrontRefused->getMessage());
        }

        self::assertNull($checkout->placedAt());
    }

    public function testAKeyEndsWhereItIsWritten(): void
    {
        $this->expectException(StorefrontRefused::class);

        Checkout::checkKey(str_repeat('a', 16)."\n");
    }

    public function testACheckoutIsDescribedByBothItsDetails(): void
    {
        $checkout = Checkout::start('W-1', new DateTimeImmutable());
        new ReflectionProperty(Checkout::class, 'email')->setValue($checkout, 'a@example.com');

        self::assertFalse($checkout->isDescribed(), 'An email without an address is not enough.');
    }
}
