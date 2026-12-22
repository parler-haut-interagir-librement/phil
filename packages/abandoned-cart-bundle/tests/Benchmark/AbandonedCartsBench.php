<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Benchmark;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\Bench\Attribute\Groups;
use Phil\CommerceBundle\Domain\Model\Order;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * What a store asks most, on stores in memory and a sender that sends nothing, so that the library's own work shows:
 * the watch of each change of a busy cart, and a sweep of a thousand carts due, each read again with its consent and
 * given its two tokens.
 */
#[Groups('abandoned-cart')]
final readonly class AbandonedCartsBench
{
    private DateTimeImmutable $at;

    /** @var list<Order> */
    private array $carts;

    private InMemoryOrders $orders;

    private ReminderConsents $consents;

    public function __construct()
    {
        $this->at = new DateTimeImmutable('2026-12-08T12:00:00Z');
        $this->orders = new InMemoryOrders();
        $this->consents = new ReminderConsents(new InMemoryConsentLedger());
        $carts = [];

        for ($i = 0; $i < 1_000; ++$i) {
            $carts[] = $this->orders->cart('C-'.$i);
            $this->consents->give(EmailAddress::fromString('buyer'.$i.'@example.org'), ConsentSource::Checkout, 'Remind me of my cart.', $this->at->modify('-1 day'));
        }

        $this->carts = $carts;
    }

    public function benchWatchAThousandChangesOfOneCart(): void
    {
        $service = $this->service();

        for ($i = 0; $i < 1_000; ++$i) {
            $service->watch($this->carts[0], 'buyer0@example.org', $this->at->modify(\sprintf('+%d seconds', $i)));
        }
    }

    public function benchSweepAThousandCartsDue(): void
    {
        $service = $this->service();

        foreach ($this->carts as $i => $cart) {
            $service->watch($cart, 'buyer'.$i.'@example.org', $this->at->modify('-12 hours'));
        }

        $service->sweep($this->at, 1_000);
    }

    private function service(): AbandonedCarts
    {
        return new AbandonedCarts(
            new InMemoryWatchedCarts(),
            $this->orders,
            $this->consents,
            new class implements ReminderSender {
                #[Override]
                public function send(Reminder $reminder): void
                {
                }
            },
            new SenderIdentity('Shop', 'Address', 'Contact'),
            new LockFactory(new InMemoryStore()),
        );
    }
}
