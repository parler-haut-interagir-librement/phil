<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Payment;

use InvalidArgumentException;
use LogicException;
use Override;
use Phil\CommerceBundle\Application\Port\CapturingGateway;
use Phil\CommerceBundle\Application\Port\DeclaresCapabilities;
use Phil\CommerceBundle\Application\Port\OffSessionGateway;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeAmount;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeIds;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeReading;
use Phil\Money\Money;

/**
 * Stripe for the payments of phil/commerce-bundle made online, by the buyer in their browser.
 *
 * - **A PaymentIntent** by default: `start()` creates it for the payment's amount, and the page confirms it with
 *   Stripe's Payment Element and the client secret it answers; the payment is named by the PaymentIntent's id.
 * - **A Checkout Session** when the configuration gives its pages: `start()` creates a hosted Checkout page for the
 *   payment's amount and answers its address; the payment is named by the session's id.
 *
 * - **Captured later** with `manual_capture`: the PaymentIntent only authorizes, and `capture()` takes part or all of
 *   it — Stripe releases the rest to the buyer —, under the idempotency key `phil-capture-<id>`, since Stripe captures
 *   a PaymentIntent once. A hosted Checkout page always captures at once.
 * - **Charged without the buyer** with a method saved by `StripeSavedMethods`: `chargeOffSession()` creates and
 *   confirms a PaymentIntent with `off_session`, for the customer and the payment method saved; a card the bank
 *   declines, or one that asks for authentication, still names the PaymentIntent, and its `payment_intent.payment_failed`
 *   fails the payment, which no buyer is there to try again. One whose answer was lost is found again among the
 *   customer's PaymentIntents, even once Stripe forgot its idempotency key, or by its notification, whose metadata repeat
 *   the payment's id. Not with a hosted Checkout, whose notifications name sessions.
 *
 * Its capabilities follow its configuration: refunds, whole or partial, always; a capture later, whole or partial,
 * with `manual_capture`; a charge without the buyer without a hosted Checkout.
 *
 * The method names of phil/commerce-bundle are Stripe's payment method types (`card`, `link`, `acss_debit`…): the
 * gateway answers for those of its configuration, and asks Stripe for the payment's method only. Every object it
 * creates carries the payment's id and order number in its metadata, and nothing else of the buyer; creating the
 * PaymentIntent or the session of a payment twice — a double click, a retry after a timeout — gives the same one,
 * under the idempotency key `phil-payment-<id>`.
 */
