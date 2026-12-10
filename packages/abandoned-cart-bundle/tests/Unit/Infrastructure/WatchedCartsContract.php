<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of the watched carts, whatever it keeps them in.
 */
abstract class WatchedCartsContract extends TestCase
{
    abstract protected function carts(): WatchedCarts;

    public function testACartIsFoundByItsNumberAndByTheHashesOfItsLinks(): void
    {
        $carts = $this->carts();
        $cart = $this->cart('C-1', '10:00');
        $cart->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'reopen', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'unsubscribe', new DateTimeImmutable('2027-03-08T20:00:00Z'));

        $carts->save($this->cart('C-0', '09:00'));
        $carts->save($cart);

        self::assertEquals($cart, $carts->find('C-1'));
        self::assertNull($carts->find('C-2'));
        self::assertEquals($cart, $carts->findByReopenHash('reopen'));
        self::assertEquals($cart, $carts->findByUnsubscribeHash('unsubscribe'));
        self::assertNull($carts->findByReopenHash('unsubscribe'));
        self::assertNull($carts->findByUnsubscribeHash('reopen'));

        $carts->remove('C-1');

        self::assertNull($carts->find('C-1'));
        self::assertNotNull($carts->find('C-0'));
    }

    public function testTheDueCartsAreTheOpenOnesLeftLongEnoughTheLongestLeftFirst(): void
    {
        $carts = $this->carts();
        $carts->save($this->cart('late', '11:00'));
        $carts->save($this->cart('second', '10:00'));
        $carts->save($this->cart('first', '09:00'));
        $carts->save($this->cart('too-recent', '11:01'));

        $ended = $this->cart('ended', '08:00');
        $ended->end(WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T08:30:00Z'));

        $carts->save($ended);

        $due = $carts->due(new DateTimeImmutable('2026-12-08T11:00:00Z'), 10);

        self::assertSame(['first', 'second', 'late'], array_map(static fn (WatchedCart $cart): string => $cart->orderNumber, $due));
        self::assertSame(['first', 'second'], array_map(static fn (WatchedCart $cart): string => $cart->orderNumber, $carts->due(new DateTimeImmutable('2026-12-08T11:00:00Z'), 2)));
    }

    public function testThePurgeableCartsAreThoseEndedUnremindedAndThoseRemindedLongAgo(): void
    {
        $carts = $this->carts();
        $carts->save($this->cart('1001', '09:00'));

        $ended = $this->cart('ended', '09:00');
        $ended->end(WatchEnd::Stale, new DateTimeImmutable('2026-12-08T09:30:00Z'));

        $carts->save($ended);
        $old = $this->cart('old', '09:00');
        $old->remind(new DateTimeImmutable('2026-09-01T00:00:00Z'), 'a', new DateTimeImmutable('2026-09-03T00:00:00Z'), 'b', new DateTimeImmutable('2026-11-30T00:00:00Z'));

        $carts->save($old);
        $recent = $this->cart('recent', '09:00');
        $recent->remind(new DateTimeImmutable('2026-10-01T00:00:00Z'), 'c', new DateTimeImmutable('2026-10-03T00:00:00Z'), 'd', new DateTimeImmutable('2026-12-30T00:00:00Z'));
        $recent->end(WatchEnd::Purchased, new DateTimeImmutable('2026-10-02T00:00:00Z'));

        $carts->save($recent);
        $numbered = $this->cart('2002', '09:00');
        $numbered->end(WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T09:30:00Z'));

        $carts->save($numbered);

        self::assertSame(['2002', 'ended', 'old'], $carts->purgeable(new DateTimeImmutable('2026-10-01T00:00:00Z'), 10));
        self::assertSame(['2002'], $carts->purgeable(new DateTimeImmutable('2026-10-01T00:00:00Z'), 1));
    }

    private function cart(string $number, string $time): WatchedCart
    {
        return new WatchedCart($number, EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T'.$time.':00Z'));
    }

    public function testASavedCartIsUpdatedWithEverythingItHolds(): void
    {
        $carts = $this->carts();
        $cart = $this->cart('C-1', '10:00');
        $carts->save($cart);
        $cart->touch(EmailAddress::fromString('Bob@example.org'), new DateTimeImmutable('2026-12-08T10:30:00.123456Z'), CustomerLanguage::fromString('zh_Hant_TW'));
        $cart->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), str_repeat('a', 64), new DateTimeImmutable('2026-12-10T20:00:00Z'), str_repeat('b', 64), new DateTimeImmutable('2027-03-08T20:00:00Z'));
        $cart->end(WatchEnd::Purchased, new DateTimeImmutable('2026-12-09T08:00:00Z'));

        $carts->save($cart);

        $found = $carts->find('C-1');

        self::assertEquals($cart, $found);
        self::assertSame('Bob@example.org', $found?->address->value);
        self::assertSame('zh_Hant_TW', $found->language?->value);
        self::assertSame(WatchEnd::Purchased, $found->end);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:30:00.123456Z'), $found->lastActivityAt);
    }

    public function testSavingOneCartLeavesTheOthersAsTheyWere(): void
    {
        $carts = $this->carts();
        $carts->save($this->cart('C-1', '10:00'));
        $carts->save($second = $this->cart('C-2', '10:00'));

        $second->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));
        $carts->save($second);
        $carts->save($second);

        self::assertSame('ann@example.org', $carts->find('C-1')?->address->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:00:00Z'), $carts->find('C-1')->lastActivityAt);
        self::assertSame('bob@example.org', $carts->find('C-2')?->address->value);
    }

    public function testTheDueCartsLeftAtTheSameMomentComeInTheOrderOfTheirNumbers(): void
    {
        $carts = $this->carts();
        $carts->save($this->cart('b', '10:00'));
        $carts->save($this->cart('a', '10:00'));

        self::assertSame(['a', 'b'], array_map(static fn (WatchedCart $cart): string => $cart->orderNumber, $carts->due(new DateTimeImmutable('2026-12-08T10:00:00Z'), 10)));
    }

    public function testTheCartsOfAnAddressComeInTheOrderOfTheirNumbers(): void
    {
        $carts = $this->carts();
        $carts->save($this->cart('C-2', '10:00'));
        $carts->save($this->cart('1001', '10:00'));
        $carts->save(new WatchedCart('C-3', EmailAddress::fromString('Ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));
        $carts->save($this->cart('C-1', '11:00'));

        self::assertSame(['1001', 'C-1', 'C-2'], array_map(static fn (WatchedCart $cart): string => $cart->orderNumber, $carts->ofAddress(EmailAddress::fromString('ann@example.org'))));
        self::assertEquals($this->cart('C-1', '11:00'), $carts->ofAddress(EmailAddress::fromString('ann@example.org'))[1]);
        self::assertSame([], $carts->ofAddress(EmailAddress::fromString('bob@example.org')));
    }
}
