<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\Money\Money;

/**
 * Interprets a verified event, without a call to PayPal: what happened to which order, for which amount.
 *
 * | Event                           | Resource      | Reads as                                           |
 * |---------------------------------|---------------|----------------------------------------------------|
 * | `CHECKOUT.ORDER.APPROVED`       | order         | processing; the gateway completes the order        |
 * | `PAYMENT.AUTHORIZATION.CREATED` | authorization | authorized                                         |
 * | `PAYMENT.AUTHORIZATION.VOIDED`  | authorization | cancelled                                          |
 * | `PAYMENT.CAPTURE.PENDING`       | capture       | processing                                         |
 * | `PAYMENT.CAPTURE.COMPLETED`     | capture       | captured, for the amount captured                  |
 * | `PAYMENT.CAPTURE.DENIED`        | capture       | failed                                             |
 * | `PAYMENT.CAPTURE.DECLINED`      | capture       | failed                                             |
 * | `PAYMENT.CAPTURE.REFUNDED`      | refund        | refunded, for the amount refunded, once completed  |
 *
 * An authorization or a capture names its order in `supplementary_data.related_ids.order_id`; a refund asked by the
 * gateway carries it in its `custom_id`, after `phil-order-`, and any other names its capture by its `up` link. Any
 * other event — a dispute, a reversal, an event of another product — reads as ignored, and so does one whose order
 * cannot be read.
 */
final readonly class PayPalNotifications
{
    public const string ORDER_APPROVED = 'CHECKOUT.ORDER.APPROVED';

    public const string AUTHORIZATION_CREATED = 'PAYMENT.AUTHORIZATION.CREATED';

    public const string AUTHORIZATION_VOIDED = 'PAYMENT.AUTHORIZATION.VOIDED';

    public const string CAPTURE_PENDING = 'PAYMENT.CAPTURE.PENDING';

    public const string CAPTURE_COMPLETED = 'PAYMENT.CAPTURE.COMPLETED';

    public const string CAPTURE_DENIED = 'PAYMENT.CAPTURE.DENIED';

    public const string CAPTURE_DECLINED = 'PAYMENT.CAPTURE.DECLINED';

    public const string CAPTURE_REFUNDED = 'PAYMENT.CAPTURE.REFUNDED';

    /** The `custom_id` of a refund the gateway asks for starts with it, then names the order. */
    public const string REFUND_ORDER = 'phil-order-';

    /** The events read, which the webhook created at PayPal subscribes to. */
    public const array EVENTS = [self::ORDER_APPROVED, self::AUTHORIZATION_CREATED, self::AUTHORIZATION_VOIDED, self::CAPTURE_PENDING, self::CAPTURE_COMPLETED, self::CAPTURE_DENIED, self::CAPTURE_DECLINED, self::CAPTURE_REFUNDED];

    private const array PAYMENTS = [
        self::AUTHORIZATION_CREATED => PaymentEvent::Authorized,
        self::AUTHORIZATION_VOIDED => PaymentEvent::Cancelled,
        self::CAPTURE_PENDING => PaymentEvent::Processing,
        self::CAPTURE_DENIED => PaymentEvent::Failed,
        self::CAPTURE_DECLINED => PaymentEvent::Failed,
    ];

    private function __construct()
    {
    }

    /**
     * @throws InvalidNotification when a capture or a refund that must carry its amount carries none PayPal would write
     */
    public static function interpret(PayPalEvent $event): PayPalReading
    {
        $resource = $event->resource;

        if (self::ORDER_APPROVED === $event->type) {
            $order = $resource->id('id');
            $intent = $resource->string('intent');

            return null === $order || !\in_array($intent, ['CAPTURE', 'AUTHORIZE'], true) ? PayPalReading::ignored($event) : PayPalReading::approved($event, $order, $intent);
        }

        if (self::CAPTURE_REFUNDED === $event->type) {
            return self::refund($event);
        }

        $what = self::CAPTURE_COMPLETED === $event->type ? PaymentEvent::Captured : self::PAYMENTS[$event->type] ?? null;
        $order = $resource->object('supplementary_data')->object('related_ids')->id('order_id');

        if (null === $what || null === $order) {
            return PayPalReading::ignored($event);
        }

        if (PaymentEvent::Captured !== $what) {
            return PayPalReading::of($event, $what, $order);
        }

        return PayPalReading::of($event, $what, $order, self::amount($resource, 'A completed PayPal capture carries the amount captured.'));
    }

    private static function refund(PayPalEvent $event): PayPalReading
    {
        $resource = $event->resource;

        // A refund still pending says so again once completed; one that failed moved no money.
        if ('COMPLETED' !== $resource->string('status')) {
            return PayPalReading::ignored($event);
        }

        $amount = self::amount($resource, 'A completed PayPal refund carries the amount refunded.');

        if (1 === preg_match('/^'.self::REFUND_ORDER.'([A-Za-z0-9-]{1,64})$/D', $resource->string('custom_id') ?? '', $parts)) {
            return PayPalReading::of($event, PaymentEvent::Refunded, $parts[1], $amount);
        }

        $capture = 1 === preg_match('#/v2/payments/captures/([A-Za-z0-9-]{1,64})$#D', $resource->link('up') ?? '', $parts) ? $parts[1] : null;

        return null === $capture ? PayPalReading::ignored($event) : PayPalReading::refundOfCapture($event, $capture, $amount);
    }

    private static function amount(PayPalObject $resource, string $reason): Money
    {
        return PayPalAmount::read($resource->object('amount')) ?? throw InvalidNotification::because($reason);
    }
}
