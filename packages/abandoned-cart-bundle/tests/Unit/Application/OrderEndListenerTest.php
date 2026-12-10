<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\OrderEndListener;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\RecordingSender;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(OrderEndListener::class)]
final class OrderEndListenerTest extends TestCase
{
    public function testAPurchaseOrACancellationEndsTheWatchAtItsMoment(): void
    {
        $carts = new InMemoryWatchedCarts();
        $orders = new InMemoryOrders();
        $consents = new ReminderConsents(new InMemoryConsentLedger());
        $consents->give(EmailAddress::fromString('ann@example.org'), ConsentSource::Checkout, 'Yes.', new DateTimeImmutable('2026-12-08T08:00:00Z'));

        $service = new AbandonedCarts($carts, $orders, $consents, new RecordingSender(), new SenderIdentity('Shop', 'Address', 'Contact'), new LockFactory(new InMemoryStore()));
        $service->watch($orders->cart('bought'), 'ann@example.org', new DateTimeImmutable('2026-12-08T09:00:00Z'));
        $service->watch($orders->cart('given-up'), 'ann@example.org', new DateTimeImmutable('2026-12-08T09:00:00Z'));

        $listener = new OrderEndListener($service);

        $listener(new OrderPurchased('bought', null, null, Money::of(1_000, Currency::of('CAD')), new DateTimeImmutable('2026-12-08T10:00:00Z')));
        $listener(new OrderCancelled('given-up', OrderState::Cart, null, null, true, null, new DateTimeImmutable('2026-12-08T11:00:00Z')));

        self::assertSame(WatchEnd::Purchased, $carts->find('bought')?->end);
        self::assertEquals(new DateTimeImmutable('2026-12-08T10:00:00Z'), $carts->find('bought')->endedAt);
        self::assertSame(WatchEnd::Cancelled, $carts->find('given-up')?->end);
        self::assertEquals(new DateTimeImmutable('2026-12-08T11:00:00Z'), $carts->find('given-up')->endedAt);
    }
}
