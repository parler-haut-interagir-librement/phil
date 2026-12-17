<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\Money\Money;

/**
 * What an event says once interpreted: what happened, to which PayPal order, and for which amount. An event of a type
 * the adapter does not act on, or about no order it can name, reads as ignored: no event, no order, no amount.
 *
 * A refund made at PayPal rather than by the adapter does not name its order: it names its capture instead, whose
 * order the gateway asks of PayPal.
 */
final readonly class PayPalReading
{
    private function __construct(
        public string $id,
        public string $type,
        public ?PaymentEvent $event,
        public ?string $order,
        public ?Money $amount,
        public ?string $capture = null,
        /** The intent of an approved order, `CAPTURE` or `AUTHORIZE`, which says how to complete it. */
        public ?string $intent = null,
    ) {
    }

    public static function of(PayPalEvent $event, PaymentEvent $what, string $order, ?Money $amount = null): self
    {
        return new self($event->id, $event->type, $what, $order, $amount);
    }

    public static function approved(PayPalEvent $event, string $order, string $intent): self
    {
        return new self($event->id, $event->type, PaymentEvent::Processing, $order, null, null, $intent);
    }

    public static function refundOfCapture(PayPalEvent $event, string $capture, Money $amount): self
    {
        return new self($event->id, $event->type, PaymentEvent::Refunded, null, $amount, $capture);
    }

    public static function ignored(PayPalEvent $event): self
    {
        return new self($event->id, $event->type, null, null, null);
    }

    public function isIgnored(): bool
    {
        return !$this->event instanceof PaymentEvent;
    }
}
