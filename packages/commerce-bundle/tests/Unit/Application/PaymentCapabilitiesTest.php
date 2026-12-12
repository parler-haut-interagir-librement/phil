<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Tests\Unit\Support\DeclaringCapturingGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeCapturingGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeOffSessionGateway;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The capabilities a gateway declares, or its ports when it declares none, and the charge of a saved method without
 * the buyer.
 */
#[CoversClass(Payments::class)]
final class PaymentCapabilitiesTest extends TestCase
{
    private InMemoryPayments $repository;

    protected function setUp(): void
    {
        $this->repository = new InMemoryPayments();
    }

    public function testAGatewayThatDeclaresNothingIsReadByItsPorts(): void
    {
        $payments = new Payments([new FakeGateway('interac'), new FakeCapturingGateway('card'), new FakeOffSessionGateway('sepa_debit')], $this->repository);

        self::assertSame([GatewayCapability::Refund, GatewayCapability::PartialRefund], $payments->capabilities('interac')->all());
        self::assertSame([GatewayCapability::Refund, GatewayCapability::PartialRefund, GatewayCapability::DelayedCapture, GatewayCapability::PartialCapture], $payments->capabilities('card')->all());
        self::assertSame([], $payments->capabilities('sepa_debit')->all(), 'A gateway that declares, even nothing, is taken at its word.');
    }

    public function testTheCapabilitiesOfAMethodNoGatewaySupportsAreRefused(): void
    {
        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('No payment gateway supports the method "cash".');

        new Payments([new FakeGateway('card')], $this->repository)->capabilities('cash');
    }

