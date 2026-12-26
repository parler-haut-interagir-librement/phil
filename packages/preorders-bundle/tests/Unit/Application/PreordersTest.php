<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Port\BillingOutcome;
use Phil\PreordersBundle\Application\PreorderFailures;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Event\LockReminderDue;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
use Phil\PreordersBundle\Domain\Event\PreorderEvent;
use Phil\PreordersBundle\Domain\Event\PreorderLapsed;
use Phil\PreordersBundle\Domain\Event\PreorderPlaced;
use Phil\PreordersBundle\Domain\Event\PreorderWithdrawn;
use Phil\PreordersBundle\Domain\Event\ReleaseLockMoved;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Phil\PreordersBundle\Domain\Event\ReleaseOut;
use Phil\PreordersBundle\Domain\Event\ReleasePostponed;
use Phil\PreordersBundle\Domain\Event\ReleaseReopened;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\ReleaseState;
use Phil\PreordersBundle\Tests\Fixtures\CopyingStore;
use Phil\PreordersBundle\Tests\Fixtures\DirectUnitOfWork;
use Phil\PreordersBundle\Tests\Fixtures\Orders;
use Phil\PreordersBundle\Tests\Fixtures\RecordingBilling;
use Phil\PreordersBundle\Tests\Fixtures\RecordingDispatcher;
use Phil\PreordersBundle\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Throwable;

#[CoversClass(Preorders::class)]
#[CoversClass(PreorderFailures::class)]
#[CoversClass(PreorderEvent::class)]
#[CoversClass(ReleaseNoticeDue::class)]
#[CoversClass(ReleaseOut::class)]
#[CoversClass(ReleasePostponed::class)]
#[CoversClass(LockReminderDue::class)]
#[CoversClass(ReleaseLockMoved::class)]
#[CoversClass(ReleaseReopened::class)]
final class PreordersTest extends TestCase
{
    private CopyingStore $store;

    private RecordingBilling $billing;

    private MockClock $clock;

    private RecordingDispatcher $dispatcher;

    private RecordingLogger $logger;

