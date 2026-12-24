<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Port;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;

/**
 * A gateway that charges a payment method the buyer saved, without them: the balance of a crowdfunding campaign, the
 * next instalment of a payment plan.
 *
 * It is a `PaymentGateway`, tagged as one; `Payments::chargeOffSession()` refuses a charge through any other.
 */
interface OffSessionGateway extends PaymentGateway
{
    /**
     * Asks the processor to charge the saved method for the payment's amount. The payment's state comes from the
     * processor's notifications, as for any other: a charge the processor declines, or that needs the buyer to
     * authenticate, is still answered with its reference, and its notification says it failed.
     *
     * The same payment, charged again, must not take the money twice, which the adapter ensures with a key of its own
     * for the payment. That key does not cover a second call of `Payments::chargeOffSession()`, which creates another
     * payment.
     */
    public function chargeOffSession(Payment $payment, Order $order, SavedPaymentMethod $saved): PaymentStart;
}
