<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Payment;

/**
 * What a payment processor, as the application configures it, can do beyond taking a payment with the buyer present.
 */
enum GatewayCapability: string
{
    case Refund = 'refund';

    /** A refund of less than the payment, or several refunds of one payment. */
    case PartialRefund = 'partial_refund';

    /** Authorizing first and capturing later, by `Payments::capture()`. */
    case DelayedCapture = 'delayed_capture';

    /** A capture of less than what was authorized, the processor releasing the rest. */
    case PartialCapture = 'partial_capture';

    /** Charging a payment method the buyer saved, without them, by `Payments::chargeOffSession()`. */
    case OffSessionCharge = 'off_session_charge';
}
