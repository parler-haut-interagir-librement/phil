<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\Payment;

use InvalidArgumentException;
use LogicException;
use Override;
use Phil\CommerceBundle\Application\Port\CapturingGateway;
use Phil\CommerceBundle\Application\Port\DeclaresCapabilities;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalAmount;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalIds;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalNotifications;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\Money\Money;

/**
 * PayPal for the payments of phil/commerce-bundle made online, by the buyer on PayPal's own pages.
 *
 * `start()` creates an order of PayPal's Orders API v2 for the payment's amount and answers the page where the buyer
 * approves it; the payment is named by the order's id. The approved order is then completed — captured at once, or
 * only authorized with `manual_capture` — when its `CHECKOUT.ORDER.APPROVED` webhook arrives, or sooner when the return
 * page calls `complete()`; both send the same `PayPal-Request-Id`, so the order is completed once.
 *
 * - **Captured later** with `manual_capture`: `capture()` takes part or all of the authorization as its final capture
 *   — PayPal releases the rest to the buyer —, under the request id `phil-capture-<id>`.
 * - **Refunded** in part or in whole: `refund()` refunds the order's capture under the key the bundle gives, and
 *   names the order in the refund's `custom_id`, which its webhook reads back.
 *
 * Its capabilities follow its configuration: refunds, whole or partial, always; a capture later, whole or partial, with
 * `manual_capture`. It charges no saved method: PayPal's vault is not written.
 *
 * Every order carries the payment's id as its `reference_id` and `custom_id`, and the order number in its description,
 * and nothing else of the buyer; it asks PayPal for no shipping address, which the shop collects itself. Creating the
 * order of a payment twice — a double click, a retry after a timeout — gives the same one, under the request id
 * `phil-payment-<id>`.
 */
final readonly class PayPalPaymentGateway implements CapturingGateway, DeclaresCapabilities
{
    /** @var list<string> */
    private array $methods;

    private PayPalOrders $orders;

    /**
     * @param list<string> $methods       the payment method names the gateway answers for
     * @param bool         $manualCapture whether an order only authorizes, for `capture()` to take later
     */
    public function __construct(
        private PayPalApi $api,
        private WebhookVerification $verification,
        private ReturnPages $pages,
        array $methods = ['paypal'],
        private bool $manualCapture = false,
    ) {
        foreach ($methods as $method) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method)) {
                throw new InvalidArgumentException('A payment method name is up to 32 lowercase letters, digits or "_", starting with a letter.');
            }
        }

        if ([] === $methods) {
            throw new InvalidArgumentException('The PayPal gateway answers for one payment method or more.');
        }

        $this->methods = $methods;
        $this->orders = new PayPalOrders($api);
    }

    #[Override]
    public function supports(string $method): bool
    {
        return \in_array($method, $this->methods, true);
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        $context = [
            'return_url' => $this->pages->returnUrlFor($order->number),
            'cancel_url' => $this->pages->cancelUrlFor($order->number),
            'user_action' => 'PAY_NOW',
            'shipping_preference' => 'NO_SHIPPING',
        ];

        if (null !== $this->pages->brandName) {
            $context['brand_name'] = $this->pages->brandName;
        }

        $created = $this->api->post('/v2/checkout/orders', [
            'intent' => $this->manualCapture ? 'AUTHORIZE' : 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment->id,
                'custom_id' => $payment->id,
                'description' => $this->pages->descriptionFor($order->number),
                'amount' => PayPalAmount::fields($payment->amount),
            ]],
            'payment_source' => ['paypal' => ['experience_context' => $context]],
        ], 'phil-payment-'.$payment->id);
        $id = $created->id('id');
        $url = $created->link('payer-action') ?? $created->link('approve');

        if (null === $id || null === $url || 1 !== preg_match('#^https://(?:www\.)?(?:sandbox\.)?paypal\.com/[\x21-\x7E]{1,2000}$#D', $url)) {
            throw PayPalRequestFailed::unexpected('POST', '/v2/checkout/orders', 'no order and approval page of PayPal');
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

        return GatewayCapabilities::of(...$capabilities);
    }

    /**
     * Completes the payment's order once the buyer approved it, from the page PayPal sends them back to, so that the
     * money moves before the webhook arrives. The webhook still says what became of it.
     *
     * @return bool false when PayPal refuses to complete it, the buyer's funding declined
     *
     * @throws PayPalException when PayPal cannot be reached, or fails
     */
    public function complete(Payment $payment): bool
    {
        $reference = $payment->externalReference() ?? throw new LogicException('A payment never handed to PayPal has no order to complete.');

        return $this->orders->complete($reference, $this->manualCapture ? 'AUTHORIZE' : 'CAPTURE');
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        $order = PayPalIds::check($payment->externalReference() ?? throw new LogicException('A payment PayPal never took has nothing to refund.'));

        if (!$amount->currency->equals($payment->amount->currency)) {
            throw new InvalidArgumentException('A refund is in the currency of its payment.');
        }

        // A refund asked again once the capture is wholly refunded finds it still, and PayPal answers it as before.
        $capture = $this->orders->find($order, 'captures', ['COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED'])
            ?? throw PayPalRequestFailed::unexpected('GET', '/v2/checkout/orders', 'an order without a completed capture');

        $this->api->post('/v2/payments/captures/'.$capture.'/refund', [
            'amount' => PayPalAmount::fields($amount),
            'custom_id' => PayPalNotifications::REFUND_ORDER.$order,
        ], $idempotencyKey);
    }

    #[Override]
    public function capture(Payment $payment, Money $amount): void
    {
        $order = PayPalIds::check($payment->externalReference() ?? throw new LogicException('A payment PayPal never took has nothing to capture.'));

        if (!$amount->currency->equals($payment->amount->currency)) {
            throw new InvalidArgumentException('A capture is in the currency of its payment.');
        }

        // A capture asked again finds the authorization captured, and PayPal answers the same request id as before.
        $authorization = $this->orders->find($order, 'authorizations', ['CREATED', 'PENDING', 'CAPTURED', 'PARTIALLY_CAPTURED'])
            ?? throw PayPalRequestFailed::unexpected('GET', '/v2/checkout/orders', 'an order without an authorization');

        $this->api->post('/v2/payments/authorizations/'.$authorization.'/capture', [
            'amount' => PayPalAmount::fields($amount),
            'final_capture' => true,
        ], 'phil-capture-'.$payment->id);
    }

    /**
     * An approved order is completed here, and reads as processing — or as failed when PayPal refuses to complete it.
     * A verified event this gateway does not act on reads as ignored, which the webhook acknowledges.
     *
     * @throws PayPalException when PayPal cannot be reached to verify the event, complete its order or name the order
     *                         of a refund: the webhook then fails, and PayPal sends the notification again
     */
    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        $reading = PayPalNotifications::interpret($this->verification->verify($payload, $headers));

        if (null !== $reading->intent) {
            // An approval always names its order: an empty one would be refused as no PayPal id.
            $order = $reading->order ?? '';
            $completed = $this->orders->complete($order, $reading->intent);

            return PaymentNotification::of($reading->id, $order, $completed ? PaymentEvent::Processing : PaymentEvent::Failed);
        }

        $order = null === $reading->capture ? $reading->order : $this->orders->ofCapture($reading->capture);

        // An ignored event names neither an order nor a capture.
        return null === $order || !$reading->event instanceof PaymentEvent
            ? PaymentNotification::ignored($reading->id, $reading->type)
            : PaymentNotification::of($reading->id, $order, $reading->event, $reading->amount);
    }
}
