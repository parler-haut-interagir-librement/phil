<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;

/**
 * Two processes that read the same cart and save it one after the other, as a request that touches a cart while the
 * sweep reminds of it: the second save never takes back what the first stored.
 */
trait MergesSavedCarts
{
    abstract protected function carts(): WatchedCarts;

    public function testAStaleSaveKeepsTheReminderAndTheAddressItWentTo(): void
    {
        [$sweep, $request] = $this->twoReadsOfOneCart();
        $sweep->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'reopen', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'unsubscribe', new DateTimeImmutable('2027-03-08T20:00:00Z'));
        $this->carts()->save($sweep);
        $request->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T20:05:00Z'), CustomerLanguage::fromString('en'));
        $this->carts()->save($request);

        $saved = $this->carts()->find('C-1');

        self::assertSame('ann@example.org', $saved?->address->value);
        self::assertSame('fr', $saved->language?->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T20:00:00Z'), $saved->remindedAt);
        self::assertSame('reopen', $saved->reopenHash);
        self::assertEquals(new DateTimeImmutable('2026-12-10T20:00:00Z'), $saved->reopenUntil);
        self::assertSame('unsubscribe', $saved->unsubscribeHash);
        self::assertEquals(new DateTimeImmutable('2027-03-08T20:00:00Z'), $saved->unsubscribeUntil);
        self::assertEquals(new DateTimeImmutable('2026-12-08T20:05:00Z'), $saved->lastActivityAt);
        self::assertSame('unsubscribe', $this->carts()->findByUnsubscribeHash('unsubscribe')?->unsubscribeHash);
    }

    public function testAReminderSavedOverANewerActivityKeepsTheActivity(): void
    {
        [$sweep, $request] = $this->twoReadsOfOneCart();
        $request->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T19:59:00Z'));
        $this->carts()->save($request);
        $sweep->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'reopen', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'unsubscribe', new DateTimeImmutable('2027-03-08T20:00:00Z'));
        $this->carts()->save($sweep);

        $saved = $this->carts()->find('C-1');

        self::assertSame('ann@example.org', $saved?->address->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T19:59:00Z'), $saved->lastActivityAt);
        self::assertEquals(new DateTimeImmutable('2026-12-08T20:00:00Z'), $saved->remindedAt);
    }

    public function testAStaleSaveKeepsTheFirstEnd(): void
    {
        [$listener, $sweep] = $this->twoReadsOfOneCart();
        $listener->end(WatchEnd::Purchased, new DateTimeImmutable('2026-12-08T12:00:00Z'));
        $this->carts()->save($listener);
        $sweep->end(WatchEnd::Stale, new DateTimeImmutable('2026-12-08T13:00:00Z'));
        $this->carts()->save($sweep);

        $saved = $this->carts()->find('C-1');

        self::assertSame(WatchEnd::Purchased, $saved?->end);
        self::assertEquals(new DateTimeImmutable('2026-12-08T12:00:00Z'), $saved->endedAt);
        self::assertNull($saved->remindedAt);
    }

    public function testAnOpenCartSavedAgainTakesItsNewAddressAndActivity(): void
    {
        [$first, $second] = $this->twoReadsOfOneCart();
        $first->touch(EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z'));
        $this->carts()->save($first);
        $second->touch(EmailAddress::fromString('cy@example.org'), new DateTimeImmutable('2026-12-08T10:30:00Z'), CustomerLanguage::fromString('en_CA'));
        $this->carts()->save($second);

        $saved = $this->carts()->find('C-1');

        self::assertSame('cy@example.org', $saved?->address->value);
        self::assertSame('en_CA', $saved->language?->value);
        self::assertEquals(new DateTimeImmutable('2026-12-08T11:00:00Z'), $saved->lastActivityAt);
        self::assertTrue($saved->isOpen());
    }

    /**
     * @return array{WatchedCart, WatchedCart}
     */
    private function twoReadsOfOneCart(): array
    {
        $this->carts()->save(new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'), CustomerLanguage::fromString('fr')));
        $first = $this->carts()->find('C-1');
        $second = $this->carts()->find('C-1');
        self::assertNotNull($first);
        self::assertNotNull($second);

        return [$first, $second];
    }
}
