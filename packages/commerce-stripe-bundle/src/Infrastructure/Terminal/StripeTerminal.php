<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Terminal;

use InvalidArgumentException;
use Override;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePosBundle\Application\Contract\PaymentTerminal;
use Phil\CommercePosBundle\Application\TerminalCharge;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeAmount;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeIds;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeObject;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeReading;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * Stripe Terminal readers driven from the server, for phil/commerce-pos-bundle: the till asks its server, the server
 * asks Stripe, and Stripe asks the reader. The till runs no script of Stripe and never holds a key.
 *
 * - `present()` creates a PaymentIntent of the charge's amount for card-present payments, its metadata naming the
 *   payment and the order, then hands it to the reader (`process_payment_intent`). Presenting a payment again gives
 *   the same PaymentIntent for 24 hours, under the idempotency key `phil-terminal-<payment>`.
 * - `cancel()` withdraws what the reader shows (`cancel_action`); the PaymentIntent stays, to be presented again.
 * - `refund()` refunds a PaymentIntent the till created, under the idempotency key it is given.
 * - `read()` reads the notifications of the PaymentIntents the till created, and of their refunds and disputes; each
 *   names the payment by the id the PaymentIntent carries. Any other verified event — of a type it does not read, a
 *   refund not yet succeeded, a PaymentIntent of another channel — reads as ignored, which the webhook acknowledges.
 */
final readonly class StripeTerminal implements PaymentTerminal
{
    public const string CHANNEL = 'terminal';

    /** @var list<string> */
    private array $paymentMethodTypes;

    /**
     * @param list<string> $paymentMethodTypes Stripe's card-present types the readers take: `card_present`, and
     *                                         `interac_present` in Canada
     */
    public function __construct(
        private StripeApi $api,
        private StripeNotifications $notifications,
        private string $name = 'stripe',
        array $paymentMethodTypes = ['card_present'],
    ) {
        if (1 !== preg_match('/^[a-z0-9_]{1,32}$/D', $name)) {
            throw new InvalidArgumentException('A payment terminal adapter is named in up to 32 lowercase letters, digits or "_".');
        }

        foreach ($paymentMethodTypes as $type) {
            if (!\in_array($type, ['card_present', 'interac_present'], true)) {
                throw new InvalidArgumentException('A Stripe Terminal reader takes "card_present" and "interac_present" payments.');
            }
        }

        if ([] === $paymentMethodTypes) {
            throw new InvalidArgumentException('A Stripe Terminal reader takes one card-present type or more.');
        }

        $this->paymentMethodTypes = array_values(array_unique($paymentMethodTypes));
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function present(TerminalCharge $charge): string
    {
        $reader = StripeIds::check($charge->device, 'tmr_');
        $intent = $this->api->post('/v1/payment_intents', [
            ...StripeAmount::fields($charge->amount),
            'payment_method_types' => $this->paymentMethodTypes,
            'capture_method' => 'automatic',
            'metadata' => ['phil_payment' => $charge->payment, 'phil_order' => $charge->orderNumber, 'phil_channel' => self::CHANNEL],
        ], 'phil-terminal-'.$charge->payment);
        $paymentIntent = $intent->id('id', 'pi_') ?? throw StripeRequestFailed::unexpected('POST', '/v1/payment_intents', 'no PaymentIntent');

        $this->api->post('/v1/terminal/readers/'.$reader.'/process_payment_intent', ['payment_intent' => $paymentIntent]);

        return $paymentIntent;
    }

    #[Override]
    public function cancel(string $device, string $processorReference): void
    {
        StripeIds::check($processorReference, 'pi_');
        $this->api->post('/v1/terminal/readers/'.StripeIds::check($device, 'tmr_').'/cancel_action', []);
    }

    #[Override]
    public function refund(string $processorReference, Money $amount, string $idempotencyKey): void
    {
        $paymentIntent = StripeIds::check($processorReference, 'pi_');
        $payment = $this->paymentOf($this->api->get('/v1/payment_intents/'.$paymentIntent))
            ?? throw new InvalidArgumentException('Only a PaymentIntent a till created is refunded from the till.');

        $this->api->post('/v1/refunds', [
            'payment_intent' => $paymentIntent,
            'amount' => StripeAmount::fields($amount)['amount'],
            'metadata' => ['phil_payment' => $payment, 'phil_reference' => $paymentIntent, 'phil_channel' => self::CHANNEL],
        ], $idempotencyKey);
    }

    #[Override]
    public function recognises(array $headers): bool
    {
        return WebhookSignature::present($headers);
    }

    /**
     * @throws StripeException when the PaymentIntent of a refund or a dispute must be asked of Stripe, and Stripe does
     *                         not answer: the webhook then fails, and Stripe sends the notification again
     */
    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        $reading = $this->notifications->read($payload, $headers, [...StripeNotifications::PAYMENT_INTENT, ...StripeNotifications::REFUND, ...StripeNotifications::DISPUTE]);
        $payment = $reading->isIgnored() ? null : $this->payment($reading);

        if (null === $payment) {
            return PaymentNotification::ignored($reading->id, $reading->type);
        }

        try {
            return PaymentNotification::of($reading->id, $payment, $reading->event, $reading->amount);
        } catch (InvalidValue) {
            throw InvalidNotification::because('The Stripe event does not name a payment.');
        }
    }

    /**
     * The payment the event is about: the PaymentIntent's own metadata, or a refund's this adapter made; otherwise the
     * metadata of its PaymentIntent, asked of Stripe. Null when the event is not about a payment of a till.
     */
    private function payment(StripeReading $reading): ?string
    {
        $payment = $this->paymentOf($reading->object);

        if (null === $payment && 'payment_intent' !== $reading->object->string('object')) {
            $payment = $this->paymentOf($this->api->get('/v1/payment_intents/'.$reading->paymentIntent));
        }

        return $payment;
    }

    /**
     * The payment an object of this adapter names in its metadata; null for an object of another channel.
     */
    private function paymentOf(StripeObject $object): ?string
    {
        $metadata = $object->object('metadata');

        return self::CHANNEL === $metadata->string('phil_channel') ? $metadata->string('phil_payment') : null;
    }
}
