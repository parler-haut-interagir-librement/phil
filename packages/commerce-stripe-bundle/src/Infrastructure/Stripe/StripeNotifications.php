<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\Money\Money;

/**
 * Reads Stripe's webhooks: verifies the signature, reads the event, refuses one of the other mode — a test event on a
 * live endpoint —, and reads the few event types an adapter asks for. Any other verified event is read as ignored, so
 * that the webhook acknowledges it instead of refusing it, which Stripe would retry for three days.
 *
 * | Event | Reads as |
 * |---|---|
 * | `payment_intent.processing` | processing |
 * | `payment_intent.amount_capturable_updated` | authorized |
 * | `payment_intent.succeeded` | captured, for its `amount_received` |
 * | `payment_intent.canceled` | cancelled |
 * | `payment_intent.payment_failed` | failed, for a charge without the buyer (`phil_off_session`); ignored otherwise |
 * | `checkout.session.completed` | captured when paid, processing while an asynchronous payment is on its way |
 * | `checkout.session.async_payment_succeeded` | captured |
 * | `checkout.session.async_payment_failed` | failed |
 * | `checkout.session.expired` | cancelled |
 * | `refund.created`, `refund.updated` | refunded, once the refund succeeded, under the refund's id; ignored before |
 * | `charge.dispute.created` | dispute opened |
 * | `charge.dispute.closed` | dispute won — or closed as a warning — or lost |
 *
 * A failed attempt of a PaymentIntent the buyer confirms is ignored: they may try another card on the same
 * PaymentIntent, which then succeeds or is cancelled. A charge without the buyer has no one to try again: its failure
 * fails the payment.
 */
