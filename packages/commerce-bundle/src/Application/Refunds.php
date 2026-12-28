<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use DateTimeImmutable;
use LogicException;
use Phil\CommerceBundle\Application\Contract\PaymentLock;
use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\Money\Money;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Refunds in two steps, granted then executed, each by someone the application allows — two rights, which a small
 * store merges with `phil_commerce.refunds.single_step` and `SingleStepRefunds`.
 *
 * - **What is granted never exceeds what is left**: the payment's amount, less the refunds granted and not executed yet,
 *   and less the refunds asked of the processor — confirmed or not yet —, so that the refunds of a payment never add
 *   up to more than it.
 * - **Two refunds granted at once wait for each other**: with a `PaymentLock` — `DoctrinePaymentLock` with
 *   DoctrineBundle —, the payment is locked until the transaction ends, and what is left is counted from the refunds
 *   the store holds once the lock is taken, so that two clerks cannot together grant more than the payment.
 * - **Executing asks the payment's processor**, or records an offline refund, through `Payments::refund()`, with the
 *   refund's identifier as the idempotency key: asked again, the processor refunds once.
 * - **A refund executed is announced once** by `OrderRefunded`, with the order's channel and customer when the order
 *   is found — what an activity feed or a loyalty programme listens to.
 *
 * Nothing is committed here: the application commits its unit of work.
 */
final readonly class Refunds
{
    public function __construct(
        private RefundRepository $refunds,
        private PaymentRepository $payments,
        private Payments $gateway,
        private bool $singleStep = false,
        private ?OrderRepository $orders = null,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?PaymentLock $lock = null,
    ) {
    }

    /**
     * Grants only, whatever the configuration: the processor is asked once the refund is committed, by `execute()` or
     * `SingleStepRefunds`, so that another try uses the same idempotency key.
     *
     * @throws PaymentRefused when the payment is not completed, or the amount is not above zero and at most what is left
     * @throws LockLost       when the payment's lock is lost, before anything is granted: `RetriedTransaction` runs it again
     * @throws LogicException when the `PaymentLock` requires a transaction and none is open
     */
    public function grant(Payment $payment, Money $amount, string $reason, string $grantedBy, DateTimeImmutable $at): Refund
    {
        $refunds = $this->lock instanceof PaymentLock ? $this->lock->lockForRefund($payment) : $this->refunds->refundsOf($payment->id);

        if (PaymentState::Completed !== $payment->state()) {
            throw PaymentRefused::notRefundable($payment->id, $payment->state());
        }

        $refund = Refund::grant($payment, $amount, $reason, $grantedBy, $at);
        $left = $this->left($payment, $refunds);

        if (!$amount->isPositive() || $amount->isGreaterThan($left)) {
            throw PaymentRefused::amount('A refund', $amount->toDecimal().' '.$amount->currency->code, $left->toDecimal().' '.$left->currency->code);
        }

        $this->refunds->addRefund($refund);

        return $refund;
    }

    /**
     * What may still be granted: the payment's amount, less the refunds granted and not executed, and less the larger of
     * what the processor confirmed and what was asked of it — a refund asked and not confirmed yet is still owed, and
     * one confirmed is not counted twice.
     *
     * @param list<Refund> $refunds the payment's refunds
     */
    private function left(Payment $payment, array $refunds): Money
    {
        $granted = Money::zero($payment->amount->currency);
        $asked = $granted;

        foreach ($refunds as $refund) {
            match ($refund->state()) {
                RefundState::Granted => $granted = $granted->add($refund->amount),
                RefundState::Executed => $asked = $asked->add($refund->amount),
                RefundState::Withdrawn => null,
            };
        }

        $settled = $asked->isGreaterThan($payment->refunded) ? $asked : $payment->refunded;

        return $payment->amount->subtract($settled)->subtract($granted);
    }

    public function execute(Refund $refund, string $executedBy, DateTimeImmutable $at): void
    {
        if (RefundState::Granted !== $refund->state()) {
            throw PaymentRefused::refundSettled($refund->id, $refund->state()->value);
        }

        $payment = $this->payments->find($refund->paymentId) ?? throw PaymentRefused::refundSettled($refund->id, 'without its payment');
        $this->gateway->refund($payment, $refund->amount, $refund->id);
        $refund->execute($executedBy, $at);

        if ($this->dispatcher instanceof EventDispatcherInterface) {
            $order = $this->orders?->find($refund->orderNumber);
            $this->dispatcher->dispatch(new OrderRefunded(
                $refund->orderNumber,
                $refund->id,
                $refund->paymentId,
                $order instanceof Order ? $order->channel() : null,
                $order instanceof Order ? $order->customer() : null,
                $refund->amount,
                $at,
            ));
        }
    }

    public function withdraw(Refund $refund, DateTimeImmutable $at): void
    {
        $refund->withdraw($at);
    }

    /**
     * Whether one person grants and executes, for the screens to choose between `SingleStepRefunds` and the two steps.
     */
    public function isSingleStep(): bool
    {
        return $this->singleStep;
    }
}
