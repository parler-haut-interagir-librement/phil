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
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
use Phil\PreordersBundle\Domain\Event\PreorderLapsed;
use Phil\PreordersBundle\Domain\Event\PreorderPlaced;
use Phil\PreordersBundle\Domain\Event\PreorderWithdrawn;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Phil\PreordersBundle\Domain\Event\ReleaseOut;
use Phil\PreordersBundle\Domain\Event\ReleasePostponed;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Pre-orders billed at release: a release is announced with an estimated date; orders wait for it, editable until it
 * locks, with a deposit due at once; when it comes out, each buyer is told, then their balances are called in batches,
 * never above the price guaranteed to them, a ceiling the commerce core applies. Lines delivered on purchase leave at
 * once, the others once billed.
 */
final readonly class Preorders
{
    public const int MAX_BATCH = 1_000;

    public const int DEFAULT_BATCH = 100;

    /** A week between the release notice and the balance, for the buyer to withdraw before being charged. */
    public const string DEFAULT_NOTICE_PERIOD = 'P7D';

    public function __construct(
        private PreorderStore $store,
        private DeferredBilling $billing,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private DateInterval $noticePeriod = new DateInterval(self::DEFAULT_NOTICE_PERIOD),
    ) {
        if (1 === $noticePeriod->invert) {
            throw InvalidPreorder::because('The notice period before the balance is called cannot be negative.');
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
        $this->dispatcher?->dispatch(new ReleasePostponed($key, $previous, $expectedOn));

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
     * Brings the release out, once, then handles up to `$limit` of its open pre-orders: first it tells their buyers
     * (`ReleaseNoticeDue`), batch after batch, then, once every buyer is told, it bills those told at least the notice
     * period ago. Called again, it handles the next ones; it returns an empty list once none is ready, the rest waiting
     * for the end of their notice period.
     *
     * @phpstan-impure
     *
     * @return list<string> the order numbers told, or billed, or lapsed for want of a deposit
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function release(string $key, int $limit = self::DEFAULT_BATCH): array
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

        $noticed = $this->notice($key, $now, $limit);

        return [] !== $noticed ? $noticed : $this->bill($key, $now, $limit);
    }

    /**
     * Gives the release up, once, and cancels up to `$limit` of its open pre-orders, as {@see release()} bills them.
     *
     * @phpstan-impure
     *
     * @return list<string> the order numbers cancelled
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function cancel(string $key, int $limit = self::DEFAULT_BATCH): array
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

        $done = [];

        foreach ($this->store->openPreorders($key, $limit) as $orderNumber) {
            $preorder = $this->preorder($orderNumber);
            $preorder->cancel($now);
            $this->billing->cancel($orderNumber, $now);
            $this->store->savePreorder($preorder);
            $this->dispatcher?->dispatch(new PreorderCancelled($orderNumber, $key, $now));
            $done[] = $orderNumber;
        }

        return $done;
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

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function notice(string $key, DateTimeImmutable $now, int $limit): array
    {
        $noticed = $this->store->unnoticedPreorders($key, $limit);

        foreach ($noticed as $orderNumber) {
            $preorder = $this->preorder($orderNumber);
            $preorder->notice($now);
            $this->store->savePreorder($preorder);
            $this->dispatcher?->dispatch(new ReleaseNoticeDue($orderNumber, $key, $now));
        }

        return $noticed;
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function bill(string $key, DateTimeImmutable $now, int $limit): array
    {
        $billed = $this->store->noticedPreorders($key, $now->sub($this->noticePeriod), $limit);

        foreach ($billed as $orderNumber) {
            $preorder = $this->preorder($orderNumber);

            if (BillingOutcome::Unpaid === $this->billing->bill($orderNumber, $now)) {
                $this->billing->cancel($orderNumber, $now);
                $preorder->lapse($now);
                $event = new PreorderLapsed($orderNumber, $key, $now);
            } else {
                $preorder->bill($now);
                $event = new PreorderBilled($orderNumber, $key, $now);
            }

            $this->store->savePreorder($preorder);
            $this->dispatcher?->dispatch($event);
        }

        return $billed;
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
