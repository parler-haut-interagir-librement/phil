<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Port\CapturingGateway;
use Phil\CommerceBundle\Application\Port\DeclaresCapabilities;
use Phil\CommerceBundle\Application\Port\OffSessionGateway;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\OrderPaymentState;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\OrderPayments;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The payments of placed orders, through the gateways the application registers.
 *
 * - **The amount is the server's**: what is left to pay on the order, or a part of it for a split payment, never
 *   more.
 * - **The state comes from the processor's notifications**, read and verified by the gateway of the payment's
 *   method, each applied once.
 * - **A refund is asked here and recorded when the processor confirms it.**
 * - **An authorized payment is captured here**, for part or all of it, through a `CapturingGateway`; the capture is
 *   recorded when the processor confirms it, and the rest, released, frees its share of the order.
 * - **A saved payment method is charged without the buyer** through an `OffSessionGateway`, by a payment committed
 *   before the processor is asked (`OffSessionCharges`); its state comes from the processor's notifications.
 * - **What a gateway does not declare is refused before it is asked**: a partial refund, a capture, a partial
 *   capture, a charge without the buyer (`capabilities()`).
 *
 * - **Two payments started at once cannot both take the same share**: each start moves the order's version on,
 *   so the second commit over the same copy of the order is refused as stale.
 * - **A payment the buyer gave up is abandoned** here, by the application, and frees its share.
 * - **An offline payment is declared** for a method of `phil_commerce.offline_payments`, without a gateway, and
 *   confirmed or cancelled by someone of the store; its refunds are recorded at once.
 * - **A payment is started, charged without the buyer or declared only by a method the order's channel accepts**,
 *   when the channels' methods are known.
 * - **An order paid in full is announced once** by `OrderPurchased`, when the payment that completes it is applied —
 *   what a loyalty programme or a wish list listens to.
 *
 * Nothing is committed here: the application, or the webhook controller, commits its unit of work.
 */
