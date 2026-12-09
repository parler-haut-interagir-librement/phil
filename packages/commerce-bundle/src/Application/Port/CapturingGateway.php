<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Port;

use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\Money\Money;

/**
 * A gateway whose payments may be authorized first and captured later — once the goods are weighed, packed or
 * shipped —, for part or all of what was authorized. The processor releases the rest to the buyer.
 *
 * It is a `PaymentGateway`, tagged as one; `Payments::capture()` refuses a capture through any other.
 */
interface CapturingGateway extends PaymentGateway
{
    /**
     * Asks the processor to capture part or all of an authorized payment and to release the rest. The capture is
     * recorded when the processor's notification says it happened, for the amount it says it captured.
     *
     * A processor captures an authorization once: a capture asked again — after a timeout, a crash, a second
     * worker — must not take the money twice, which the adapter ensures with a key of its own for the payment.
     */
    public function capture(Payment $payment, Money $amount): void;
}
