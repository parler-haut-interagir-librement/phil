<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Port\BillingOutcome;
use Phil\PreordersBundle\Application\Port\DeferredBilling;
use Phil\PreordersBundle\Application\Port\UnitOfWork;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Event\LockReminderDue;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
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
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pre-orders billed at release: a release is announced with an estimated date; orders wait for it, editable until it
 * locks, with a deposit due at once, their buyers reminded as the lock draws near; the lock, a soft close, may be moved
 * or undone until the release comes out; when it comes out, each buyer is told, then their balances are called in batches,
 * never above the price guaranteed to them, a ceiling the commerce core applies. Lines delivered on purchase leave at
 * once, the others once billed.
 *
 * A balance is called only once the application confirmed the release notice of its buyer, {@see confirmNotice()}. A
 * pre-order billed, lapsed or cancelled is told until it confirmed it, {@see confirmBilling()} and
 * {@see confirmCancellation()}.
 */
final readonly class Preorders
{
    public const int MAX_BATCH = 1_000;

    public const int DEFAULT_BATCH = 100;

    /** A week between the release notice and the balance, for the buyer to withdraw before being charged. */
    public const string DEFAULT_NOTICE_PERIOD = 'P7D';

    /** Gamefound's default: a reminder a week at most. */
    public const string DEFAULT_REMINDER_INTERVAL = 'P7D';

    /** The reminders start two weeks before the lock, as Gamefound announces its soft close. */
    public const string DEFAULT_REMINDER_LEAD = 'P14D';

    /** Long enough for a queue to send a notice and confirm it, short enough for a daily run to ask again. */
    public const string DEFAULT_NOTICE_RETRY = 'PT1H';

    public function __construct(
        private PreorderStore $store,
        private DeferredBilling $billing,
        private UnitOfWork $unitOfWork,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private DateInterval $noticePeriod = new DateInterval(self::DEFAULT_NOTICE_PERIOD),
        private DateInterval $reminderInterval = new DateInterval(self::DEFAULT_REMINDER_INTERVAL),
        private DateInterval $reminderLead = new DateInterval(self::DEFAULT_REMINDER_LEAD),
        private DateInterval $noticeRetry = new DateInterval(self::DEFAULT_NOTICE_RETRY),
        private ?LoggerInterface $logger = null,
    ) {
        if (1 === $noticePeriod->invert) {
            throw InvalidPreorder::because('The notice period before the balance is called cannot be negative.');
        }

        // An empty interval would take the same buyers at every batch: remind() and release() would never run dry.
        $origin = new DateTimeImmutable('@0');

        if ($origin->add($reminderInterval) <= $origin) {
            throw InvalidPreorder::because('The interval between two reminders is positive.');
        }

        if ($origin->add($noticeRetry) <= $origin) {
            throw InvalidPreorder::because('The time before a notice is asked for again is positive.');
        }

        if (1 === $reminderLead->invert) {
            throw InvalidPreorder::because('The reminders cannot start after the lock.');
        }
    }

    /**
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function announce(string $key, DateTimeImmutable $expectedOn, ?DateTimeImmutable $locksAt = null): Release
    {
        if ($this->store->findRelease($key) instanceof Release) {
            throw PreorderRefused::releaseExists($key);
        }

        $release = Release::announce($key, $expectedOn, $locksAt);
        $this->store->saveRelease($release);

        return $release;
    }

    /**
     * @throws PreorderRefused
     */
    public function postpone(string $key, DateTimeImmutable $expectedOn): Release
    {
        $release = $this->releaseOf($key);
        $previous = $release->expectedOn();
        $release->postpone($expectedOn);
        $this->store->saveRelease($release);
        $this->dispatcher?->dispatch(new ReleasePostponed($key, $previous, $expectedOn, $this->clock->now()));

        return $release;
    }

    /**
     * Closes the pre-orders of the release now, before it comes out.
     *
     * @throws PreorderRefused
     */
    public function lock(string $key): Release
    {
        $release = $this->releaseOf($key);
        $release->lock($this->clock->now());

        $this->store->saveRelease($release);

        return $release;
    }

    /**
     * Sets, moves or clears the lock time of a release still open: the soft close shown to the buyers.
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function scheduleLock(string $key, ?DateTimeImmutable $locksAt): Release
    {
        $release = $this->releaseOf($key);
        $previous = $release->locksAt();
        $now = $this->clock->now();
        $release->scheduleLock($locksAt, $now);
        $this->store->saveRelease($release);
        $this->dispatcher?->dispatch(new ReleaseLockMoved($key, $previous, $locksAt, $now));

        return $release;
    }

    /**
     * Undoes the lock of the release, by hand or by time, before it comes out: its pre-orders are taken and changed
     * again until `$locksAt`, or until locked by hand when null.
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function reopen(string $key, ?DateTimeImmutable $locksAt = null): Release
    {
        $now = $this->clock->now();
        $release = $this->releaseOf($key);
        $release->reopen($locksAt, $now);

        $this->store->saveRelease($release);
        $this->dispatcher?->dispatch(new ReleaseReopened($key, $now, $locksAt));

        return $release;
    }

    /**
     * Reminds up to `$limit` buyers of the open release that it locks soon (`LockReminderDue`): from the reminder lead
     * before its lock time, at most once per reminder interval counted from the placement, never those who stopped
     * the reminders. Called again, it reminds the next ones; it returns an empty list once none is due, or when the
     * release has no lock time, is locked, or is not within the lead.
     *
     * @phpstan-impure
     *
     * @return list<string> the order numbers reminded
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function remind(string $key, int $limit = self::DEFAULT_BATCH): array
    {
        $this->checkLimit($limit);
        $now = $this->clock->now();
        $release = $this->releaseOf($key);
        $locksAt = $release->locksAt();

        if (!$locksAt instanceof DateTimeImmutable || $release->isLockedAt($now) || $now < $locksAt->sub($this->reminderLead)) {
            return [];
        }

        $reminded = $this->store->remindablePreorders($key, $now->sub($this->reminderInterval), $limit);

        foreach ($reminded as $orderNumber) {
            $preorder = $this->preorder($orderNumber);
            $preorder->remind($now);
            $this->store->savePreorder($preorder);
            $this->dispatcher?->dispatch(new LockReminderDue($orderNumber, $key, $now));
        }

        return $reminded;
    }

    /**
     * The buyer unsubscribes from the reminders of the pre-order.
     *
     * @throws PreorderRefused
     */
    public function stopReminders(string $orderNumber): Preorder
    {
        $preorder = $this->preorder($orderNumber);
        $preorder->stopReminders();

        $this->store->savePreorder($preorder);

        return $preorder;
    }

    /**
     * Makes the placed order a pre-order of the release and opens its deferred sale: the deposit is due now, the
     * balance at release, never above the total announced now.
     *
     * @param list<string> $deliveredOnPurchase the sellable references of the lines that leave at once
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function place(Order $order, string $releaseKey, Deposit $deposit, array $deliveredOnPurchase = []): Preorder
    {
        $now = $this->clock->now();
        $this->open($this->releaseOf($releaseKey), $now, 'take pre-orders');

        if ($this->store->findPreorder($order->number) instanceof Preorder) {
            throw PreorderRefused::alreadyPreordered($order->number);
        }

        $preorder = Preorder::place($order->number, $releaseKey, $this->lines($order, $deliveredOnPurchase), $order->total(), $now);
        $this->billing->open($order, $deposit, $now);
        $this->billing->guaranteePrice($order, $preorder->announcedTotal(), $now);

        $this->store->savePreorder($preorder);
        $this->dispatcher?->dispatch(new PreorderPlaced($order->number, $releaseKey, $now));

        return $preorder;
    }

    /**
     * Follows the order after the buyer changed it, until the release locks: its new total is announced. What was
     * already ordered keeps the lowest total announced for it; what the buyer adds is guaranteed at its price now, its
     * share of the new total, taxes and adjustments included.
     *
     * @param list<string> $deliveredOnPurchase the sellable references of the lines that leave at once
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function change(Order $order, array $deliveredOnPurchase = []): Preorder
    {
        $now = $this->clock->now();
        $preorder = $this->preorder($order->number);
        $this->open($this->releaseOf($preorder->releaseKey), $now, 'change its pre-orders');
        $lines = $this->lines($order, $deliveredOnPurchase);
        $preorder->change($lines, $order->total(), $this->addedShare($order, $preorder->addedUnits($lines)));
        $this->billing->guaranteePrice($order, $preorder->announcedTotal(), $now);
        $this->store->savePreorder($preorder);

        return $preorder;
    }

    /**
     * The buyer gives the pre-order up before it is billed: locked or not, and after the release notice.
     *
     * @throws PreorderRefused
     */
    public function withdraw(string $orderNumber): Preorder
    {
        $now = $this->clock->now();
        $preorder = $this->preorder($orderNumber);
        $preorder->withdraw($now);

        $this->billing->cancel($orderNumber, $now);
        $this->store->savePreorder($preorder);
        $this->dispatcher?->dispatch(new PreorderWithdrawn($orderNumber, $preorder->releaseKey, $now));

        return $preorder;
    }

    /**
     * The application took charge of the release notice of the pre-order: its notice period starts now. Called once the
     * notice is sent, or handed to a service that answers for it, not when it is only queued. A second call, or one for
     * a pre-order closed meanwhile, changes nothing, for a message delivered twice.
     *
     * @throws PreorderRefused when the order is no pre-order, or its release is not out
     */
    public function confirmNotice(string $orderNumber): Preorder
    {
        $preorder = $this->preorder($orderNumber);
        $release = $this->releaseOf($preorder->releaseKey);

        if (ReleaseState::Released !== $release->state()) {
            throw PreorderRefused::release($release->key, $release->state(), 'have its notices confirmed');
        }

        if ($preorder->awaitsNotice()) {
            $preorder->notice($this->clock->now());
            $this->store->savePreorder($preorder);
        }

        return $preorder;
    }

    /**
     * The application took charge of the cancellation of the pre-order, its refund included: `PreorderCancelled` is not
     * dispatched again for it. Called once the refund is made, or handed to a service that answers for it. A second call
     * changes nothing, for a message delivered twice.
     *
     * @throws PreorderRefused when the order is no pre-order, or a pre-order not cancelled
     */
    public function confirmCancellation(string $orderNumber): Preorder
    {
        $preorder = $this->preorder($orderNumber);
        $preorder->confirmCancellation();

        $this->store->savePreorder($preorder);

        return $preorder;
    }

    /**
     * The application took charge of the pre-order billed, or lapsed: `PreorderBilled`, or `PreorderLapsed`, is not
     * dispatched again for it. Called once the balance is charged, or handed to a service that answers for it. A second
     * call changes nothing, for a message delivered twice.
     *
     * @throws PreorderRefused when the order is no pre-order, or a pre-order neither billed nor lapsed
     */
    public function confirmBilling(string $orderNumber): Preorder
    {
        $preorder = $this->preorder($orderNumber);
        $preorder->confirmBilling();

        $this->store->savePreorder($preorder);

        return $preorder;
    }

    /**
     * Brings the release out, once, then handles up to `$limit` of its open pre-orders: first it asks for the notice of
     * their buyers (`ReleaseNoticeDue`), batch after batch, then it bills those whose notice was confirmed at least the
     * notice period ago, each told by `PreorderBilled`, or `PreorderLapsed`, once written. A notice not confirmed is asked
     * for again after the retry time, and its balance waits. When none is ready, it tells again up to `$limit` pre-orders
     * billed or lapsed that the application did not confirm after the retry time. Called again, it handles the next ones;
     * it returns an empty list once none is left.
     *
     * A pre-order that fails, whether its balance cannot be called or a listener throws, stops no other one of the batch.
     * Each failure is logged. Without `$failures`, the first one is thrown last. With it, the failures are added to it
     * and nothing is thrown for them: given to every call of a run, it keeps a pre-order that fails from being taken
     * again and again in place of the next ones. What failed is tried again by the calls that do not hold it.
     *
     * @phpstan-impure
     *
     * @return list<string> the order numbers whose notice was asked for, or billed, or lapsed for want of a deposit, or told again, those added to `$failures` included
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function release(string $key, int $limit = self::DEFAULT_BATCH, ?PreorderFailures $failures = null): array
    {
        $this->checkLimit($limit);
        $now = $this->clock->now();
        $release = $this->releaseOf($key);

        if ($release->state()->isPending()) {
            $release->release($now);
            $this->store->saveRelease($release);
            $this->dispatcher?->dispatch(new ReleaseOut($key, $now));
        } elseif (ReleaseState::Released !== $release->state()) {
            throw PreorderRefused::release($key, $release->state(), 'come out');
        }

        $failed = $failures ?? new PreorderFailures();
        $handled = $this->notice($key, $now, $limit, $failed);

        if ([] === $handled) {
            $handled = $this->bill($key, $now, $limit, $failed);
        }

        if (!$failures instanceof PreorderFailures && $failed->first() instanceof Throwable) {
            // What keeps failing must not hold the charge of the balances already called.
            $this->tellBillings($key, $now, $limit, $failed);

            throw $failed->first();
        }

        return $handled;
    }

    /**
     * Gives the release up, once, and cancels up to `$limit` of its open pre-orders, each told by `PreorderCancelled`
     * once written. When none is open, it tells again up to `$limit` cancellations the application did not confirm after
     * the retry time. It returns an empty list once neither is left.
     *
     * A pre-order that fails stops no other one of the batch, and `$failures` works as in {@see release()}.
     *
     * @phpstan-impure
     *
     * @return list<string> the order numbers cancelled, or told again, those added to `$failures` included
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function cancel(string $key, int $limit = self::DEFAULT_BATCH, ?PreorderFailures $failures = null): array
    {
        $this->checkLimit($limit);
        $now = $this->clock->now();
        $release = $this->releaseOf($key);

        if ($release->state()->isPending()) {
            $release->cancel();
            $this->store->saveRelease($release);
        } elseif (ReleaseState::Cancelled !== $release->state()) {
            throw PreorderRefused::release($key, $release->state(), 'be given up');
        }

        $failed = $failures ?? new PreorderFailures();
        $handled = $this->take(fn (int $limit): array => $this->store->openPreorders($key, $limit), $limit, $failed);

        if ([] === $handled) {
            $handled = $this->tellCancellations($key, $now, $limit, $failed);
        } else {
            $this->tell($handled, $now, $failed, function (string $orderNumber) use ($now): void {
                $this->cancelPreorder($orderNumber, $now);
            });
        }

        if (!$failures instanceof PreorderFailures && $failed->first() instanceof Throwable) {
            // What keeps failing must not hold the refund of the pre-orders already cancelled.
            $this->tellCancellations($key, $now, $limit, $failed);

            throw $failed->first();
        }

        return $handled;
    }

    public function find(string $orderNumber): ?Preorder
    {
        return $this->store->findPreorder($orderNumber);
    }

    public function findRelease(string $key): ?Release
    {
        return $this->store->findRelease($key);
    }

    /**
     * What the buyer is asked now: what the core asks, which applies the price guarantee itself.
     */
    public function amountDue(Order $order): Money
    {
        return $this->billing->amountDue($order);
    }

    /**
     * Whether the line of this reference may leave now. An order that is no pre-order is not held back.
     */
    public function mayDeliver(string $orderNumber, string $reference): bool
    {
        return $this->store->findPreorder($orderNumber)?->mayDeliver($reference) ?? true;
    }

    private function cancelPreorder(string $orderNumber, DateTimeImmutable $now): void
    {
        $this->unitOfWork->transactional(function () use ($orderNumber, $now): void {
            $preorder = $this->preorder($orderNumber);
            $preorder->cancel($now);

            $this->billing->cancel($orderNumber, $now);
            $this->store->savePreorder($preorder);
        });
    }

    /**
     * The next pre-orders of a list of the store, without those that failed in this run. As many more are read as failed:
     * left at the head of the list, they would hide the next ones.
     *
     * @param callable(positive-int): list<string> $read
     * @param int<1, 1000>                         $limit
     *
     * @return list<string>
     */
    private function take(callable $read, int $limit, PreorderFailures $failures): array
    {
        $kept = array_filter($read($limit + \count($failures)), static fn (string $orderNumber): bool => !$failures->contains($orderNumber));

        return \array_slice($kept, 0, $limit);
    }

    private function failed(string $orderNumber, Throwable $throwable, PreorderFailures $failures): void
    {
        $failures->add($orderNumber, $throwable);
        $this->logger?->error('The pre-order "{order}" failed; the next run tries it again.', ['order' => $orderNumber, 'exception' => $throwable]);
    }

    /**
     * Tells the application of each pre-order, closed first by `$close` when given.
     *
     * @param list<string>                  $orderNumbers
     * @param (callable(string): void)|null $close
     */
    private function tell(array $orderNumbers, DateTimeImmutable $now, PreorderFailures $failures, ?callable $close = null): void
    {
        foreach ($orderNumbers as $orderNumber) {
            try {
                if (null !== $close) {
                    $close($orderNumber);
                }

                $this->tellOne($orderNumber, $now);
            } catch (Throwable $throwable) {
                $this->failed($orderNumber, $throwable, $failures);
            }
        }
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function tellBillings(string $key, DateTimeImmutable $now, int $limit, PreorderFailures $failures): array
    {
        $billed = $this->take(fn (int $limit): array => $this->store->unconfirmedBillings($key, $now, $limit), $limit, $failures);
        $this->tell($billed, $now, $failures);

        return $billed;
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function tellCancellations(string $key, DateTimeImmutable $now, int $limit, PreorderFailures $failures): array
    {
        $cancelled = $this->take(fn (int $limit): array => $this->store->unconfirmedCancellations($key, $now, $limit), $limit, $failures);
        $this->tell($cancelled, $now, $failures);

        return $cancelled;
    }

    /**
     * The retry is written before the event leaves, for a process stopped meanwhile. The event keeps the time the
     * pre-order was closed, however often it is told.
     *
     * @throws Throwable what a listener threw
     */
    private function tellOne(string $orderNumber, DateTimeImmutable $now): void
    {
        $preorder = $this->retry($orderNumber, $now->add($this->noticeRetry));

        if (!$preorder instanceof Preorder) {
            return;
        }

        $event = match ($preorder->state()) {
            PreorderState::Billed => PreorderBilled::class,
            PreorderState::Lapsed => PreorderLapsed::class,
            default => PreorderCancelled::class,
        };

        try {
            $this->dispatcher?->dispatch(new $event($orderNumber, $preorder->releaseKey, $preorder->closedAt() ?? $now));
        } catch (Throwable $throwable) {
            $this->retry($orderNumber, $now);

            throw $throwable;
        }
    }

    /**
     * Reads the pre-order again: the application may have confirmed it meanwhile.
     *
     * @return Preorder|null null when it is confirmed
     */
    private function retry(string $orderNumber, DateTimeImmutable $dueAt): ?Preorder
    {
        $preorder = $this->preorder($orderNumber);

        if ($preorder->awaitsCancellationNotice()) {
            $preorder->retryCancellationNotice($dueAt);
        } elseif ($preorder->awaitsBillingNotice()) {
            $preorder->retryBillingNotice($dueAt);
        } else {
            return null;
        }

        $this->store->savePreorder($preorder);

        return $preorder;
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function notice(string $key, DateTimeImmutable $now, int $limit, PreorderFailures $failures): array
    {
        $requestedBy = $now->sub($this->noticeRetry);
        $asked = $this->take(fn (int $limit): array => $this->store->unnoticedPreorders($key, $requestedBy, $limit), $limit, $failures);

        foreach ($asked as $orderNumber) {
            $this->noticeRequested($orderNumber, $now);

            try {
                $this->dispatcher?->dispatch(new ReleaseNoticeDue($orderNumber, $key, $now));
            } catch (Throwable $throwable) {
                $this->failed($orderNumber, $throwable, $failures);
                $this->noticeRequested($orderNumber, null);
            }
        }

        return $asked;
    }

    /**
     * Reads the pre-order again: a listener may have confirmed its notice, or withdrawn it.
     */
    private function noticeRequested(string $orderNumber, ?DateTimeImmutable $at): void
    {
        $preorder = $this->preorder($orderNumber);

        if ($preorder->awaitsNotice()) {
            $preorder->requestNotice($at);
            $this->store->savePreorder($preorder);
        }
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function bill(string $key, DateTimeImmutable $now, int $limit, PreorderFailures $failures): array
    {
        $noticedBy = $now->sub($this->noticePeriod);
        $noticed = $this->take(fn (int $limit): array => $this->store->noticedPreorders($key, $noticedBy, $limit), $limit, $failures);

        if ([] === $noticed) {
            return $this->tellBillings($key, $now, $limit, $failures);
        }

        $this->tell($noticed, $now, $failures, function (string $orderNumber) use ($now): void {
            $this->billPreorder($orderNumber, $now);
        });

        return $noticed;
    }

    private function billPreorder(string $orderNumber, DateTimeImmutable $now): void
    {
        $this->unitOfWork->transactional(function () use ($orderNumber, $now): void {
            $preorder = $this->preorder($orderNumber);

            if (BillingOutcome::Unpaid === $this->billing->bill($orderNumber, $now)) {
                $this->billing->cancel($orderNumber, $now);
                $preorder->lapse($now);
            } else {
                $preorder->bill($now);
            }

            $this->store->savePreorder($preorder);
        });
    }

    private function releaseOf(string $key): Release
    {
        return $this->store->findRelease($key) ?? throw PreorderRefused::unknownRelease($key);
    }

    private function preorder(string $orderNumber): Preorder
    {
        return $this->store->findPreorder($orderNumber) ?? throw PreorderRefused::unknownPreorder($orderNumber);
    }

    private function open(Release $release, DateTimeImmutable $at, string $step): void
    {
        if (!$release->state()->isPending()) {
            throw PreorderRefused::release($release->key, $release->state(), $step);
        }

        if ($release->isLockedAt($at)) {
            throw PreorderRefused::locked($release->key);
        }
    }

    /**
     * @param list<string> $deliveredOnPurchase
     *
     * @return list<PreorderLine>
     */
    private function lines(Order $order, array $deliveredOnPurchase): array
    {
        $lines = [];

        foreach ($order->lines() as $line) {
            $reference = $line->reference->value();
            $lines[] = new PreorderLine($reference, $line->quantity, \in_array($reference, $deliveredOnPurchase, true) ? Delivery::OnPurchase : Delivery::OnRelease);
        }

        $unknown = array_diff($deliveredOnPurchase, array_map(static fn (PreorderLine $line): string => $line->reference, $lines));

        if ([] !== $unknown) {
            throw InvalidPreorder::because(\sprintf('The order %s has no line %s to deliver on purchase.', $order->number, implode(', ', $unknown)));
        }

        return $lines;
    }

    /**
     * The share of the order's total for the added units, by their part of the items' total, rounded down.
     *
     * @param array<string, positive-int> $addedUnits
     */
    private function addedShare(Order $order, array $addedUnits): Money
    {
        $added = 0;

        foreach ($order->lines() as $line) {
            $added += $line->unitPrice->minorUnits * ($addedUnits[$line->reference->value()] ?? 0);
        }

        $total = $order->total();

        // Prices are never negative: with nothing added, the items' total may be zero, which allocate() refuses.
        if (0 === $added) {
            return Money::zero($total->currency);
        }

        return $total->allocate($added, $order->itemsTotal()->minorUnits - $added)[0];
    }

    /**
     * @phpstan-assert int<1, 1000> $limit
     */
    private function checkLimit(int $limit): void
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidPreorder::because(\sprintf('Pre-orders are handled 1 to %d at a time, not %d.', self::MAX_BATCH, $limit));
        }
    }
}