final readonly class StripeNotifications
{
    public const array PAYMENT_INTENT = [
        'payment_intent.processing',
        'payment_intent.amount_capturable_updated',
        'payment_intent.succeeded',
        'payment_intent.canceled',
    ];

    /** Read by a gateway that charges saved methods, the metadata of its PaymentIntents saying which are off session. */
    public const string OFF_SESSION_FAILURE = 'payment_intent.payment_failed';

    public const array CHECKOUT = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
    ];

    public const array REFUND = ['refund.created', 'refund.updated'];

    public const array DISPUTE = ['charge.dispute.created', 'charge.dispute.closed'];

    /**
     * @param StripeApi $api the API of the account, whose key says whether its events are live or test ones
     */
    public function __construct(
        private WebhookSignature $signature,
        private StripeApi $api,
    ) {
    }

    /**
     * @param array<string, list<string>> $headers names in lowercase
     * @param list<string>                $types   the event types read; any other is read as ignored
     *
     * @throws InvalidNotification when the signature does not verify, or the event is of the other mode, or not what
     *                             its type says
     */
    public function read(string $payload, array $headers, array $types): StripeReading
    {
        $this->signature->verify($payload, $headers);
        $event = StripeEvent::fromPayload($payload);

        if ($event->livemode !== $this->api->livemode()) {
            throw InvalidNotification::because($event->livemode ? 'A live event of Stripe reached a test endpoint.' : 'A test event of Stripe reached a live endpoint.');
        }

        if (!\in_array($event->type, $types, true)) {
            return StripeReading::ignored($event);
        }

        return self::interpret($event);
    }

    /**
     * What a verified event says, for the types of the table; ignored for any other type.
     *
     * @throws InvalidNotification when the object of the event is not what its type says
     */
    public static function interpret(StripeEvent $event): StripeReading
    {
        return match (true) {
            \in_array($event->type, self::PAYMENT_INTENT, true) => self::paymentIntent($event),
            self::OFF_SESSION_FAILURE === $event->type => self::offSessionFailure($event),
            \in_array($event->type, self::CHECKOUT, true) => self::checkout($event),
            \in_array($event->type, self::REFUND, true) => self::refund($event),
            \in_array($event->type, self::DISPUTE, true) => self::dispute($event),
            default => StripeReading::ignored($event),
        };
    }

    private static function paymentIntent(StripeEvent $event): StripeReading
    {
        $object = $event->object;
        $paymentIntent = self::of($object, 'payment_intent', 'pi_');

        $what = match ($event->type) {
            'payment_intent.processing' => PaymentEvent::Processing,
            'payment_intent.amount_capturable_updated' => PaymentEvent::Authorized,
            'payment_intent.succeeded' => PaymentEvent::Captured,
            default => PaymentEvent::Cancelled,
        };

        // What was received, less than the amount when a capture took part of an authorization.
        $captured = PaymentEvent::Captured === $what ? StripeAmount::read($object->int('amount_received'), $object->string('currency')) : null;

        return new StripeReading($event->id, $event->type, $what, $object, $paymentIntent, $captured);
    }

    private static function offSessionFailure(StripeEvent $event): StripeReading
    {
        $paymentIntent = self::of($event->object, 'payment_intent', 'pi_');

        if ('true' !== $event->object->object('metadata')->string('phil_off_session')) {
            return StripeReading::ignored($event);
        }

        return new StripeReading($event->id, $event->type, PaymentEvent::Failed, $event->object, $paymentIntent);
    }

    private static function checkout(StripeEvent $event): StripeReading
    {
        $object = $event->object;
        self::of($object, 'checkout.session', 'cs_');

        $what = match ($event->type) {
            'checkout.session.completed' => match ($object->string('payment_status')) {
                'paid' => PaymentEvent::Captured,
                'unpaid' => PaymentEvent::Processing,
                default => throw InvalidNotification::because('A completed Checkout Session is paid, or unpaid while its payment is on its way.'),
            },
            'checkout.session.async_payment_succeeded' => PaymentEvent::Captured,
            'checkout.session.async_payment_failed' => PaymentEvent::Failed,
            default => PaymentEvent::Cancelled,
        };

        return new StripeReading($event->id, $event->type, $what, $object, $object->id('payment_intent', 'pi_'));
    }

    private static function refund(StripeEvent $event): StripeReading
    {
        $object = $event->object;
        $refund = self::of($object, 'refund', 're_');

        if ('succeeded' !== $object->string('status')) {
            // A pending refund is announced again once it succeeds, or fails.
            return StripeReading::ignored($event);
        }

        $amount = StripeAmount::read($object->int('amount'), $object->string('currency'));
        $paymentIntent = $object->id('payment_intent', 'pi_');

        if (!$amount instanceof Money || null === $paymentIntent) {
            throw InvalidNotification::because('A Stripe refund names its PaymentIntent, a positive amount and a known currency.');
        }

        return new StripeReading($refund, $event->type, PaymentEvent::Refunded, $object, $paymentIntent, $amount);
    }

    private static function dispute(StripeEvent $event): StripeReading
    {
        $object = $event->object;

        if ('dispute' !== $object->string('object') || (null === $object->id('id', 'dp_') && null === $object->id('id', 'du_'))) {
            throw InvalidNotification::because('The object of the Stripe event is not a dispute.');
        }

        $paymentIntent = $object->id('payment_intent', 'pi_') ?? throw InvalidNotification::because('A Stripe dispute names its PaymentIntent.');

        $what = 'charge.dispute.created' === $event->type ? PaymentEvent::DisputeOpened : match ($object->string('status')) {
            'won', 'warning_closed' => PaymentEvent::DisputeWon,
            'lost' => PaymentEvent::DisputeLost,
            default => throw InvalidNotification::because('A closed Stripe dispute is won, lost or closed as a warning.'),
        };

        return new StripeReading($event->id, $event->type, $what, $object, $paymentIntent);
    }

    /**
     * The id of the event's object, when the object is of the kind its type says.
     */
    private static function of(StripeObject $object, string $kind, string $prefix): string
    {
        $id = $object->id('id', $prefix);

        if ($kind !== $object->string('object') || null === $id) {
            throw InvalidNotification::because(\sprintf('The object of the Stripe event is not a %s.', $kind));
        }

        return $id;
    }
}
