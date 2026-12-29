<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\NotificationOutcome;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Tests\Unit\Support\DeclaringCapturingGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeCapturingGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeOffSessionGateway;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceBundle\Tests\Unit\Support\LedgerGateway;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The capabilities a gateway declares, or its ports when it declares none, and the charge of a saved method without
 * the buyer.
 */
#[CoversClass(Payments::class)]
#[CoversClass(Payment::class)]
#[CoversClass(ChargeRefused::class)]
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
        $gateway = $this->offSession();
        $payments = new Payments([$gateway], $this->repository);
        $order = $this->order();
        $at = new DateTimeImmutable('2026-12-11T15:00:00Z');

        $payment = $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', $at, $this->cad(400));

        self::assertSame([], $gateway->charges, 'It is stored before the processor is asked.');
        self::assertSame([$payment], $this->repository->payments);
        self::assertSame(['balance', true, PaymentState::New], [$payment->chargeKey(), $payment->awaitsCharge(), $payment->state()]);
        self::assertEquals($this->saved(), $payment->savedMethod());
        self::assertSame([400, 'card', $at], [$payment->amount->minorUnits, $payment->method, $payment->createdAt]);
        self::assertSame(1, $order->paymentsStarted());
        self::assertSame(600, $payments->summary($order)->payable()->minorUnits, 'It holds its share already.');

        $payments->chargeOffSession($payment, $order);
        $payments->chargeOffSession($payment, $order);

        self::assertSame([[$payment->id, 'cus_1', 'pm_1']], $gateway->charges);
        self::assertSame([PaymentState::Processing, 'off-1', false], [$payment->state(), $payment->externalReference(), $payment->awaitsCharge()]);
        self::assertNull($payment->savedMethod());

        $payments->notify('card', 'evt_1|off-1|captured', ['x-signature' => ['ok']]);

        self::assertSame(PaymentState::Completed, $payment->state());
        self::assertSame(600, $payments->prepareOffSessionCharge($order, $this->saved(), 'rest', $at)->amount->minorUnits, 'All that is left by default.');
    }

    public function testAKeyNamesOneChargeOfItsOrder(): void
    {
        $payments = new Payments([$this->offSession()], $this->repository);
        $order = $this->order();
        $at = new DateTimeImmutable();
        $payment = $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', $at, $this->cad(400));

        self::assertSame($payment, $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', $at, $this->cad(400)));
        self::assertSame($payment, $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', $at));
        self::assertSame(1, $order->paymentsStarted());

        foreach ([[SavedPaymentMethod::of('link', 'cus_1', 'pm_1'), null], [$this->saved(), $this->cad(401)]] as [$saved, $amount]) {
            try {
                $payments->prepareOffSessionCharge($order, $saved, 'balance', $at, $amount);
                self::fail('The key named two charges.');
            } catch (PaymentRefused $paymentRefused) {
                self::assertSame('The key "balance" already names a charge of the order 1 for another method or amount.', $paymentRefused->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function keys(): iterable
    {
        yield 'one character' => ['a', true];
        yield 'the longest' => [str_repeat('a', 255), true];
        yield 'none' => ['', false];
        yield 'too long' => [str_repeat('a', 256), false];
        yield 'a space' => ['the balance', false];
        yield 'a space before' => [' balance', false];
        yield 'a line after' => ["balance\n", false];
    }

    #[DataProvider('keys')]
    public function testTheKeyOfACharge(string $key, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidValue::class);
            $this->expectExceptionMessageIsOrContains('The key of a charge is 1 to 255 visible ASCII characters.');
        }

        self::assertSame($key, new Payments([$this->offSession()], $this->repository)->prepareOffSessionCharge($this->order(), $this->saved(), $key, new DateTimeImmutable())->chargeKey());
    }

    public function testWhatTheProcessorHoldsIsReadBeforeAnotherCharge(): void
    {
        $gateway = $this->offSession();
        $gateway->found = PaymentStart::of('off-found');

        $payments = new Payments([$gateway], $this->repository);
        $order = $this->order();
        $asked = $payments->prepareOffSessionCharge($order, $this->saved(), 'asked', new DateTimeImmutable(), $this->cad(400));
        $new = $payments->prepareOffSessionCharge($order, $this->saved(), 'new', new DateTimeImmutable(), $this->cad(400));

        $payments->chargeOffSession($asked, $order);
        self::assertSame(['off-found', []], [$asked->externalReference(), $gateway->charges]);

        $payments->chargeOffSession($new, $order, askedBefore: false);
        self::assertSame('off-1', $new->externalReference());
    }

    public function testAChargeRefusedAtOnceFreesItsShareAndForgetsTheMethod(): void
    {
        $gateway = $this->offSession();
        $gateway->refusal = ChargeRefused::because(new RuntimeException('No such customer.'));
        self::assertSame('The processor refused the charge and took nothing: No such customer.', $gateway->refusal->getMessage());
        $payments = new Payments([$gateway], $this->repository);
        $order = $this->order();
        $payment = $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', new DateTimeImmutable());

        $payments->chargeOffSession($payment, $order);

        self::assertSame([PaymentState::Failed, null], [$payment->state(), $payment->savedMethod()]);
        self::assertSame(1_000, $payments->summary($order)->payable()->minorUnits);

        $this->expectException(PaymentRefused::class);
        $payment->refuseCharge();
    }

    public function testAChargeIsMadeForItsOwnOrder(): void
    {
        $payments = new Payments([$this->offSession()], $this->repository);
        $payment = $payments->prepareOffSessionCharge($this->order(), $this->saved(), 'balance', new DateTimeImmutable());

        $this->expectException(PaymentRefused::class);

        $payments->chargeOffSession($payment, Order::open('2', Currency::of('CAD')));
    }

    /**
     * Abandoned, its share would be charged again while the first charge may have taken the money.
     */
    public function testAChargeWhoseOutcomeIsUnknownIsNotAbandoned(): void
    {
        $payments = new Payments([$this->offSession()], $this->repository);
        $order = $this->order();
        $payment = $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', new DateTimeImmutable('2026-12-01'));

        self::assertSame([], $payments->abandonStale($order, new DateTimeImmutable('2026-12-29')));

        try {
            $payments->abandon($payment);
            self::fail('The charge was abandoned.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertStringContainsString('take the charge up again', $paymentRefused->getMessage());
        }

        $payments->chargeOffSession($payment, $order);
        self::assertSame([], $payments->abandonStale($order, new DateTimeImmutable('2026-12-29')), 'No buyer left it.');
        $payments->abandon($payment);
        self::assertSame(PaymentState::Abandoned, $payment->state());
    }

    public function testANotificationRecognizesAChargeByThePaymentItRepeats(): void
    {
        $gateway = new LedgerGateway();
        $payments = new Payments([$gateway, new FakeGateway('card')], $this->repository);
        $order = $this->order();
        [$started] = $payments->start($order, 'card', new DateTimeImmutable(), $this->cad(100));
        $payment = $payments->prepareOffSessionCharge($order, SavedPaymentMethod::of('sepa_debit', 'cus_1', 'pm_1'), 'balance', new DateTimeImmutable());

        foreach (['not-a-uuid', $started->id, '019b6a5e-0000-7000-8000-000000000000'] as $unknown) {
            self::assertSame(NotificationOutcome::UnknownPayment, $payments->notify('sepa_debit', $unknown, [])[0]);
        }

        self::assertSame(NotificationOutcome::Applied, $payments->notify('sepa_debit', $payment->id, [])[0]);
        self::assertSame([PaymentState::Completed, 'dd_'.$payment->id, null], [$payment->state(), $payment->externalReference(), $payment->savedMethod()]);
        self::assertSame(NotificationOutcome::AlreadyApplied, $payments->notify('sepa_debit', $payment->id, [])[0]);

        $this->expectException(PaymentRefused::class);
        $payment->recognize('dd_other');
    }

    /**
     * Only a charge that waits, of the notification's own method, and which no other payment's reference names.
     */
    public function testANotificationRecognizesNoOtherPayment(): void
    {
        $payments = new Payments([new LedgerGateway(), $this->offSession()], $this->repository);
        $order = $this->order();
        $debit = SavedPaymentMethod::of('sepa_debit', 'cus_1', 'pm_1');
        $at = new DateTimeImmutable();
        $card = $payments->prepareOffSessionCharge($order, $this->saved(), 'card', $at, $this->cad(100));
        $asked = $payments->prepareOffSessionCharge($order, $debit, 'asked', $at, $this->cad(100));
        $waiting = $payments->prepareOffSessionCharge($order, $debit, 'waiting', $at, $this->cad(100));
        $asked->handOver(PaymentStart::of('dd_'.$waiting->id));

        self::assertSame(NotificationOutcome::UnknownPayment, $payments->notify('sepa_debit', $card->id, [])[0], 'Another method.');
        self::assertSame(NotificationOutcome::UnknownPayment, $payments->notify('sepa_debit', $asked->id, [])[0], 'Named by another reference.');
        self::assertSame($asked, $payments->notify('sepa_debit', $waiting->id, [])[1], 'The reference wins.');
        self::assertTrue($card->awaitsCharge());
        self::assertTrue($waiting->awaitsCharge());
    }

    /**
     * The bank declines, or asks for the buyer, who is away: the payment fails and frees its share of the order.
     */
    public function testAFailedChargeFreesItsShare(): void
    {
        $payments = new Payments([$this->offSession()], $this->repository);
        $order = $this->order();
        $payment = $payments->prepareOffSessionCharge($order, $this->saved(), 'balance', new DateTimeImmutable());
        $payments->chargeOffSession($payment, $order);

        $payments->notify('card', 'evt_1|off-1|failed', ['x-signature' => ['ok']]);

        self::assertSame(PaymentState::Failed, $payment->state());
        self::assertSame(1_000, $payments->summary($order)->payable()->minorUnits);
    }

    /**
     * @return iterable<string, array{PaymentGateway, bool, ?int, string}>
     */
    public static function refusedCharges(): iterable
    {
        $charging = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));

        yield 'beyond what is left' => [$charging, true, 1_001, 'A payment of 10.01 CAD is refused: it must be above zero and at most 10.00 CAD.'];
        yield 'a cart' => [$charging, false, null, 'The order 1 is not placed: only a placed order is paid.'];
        yield 'a gateway without the port' => [new FakeCapturingGateway('card'), true, null, 'The gateway of the method "card" charges no saved payment method without the buyer.'];
        yield 'a gateway that does not declare it' => [new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::Refund)), true, null, 'The gateway of the method "card" does not declare the capability "off_session_charge".'];
    }

    #[DataProvider('refusedCharges')]
    public function testARefusedChargeIsNotStored(PaymentGateway $gateway, bool $placed, ?int $amount, string $message): void
    {
        $order = $placed ? $this->order() : Order::open('1', Currency::of('CAD'));

        try {
            new Payments([$gateway], $this->repository)->prepareOffSessionCharge($order, $this->saved(), 'balance', new DateTimeImmutable(), null === $amount ? null : $this->cad($amount));
            self::fail('The charge was stored.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame($message, $paymentRefused->getMessage());
        }

        self::assertSame([], $this->repository->payments);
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

    private function offSession(): FakeOffSessionGateway
    {
        return new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));
    }

    private function saved(): SavedPaymentMethod
    {
        return SavedPaymentMethod::of('card', 'cus_1', 'pm_1');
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