    /**
     * Gamefound's balance: the method saved during the campaign is charged once it ends, the buyer away.
     */
    public function testASavedMethodIsChargedWithoutTheBuyer(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));
        $payments = new Payments([$gateway], $this->repository);
        $order = $this->order();
        $at = new DateTimeImmutable('2026-12-11T15:00:00Z');

        $payment = $payments->chargeOffSession($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), $at, $this->cad(400));

        self::assertSame([[$payment->id, 'cus_1', 'pm_1']], $gateway->charges);
        self::assertSame([$payment], $this->repository->payments);
        self::assertSame(PaymentState::Processing, $payment->state());
        self::assertSame('off-1', $payment->externalReference());
        self::assertSame([400, 'card', $at], [$payment->amount->minorUnits, $payment->method, $payment->createdAt]);
        self::assertSame(1, $order->paymentsStarted());

        $payments->notify('card', 'evt_1|off-1|captured', ['x-signature' => ['ok']]);

        self::assertSame(PaymentState::Completed, $payment->state());
        self::assertSame(600, $payments->summary($order)->payable()->minorUnits);
        self::assertSame(600, $payments->chargeOffSession($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), $at)->amount->minorUnits, 'All that is left by default.');
    }

    /**
     * The bank declines, or asks for the buyer, who is away: the payment fails and frees its share of the order.
     */
    public function testAFailedChargeFreesItsShare(): void
    {
        $payments = new Payments([new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge))], $this->repository);
        $order = $this->order();
        $payment = $payments->chargeOffSession($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), new DateTimeImmutable());

        self::assertSame(0, $payments->summary($order)->payable()->minorUnits);

        $payments->notify('card', 'evt_1|off-1|failed', ['x-signature' => ['ok']]);

        self::assertSame(PaymentState::Failed, $payment->state());
        self::assertSame(1_000, $payments->summary($order)->payable()->minorUnits);
    }

    public function testAChargeBeyondWhatIsLeftIsNotAsked(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));

        try {
            new Payments([$gateway], $this->repository)->chargeOffSession($this->order(), SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), new DateTimeImmutable(), $this->cad(1_001));
            self::fail('The charge was asked.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('A payment of 10.01 CAD is refused: it must be above zero and at most 10.00 CAD.', $paymentRefused->getMessage());
        }

        self::assertSame([], $gateway->charges);
        self::assertSame([], $this->repository->payments);
    }

    public function testACartIsNotChargedWithoutTheBuyer(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));
        $cart = Order::open('2', Currency::of('CAD'));

        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The order 2 is not placed: only a placed order is paid.');

        new Payments([$gateway], $this->repository)->chargeOffSession($cart, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), new DateTimeImmutable());
    }

    public function testAGatewayWithoutTheOffSessionPortChargesNoSavedMethod(): void
    {
        $order = $this->order();

        try {
            new Payments([new FakeCapturingGateway('card')], $this->repository)->chargeOffSession($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), new DateTimeImmutable());
            self::fail('The charge was asked.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The gateway of the method "card" charges no saved payment method without the buyer.', $paymentRefused->getMessage());
        }

        self::assertSame(0, $order->paymentsStarted());
    }

    public function testAnOffSessionGatewayThatDoesNotDeclareTheChargeIsNotAsked(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::Refund));
        $order = $this->order();

        try {
            new Payments([$gateway], $this->repository)->chargeOffSession($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), new DateTimeImmutable());
            self::fail('The charge was asked.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The gateway of the method "card" does not declare the capability "off_session_charge".', $paymentRefused->getMessage());
        }

        self::assertSame([], $gateway->charges);
        self::assertSame(0, $order->paymentsStarted());
    }

    public function testARefundTheGatewayDoesNotDeclareIsNotAsked(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));
        $payments = new Payments([$gateway], $this->repository);
        [$payment] = $payments->start($this->order(), 'card', new DateTimeImmutable());
        $payments->notify('card', 'evt_1|ref-1|captured', ['x-signature' => ['ok']]);

        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The gateway of the method "card" does not declare the capability "refund".');

        $payments->refund($payment, $this->cad(1_000), 'refund-1');
    }

    /**
     * A processor that refunds a payment whole, once: the whole is asked, a part is refused.
     */
    public function testAPartialRefundTheGatewayDoesNotDeclareIsNotAsked(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::Refund));
        $payments = new Payments([$gateway], $this->repository);
        [$payment] = $payments->start($this->order(), 'card', new DateTimeImmutable());
        $payments->notify('card', 'evt_1|ref-1|captured', ['x-signature' => ['ok']]);

        try {
            $payments->refund($payment, $this->cad(999), 'refund-1');
            self::fail('The refund was asked.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The gateway of the method "card" does not declare the capability "partial_refund".', $paymentRefused->getMessage());
        }

        $payments->refund($payment, $this->cad(1_000), 'refund-2');

        self::assertSame([[$payment->id, 1_000]], $gateway->processor->refunds);
    }

    public function testAPartialRefundIsAskedOfAGatewayThatDeclaresIt(): void
    {
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::Refund, GatewayCapability::PartialRefund));
        $payments = new Payments([$gateway], $this->repository);
        [$payment] = $payments->start($this->order(), 'card', new DateTimeImmutable());
        $payments->notify('card', 'evt_1|ref-1|captured', ['x-signature' => ['ok']]);

        $payments->refund($payment, $this->cad(999), 'refund-1');

        self::assertSame([[$payment->id, 999]], $gateway->processor->refunds);
    }

    public function testACaptureTheGatewayDoesNotDeclareIsNotAsked(): void
    {
        $gateway = new DeclaringCapturingGateway(GatewayCapabilities::of(GatewayCapability::Refund));
        $payment = $this->authorized($gateway);

        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The gateway of the method "card" does not declare the capability "delayed_capture".');

        new Payments([$gateway], $this->repository)->capture($payment, $this->cad(1_000));
    }

    public function testAPartialCaptureTheGatewayDoesNotDeclareIsNotAsked(): void
    {
        $gateway = new DeclaringCapturingGateway(GatewayCapabilities::of(GatewayCapability::DelayedCapture));
        $payment = $this->authorized($gateway);
        $payments = new Payments([$gateway], $this->repository);

        try {
            $payments->capture($payment, $this->cad(999));
            self::fail('The capture was asked.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The gateway of the method "card" does not declare the capability "partial_capture".', $paymentRefused->getMessage());
        }

        $payments->capture($payment, $this->cad(1_000));

        self::assertSame([[$payment->id, 1_000]], $gateway->captures());
    }

    public function testAPartialCaptureIsAskedOfAGatewayThatDeclaresIt(): void
    {
        $gateway = new DeclaringCapturingGateway(GatewayCapabilities::of(GatewayCapability::DelayedCapture, GatewayCapability::PartialCapture));
        $payment = $this->authorized($gateway);

        new Payments([$gateway], $this->repository)->capture($payment, $this->cad(999));

        self::assertSame([[$payment->id, 999]], $gateway->captures());
    }

    private function authorized(DeclaringCapturingGateway $gateway): Payment
    {
        $payments = new Payments([$gateway], $this->repository);
        [$payment] = $payments->start($this->order(), 'card', new DateTimeImmutable());
        $payments->notify('card', 'evt_1|ref-1|authorized', ['x-signature' => ['ok']]);

        return $payment;
    }

    private function order(): Order
    {
        $order = Order::open('1', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $this->cad(1_000), 'goods'), 1, $this->cad(1_000));
        $order->place(new DateTimeImmutable());

        return $order;
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
