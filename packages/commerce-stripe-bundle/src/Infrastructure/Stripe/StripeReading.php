<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\Money\Money;

/**
 * A verified event of Stripe once read: the id that makes its replay harmless — the event's, or the refund's for a
 * refund, which Stripe may announce twice under two events —, what it says happened, the object it is about, the
 * PaymentIntent that object belongs to when it names one, and the amount of a refund or of a PaymentIntent's capture.
 *
 * An ignored reading is a verified event the side does not act on: an event of a type it does not read, or a refund
 * that has not succeeded yet. It names no PaymentIntent, and its id is the event's.
 */
final readonly class StripeReading
{
    public function __construct(
        public string $id,
        public string $type,
        public PaymentEvent $event,
        public StripeObject $object,
        public ?string $paymentIntent,
        public ?Money $amount = null,
    ) {
    }

    /**
     * A verified event the side does not act on, which its webhook acknowledges so that Stripe stops sending it.
     */
    public static function ignored(StripeEvent $event): self
    {
        return new self($event->id, $event->type, PaymentEvent::Ignored, $event->object, null);
    }

    public function isIgnored(): bool
    {
        return PaymentEvent::Ignored === $this->event;
    }
}
