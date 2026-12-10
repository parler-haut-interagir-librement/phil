<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WatchedCart::class)]
final class WatchedCartTest extends TestCase
{
    public function testANewWatchIsOpen(): void
    {
        $cart = $this->cart();

        self::assertTrue($cart->isOpen());
        self::assertSame('C-1', $cart->orderNumber);
        self::assertSame('ann@example.org', $cart->address->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:00:00Z'), $cart->lastActivityAt);
        self::assertNull($cart->remindedAt);
        self::assertNull($cart->end);
        self::assertNull($cart->language);
        self::assertFalse($cart->reopens(new DateTimeImmutable('2026-12-08T10:00:00Z')));
        self::assertFalse($cart->unsubscribes(new DateTimeImmutable('2026-12-08T10:00:00Z')));
    }

    public function testATouchMovesTheActivityForwardOnlyAndTakesTheAddressGivenLast(): void
    {
        $cart = $this->cart();
        $cart->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T09:00:00Z'));

        self::assertSame('bob@example.org', $cart->address->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:00:00Z'), $cart->lastActivityAt);

        $cart->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));

        self::assertEquals(new DateTimeImmutable('2026-12-08T11:00:00Z'), $cart->lastActivityAt);
    }

    public function testATouchTakesTheLanguageGivenLastAndKeepsItWhenNoneIsGiven(): void
    {
        $cart = new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'), CustomerLanguage::fromString('fr'));
        $cart->touch(EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));

        self::assertSame('fr', $cart->language?->value);

        $cart->touch(EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T12:00:00Z'), CustomerLanguage::fromString('en'));

        self::assertSame('en', $cart->language?->value);
    }

    public function testARemindedCartIsNoLongerOpenAndItsLinksWorkUntilTheirEnd(): void
    {
        $cart = $this->cart();
        $cart->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'r', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'u', new DateTimeImmutable('2027-03-08T20:00:00Z'));

        self::assertFalse($cart->isOpen());
        self::assertSame('r', $cart->reopenHash);
        self::assertSame('u', $cart->unsubscribeHash);
        self::assertEquals(new DateTimeImmutable('2026-12-08T20:00:00Z'), $cart->remindedAt);
        self::assertTrue($cart->reopens(new DateTimeImmutable('2026-12-10T19:59:59Z')));
        self::assertFalse($cart->reopens(new DateTimeImmutable('2026-12-10T20:00:00Z')));
        self::assertTrue($cart->unsubscribes(new DateTimeImmutable('2027-03-08T19:59:59Z')));
        self::assertFalse($cart->unsubscribes(new DateTimeImmutable('2027-03-08T20:00:00Z')));
    }

    public function testTheFirstEndIsKeptAndAnEndedCartReopensNoMoreButStillUnsubscribes(): void
    {
        $cart = $this->cart();
        $cart->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'r', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'u', new DateTimeImmutable('2027-03-08T20:00:00Z'));
        $cart->end(WatchEnd::Purchased, new DateTimeImmutable('2026-12-09T08:00:00Z'));
        $cart->end(WatchEnd::Cancelled, new DateTimeImmutable('2026-12-09T09:00:00Z'));

        self::assertSame(WatchEnd::Purchased, $cart->end);
        self::assertEquals(new DateTimeImmutable('2026-12-09T08:00:00Z'), $cart->endedAt);
        self::assertFalse($cart->reopens(new DateTimeImmutable('2026-12-09T10:00:00Z')));
        self::assertTrue($cart->unsubscribes(new DateTimeImmutable('2026-12-09T10:00:00Z')));
    }

    public function testAnEndedCartIsNotOpen(): void
    {
        $cart = $this->cart();
        $cart->end(WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T11:00:00Z'));

        self::assertFalse($cart->isOpen());
    }

    private function cart(): WatchedCart
    {
        return new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'));
    }
}