    private Preorders $preorders;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
        $this->store = new CopyingStore();
        $this->billing = new RecordingBilling();
        $this->clock = new MockClock('2026-12-01 10:00:00', 'UTC');
        $this->dispatcher = new RecordingDispatcher();
        $this->preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, $this->dispatcher, new DateInterval('PT0S'));
        $this->dispatcher->listener = function (object $event): void {
            if ($event instanceof ReleaseNoticeDue) {
                $this->preorders->confirmNotice($event->orderNumber);
            }
        };
    }

    public function testFromTheAnnouncementToTheBilling(): void
    {
        $release = $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-02-01 UTC'));
        self::assertEquals($release, $this->preorders->findRelease('deck'));

        $order = Orders::placed('1', ['pdf' => 1, 'box' => 2]);
        $preorder = $this->preorders->place($order, 'deck', Deposit::share(2_000), [Orders::reference('pdf')]);

        self::assertEquals($preorder, $this->preorders->find('1'));
        self::assertSame([Delivery::OnPurchase, Delivery::OnRelease], array_map(static fn (PreorderLine $line): Delivery => $line->delivery, $preorder->lines()));
        self::assertSame(2, $preorder->lines()[1]->quantity);
        self::assertEquals($this->clock->now(), $preorder->placedAt);
        self::assertTrue($this->preorders->mayDeliver('1', Orders::reference('pdf')));
        self::assertFalse($this->preorders->mayDeliver('1', Orders::reference('box')));
        self::assertTrue($this->preorders->mayDeliver('2', Orders::reference('box')));

        $this->clock->modify('2027-03-01 09:00:00');
        self::assertSame(['1'], $this->preorders->release('deck'));
        self::assertSame(PreorderState::Open, $this->preorders->find('1')?->state());
        self::assertEquals(new DateTimeImmutable('2027-03-01 09:00:00 UTC'), $this->preorders->find('1')->noticedAt());
        self::assertSame(['open 1 10:00'], $this->billing->calls);
        self::assertSame(['1 30.00 10:00'], $this->billing->guarantees);
        self::assertSame(['1'], $this->preorders->release('deck'));
        self::assertSame([], $this->preorders->release('deck'));

        self::assertSame(ReleaseState::Released, $this->preorders->findRelease('deck')?->state());
        self::assertEquals(new DateTimeImmutable('2027-03-01 09:00:00 UTC'), $this->preorders->findRelease('deck')->releasedAt());
        self::assertSame(PreorderState::Billed, $this->preorders->find('1')?->state());
        self::assertTrue($this->preorders->mayDeliver('1', Orders::reference('box')));
        self::assertSame(['open 1 10:00', 'bill 1 09:00'], $this->billing->calls);
        self::assertEquals([
            new PreorderPlaced('1', 'deck', new DateTimeImmutable('2026-12-01 10:00:00 UTC')),
            new ReleaseOut('deck', new DateTimeImmutable('2027-03-01 09:00:00 UTC')),
            new ReleaseNoticeDue('1', 'deck', new DateTimeImmutable('2027-03-01 09:00:00 UTC')),
            new PreorderBilled('1', 'deck', new DateTimeImmutable('2027-03-01 09:00:00 UTC')),
        ], $this->dispatcher->events);
    }

    public function testAReleaseIsAnnouncedOnce(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        $this->expectExceptionObject(PreorderRefused::releaseExists('deck'));
        $this->preorders->announce('deck', new DateTimeImmutable('2027-04-01 UTC'));
    }

    public function testAnUnknownReleaseIsRefused(): void
    {
        $this->expectExceptionObject(PreorderRefused::unknownRelease('deck'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
    }

    public function testAnOrderWaitsForOneRelease(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->announce('other', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        try {
            $this->preorders->place(Orders::placed('1'), 'other', Deposit::none());
            self::fail('A second release was taken.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertEquals(PreorderRefused::alreadyPreordered('1'), $preorderRefused);
        }

        self::assertSame(['open 1 10:00'], $this->billing->calls);
    }

    public function testALineToDeliverOnPurchaseIsALineOfTheOrder(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        try {
            $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none(), ['product:x', 'product:y']);
            self::fail('An unknown line was taken.');
        } catch (InvalidPreorder $invalidPreorder) {
            self::assertSame('The order 1 has no line product:x, product:y to deliver on purchase.', $invalidPreorder->getMessage());
        }

        self::assertSame([], $this->billing->calls);
        self::assertNull($this->preorders->find('1'));
    }

    public function testNoPreorderIsTakenOnceTheReleaseLocks(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2026-12-01 10:00:00 UTC'));

        $this->expectExceptionObject(PreorderRefused::locked('deck'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
    }

    public function testNoPreorderIsTakenOnceTheReleaseIsOut(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->release('deck');

        $this->expectExceptionObject(PreorderRefused::release('deck', ReleaseState::Released, 'take pre-orders'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
    }

    public function testAPreorderChangesUntilTheLock(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1', ['box' => 1]), 'deck', Deposit::none());

        $preorder = $this->preorders->change(Orders::placed('1', ['box' => 3, 'pdf' => 1]), [Orders::reference('pdf')]);

        self::assertSame(3, $preorder->lines()[0]->quantity);
        self::assertSame(Delivery::OnPurchase, $preorder->lines()[1]->delivery);
        self::assertEquals($preorder, $this->store->findPreorder('1'));

        $this->preorders->lock('deck');

        $this->expectExceptionObject(PreorderRefused::locked('deck'));
        $this->preorders->change(Orders::placed('1', ['box' => 4]));
    }

    public function testAnUnknownPreorderIsNotChanged(): void
    {
        $this->expectExceptionObject(PreorderRefused::unknownPreorder('1'));
        $this->preorders->change(Orders::placed('1'));
    }

    public function testAChangeAfterTheReleaseIsRefusedByTheRelease(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->cancel('deck');

        $this->expectExceptionObject(PreorderRefused::release('deck', ReleaseState::Cancelled, 'change its pre-orders'));
        $this->preorders->change(Orders::placed('1'));
    }

    public function testAPreorderIsWithdrawnEvenOnceLocked(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        $this->clock->modify('+1 hour');
        $this->preorders->lock('deck');

        $preorder = $this->preorders->withdraw('1');

        self::assertSame(PreorderState::Withdrawn, $preorder->state());
        self::assertSame(PreorderState::Withdrawn, $this->store->findPreorder('1')?->state());
        self::assertSame(['open 1 10:00', 'cancel 1 11:00'], $this->billing->calls);
        self::assertEquals(new PreorderWithdrawn('1', 'deck', new DateTimeImmutable('2026-12-01 11:00:00 UTC')), $this->dispatcher->events[1]);
        self::assertSame([], $this->preorders->release('deck'));
    }

    public function testABilledPreorderIsNotWithdrawn(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->release('deck');
        $this->preorders->release('deck');

        try {
            $this->preorders->withdraw('1');
            self::fail('A billed pre-order was withdrawn.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertEquals(PreorderRefused::preorder('1', PreorderState::Billed, 'be withdrawn'), $preorderRefused);
        }

        self::assertNotContains('cancel 1 10:00', $this->billing->calls);
    }

    public function testAPreorderWhoseDepositWasNeverPaidLapsesAndOnePaidInFullIsBilled(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::share(5_000));
        $this->preorders->place(Orders::placed('2'), 'deck', Deposit::share(5_000));

        $this->billing->outcomes = ['1' => BillingOutcome::Unpaid, '2' => BillingOutcome::Paid];
        self::assertSame(['1', '2'], $this->preorders->release('deck'));
        $before = \count($this->dispatcher->events) - 1;

        self::assertSame(['1', '2'], $this->preorders->release('deck'));

        self::assertSame(PreorderState::Lapsed, $this->store->findPreorder('1')?->state());
        self::assertSame(PreorderState::Billed, $this->store->findPreorder('2')?->state());
        self::assertSame(['open 1 10:00', 'open 2 10:00', 'bill 1 10:00', 'cancel 1 10:00', 'bill 2 10:00'], $this->billing->calls);
        self::assertEquals(new PreorderLapsed('1', 'deck', new DateTimeImmutable('2026-12-01 10:00:00 UTC')), $this->dispatcher->events[$before + 1]);
        self::assertInstanceOf(PreorderBilled::class, $this->dispatcher->events[$before + 2]);
    }

    public function testTheReleaseBillsInBatchesTheEarliestFirst(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        foreach (['3', '1', '2'] as $number) {
            $this->preorders->place(Orders::placed($number), 'deck', Deposit::none());
            $this->clock->modify('+1 minute');
        }

        self::assertSame(['3', '1'], $this->preorders->release('deck', 2));
        self::assertSame(['2'], $this->preorders->release('deck', 2));
        self::assertSame(['open 3 10:00', 'open 1 10:01', 'open 2 10:02'], $this->billing->calls);
        self::assertSame(['3', '1'], $this->preorders->release('deck', 2));
        self::assertSame(['2'], $this->preorders->release('deck', 2));
        self::assertSame([], $this->preorders->release('deck', 2));
        self::assertCount(1, array_filter($this->dispatcher->events, static fn (object $event): bool => $event instanceof ReleaseOut));
        self::assertCount(3, array_filter($this->dispatcher->events, static fn (object $event): bool => $event instanceof ReleaseNoticeDue));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badLimits(): iterable
    {
        yield 'none' => [0];
        yield 'too many' => [1_001];
    }

    #[DataProvider('badLimits')]
    public function testABatchHoldsOneToAThousand(int $limit): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        try {
            $this->preorders->release('deck', $limit);
            self::fail('The limit was taken.');
        } catch (InvalidPreorder $invalidPreorder) {
            self::assertSame(\sprintf('Pre-orders are handled 1 to 1000 at a time, not %d.', $limit), $invalidPreorder->getMessage());
        }

        $this->expectException(InvalidPreorder::class);
        $this->preorders->cancel('deck', $limit);
    }

    public function testTheLimitsOfABatchAreTaken(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        self::assertSame(['1'], $this->preorders->release('deck', 1));
        self::assertSame(['1'], $this->preorders->release('deck', 1_000));
        self::assertSame([], $this->preorders->release('deck', 1_000));
        self::assertSame(ReleaseState::Released, $this->store->findRelease('deck')?->state());

        $this->preorders->announce('other', new DateTimeImmutable('2027-03-01 UTC'));
        self::assertSame([], $this->preorders->cancel('other', 1));
        self::assertSame([], $this->preorders->cancel('other', 1_000));
    }

    public function testAGivenUpReleaseDoesNotComeOut(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->cancel('deck');

        $this->expectExceptionObject(PreorderRefused::release('deck', ReleaseState::Cancelled, 'come out'));
        $this->preorders->release('deck');
    }

    public function testAGivenUpReleaseCancelsItsOpenPreorders(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->place(Orders::placed('2'), 'deck', Deposit::none());
        $this->preorders->withdraw('2');

        $this->dispatcher->events = [];

        self::assertSame(['1'], $this->preorders->cancel('deck', 1));
        self::assertSame([], $this->preorders->cancel('deck'));

        self::assertSame(ReleaseState::Cancelled, $this->store->findRelease('deck')?->state());
        self::assertSame(PreorderState::Cancelled, $this->store->findPreorder('1')?->state());
        self::assertSame('cancel 1 10:00', array_last($this->billing->calls));
        self::assertEquals([new PreorderCancelled('1', 'deck', new DateTimeImmutable('2026-12-01 10:00:00 UTC'))], $this->dispatcher->events);
    }

    public function testTheCancellationWhoseListenerFailedIsToldAgainAtTheNextCall(): void
    {
        $preorders = $this->told('1', '2', '3');
        $this->dispatcher->events = [];
        $failure = new RuntimeException('The payment provider is down.');
        $this->dispatcher->listener = static function (object $event) use ($preorders, $failure): void {
            if ($event instanceof PreorderCancelled) {
                match ($event->orderNumber) {
                    '1' => throw $failure,
                    '3' => throw new RuntimeException('Another failure.'),
                    default => $preorders->confirmCancellation($event->orderNumber),
                };
            }
        };

        try {
            $preorders->cancel('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        $cancelledAt = $this->clock->now();
        self::assertEquals([
            new PreorderCancelled('1', 'deck', $cancelledAt),
            new PreorderCancelled('2', 'deck', $cancelledAt),
            new PreorderCancelled('3', 'deck', $cancelledAt),
        ], $this->dispatcher->events);

        $this->dispatcher->events = [];
        $this->dispatcher->listener = null;

        $this->clock->modify('+1 minute');

        self::assertSame(['1', '3'], $preorders->cancel('deck'));
        self::assertEquals([new PreorderCancelled('1', 'deck', $cancelledAt), new PreorderCancelled('3', 'deck', $cancelledAt)], $this->dispatcher->events);
        self::assertCount(3, array_filter($this->billing->calls, static fn (string $call): bool => str_starts_with($call, 'cancel ')));
        self::assertSame([], $preorders->cancel('deck'));
    }

    public function testACancellationNotConfirmedIsToldAgainAfterTheRetryTime(): void
    {
        $preorders = $this->told('1');
        self::assertSame(['1'], $preorders->cancel('deck'));

        $this->clock->modify('+1 hour -1 second');
        self::assertSame([], $preorders->cancel('deck'));

        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->cancel('deck'));

        self::assertNull($preorders->confirmCancellation('1')->cancellationDueAt());
        self::assertFalse($preorders->confirmCancellation('1')->awaitsCancellationNotice());

        $this->clock->modify('+1 day');
        self::assertSame([], $preorders->cancel('deck'));
    }

    public function testAProcessStoppedBeforeTheNoticeLeavesItToTheNextCall(): void
    {
        $preorders = $this->told('1');
        $stopped = $this->store->findPreorder('1');
        self::assertNotNull($stopped);
        $stopped->cancel($this->clock->now());

        $this->store->savePreorder($stopped);
        $this->dispatcher->events = [];

        self::assertSame(['1'], $preorders->cancel('deck'));
        self::assertEquals([new PreorderCancelled('1', 'deck', $this->clock->now())], $this->dispatcher->events);
    }

    public function testACancellationThatKeepsFailingDoesNotHoldTheOtherPreorders(): void
    {
        $preorders = $this->told('1', '2');
        $told = [];
        $this->dispatcher->listener = static function (object $event) use ($preorders, &$told): void {
            if ($event instanceof PreorderCancelled) {
                $told[] = $event->orderNumber;
                '1' === $event->orderNumber ? throw new RuntimeException('Refused.') : $preorders->confirmCancellation($event->orderNumber);
            }
        };

        for ($run = 0; $run < 3; ++$run) {
            try {
                $preorders->cancel('deck', 1);
            } catch (Throwable) {
                // Only who is told matters here.
            }
        }

        self::assertSame(['1', '2', '1'], $told);
    }

    public function testACancellationConfirmedByAListenerIsNotToldAgainWhenAnotherFails(): void
    {
        $preorders = $this->told('1');
        $this->dispatcher->listener = static function (object $event) use ($preorders): void {
            if ($event instanceof PreorderCancelled) {
                $preorders->confirmCancellation($event->orderNumber);

                throw new RuntimeException('Failed after the refund.');
            }
        };

        try {
            $preorders->cancel('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Failed after the refund.', $runtimeException->getMessage());
        }

        self::assertSame([], $preorders->cancel('deck'));
    }

    public function testACancellationConfirmedMeanwhileIsNotToldAgain(): void
    {
        $preorders = $this->told('1', '2', '3');
        $preorders->cancel('deck');

        $this->clock->modify('+1 hour');
        $told = [];
        $this->dispatcher->listener = static function (object $event) use ($preorders, &$told): void {
            if ($event instanceof PreorderCancelled) {
                $told[] = $event->orderNumber;

                if ('1' === $event->orderNumber) {
                    $preorders->confirmCancellation('2');
                }
            }
        };
        $preorders->cancel('deck');

        self::assertSame(['1', '3'], $told);
    }

    public function testOnlyACancelledPreorderHasItsCancellationConfirmed(): void
    {
        $preorders = $this->told('1');

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Open, 'have its cancellation confirmed'));
        $preorders->confirmCancellation('1');
    }

    /**
     * @return iterable<string, array{BillingOutcome, class-string<PreorderEvent>, PreorderState}>
     */
    public static function billings(): iterable
    {
        yield 'billed' => [BillingOutcome::Called, PreorderBilled::class, PreorderState::Billed];
        yield 'lapsed' => [BillingOutcome::Unpaid, PreorderLapsed::class, PreorderState::Lapsed];
    }

    /**
     * @param class-string<PreorderEvent> $told
     */
    #[DataProvider('billings')]
    public function testTheBillingWhoseListenerFailedIsToldAgainAtTheNextCall(BillingOutcome $outcome, string $told, PreorderState $state): void
    {
        $preorders = $this->readyToBill($outcome, '1', '2', '3');
        $failure = new RuntimeException('The payment provider is down.');
        $this->dispatcher->listener = static function (object $event) use ($preorders, $failure): void {
            if ($event instanceof PreorderEvent) {
                match ($event->orderNumber) {
                    '1' => throw $failure,
                    '3' => throw new RuntimeException('Another failure.'),
                    default => $preorders->confirmBilling($event->orderNumber),
                };
            }
        };

        try {
            $preorders->release('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        $billedAt = $this->clock->now();
        self::assertEquals([new $told('1', 'deck', $billedAt), new $told('2', 'deck', $billedAt), new $told('3', 'deck', $billedAt)], $this->dispatcher->events);

        $this->dispatcher->events = [];
        $this->dispatcher->listener = null;

        $this->clock->modify('+1 minute');

        self::assertSame(['1', '3'], $preorders->release('deck'));
        self::assertEquals([new $told('1', 'deck', $billedAt), new $told('3', 'deck', $billedAt)], $this->dispatcher->events);
        self::assertSame($state, $this->store->findPreorder('1')?->state());
        self::assertCount(3, array_filter($this->billing->calls, static fn (string $call): bool => str_starts_with($call, 'bill ')));
        self::assertSame([], $preorders->release('deck'));
    }

    /**
     * @param class-string<PreorderEvent> $told
     */
    #[DataProvider('billings')]
    public function testABillingNotConfirmedIsToldAgainAfterTheRetryTimeAndNeverOnceConfirmed(BillingOutcome $outcome, string $told, PreorderState $state): void
    {
        $preorders = $this->readyToBill($outcome, '1');
        self::assertSame(['1'], $preorders->release('deck'));

        $this->clock->modify('+1 hour -1 second');
        self::assertSame([], $preorders->release('deck'));

        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame([$told, $told], array_map(static fn (object $event): string => $event::class, $this->dispatcher->events));

        self::assertSame($state, $this->store->findPreorder('1')?->state());
        self::assertNull($preorders->confirmBilling('1')->billingDueAt());
        self::assertFalse($preorders->confirmBilling('1')->awaitsBillingNotice());

        $this->clock->modify('+1 day');
        self::assertSame([], $preorders->release('deck'));
    }

    public function testAProcessStoppedBeforeTheBillingIsToldLeavesItToTheNextCall(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1');
        $stopped = $this->store->findPreorder('1');
        self::assertNotNull($stopped);
        $stopped->bill($this->clock->now());

        $this->store->savePreorder($stopped);

        self::assertSame(['1'], $preorders->release('deck'));
        self::assertEquals([new PreorderBilled('1', 'deck', $this->clock->now())], $this->dispatcher->events);
        self::assertNotContains('bill 1 10:00', $this->billing->calls);
    }

    public function testABillingThatKeepsFailingDoesNotHoldTheOtherPreorders(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1', '2');
        $told = [];
        $this->dispatcher->listener = static function (object $event) use ($preorders, &$told): void {
            if ($event instanceof PreorderBilled) {
                $told[] = $event->orderNumber;
                '1' === $event->orderNumber ? throw new RuntimeException('Refused.') : $preorders->confirmBilling($event->orderNumber);
            }
        };

        for ($run = 0; $run < 3; ++$run) {
            try {
                $preorders->release('deck', 1);
            } catch (Throwable) {
                // Only who is told matters here.
            }
        }

        self::assertSame(['1', '2', '1'], $told);
    }

    /**
     * The first pre-order fails at each run before it is written, as when a listener of the core throws: left at the head
     * of the list, it would come back at every batch.
     */
    public function testABalanceThatCannotBeCalledLetsTheRunGoOnToTheNextOnes(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1', '2', '3');
        $failure = new RuntimeException('The core listener failed.');
        $this->billing->failures = ['1' => $failure];

        $failures = new PreorderFailures();
        $handled = [];

        do {
            $batch = $preorders->release('deck', 1, $failures);
            $handled[] = $batch;
        } while ([] !== $batch);

        self::assertSame([['1'], ['2'], ['3'], []], $handled);
        self::assertSame(['1' => $failure], $failures->all());
        self::assertSame([PreorderState::Open, PreorderState::Billed, PreorderState::Billed], array_map(fn (string $number): ?PreorderState => $this->store->findPreorder($number)?->state(), ['1', '2', '3']));
        self::assertEquals([new PreorderBilled('2', 'deck', $this->clock->now()), new PreorderBilled('3', 'deck', $this->clock->now())], $this->dispatcher->events);
        self::assertSame([['error', 'The pre-order "{order}" failed; the next run tries it again.', ['order' => '1', 'exception' => $failure]]], $this->logger->records);

        $this->billing->failures = [];
        self::assertSame(['1'], $preorders->release('deck', 1, new PreorderFailures()));
    }

    public function testABalanceThatCannotBeCalledDoesNotHoldTheOthersNorABillingToTellAgain(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1', '2', '3');
        $this->billing->failures = ['1' => new RuntimeException('First.'), '2' => new RuntimeException('Second.')];

        try {
            $preorders->release('deck');
            self::fail('The failure was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('First.', $runtimeException->getMessage());
        }

        self::assertSame(['1', '2'], array_map(static fn (array $record): mixed => $record[2]['order'] ?? null, $this->logger->records));
        self::assertSame(PreorderState::Billed, $this->store->findPreorder('3')?->state());

        // Not confirmed, the third is told again, though the first two still fail.
        $this->clock->modify('+1 hour');
        $this->dispatcher->events = [];

        try {
            $preorders->release('deck');
            self::fail('The failure was hidden.');
        } catch (RuntimeException) {
            self::assertSame(['3'], $this->ordersTold());
        }
    }

    public function testANoticeThatFailsHoldsNoOtherPreorderOfTheRun(): void
    {
        $preorders = $this->told('1', '2');
        $this->dispatcher->listener = static function (object $event) use ($preorders): void {
            if ($event instanceof ReleaseNoticeDue) {
                '1' === $event->orderNumber ? throw new RuntimeException('The address is refused.') : $preorders->confirmNotice($event->orderNumber);
            }
        };
        $failures = new PreorderFailures();

        self::assertSame(['1'], $preorders->release('deck', 1, $failures));
        self::assertSame(['2'], $preorders->release('deck', 1, $failures));
        self::assertSame([], $preorders->release('deck', 1, $failures));
        self::assertCount(1, $failures);
        self::assertCount(1, $this->logger->records);

        $this->clock->modify('+7 days');
        self::assertSame(['2'], $preorders->release('deck', 1, $failures));
        self::assertSame(PreorderState::Billed, $this->store->findPreorder('2')?->state());
    }

    public function testABillingWhoseListenerFailsIsToldOnceInARun(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1');
        $this->dispatcher->listener = static function (): never {
            throw new RuntimeException('Refused.');
        };
        $failures = new PreorderFailures();

        self::assertSame(['1'], $preorders->release('deck', 1, $failures));
        self::assertSame([], $preorders->release('deck', 1, $failures));
        self::assertCount(1, $this->dispatcher->events);
    }

    public function testACancellationThatCannotBeWrittenLetsTheRunGoOnToTheNextOnes(): void
    {
        $preorders = $this->told('1', '2', '3');
        $failure = new RuntimeException('The core listener failed.');
        $this->billing->failures = ['1' => $failure];

        $failures = new PreorderFailures();

        self::assertSame(['1'], $preorders->cancel('deck', 1, $failures));
        self::assertSame(['2'], $preorders->cancel('deck', 1, $failures));
        self::assertSame(['3'], $preorders->cancel('deck', 1, $failures));
        self::assertSame([], $preorders->cancel('deck', 1, $failures));
        self::assertSame(['1' => $failure], $failures->all());

        // Not confirmed, the other two are told again, though the first still fails.
        $this->clock->modify('+1 hour');
        $this->dispatcher->events = [];

        try {
            $preorders->cancel('deck');
            self::fail('The failure was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame(['2', '3'], $this->ordersTold());
    }

    public function testANoticeThatKeepsFailingDoesNotHoldABillingToTellAgain(): void
    {
        $this->dispatcher->listener = null;
        $preorders = $this->told('1', '2', '3');
        $preorders->release('deck');
        $preorders->confirmNotice('1');
        $preorders->confirmNotice('2');

        $this->clock->modify('+7 days');
        self::assertSame(['3'], $preorders->release('deck'));
        self::assertSame(['1', '2'], $preorders->release('deck'));

        $this->clock->modify('+1 hour');
        $failure = new RuntimeException('The address is refused.');
        $told = [];
        $this->dispatcher->listener = static function (object $event) use ($failure, &$told): never {
            $told[] = [$event::class, $event instanceof PreorderEvent ? $event->orderNumber : null];

            throw $event instanceof ReleaseNoticeDue ? $failure : new RuntimeException('The payment provider is down.');
        };

        try {
            $preorders->release('deck', 1);
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame([[ReleaseNoticeDue::class, '3'], [PreorderBilled::class, '1']], $told);
    }

    public function testABillingConfirmedByAListenerIsNotToldAgainWhenAnotherFails(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1');
        $this->dispatcher->listener = static function (object $event) use ($preorders): void {
            if ($event instanceof PreorderBilled) {
                $preorders->confirmBilling($event->orderNumber);

                throw new RuntimeException('Failed after the charge.');
            }
        };

        try {
            $preorders->release('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Failed after the charge.', $runtimeException->getMessage());
        }

        self::assertSame([], $preorders->release('deck'));
    }

    public function testABillingConfirmedMeanwhileIsNotToldAgain(): void
    {
        $preorders = $this->readyToBill(BillingOutcome::Called, '1', '2', '3');
        $preorders->release('deck');

        $this->clock->modify('+1 hour');
        $told = [];
        $this->dispatcher->listener = static function (object $event) use ($preorders, &$told): void {
            if ($event instanceof PreorderBilled) {
                $told[] = $event->orderNumber;

                if ('1' === $event->orderNumber) {
                    $preorders->confirmBilling('2');
                }
            }
        };
        $preorders->release('deck');

        self::assertSame(['1', '3'], $told);
    }

    public function testOnlyAPreorderBilledOrLapsedHasItsBillingConfirmed(): void
    {
        $preorders = $this->told('1');

        $this->expectExceptionObject(PreorderRefused::preorder('1', PreorderState::Open, 'have its billing confirmed'));
        $preorders->confirmBilling('1');
    }

    /**
     * The pre-orders of a release out, their notices confirmed and the notice period over, no event kept.
     */
    /**
     * @return list<string|null>
     */
    private function ordersTold(): array
    {
        return array_map(static fn (object $event): ?string => $event instanceof PreorderEvent ? $event->orderNumber : null, $this->dispatcher->events);
    }

    private function readyToBill(BillingOutcome $outcome, string ...$numbers): Preorders
    {
        $preorders = $this->told(...$numbers);
        $preorders->release('deck');

        foreach ($numbers as $number) {
            $preorders->confirmNotice($number);
            $this->billing->outcomes[$number] = $outcome;
        }

        $this->clock->modify('+7 days');
        $this->dispatcher->events = [];

        return $preorders;
    }

    public function testAReleaseOutIsNotGivenUp(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->release('deck');

        $this->expectExceptionObject(PreorderRefused::release('deck', ReleaseState::Released, 'be given up'));
        $this->preorders->cancel('deck');
    }

    public function testPostponingTellsTheBuyers(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        $release = $this->preorders->postpone('deck', new DateTimeImmutable('2027-06-01 UTC'));

        self::assertEquals(new DateTimeImmutable('2027-06-01 UTC'), $this->store->findRelease('deck')?->expectedOn());
        self::assertEquals($release, $this->store->findRelease('deck'));
        self::assertEquals([new ReleasePostponed('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-06-01 UTC'), $this->clock->now())], $this->dispatcher->events);
    }

    public function testLockingIsKept(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        self::assertSame(ReleaseState::Locked, $this->preorders->lock('deck')->state());
        self::assertEquals($this->clock->now(), $this->store->findRelease('deck')?->locksAt());
    }

    public function testWithoutADispatcherNothingIsTold(): void
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, noticePeriod: new DateInterval('PT0S'));
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->postpone('deck', new DateTimeImmutable('2027-04-01 UTC'));
        $preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $preorders->place(Orders::placed('2'), 'deck', Deposit::none());
        $preorders->withdraw('2');

        $this->billing->outcomes = ['1' => BillingOutcome::Unpaid];
        $preorders->release('deck');
        $preorders->confirmNotice('1');
        $preorders->release('deck');
        $preorders->announce('other', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->place(Orders::placed('3'), 'other', Deposit::none());
        $preorders->cancel('other');
        $preorders->announce('soft', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->scheduleLock('soft', new DateTimeImmutable('2027-02-01 UTC'));
        $preorders->lock('soft');
        $preorders->reopen('soft');

        self::assertSame([], $this->dispatcher->events);
        self::assertSame(PreorderState::Cancelled, $preorders->find('3')?->state());
        self::assertSame(ReleaseState::Announced, $preorders->findRelease('soft')?->state());
    }

    public function testABatchHoldsAHundredByDefault(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->announce('other', new DateTimeImmutable('2027-03-01 UTC'));

        for ($i = 1; $i <= 101; ++$i) {
            $this->preorders->place(Orders::placed('d'.$i), 'deck', Deposit::none());
            $this->preorders->place(Orders::placed('o'.$i), 'other', Deposit::none());
        }

        self::assertCount(100, $this->preorders->release('deck'));
        self::assertCount(1, $this->preorders->release('deck'));
        self::assertCount(100, $this->preorders->cancel('other'));
        self::assertCount(1, $this->preorders->cancel('other'));
    }

    public function testEveryCancelledPreorderIsReturned(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->place(Orders::placed('2'), 'deck', Deposit::none());

        self::assertSame(['1', '2'], $this->preorders->cancel('deck'));
    }

    public function testTheBalanceWaitsForTheNoticePeriod(): void
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, $this->dispatcher, new DateInterval('P1D'));
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        $this->clock->modify('+1 minute');
        $preorders->place(Orders::placed('2'), 'deck', Deposit::none());

        self::assertSame(['1', '2'], $preorders->release('deck'));
        self::assertSame([], $preorders->release('deck'));

        $this->clock->modify('+1 day -1 second');
        self::assertSame([], $preorders->release('deck'));

        $preorders->withdraw('2');
        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame([], $preorders->release('deck'));
        self::assertSame(['open 1 10:00', 'open 2 10:01', 'cancel 2 10:00', 'bill 1 10:01'], $this->billing->calls);
        self::assertSame(PreorderState::Withdrawn, $this->store->findPreorder('2')?->state());
    }

    public function testWithoutADispatcherThePreordersWaitForAConfirmationByHand(): void
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, noticePeriod: new DateInterval('PT0S'));
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame([], $preorders->release('deck'));

        self::assertEquals($this->clock->now(), $preorders->confirmNotice('1')->noticedAt());
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame(PreorderState::Billed, $this->store->findPreorder('1')?->state());
        self::assertSame([], $this->dispatcher->events);
    }

    public function testNoBalanceIsCalledWhenTheListenerOfTheNoticeFailed(): void
    {
        $preorders = $this->told('1', '2', '3');
        $failure = new RuntimeException('The mail server is down.');
        $asked = [];
        $this->dispatcher->listener = static function (object $event) use ($preorders, $failure, &$asked): void {
            if (!$event instanceof ReleaseNoticeDue) {
                return;
            }

            $asked[] = $event->orderNumber;
            match ($event->orderNumber) {
                '1' => throw $failure,
                '3' => throw new RuntimeException('Another failure.'),
                default => $preorders->confirmNotice($event->orderNumber),
            };
        };

        try {
            $preorders->release('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame(['1', '2', '3'], $asked);
        self::assertNull($this->store->findPreorder('1')?->noticeRequestedAt());

        // The listener works again: the notices that failed are asked for at the very next run.
        $asked = [];
        $this->dispatcher->listener = static function (object $event) use (&$asked): void {
            $asked[] = $event instanceof ReleaseNoticeDue ? $event->orderNumber : $event::class;
        };
        self::assertSame(['1', '3'], $preorders->release('deck'));
        self::assertSame(['1', '3'], $asked);

        $preorders->confirmNotice('1');
        $this->clock->modify('+7 days');
        self::assertSame(['3'], $preorders->release('deck'));
        self::assertSame(['1', '2'], $preorders->release('deck'));
        self::assertSame(PreorderState::Open, $this->store->findPreorder('3')?->state());
    }

    public function testANoticeNotConfirmedIsAskedForAgainAndItsPeriodStartsAtTheConfirmation(): void
    {
        $this->dispatcher->listener = null;
        $preorders = $this->told('1');

        self::assertSame(['1'], $preorders->release('deck'));
        self::assertEquals($this->clock->now(), $this->store->findPreorder('1')?->noticeRequestedAt());

        $this->clock->modify('+1 hour -1 second');
        self::assertSame([], $preorders->release('deck'));

        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame([], $preorders->release('deck'));
        self::assertCount(2, array_filter($this->dispatcher->events, static fn (object $event): bool => $event instanceof ReleaseNoticeDue));

        $this->clock->modify('+7 days');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame(PreorderState::Open, $this->store->findPreorder('1')?->state());

        $preorders->confirmNotice('1');
        $this->clock->modify('+7 days -1 second');
        self::assertSame([], $preorders->release('deck'));

        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame(PreorderState::Billed, $this->store->findPreorder('1')?->state());
        self::assertSame('PT1H', Preorders::DEFAULT_NOTICE_RETRY);
    }

    public function testASecondConfirmationChangesNothing(): void
    {
        $preorders = $this->told('1', '2');
        $preorders->release('deck');

        $noticedAt = $this->store->findPreorder('1')?->noticedAt();
        $preorders->withdraw('2');

        $this->clock->modify('+1 day');

        self::assertEquals($noticedAt, $preorders->confirmNotice('1')->noticedAt());
        self::assertSame(PreorderState::Withdrawn, $preorders->confirmNotice('2')->state());
    }

    public function testAPreorderWithdrawnByTheListenerThatFailsStaysWithdrawn(): void
    {
        $preorders = $this->told('1');
        $this->dispatcher->listener = static function (object $event) use ($preorders): void {
            if ($event instanceof ReleaseNoticeDue) {
                $preorders->withdraw($event->orderNumber);

                throw new RuntimeException('Failed after the withdrawal.');
            }
        };

        try {
            $preorders->release('deck');
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Failed after the withdrawal.', $runtimeException->getMessage());
        }

        self::assertSame(PreorderState::Withdrawn, $this->store->findPreorder('1')?->state());
    }

    public function testNoNoticeIsConfirmedBeforeTheReleaseIsOut(): void
    {
        $preorders = $this->told('1');

        $this->expectExceptionObject(PreorderRefused::release('deck', ReleaseState::Announced, 'have its notices confirmed'));
        $preorders->confirmNotice('1');
    }

    public function testTheTimeBeforeANoticeIsAskedForAgainIsPositive(): void
    {
        $this->expectExceptionObject(InvalidPreorder::because('The time before a notice is asked for again is positive.'));
        new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, noticeRetry: new DateInterval('PT0S'));
    }

    /**
     * The pre-orders of a release, with the notice period and the retry time of the bundle's defaults.
     */
    private function told(string ...$numbers): Preorders
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, $this->dispatcher, logger: $this->logger);
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        foreach ($numbers as $number) {
            $preorders->place(Orders::placed($number), 'deck', Deposit::none());
        }

        return $preorders;
    }

    public function testEveryBuyerIsToldBeforeAnyBalance(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        foreach (['1', '2', '3'] as $number) {
            $this->preorders->place(Orders::placed($number), 'deck', Deposit::none());
        }

        $placed = \count($this->dispatcher->events);

        do {
            $done = $this->preorders->release('deck', 1);
        } while ([] !== $done);

        self::assertSame(
            [ReleaseOut::class, ReleaseNoticeDue::class, ReleaseNoticeDue::class, ReleaseNoticeDue::class, PreorderBilled::class, PreorderBilled::class, PreorderBilled::class],
            array_map(static fn (object $event): string => $event::class, \array_slice($this->dispatcher->events, $placed)),
        );
    }

    public function testANegativeNoticePeriodIsRefused(): void
    {
        $period = new DateInterval('P1D');
        $period->invert = 1;

        $this->expectExceptionObject(InvalidPreorder::because('The notice period before the balance is called cannot be negative.'));
        new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, $this->dispatcher, $period);
    }

    public function testTheBalanceWaitsAWeekByDefault(): void
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock);
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        self::assertSame(['1'], $preorders->release('deck'));
        $preorders->confirmNotice('1');

        $this->clock->modify('+7 days -1 second');
        self::assertSame([], $preorders->release('deck'));

        $this->clock->modify('+1 second');
        self::assertSame(['1'], $preorders->release('deck'));
        self::assertSame('P7D', Preorders::DEFAULT_NOTICE_PERIOD);
    }

    public function testThePlacementAndEachChangeGuaranteeThePrice(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        self::assertEquals($this->cad(2_000), $this->preorders->place(Orders::placed('1', ['box' => 2]), 'deck', Deposit::none())->announcedTotal());

        $this->clock->modify('+1 hour');
        self::assertEquals($this->cad(3_000), $this->preorders->change(Orders::placed('1', ['box' => 3]))->announcedTotal());
        self::assertEquals($this->cad(1_000), $this->preorders->change(Orders::placed('1', ['box' => 1]))->announcedTotal());
        self::assertEquals($this->cad(1_000), $this->store->findPreorder('1')?->announcedTotal());
        self::assertSame(['open 1 10:00'], $this->billing->calls);
        self::assertSame(['1 20.00 10:00', '1 30.00 11:00', '1 10.00 11:00'], $this->billing->guarantees);
    }

    public function testWhatTheBuyerAddsIsGuaranteedAtItsPriceThen(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::priced('1', ['box' => [2, 1_000]]), 'deck', Deposit::none());

        self::assertEquals($this->cad(2_000), $this->preorders->change(Orders::priced('1', ['box' => [2, 1_200]]))->announcedTotal());
        self::assertEquals($this->cad(3_200), $this->preorders->change(Orders::priced('1', ['box' => [3, 1_200]]))->announcedTotal());
        self::assertEquals($this->cad(3_100), $this->preorders->change(Orders::priced('1', ['box' => [3, 900], 'cards' => [1, 400]]))->announcedTotal());
        self::assertEquals($this->cad(3_100), $this->preorders->change(Orders::priced('1', ['box' => [1, 5_000]]))->announcedTotal());
    }

    public function testWhatTheBuyerAddsCarriesItsShareOfTheTaxes(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::priced('1', ['box' => [1, 1_000]], 150), 'deck', Deposit::none());

        // 10.00 of 30.00 in items, a third of 33.01: 11.00 added to the 11.50 guaranteed.
        self::assertEquals($this->cad(2_250), $this->preorders->change(Orders::priced('1', ['box' => [1, 2_000], 'pdf' => [1, 1_000]], 301))->announcedTotal());

        // Two lines added before one kept: each counts.
        self::assertEquals($this->cad(2_550), $this->preorders->change(Orders::priced('1', ['cards' => [1, 200], 'dice' => [1, 100], 'box' => [1, 2_000], 'pdf' => [1, 1_000]], 0))->announcedTotal());

        // Free units add nothing.
        self::assertEquals($this->cad(2_550), $this->preorders->change(Orders::priced('1', ['box' => [1, 2_000], 'pdf' => [1, 1_000], 'pin' => [2, 0]], 301))->announcedTotal());
    }

    public function testAnOrderGivenAwayAnnouncesNoTotal(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::priced('1', ['box' => [1, 1_000]]), 'deck', Deposit::none());

        $this->expectExceptionObject(InvalidPreorder::because('The pre-order 1 announces a positive total, not 0.00.'));
        $this->preorders->change(Orders::priced('1', ['box' => [1, 0]]));
    }

    public function testTheBuyerIsAskedWhatTheCoreAsks(): void
    {
        $this->billing->due['9'] = $this->cad(700);

        self::assertEquals($this->cad(700), $this->preorders->amountDue(Orders::placed('9', ['box' => 3])));
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }

    public function testTheLockIsScheduledAndTheBuyersMayBeTold(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        $release = $this->preorders->scheduleLock('deck', new DateTimeImmutable('2027-02-01 UTC'));
        self::assertEquals($release, $this->store->findRelease('deck'));
        self::assertEquals(new DateTimeImmutable('2027-02-01 UTC'), $release->locksAt());

        $this->preorders->scheduleLock('deck', null);
        self::assertNull($this->store->findRelease('deck')?->locksAt());

        self::assertEquals([
            new ReleaseLockMoved('deck', null, new DateTimeImmutable('2027-02-01 UTC'), $this->clock->now()),
            new ReleaseLockMoved('deck', new DateTimeImmutable('2027-02-01 UTC'), null, $this->clock->now()),
        ], $this->dispatcher->events);
    }

    public function testALockedReleaseIsReopenedAndTakesPreordersAgain(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->lock('deck');

        $this->dispatcher->events = [];
        $this->clock->modify('+1 day');

        $release = $this->preorders->reopen('deck', new DateTimeImmutable('2027-02-01 UTC'));

        self::assertEquals($release, $this->store->findRelease('deck'));
        self::assertSame(ReleaseState::Announced, $release->state());
        self::assertEquals([new ReleaseReopened('deck', new DateTimeImmutable('2026-12-02 10:00:00 UTC'), new DateTimeImmutable('2027-02-01 UTC'))], $this->dispatcher->events);

        $this->preorders->change(Orders::placed('1', ['box' => 2]));
        $this->preorders->place(Orders::placed('2'), 'deck', Deposit::none());
        self::assertSame(PreorderState::Open, $this->preorders->find('2')?->state());
    }

    public function testAnOpenReleaseIsNotReopenedNorIsAnUnknownOne(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));

        try {
            $this->preorders->reopen('deck');
            self::fail('An open release was reopened.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertEquals(PreorderRefused::notLocked('deck'), $preorderRefused);
        }

        self::assertSame([], $this->dispatcher->events);
        $this->expectExceptionObject(PreorderRefused::unknownRelease('none'));
        $this->preorders->reopen('none');
    }

    public function testTheLockOfALockedReleaseIsNotMoved(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2026-12-01 10:00:00 UTC'));

        try {
            $this->preorders->scheduleLock('deck', new DateTimeImmutable('2027-02-01 UTC'));
            self::fail('The lock of a locked release was moved.');
        } catch (PreorderRefused $preorderRefused) {
            self::assertEquals(PreorderRefused::locked('deck'), $preorderRefused);
        }

        self::assertSame([], $this->dispatcher->events);
        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00:00 UTC'), $this->store->findRelease('deck')?->locksAt());
    }

    public function testTheBuyersAreRemindedWeeklyFromTwoWeeksBeforeTheLock(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-02-01 00:00:00 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());
        $this->preorders->place(Orders::placed('2'), 'deck', Deposit::none());
        $this->preorders->place(Orders::placed('3'), 'deck', Deposit::none());
        $this->preorders->stopReminders('3');

        $this->dispatcher->events = [];

        $this->clock->modify('2027-01-17 23:59:59.999999');
        self::assertSame([], $this->preorders->remind('deck'));

        $this->clock->modify('2027-01-18 00:00:00');
        self::assertSame(['1'], $this->preorders->remind('deck', 1));
        self::assertSame(['2'], $this->preorders->remind('deck', 1));
        self::assertSame([], $this->preorders->remind('deck'));
        self::assertEquals(new DateTimeImmutable('2027-01-18 00:00:00 UTC'), $this->preorders->find('1')?->remindedAt());

        $this->clock->modify('2027-01-24 23:59:59.999999');
        self::assertSame([], $this->preorders->remind('deck'));

        $this->clock->modify('2027-01-25 00:00:00');
        self::assertSame(['1', '2'], $this->preorders->remind('deck'));

        $this->clock->modify('2027-02-01 00:00:00');
        self::assertSame([], $this->preorders->remind('deck'));

        self::assertEquals([
            new LockReminderDue('1', 'deck', new DateTimeImmutable('2027-01-18 00:00:00 UTC')),
            new LockReminderDue('2', 'deck', new DateTimeImmutable('2027-01-18 00:00:00 UTC')),
            new LockReminderDue('1', 'deck', new DateTimeImmutable('2027-01-25 00:00:00 UTC')),
            new LockReminderDue('2', 'deck', new DateTimeImmutable('2027-01-25 00:00:00 UTC')),
        ], $this->dispatcher->events);
        self::assertTrue($this->store->findPreorder('3')?->remindersStopped());
        self::assertNull($this->store->findPreorder('3')->remindedAt());
    }

    public function testABuyerIsNotRemindedRightAfterPlacing(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2026-12-10 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        self::assertSame([], $this->preorders->remind('deck'));

        $this->clock->modify('+7 days');
        self::assertSame(['1'], $this->preorders->remind('deck'));
    }

    public function testNoReminderWithoutALockTimeOnceLockedOrOutOfOpenPreorders(): void
    {
        $this->preorders->announce('open', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'open', Deposit::none());
        $this->preorders->announce('locked', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-01-01 UTC'));
        $this->preorders->place(Orders::placed('2'), 'locked', Deposit::none());
        $this->preorders->announce('withdrawn', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-01-01 UTC'));
        $this->preorders->place(Orders::placed('3'), 'withdrawn', Deposit::none());
        $this->preorders->withdraw('3');

        $this->clock->modify('+20 days');
        $this->preorders->lock('locked');

        self::assertSame([], $this->preorders->remind('open'));
        self::assertSame([], $this->preorders->remind('locked'));
        self::assertSame([], $this->preorders->remind('withdrawn'));
    }

    public function testTheReminderIntervalAndLeadAreChosen(): void
    {
        $preorders = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, $this->dispatcher, reminderInterval: new DateInterval('P1D'), reminderLead: new DateInterval('PT0S'));
        $preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2026-12-05 10:00:00 UTC'));
        $preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        $this->dispatcher->events = [];

        $this->clock->modify('2026-12-05 09:59:59');
        self::assertSame([], $preorders->remind('deck'));

        $lead = new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, reminderInterval: new DateInterval('P1D'), reminderLead: new DateInterval('PT1S'));
        self::assertSame(['1'], $lead->remind('deck'));
        self::assertSame([], $lead->remind('deck'));
        self::assertSame([], $this->dispatcher->events);
    }

    /**
     * @return iterable<string, array{DateInterval, DateInterval, string}>
     */
    public static function badReminders(): iterable
    {
        $back = new DateInterval('P1D');
        $back->invert = 1;

        yield 'no interval' => [new DateInterval('PT0S'), new DateInterval('P14D'), 'The interval between two reminders is positive.'];
        yield 'a negative interval' => [$back, new DateInterval('P14D'), 'The interval between two reminders is positive.'];
        yield 'a negative lead' => [new DateInterval('PT1S'), $back, 'The reminders cannot start after the lock.'];
    }

    #[DataProvider('badReminders')]
    public function testTheRemindersRunDryAndStartBeforeTheLock(DateInterval $interval, DateInterval $lead, string $message): void
    {
        $this->expectExceptionObject(InvalidPreorder::because($message));
        new Preorders($this->store, $this->billing, new DirectUnitOfWork(), $this->clock, reminderInterval: $interval, reminderLead: $lead);
    }

    public function testRemindersComeInBatches(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'), new DateTimeImmutable('2027-02-01 UTC'));

        for ($i = 1; $i <= 101; ++$i) {
            $this->preorders->place(Orders::placed('d'.$i), 'deck', Deposit::none());
        }

        $this->clock->modify('2027-01-20');
        self::assertCount(100, $this->preorders->remind('deck'));
        self::assertCount(1, $this->preorders->remind('deck', 1_000));

        $this->expectExceptionObject(InvalidPreorder::because('Pre-orders are handled 1 to 1000 at a time, not 0.'));
        $this->preorders->remind('deck', 0);
    }

    public function testAnUnknownPreorderHasNoReminderToStop(): void
    {
        $this->expectExceptionObject(PreorderRefused::unknownPreorder('9'));
        $this->preorders->stopReminders('9');
    }

    public function testStoppingTheRemindersIsKept(): void
    {
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->preorders->place(Orders::placed('1'), 'deck', Deposit::none());

        self::assertTrue($this->preorders->stopReminders('1')->remindersStopped());
        self::assertTrue($this->store->findPreorder('1')?->remindersStopped());
    }
}