final readonly class StripePaymentGateway implements CapturingGateway, OffSessionGateway, DeclaresCapabilities
{
    public const string CHANNEL = 'online';

    /** @var list<string> */
    private array $methods;

    /**
     * @param list<string>   $methods       Stripe's payment method types the gateway answers for
     * @param ?CheckoutPages $checkout      the pages of a hosted Checkout; a PaymentIntent for the Payment Element when null
     * @param bool           $manualCapture whether a PaymentIntent only authorizes, for `capture()` to take later
     */
    public function __construct(
        private StripeApi $api,
        private StripeNotifications $notifications,
        array $methods = ['card'],
        private ?CheckoutPages $checkout = null,
        private bool $manualCapture = false,
    ) {
        if ($manualCapture && $checkout instanceof CheckoutPages) {
            throw new InvalidArgumentException('A hosted Stripe Checkout captures at once: a manual capture is for a PaymentIntent.');
        }

        foreach ($methods as $method) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method)) {
                throw new InvalidArgumentException('A Stripe payment method type is up to 32 lowercase letters, digits or "_", starting with a letter.');
            }
        }

        if ([] === $methods) {
            throw new InvalidArgumentException('The Stripe gateway answers for one payment method type or more.');
        }

        $this->methods = array_values(array_unique($methods));
    }

    #[Override]
    public function supports(string $method): bool
    {
        return \in_array($method, $this->methods, true);
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        $metadata = ['phil_payment' => $payment->id, 'phil_order' => $payment->orderNumber, 'phil_channel' => self::CHANNEL];
        $amount = StripeAmount::fields($payment->amount);
        $key = 'phil-payment-'.$payment->id;

        if (!$this->checkout instanceof CheckoutPages) {
            $capture = $this->manualCapture ? ['capture_method' => 'manual'] : [];
            $intent = $this->api->post('/v1/payment_intents', [...$amount, ...$capture, 'payment_method_types' => [$payment->method], 'metadata' => $metadata], $key);
            $id = $intent->id('id', 'pi_');
            $secret = $intent->string('client_secret');

            if (null === $id || null === $secret || !str_starts_with($secret, $id.'_secret_')) {
                throw StripeRequestFailed::unexpected('POST', '/v1/payment_intents', 'no PaymentIntent and client secret');
            }

            return PaymentStart::of($id, null, $secret);
        }

        $session = $this->api->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'client_reference_id' => $payment->id,
            'line_items' => [['quantity' => 1, 'price_data' => [...$amount, 'unit_amount' => $amount['amount'], 'product_data' => ['name' => $this->checkout->productNameFor($order->number)]]]],
            'payment_method_types' => [$payment->method],
            'success_url' => $this->checkout->successUrlFor($order->number),
            'cancel_url' => $this->checkout->cancelUrlFor($order->number),
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
        ], $key);
        $id = $session->id('id', 'cs_');
        $url = $session->string('url');

        if (null === $id || null === $url || 1 !== preg_match('#^https://[\x21-\x7E]{1,2040}$#D', $url)) {
            throw StripeRequestFailed::unexpected('POST', '/v1/checkout/sessions', 'no Checkout Session and https address');
        }

        return PaymentStart::of($id, $url);
    }

    #[Override]
    public function capabilities(): GatewayCapabilities
    {
        $capabilities = [GatewayCapability::Refund, GatewayCapability::PartialRefund];

        if ($this->manualCapture) {
            $capabilities[] = GatewayCapability::DelayedCapture;
            $capabilities[] = GatewayCapability::PartialCapture;
        }

        if (!$this->checkout instanceof CheckoutPages) {
            $capabilities[] = GatewayCapability::OffSessionCharge;
        }

        return GatewayCapabilities::of(...$capabilities);
    }

    /**
     * @throws ChargeRefused   when Stripe refuses the charge without creating its PaymentIntent
     * @throws StripeException when Stripe cannot be reached, or its answer does not tell whether it charged
     */
    #[Override]
    public function chargeOffSession(Payment $payment, Order $order, SavedPaymentMethod $saved): PaymentStart
    {
        if ($this->checkout instanceof CheckoutPages) {
            throw new LogicException('A gateway of hosted Checkout pages reads the notifications of sessions: it charges no saved method.');
        }

        try {
            $charged = [
                ...StripeAmount::fields($payment->amount),
                ...($this->manualCapture ? ['capture_method' => 'manual'] : []),
                'customer' => StripeIds::check($saved->customerReference, 'cus_'),
                'payment_method' => StripeIds::check($saved->methodReference, 'pm_'),
            ];
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw ChargeRefused::because($invalidArgumentException);
        }

        try {
            $intent = $this->api->post('/v1/payment_intents', [
                ...$charged,
                'payment_method_types' => [$payment->method],
                'off_session' => 'true',
                'confirm' => 'true',
                'metadata' => ['phil_payment' => $payment->id, 'phil_order' => $payment->orderNumber, 'phil_channel' => self::CHANNEL, 'phil_off_session' => 'true'],
            ], 'phil-payment-'.$payment->id);
        } catch (StripeRequestFailed $stripeRequestFailed) {
            // Declined by the bank or held for authentication: the PaymentIntent exists, and its webhook fails the payment.
            if (null === $stripeRequestFailed->paymentIntent) {
                throw $stripeRequestFailed->createdNothing() ? ChargeRefused::because($stripeRequestFailed) : $stripeRequestFailed;
            }

            return PaymentStart::of($stripeRequestFailed->paymentIntent);
        }

        return PaymentStart::of($intent->id('id', 'pi_') ?? throw StripeRequestFailed::unexpected('POST', '/v1/payment_intents', 'no PaymentIntent'));
    }

    /**
     * Reads the customer's PaymentIntents by the list, which holds one as soon as it is created; Stripe's search may
     * miss it for a minute.
     *
     * @throws StripeException when Stripe cannot be reached or does not answer with a list
     */
    #[Override]
    public function findOffSessionCharge(Payment $payment, SavedPaymentMethod $saved): ?PaymentStart
    {
        if (!StripeIds::is($saved->customerReference, 'cus_')) {
            // Never asked: `chargeOffSession()` refuses such a reference.
            return null;
        }

        $after = [];

        do {
            // 25 a page, so that the largest metadata stay below the size StripeApi reads.
            $page = $this->api->get('/v1/payment_intents', ['customer' => $saved->customerReference, 'limit' => 25, ...$after]);

            if ('list' !== $page->string('object')) {
                throw StripeRequestFailed::unexpected('GET', '/v1/payment_intents', 'no list');
            }

            $last = null;

            foreach ($page->data() as $intent) {
                $last = $intent->id('id', 'pi_') ?? throw StripeRequestFailed::unexpected('GET', '/v1/payment_intents', 'no PaymentIntent');

                if ($payment->id === $intent->object('metadata')->string('phil_payment')) {
                    return PaymentStart::of($last);
                }
            }

            $after = null === $last ? [] : ['starting_after' => $last];
        } while (true === $page->bool('has_more') && [] !== $after);

        return null;
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        $reference = $payment->externalReference() ?? throw new LogicException('A payment Stripe never took has nothing to refund.');

        if (!$amount->currency->equals($payment->amount->currency)) {
            throw new InvalidArgumentException('A refund is in the currency of its payment.');
        }

        if ($this->checkout instanceof CheckoutPages) {
            $path = '/v1/checkout/sessions/'.StripeIds::check($reference, 'cs_');
            $paymentIntent = $this->api->get($path)->id('payment_intent', 'pi_') ?? throw StripeRequestFailed::unexpected('GET', '/v1/checkout/sessions', 'a session without a PaymentIntent');
        } else {
            $paymentIntent = StripeIds::check($reference, 'pi_');
        }

        $this->api->post('/v1/refunds', [
            'payment_intent' => $paymentIntent,
            'amount' => StripeAmount::fields($amount)['amount'],
            'metadata' => ['phil_payment' => $payment->id, 'phil_reference' => $reference, 'phil_channel' => self::CHANNEL],
        ], $idempotencyKey);
    }

    #[Override]
    public function capture(Payment $payment, Money $amount): void
    {
        $reference = $payment->externalReference() ?? throw new LogicException('A payment Stripe never took has nothing to capture.');

        if (!$amount->currency->equals($payment->amount->currency)) {
            throw new InvalidArgumentException('A capture is in the currency of its payment.');
        }

        $this->api->post('/v1/payment_intents/'.StripeIds::check($reference, 'pi_').'/capture', [
            'amount_to_capture' => StripeAmount::fields($amount)['amount'],
        ], 'phil-capture-'.$payment->id);
    }

    /**
     * A verified event this gateway does not act on — of a type it does not read, a refund not yet succeeded, a payment
     * of another channel, a PaymentIntent no Checkout Session of this gateway holds — reads as ignored, which the webhook
     * acknowledges.
     *
     * @throws StripeException when the Checkout Session of a refund or a dispute must be asked of Stripe, and Stripe
     *                         does not answer: the webhook then fails, and Stripe sends the notification again
     */
    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        $types = $this->checkout instanceof CheckoutPages ? StripeNotifications::CHECKOUT : [...StripeNotifications::PAYMENT_INTENT, StripeNotifications::OFF_SESSION_FAILURE];
        $reading = $this->notifications->read($payload, $headers, [...$types, ...StripeNotifications::REFUND, ...StripeNotifications::DISPUTE]);
        $channel = $reading->object->object('metadata')->string('phil_channel');
        $reference = $reading->isIgnored() || (null !== $channel && self::CHANNEL !== $channel) ? null : $this->reference($reading);

        // Every id read is a Stripe id of 251 characters at most, and every type 163 characters, which a notification holds.
        return null === $reference
            ? PaymentNotification::ignored($reading->id, $reading->type)
            : PaymentNotification::of($reading->id, $reference, $reading->event, $reading->amount, $reading->object->object('metadata')->string('phil_payment'));
    }

    /**
     * The reference of the payment the event is about; null when no payment of this gateway is.
     */
    private function reference(StripeReading $reading): ?string
    {
        if (!$this->checkout instanceof CheckoutPages) {
            // A PaymentIntent's event, or a refund or a dispute of one, names the PaymentIntent.
            return $reading->paymentIntent;
        }

        if (\in_array($reading->type, StripeNotifications::CHECKOUT, true)) {
            return $reading->object->string('id');
        }

        $reference = $reading->object->object('metadata')->string('phil_reference');

        if (null !== $reference && StripeIds::is($reference, 'cs_')) {
            return $reference;
        }

        if (null === $reading->paymentIntent) {
            return null;
        }

        // A refund made elsewhere than by this gateway, or a dispute: its session, by its PaymentIntent.
        $sessions = $this->api->get('/v1/checkout/sessions', ['payment_intent' => $reading->paymentIntent, 'limit' => 1])->data();

        return ($sessions[0] ?? null)?->id('id', 'cs_');
    }
}
