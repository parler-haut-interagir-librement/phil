<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Event\DonationRefunded;
use Phil\DonationsBundle\Domain\Fund\Share;
use Phil\Money\Money;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Takes a refund off the gifts of its order: the event does not say which line was refunded, so each line, a tip to the
 * platform included, gives back the same part of its amount as the order gave back of its total.
 *
 * That part is counted from every refund of the order executed so far, not from the last alone: roundings never add up,
 * an order refunded in full leaves nothing of its gifts, and the same refund told twice is taken once.
 */
final readonly class DonationRefunds
{
    public function __construct(
        private DonationRepository $donations,
        private OrderRepository $orders,
        private PaymentRepository $payments,
        private RefundRepository $refunds,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @return Money what was taken off the gifts now
     *
     * @phpstan-impure the answer follows the stored gifts, which this call changes
     */
    public function __invoke(OrderRefunded $event): Money
    {
        $taken = Money::zero($event->amount->currency);
        $total = $this->orders->find($event->orderNumber)?->total();

        if (!$total instanceof Money || !$total->isPositive()) {
            return $taken;
        }

        $refunded = min($this->refunded($event), $total->minorUnits);

        foreach ($this->donations->ofOrder($event->orderNumber) as $donation) {
            $part = Money::zero($taken->currency);
            $changed = $this->donations->change($donation->id, static function (Donation $donation) use ($refunded, $total, &$part): void {
                $part = $donation->refund(Share::of($donation->amount, $refunded, $total->minorUnits)->subtract($donation->refunded()));
            });

            if ($changed instanceof Donation && $part->isPositive()) {
                $taken = $taken->add($part);
                $this->events?->dispatch(new DonationRefunded($changed->id, $changed->fund, $changed->orderNumber, $part, $changed->taxReceipt(), $event->occurredAt()));
            }
        }

        return $taken;
    }

    /**
     * What the order gave back, this refund included, in minor units. This refund is counted from the event: the store
     * may not hold it as executed yet, the application committing after the event.
     */
    private function refunded(OrderRefunded $event): int
    {
        $refunded = $event->amount->minorUnits;

        foreach ($this->payments->forOrder($event->orderNumber) as $payment) {
            foreach ($this->refunds->refundsOf($payment->id) as $refund) {
                if ($refund->id !== $event->refundId && RefundState::Executed === $refund->state()) {
                    $refunded += $refund->amount->minorUnits;
                }
            }
        }

        return $refunded;
    }
}