final readonly class Payments
{
    /**
     * @param iterable<PaymentGateway> $gateways
     * @param list<string>             $offlineMethods the methods paid offline, as `phil_commerce.offline_payments` lists them
     * @param OrderRepository|null     $orders         where the order of a notified payment is read, to announce it paid
     * @param ChannelMethods|null      $channelMethods the methods each channel accepts; without it, every channel accepts the store's
     */
    public function __construct(
        private iterable $gateways,
        private PaymentRepository $payments,
        private ?OrderRepository $orders = null,
        private ?EventDispatcherInterface $dispatcher = null,
        private array $offlineMethods = [],
        private ?ClockInterface $clock = null,
        private ?ChannelMethods $channelMethods = null,
    ) {
    }

    /**
     * Creates a payment of the order and hands it to the gateway of the method.
     *
     * A different currency from the order's throws `CurrencyMismatch`.
     *
     * @param Money|null $amount part of what is left to pay, for a split payment; all of it by default
     *
     * @return array{Payment, PaymentStart} the payment, stored with the next commit, and how the buyer goes on
     */
    public function start(Order $order, string $method, DateTimeImmutable $at, ?Money $amount = null): array
    {
        if (OrderState::Placed !== $order->state()) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        $this->checkAcceptedThrough($order, $method);
        $gateway = $this->gateway($method);
        $payment = Payment::create($order, $method, $this->payable($order, $amount), $at);
        $order->countPaymentStart();
        $start = $gateway->start($payment, $order);
        $payment->handOver($start);
        $this->payments->add($payment);

        return [$payment, $start];
    }

    /**
     * Creates the payment of a charge without the buyer — the balance of a crowdfunding campaign, an instalment —,
     * checked but not asked of the processor: **it is committed first**, so that a failure never loses the key the
     * money left under. `OffSessionCharges` does both, in two transactions.
     *
     * The application charges only what the buyer agreed to, and keeps that consent with the saved method.
     *
     * @param string     $key    the application's key of the charge, the same for every try: the same key gives the
     *                           payment it already named, whatever its state
     * @param Money|null $amount part of what is left to pay; all of it by default
     *
     * @return Payment the payment, stored with the next commit
     *
     * @throws PaymentRefused when the key names a charge of the order for another method or amount
     */
    public function prepareOffSessionCharge(Order $order, SavedPaymentMethod $saved, string $key, DateTimeImmutable $at, ?Money $amount = null): Payment
    {
        $known = array_find($this->payments->forOrder($order->number), static fn (Payment $payment): bool => $payment->chargeKey() === $key);

        if ($known instanceof Payment) {
            if ($known->method !== $saved->method || ($amount instanceof Money && !$known->authorized->equals($amount))) {
                throw PaymentRefused::chargeKeyTaken($order->number, $key);
            }

            return $known;
        }

        if (OrderState::Placed !== $order->state()) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        $this->checkAcceptedThrough($order, $saved->method);
        $this->offSessionGateway($saved->method);
        $payment = Payment::createOffSession($order, $saved, $key, $this->payable($order, $amount), $at);
        $order->countPaymentStart();
        $this->payments->add($payment);

        return $payment;
    }

    /**
     * Asks the gateway to charge a payment prepared **and committed**. The payment is then processing until the
     * processor's notification says it completed or failed — a card the bank declines, or one that asks the buyer to
     * authenticate, fails —, or failed at once when the processor refused the charge and took nothing. A payment whose
     * outcome is known already is left as it is.
     *
     * An exception leaves the outcome unknown: the payment stays new, to be charged again by this same method.
     *
     * @param bool $askedBefore whether the processor may have been asked already: its records are then read first, as it
     *                          may have forgotten the idempotency key
     */
    public function chargeOffSession(Payment $payment, Order $order, bool $askedBefore = true): void
    {
        if ($payment->orderNumber !== $order->number) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        $saved = $payment->savedMethod();

        if (!$saved instanceof SavedPaymentMethod) {
            // Kept only while the charge waits.
            return;
        }

        $gateway = $this->offSessionGateway($payment->method);
        $start = $askedBefore ? $gateway->findOffSessionCharge($payment, $saved) : null;

        if (!$start instanceof PaymentStart && OrderState::Placed !== $order->state()) {
            // Cancelled since, and nothing was taken.
            $payment->refuseCharge();

            return;
        }

        try {
            $payment->handOver($start ?? $gateway->chargeOffSession($payment, $order, $saved));
        } catch (ChargeRefused) {
            $payment->refuseCharge();
        }
    }

    /**
     * What the gateway of the method declares it does, or what its ports say when it declares nothing.
     */
    public function capabilities(string $method): GatewayCapabilities
    {
        return $this->capabilitiesOf($this->gateway($method));
    }

    /**
     * Gives up a new or processing payment, so that it no longer holds its share of the order: the buyer came back
     * from the processor without paying, or no notification came in time. A notification that comes later still
     * applies to it.
     */
    public function abandon(Payment $payment): void
    {
        $payment->abandon();
    }

    /**
     * Gives up every new or processing payment of the order created before the given time, and returns them: what
     * an application calls before a new attempt, or on a schedule, so that a checkout the buyer left does not hold
     * the order's balance for ever. A charge without the buyer is left alone: no buyer left it, and its money may have
     * been taken.
     *
     * @return list<Payment> the payments abandoned
     */
    public function abandonStale(Order $order, DateTimeImmutable $createdBefore): array
    {
        $abandoned = [];

        foreach ($this->payments->forOrder($order->number) as $payment) {
            // An offline payment waits for its money as long as it takes: someone of the store confirms or cancels it.
            if (!$payment->isOffline() && null === $payment->chargeKey() && \in_array($payment->state(), [PaymentState::New, PaymentState::Processing], true) && $payment->createdAt < $createdBefore) {
                $payment->abandon();
                $abandoned[] = $payment;
            }
        }

        return $abandoned;
    }

    /**
     * Applies a notification the gateway of the method verifies and reads. An ignored notification — an event the
     * store does not act on — looks no payment up and changes nothing.
     *
     * @param array<string, list<string>> $headers
     *
     * @return array{NotificationOutcome, ?Payment, PaymentNotification} the outcome, the payment it applied to, if any, and the
     *                                                                   notification as the gateway read it
     */
    public function notify(string $method, string $payload, array $headers): array
    {
        $notification = $this->gateway($method)->read($payload, $headers);

        if (null === $notification->externalReference) {
            return [NotificationOutcome::Ignored, null, $notification];
        }

        $payment = $this->payments->findByExternalReference($method, $notification->externalReference)
            ?? $this->recognized($method, $notification->externalReference, $notification->paymentId);

        if (!$payment instanceof Payment) {
            return [NotificationOutcome::UnknownPayment, null, $notification];
        }

        $order = $this->orders?->find($payment->orderNumber);
        $before = $order instanceof Order ? $this->summary($order)->state() : null;

        try {
            $applied = $payment->apply($notification);
        } catch (PaymentRefused) {
            return [NotificationOutcome::Refused, $payment, $notification];
        }

        if ($applied && $order instanceof Order) {
            $this->announceIfPaid($order, $before, ($this->clock ?? Clock::get())->now());
        }

        return [$applied ? NotificationOutcome::Applied : NotificationOutcome::AlreadyApplied, $payment, $notification];
    }

    /**
     * Applies what a gateway that is its own processor did by itself — a gift card spent, a payment on account —, and
     * announces the order once paid in full, like a processor's notification.
     *
     * @return bool whether it changed the payment: a notification already applied does not
     *
     * @throws PaymentRefused when the payment is another order's, or cannot take the notification in its state
     */
    public function complete(Order $order, Payment $payment, PaymentNotification $notification, DateTimeImmutable $at): bool
    {
        if ($payment->orderNumber !== $order->number) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        $before = $this->summary($order)->state();
        $applied = $payment->apply($notification);

        if ($applied) {
            $this->announceIfPaid($order, $before, $at);
        }

        return $applied;
    }

    /**
     * Declares an offline payment of the order: it holds its share of the order as processing until someone of the
     * store confirms or cancels it.
     *
     * @param Money|null $amount part of what is left to pay; all of it by default
     */
    public function declareOffline(Order $order, string $method, DateTimeImmutable $at, ?Money $amount = null): Payment
    {
        if (OrderState::Placed !== $order->state()) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        if (!\in_array($method, $this->offlineMethods, true)) {
            throw PaymentRefused::notOfflineMethod($method);
        }

        $this->checkAcceptedThrough($order, $method);

        $payment = Payment::declareOffline($order, $method, $this->payable($order, $amount), $at);
        $order->countPaymentStart();
        $this->payments->add($payment);

        return $payment;
    }

    /**
     * The money of an offline payment came in: the payment completes, and the order is announced once paid in full.
     */
    public function confirmOffline(Order $order, Payment $payment, DateTimeImmutable $at): void
    {
        if ($payment->orderNumber !== $order->number) {
            throw PaymentRefused::orderNotPlaced($order->number);
        }

        $before = $this->summary($order)->state();
        $payment->confirmReceived();
        $this->announceIfPaid($order, $before, $at);
    }

    public function cancelOffline(Payment $payment): void
    {
        $payment->cancelOffline();
    }

    /**
     * @return list<string> the methods paid offline
     */
    public function offlineMethods(): array
    {
        return $this->offlineMethods;
    }

    /**
     * Asks the gateway of the payment to refund part or all of what is left. A refund whose key the payment already
     * applied — a gateway that is its own processor, or an offline payment, records it at once, under its key — was made: asked again, it does
     * nothing and refuses nothing, even when what is left no longer covers it.
     *
     * @param string $idempotencyKey the same for every try of one refund — `Refunds` gives the refund's identifier —, so
     *                               that the processor refunds once however often it is asked
     */
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        if ($payment->hasApplied($idempotencyKey)) {
            return;
        }

        if (PaymentState::Completed !== $payment->state()) {
            throw PaymentRefused::notRefundable($payment->id, $payment->state());
        }

        $refundable = $payment->refundable();

        if (!$amount->isPositive() || $amount->isGreaterThan($refundable)) {
            throw PaymentRefused::amount('A refund', $this->show($amount), $this->show($refundable));
        }

        if ($payment->isOffline()) {
            // No processor will notify it: the money handed back is recorded now.
            $payment->recordOfflineRefund($amount, $idempotencyKey);

            return;
        }

        $gateway = $this->gateway($payment->method);
        $this->require($gateway, $payment->method, GatewayCapability::Refund);

        if ($amount->isLessThan($payment->amount)) {
            $this->require($gateway, $payment->method, GatewayCapability::PartialRefund);
        }

        $gateway->refund($payment, $amount, $idempotencyKey);
    }

    /**
     * Asks the gateway of an authorized payment to capture part or all of it and to release the rest — an order
     * shipped short, a weight known at packing. Nothing changes until the processor's notification says it captured.
     */
    public function capture(Payment $payment, Money $amount): void
    {
        if (PaymentState::Authorized !== $payment->state()) {
            throw PaymentRefused::notCapturable($payment->id, $payment->state());
        }

        if (!$amount->isPositive() || $amount->isGreaterThan($payment->amount)) {
            throw PaymentRefused::amount('A capture', $this->show($amount), $this->show($payment->amount));
        }

        $gateway = $this->gateway($payment->method);

        if (!$gateway instanceof CapturingGateway) {
            throw PaymentRefused::captureNotSupported($payment->method);
        }

        $this->require($gateway, $payment->method, GatewayCapability::DelayedCapture);

        if ($amount->isLessThan($payment->amount)) {
            $this->require($gateway, $payment->method, GatewayCapability::PartialCapture);
        }

        $gateway->capture($payment, $amount);
    }

    public function summary(Order $order): OrderPayments
    {
        return OrderPayments::of($order, $this->payments->forOrder($order->number));
    }

    /**
     * Announces the order once its payments cover it in full, and only when they did not before.
     */
    private function announceIfPaid(Order $order, ?OrderPaymentState $before, DateTimeImmutable $at): void
    {
        if (OrderPaymentState::Paid === $before || OrderPaymentState::Paid !== $this->summary($order)->state()) {
            return;
        }

        $this->dispatcher?->dispatch(new OrderPurchased($order->number, $order->channel(), $order->customer(), $order->total(), $at));
    }

    /**
     * The charge without the buyer the notification names by the store's own identifier, its answer having been lost.
     */
    private function recognized(string $method, string $externalReference, ?string $paymentId): ?Payment
    {
        $payment = null !== $paymentId && Uuid::isValid($paymentId) ? $this->payments->find($paymentId) : null;

        if (!$payment instanceof Payment || $payment->method !== $method || !$payment->awaitsCharge()) {
            return null;
        }

        $payment->recognize($externalReference);

        return $payment;
    }

    private function checkAcceptedThrough(Order $order, string $method): void
    {
        if (!($this->channelMethods?->acceptsPayment($order->channel(), $method) ?? true)) {
            throw PaymentRefused::notAcceptedThere($method, $order->channel());
        }
    }

    /**
     * What is left to pay on the order, or the part of it asked.
     */
    private function payable(Order $order, ?Money $amount): Money
    {
        $payable = OrderPayments::of($order, $this->payments->forOrder($order->number))->payable();
        $amount ??= $payable;

        if (!$amount->isPositive() || $amount->isGreaterThan($payable)) {
            throw PaymentRefused::amount('A payment', $this->show($amount), $this->show($payable));
        }

        return $amount;
    }

    private function require(PaymentGateway $gateway, string $method, GatewayCapability $capability): void
    {
        if (!$this->capabilitiesOf($gateway)->has($capability)) {
            throw PaymentRefused::notDeclared($method, $capability);
        }
    }

    private function capabilitiesOf(PaymentGateway $gateway): GatewayCapabilities
    {
        if ($gateway instanceof DeclaresCapabilities) {
            return $gateway->capabilities();
        }

        $capabilities = [GatewayCapability::Refund, GatewayCapability::PartialRefund];

        if ($gateway instanceof CapturingGateway) {
            $capabilities[] = GatewayCapability::DelayedCapture;
            $capabilities[] = GatewayCapability::PartialCapture;
        }

        if ($gateway instanceof OffSessionGateway) {
            $capabilities[] = GatewayCapability::OffSessionCharge;
        }

        return GatewayCapabilities::of(...$capabilities);
    }

    private function offSessionGateway(string $method): OffSessionGateway
    {
        $gateway = $this->gateway($method);

        if (!$gateway instanceof OffSessionGateway) {
            throw PaymentRefused::offSessionNotSupported($method);
        }

        $this->require($gateway, $method, GatewayCapability::OffSessionCharge);

        return $gateway;
    }

    private function gateway(string $method): PaymentGateway
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->supports($method)) {
                return $gateway;
            }
        }

        throw PaymentRefused::unknownMethod($method);
    }

    private function show(Money $amount): string
    {
        return $amount->toDecimal().' '.$amount->currency->code;
    }
}
