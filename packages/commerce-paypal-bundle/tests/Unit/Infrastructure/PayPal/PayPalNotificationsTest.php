<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\PayPal;

use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEvent;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalNotifications;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalReading;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayPalNotifications::class)]
#[CoversClass(PayPalReading::class)]
final class PayPalNotificationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function intents(): iterable
    {
        yield 'captured at once' => ['CAPTURE', 'CAPTURE'];
        yield 'authorized' => ['AUTHORIZE', 'AUTHORIZE'];
    }

    #[DataProvider('intents')]
    public function testAnApprovedOrderReadsAsProcessingWithItsIntent(string $intent, string $expected): void
    {
        $reading = $this->interpret(PayPalNotifications::ORDER_APPROVED, ['id' => FakePayPal::ORDER, 'intent' => $intent, 'status' => 'APPROVED']);

        self::assertSame([FakePayPal::EVENT, 'CHECKOUT.ORDER.APPROVED', PaymentEvent::Processing, FakePayPal::ORDER, null, null, $expected], [$reading->id, $reading->type, $reading->event, $reading->order, $reading->amount, $reading->capture, $reading->intent]);
        self::assertFalse($reading->isIgnored());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unreadApprovals(): iterable
    {
        yield 'no intent' => [['id' => FakePayPal::ORDER]];
        yield 'another intent' => [['id' => FakePayPal::ORDER, 'intent' => 'capture']];
        yield 'no order' => [['intent' => 'CAPTURE']];
        yield 'an order of another shape' => [['id' => '../x', 'intent' => 'CAPTURE']];
    }

    /**
     * @param array<string, mixed> $resource
     */
    #[DataProvider('unreadApprovals')]
    public function testAnApprovalWithoutItsOrderOrIntentIsIgnored(array $resource): void
    {
        $reading = $this->interpret(PayPalNotifications::ORDER_APPROVED, $resource);

        self::assertTrue($reading->isIgnored());
        self::assertSame([null, null, null, null], [$reading->event, $reading->order, $reading->amount, $reading->intent]);
    }

    /**
     * @return iterable<string, array{string, PaymentEvent}>
     */
    public static function paymentEvents(): iterable
    {
        yield 'an authorization' => [PayPalNotifications::AUTHORIZATION_CREATED, PaymentEvent::Authorized];
        yield 'an authorization voided' => [PayPalNotifications::AUTHORIZATION_VOIDED, PaymentEvent::Cancelled];
        yield 'a capture pending' => [PayPalNotifications::CAPTURE_PENDING, PaymentEvent::Processing];
        yield 'a capture denied' => [PayPalNotifications::CAPTURE_DENIED, PaymentEvent::Failed];
        yield 'a capture declined' => [PayPalNotifications::CAPTURE_DECLINED, PaymentEvent::Failed];
    }

    #[DataProvider('paymentEvents')]
    public function testAPaymentEventNamesItsOrderWithoutAnAmount(string $type, PaymentEvent $event): void
    {
        $reading = $this->interpret($type, FakePayPal::payment(FakePayPal::CAPTURE, 'X'));

        self::assertSame([$type, $event, FakePayPal::ORDER, null, null, null], [$reading->type, $reading->event, $reading->order, $reading->amount, $reading->capture, $reading->intent]);
    }

    public function testACompletedCaptureCarriesTheAmountCaptured(): void
    {
        $reading = $this->interpret(PayPalNotifications::CAPTURE_COMPLETED, FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED', '10.00'));

        self::assertSame([PaymentEvent::Captured, FakePayPal::ORDER, 1000, 'CAD'], [$reading->event, $reading->order, $reading->amount?->minorUnits, $reading->amount?->currency->code]);
    }

    public function testACompletedCaptureWithoutAnAmountIsRefused(): void
    {
        $resource = FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED');
        unset($resource['amount']);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A completed PayPal capture carries the amount captured.');

        $this->interpret(PayPalNotifications::CAPTURE_COMPLETED, $resource);
    }

    public function testAPaymentWithoutItsOrderIsIgnored(): void
    {
        $resource = FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED');
        $resource['supplementary_data'] = ['related_ids' => ['order_id' => 'a/b']];

        self::assertTrue($this->interpret(PayPalNotifications::CAPTURE_COMPLETED, $resource)->isIgnored());
        unset($resource['supplementary_data']);
        self::assertTrue($this->interpret(PayPalNotifications::AUTHORIZATION_CREATED, $resource)->isIgnored());
    }

    public function testARefundAskedByTheGatewayNamesItsOrder(): void
    {
        $reading = $this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund());

        self::assertSame([PaymentEvent::Refunded, FakePayPal::ORDER, 500, null], [$reading->event, $reading->order, $reading->amount?->minorUnits, $reading->capture]);
    }

    public function testARefundMadeAtPayPalNamesItsCapture(): void
    {
        foreach ([null, 'another-reference', 'phil-order-', 'phil-order-a/b', 'xphil-order-ABC', "phil-order-ABC\n"] as $customId) {
            $reading = $this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(customId: $customId));

            self::assertSame([PaymentEvent::Refunded, null, 500, FakePayPal::CAPTURE], [$reading->event, $reading->order, $reading->amount?->minorUnits, $reading->capture], (string) $customId);
        }
    }

    public function testARefundOfAnOrderIdOfTheLongestLengthNamesIt(): void
    {
        $order = str_repeat('A', 64);

        self::assertSame($order, $this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(customId: 'phil-order-'.$order))->order);
        self::assertNull($this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(customId: 'phil-order-'.$order.'A'))->order);
    }

    public function testARefundWithoutItsOrderNorItsCaptureIsIgnored(): void
    {
        $resource = FakePayPal::refund(customId: null);

        foreach (['https://api-m.paypal.com/v2/payments/authorizations/ABC', 'https://api-m.paypal.com/v2/payments/captures/A/B', 'https://api-m.paypal.com/v2/payments/captures/ABC/x', "https://api-m.paypal.com/v2/payments/captures/ABC\n"] as $up) {
            $resource['links'] = [['rel' => 'up', 'href' => $up]];

            self::assertTrue($this->interpret(PayPalNotifications::CAPTURE_REFUNDED, $resource)->isIgnored(), $up);
        }

        unset($resource['links']);
        self::assertTrue($this->interpret(PayPalNotifications::CAPTURE_REFUNDED, $resource)->isIgnored());
    }

    public function testARefundNotCompletedIsIgnored(): void
    {
        foreach (['PENDING', 'FAILED', 'CANCELLED', 'completed'] as $status) {
            self::assertTrue($this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund($status, '0.00'))->isIgnored(), $status);
        }
    }

    public function testACompletedRefundWithoutAnAmountIsRefused(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A completed PayPal refund carries the amount refunded.');

        $this->interpret(PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(value: '0.00'));
    }

    public function testAnyOtherEventIsIgnored(): void
    {
        foreach (['CUSTOMER.DISPUTE.CREATED', 'PAYMENT.CAPTURE.REVERSED', 'CHECKOUT.ORDER.COMPLETED', 'BILLING.SUBSCRIPTION.CREATED'] as $type) {
            $reading = $this->interpret($type, FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED'));

            self::assertSame([FakePayPal::EVENT, $type, null, null, null], [$reading->id, $reading->type, $reading->event, $reading->order, $reading->amount], $type);
        }
    }

    public function testTheEventsReadAreListed(): void
    {
        self::assertSame(['CHECKOUT.ORDER.APPROVED', 'PAYMENT.AUTHORIZATION.CREATED', 'PAYMENT.AUTHORIZATION.VOIDED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.REFUNDED'], PayPalNotifications::EVENTS);
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function interpret(string $type, array $resource): PayPalReading
    {
        return PayPalNotifications::interpret(PayPalEvent::fromPayload(FakePayPal::event($type, $resource)));
    }
}
