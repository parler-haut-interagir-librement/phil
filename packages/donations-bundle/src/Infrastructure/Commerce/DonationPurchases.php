<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Money;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Records the gifts of an order once it is paid in full: at each `OrderPurchased` of phil/commerce-bundle, every line
 * of type `donation` becomes a `Donation`, received when the order was paid. The first gift of a monthly line opens
 * its pledge, which a `PledgeBilling` may then charge; a later charge, by a line of the pledge or by one `PledgeCharges`
 * recognizes, moves the pledge to its next month. Recording the same order again records nothing more, and opens the
 * billing of its pledge again when the application could not commit it the first time.
 *
 * The money is the customer's once paid: a gift is recorded even when its fund was closed since the cart.
 */
final readonly class DonationPurchases
{
    public function __construct(
        private OrderRepository $orders,
        private DonationRepository $donations,
        private PledgeRepository $pledges,
        private ?EventDispatcherInterface $events = null,
        private ?PledgeBilling $billing = null,
        private ?PledgeCharges $charges = null,
    ) {
    }

    /**
     * @return list<Donation> the gifts recorded now, none for an order recorded before
     *
     * @phpstan-impure the answer follows the stored gifts, which this call changes
     */
    public function __invoke(OrderPurchased $event): array
    {
        $order = $this->orders->find($event->orderNumber);

        if (!$order instanceof Order) {
            return [];
        }

        $recorded = [];
        $position = 0;

        foreach ($order->lines() as $line) {
            ++$position;
            $gift = $this->giftOf($order, $line);

            if (null === $gift) {
                continue;
            }

            [$named, $amount] = $gift;

            if ($this->donations->find(Donation::idFor($order->number, $position)) instanceof Donation) {
                $this->restoreBilling($named, $order, $line);

                continue;
            }

            [$pledge, $opens] = $this->pledgeOf($named, $order, $line, $amount, $event);
            $donation = $this->donation($order, $position, $named, $amount, $pledge, $line->configuration, $event);
            $this->donations->add($donation);
            $recorded[] = $donation;
            $this->events?->dispatch(new DonationReceived($donation->id, $donation->fund, $donation->orderNumber, $donation->pledge, $opens, $donation->receivedAt));
        }

        return $recorded;
    }

    /**
     * What the line gives to and how much, or null when it gives nothing.
     *
     * @return array{DonationLine, Money}|null
     */
    private function giftOf(Order $order, OrderLine $line): ?array
    {
        if (DonationLine::TYPE === $line->reference->type) {
            $named = DonationLine::parse($line->reference->id);
            $amount = $this->amountOf($line);

            return $named instanceof DonationLine && $amount instanceof Money ? [$named, $amount] : null;
        }

        $charge = $this->charges?->chargeOf($order, $line);

        return $charge instanceof PledgeCharge && $charge->amount->isPositive() ? [DonationLine::renewal($charge->pledge), $charge->amount] : null;
    }

    /**
     * The amount chosen on the line, times its quantity, or null when it holds none. Commerce checked the amount
     * against the options of the line when it was added: digits of minor units within the fund's bounds.
     */
    private function amountOf(OrderLine $line): ?Money
    {
        $chosen = $line->configuration->value(DonationSellables::AMOUNT);

        return $chosen instanceof OptionValue ? Money::of((int) $chosen->value, $line->unitPrice->currency)->multiply($line->quantity) : null;
    }

    /**
     * The pledge the gift opens or charges, and whether it opens it; none for a one-time gift.
     *
     * @return array{string|Pledge|null, bool} the identifier alone for a pledge no longer stored
     */
    private function pledgeOf(DonationLine $named, Order $order, OrderLine $line, Money $amount, OrderPurchased $event): array
    {
        if (Frequency::OneTime === $named->frequency) {
            return [null, false];
        }

        if (null !== $named->pledge) {
            $pledge = $this->pledges->find($named->pledge);

            if ($pledge instanceof Pledge) {
                $pledge->recordCharge($event->occurredAt());
                $this->pledges->add($pledge);
            }

            return [$pledge ?? $named->pledge, false];
        }

        $id = Pledge::idFor($order->number, $named->fund);

        $known = $this->pledges->find($id);

        if ($known instanceof Pledge) {
            return [$known, false];
        }

        $pledge = new Pledge($id, $named->fund, $amount, $order->customer(), $event->occurredAt(), $this->isAnonymous($line->configuration));
        $pledge->billThrough($this->billing?->open($pledge, $line->description));

        $this->pledges->add($pledge);

        return [$pledge, true];
    }

    /**
     * The gifts are written at once, while what bills their pledge waits for the application's commit. When that commit
     * failed, the payment comes again and the pledge names a billing nobody stored: it would never be charged.
     */
    private function restoreBilling(DonationLine $named, Order $order, OrderLine $line): void
    {
        if (!$this->billing instanceof PledgeBilling || Frequency::Monthly !== $named->frequency) {
            return;
        }

        $pledge = $this->pledges->find(Pledge::idFor($order->number, $named->fund));

        if (!$pledge instanceof Pledge || PledgeStatus::Active !== $pledge->status() || null === $pledge->subscription() || 1 !== $pledge->charges()) {
            return;
        }

        $billedBy = $this->billing->open($pledge, $line->description);

        if ($billedBy !== $pledge->subscription()) {
            $pledge->billThrough($billedBy);
            $this->pledges->add($pledge);
        }
    }

    private function donation(Order $order, int $position, DonationLine $named, Money $amount, string|Pledge|null $pledge, LineConfiguration $options, OrderPurchased $event): Donation
    {
        $message = $options->value(DonationSellables::MESSAGE)?->value;

        return new Donation(
            Donation::idFor($order->number, $position),
            $named->fund,
            $amount,
            $named->frequency,
            $order->number,
            $order->customer() ?? ($pledge instanceof Pledge ? $pledge->customer : null),
            $event->occurredAt(),
            $pledge instanceof Pledge ? $pledge->id : $pledge,
            $this->tributeOf($options),
            $message,
            'public' === $options->value(DonationSellables::MESSAGE_VISIBILITY)?->value,
            // A later charge carries no choice of its own: the donor's first one holds.
            $this->isAnonymous($options) || ($pledge instanceof Pledge && $pledge->anonymous),
        );
    }

    private function isAnonymous(LineConfiguration $options): bool
    {
        return 'yes' === $options->value(DonationSellables::ANONYMOUS)?->value;
    }

    /**
     * The name the gift is made in, without its address when the address is not one, and none without a kind and a
     * name: a tribute half filled in is a donor's slip, not a reason to refuse a gift already paid.
     */
    private function tributeOf(LineConfiguration $options): ?Tribute
    {
        $kind = TributeKind::tryFrom((string) $options->value(DonationSellables::TRIBUTE)?->value);
        $name = $options->value(DonationSellables::TRIBUTE_NAME)?->value;

        if (null === $kind || null === $name) {
            return null;
        }

        // A dot stuck between two words would make a link in the notice; the space keeps the name of a gift already paid.
        $name = Tribute::spaced($name);

        try {
            return new Tribute($kind, $name, $options->value(DonationSellables::TRIBUTE_NOTIFY)?->value);
        } catch (DonationRefused) {
            try {
                return new Tribute($kind, $name);
            } catch (DonationRefused) {
                return null;
            }
        }
    }
}
