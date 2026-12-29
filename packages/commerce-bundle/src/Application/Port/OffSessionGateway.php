<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Port;

use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;

/**
 * A gateway that charges a payment method the buyer saved, without them: the balance of a crowdfunding campaign, the
 * next instalment of a payment plan.
 *
 * It is a `PaymentGateway`, tagged as one; `Payments::prepareOffSessionCharge()` refuses a charge through any other.
 */
interface OffSessionGateway extends PaymentGateway
{
    /**
     * Asks the processor to charge the saved method for the payment's amount. The payment's state comes from the
     * processor's notifications, as for any other: a charge the processor declines, or that needs the buyer to
     * authenticate, is still answered with its reference, and its notification says it failed.
     *
     * The same payment, charged again, must not take the money twice: the adapter hands the processor an idempotency
     * key of the payment's own, and the same request.
     *
     * @throws ChargeRefused when the processor certainly created nothing; any other exception leaves the outcome
     *                       unknown, and the same payment is charged again later
     */
    public function chargeOffSession(Payment $payment, Order $order, SavedPaymentMethod $saved): PaymentStart;

    /**
     * What the processor already holds for a payment whose answer was lost, whatever its outcome, read from the
     * processor's records; null only when it holds nothing. Processors forget their idempotency keys, some after a day:
     * this is asked before a payment is charged again.
     */
    public function findOffSessionCharge(Payment $payment, SavedPaymentMethod $saved): ?PaymentStart;
}
