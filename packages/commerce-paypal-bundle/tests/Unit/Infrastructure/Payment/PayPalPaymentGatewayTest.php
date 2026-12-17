<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\Payment;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalOrders;
use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalNotifications;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayPalPaymentGateway::class)]
#[CoversClass(PayPalOrders::class)]
final class PayPalPaymentGatewayTest extends TestCase
{
    private Order $order;

    protected function setUp(): void
    {
        $this->order = Order::open('1001', Currency::of('CAD'));
    }

    public function testTheMethodsItAnswersFor(): void
    {
        $paypal = new FakePayPal();
        $gateway = new PayPalPaymentGateway($paypal->api(), $paypal->verification(), FakePayPal::pages(), ['paypal', 'venmo', 'paypal']);

        self::assertTrue($gateway->supports('paypal'));
        self::assertTrue($gateway->supports('venmo'));
        self::assertFalse($gateway->supports('card'));
        self::assertTrue(new FakePayPal()->gateway()->supports('paypal'));
        self::assertFalse(new FakePayPal()->gateway()->supports('venmo'));
        self::assertTrue(new PayPalPaymentGateway($paypal->api(), $paypal->verification(), FakePayPal::pages(), ['a'.str_repeat('b', 31)])->supports('a'.str_repeat('b', 31)));
    }

    public function testTheDefaultsAnswerForPayPalAndCaptureAtOnce(): void
    {
        $paypal = new FakePayPal();
        $gateway = new PayPalPaymentGateway($paypal->api(), $paypal->verification(), FakePayPal::pages());

        self::assertTrue($gateway->supports('paypal'));
        self::assertSame([GatewayCapability::Refund, GatewayCapability::PartialRefund], $gateway->capabilities()->all());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedMethods(): iterable
    {
        yield 'none' => [[], 'The PayPal gateway answers for one payment method or more.'];
        yield 'an uppercase letter' => [['PayPal'], 'A payment method name is up to 32 lowercase letters'];
        yield 'a digit first' => [['1paypal'], 'A payment method name is up to 32 lowercase letters'];
        yield 'too long' => [['a'.str_repeat('b', 32)], 'A payment method name is up to 32 lowercase letters'];
        yield 'a line feed' => [["paypal\n"], 'A payment method name is up to 32 lowercase letters'];
        yield 'a dash' => [['pay-pal'], 'A payment method name is up to 32 lowercase letters'];
    }

    /**
     * @param list<string> $methods
     */
    #[DataProvider('refusedMethods')]
    public function testRefusedMethods(array $methods, string $message): void
    {
        $paypal = new FakePayPal();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new PayPalPaymentGateway($paypal->api(), $paypal->verification(), FakePayPal::pages(), $methods);
    }

    public function testStartCreatesAnOrderForThePaymentsAmountAndAnswersThePageOfApproval(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders', FakePayPal::createdOrder(), 200);

        $payment = $this->payment(1234);

        $start = $paypal->gateway()->start($payment, $this->order);

        self::assertSame([FakePayPal::ORDER, FakePayPal::APPROVE, null], [$start->externalReference, $start->redirectUrl, $start->clientSecret]);
        self::assertSame(['POST /v2/checkout/orders'], $paypal->calls());
        self::assertSame('phil-payment-'.$payment->id, $paypal->request(1)['headers']['paypal-request-id']);
        self::assertSame([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment->id,
                'custom_id' => $payment->id,
                'description' => 'Order 1001',
                'amount' => ['currency_code' => 'CAD', 'value' => '12.34'],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => 'https://shop.example/orders/1001/paid',
                'cancel_url' => 'https://shop.example/orders/1001',
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ], $paypal->body(1));
    }

    public function testAManualCaptureOnlyAuthorizesAndTheBrandIsShown(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders', FakePayPal::createdOrder(), 201);

        $paypal->gateway(true, new ReturnPages('https://shop.example/paid', 'https://shop.example/cart', 'Achat {order}', 'Boutique'))->start($this->payment(1234), $this->order);

        $body = $paypal->body(1);
        self::assertSame('AUTHORIZE', $body['intent']);
        self::assertIsArray($body['purchase_units']);
        self::assertIsArray($body['purchase_units'][0]);
        self::assertSame('Achat 1001', $body['purchase_units'][0]['description']);
        self::assertSame(['paypal' => ['experience_context' => ['return_url' => 'https://shop.example/paid', 'cancel_url' => 'https://shop.example/cart', 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING', 'brand_name' => 'Boutique']]], $body['payment_source']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function approvalPages(): iterable
    {
        yield 'the sandbox' => ['https://www.sandbox.paypal.com/checkoutnow?token=A'];
        yield 'the live site' => ['https://www.paypal.com/checkoutnow?token=A'];
        yield 'without www' => ['https://paypal.com/checkoutnow?token=A'];
        yield 'the sandbox without www' => ['https://sandbox.paypal.com/checkoutnow?token=A'];
    }

    #[DataProvider('approvalPages')]
    public function testTheApprovalPageIsPayPals(string $page): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders', FakePayPal::createdOrder(approve: $page));

        self::assertSame($page, $paypal->gateway()->start($this->payment(1234), $this->order)->redirectUrl);
    }

    public function testAnOrderOfTheOlderApproveLinkIsTaken(): void
    {
        $paypal = new FakePayPal();
        $order = FakePayPal::createdOrder();
        $order['links'] = [['rel' => 'approve', 'href' => FakePayPal::APPROVE]];
        $paypal->answer('POST', '/v2/checkout/orders', $order);

        self::assertSame(FakePayPal::APPROVE, $paypal->gateway()->start($this->payment(1234), $this->order)->redirectUrl);
    }

    public function testThePayerActionLinkComesBeforeTheApproveLink(): void
    {
        $paypal = new FakePayPal();
        $order = FakePayPal::createdOrder();
        $order['links'] = [['rel' => 'approve', 'href' => 'https://www.paypal.com/old'], ['rel' => 'payer-action', 'href' => FakePayPal::APPROVE]];
        $paypal->answer('POST', '/v2/checkout/orders', $order);

        self::assertSame(FakePayPal::APPROVE, $paypal->gateway()->start($this->payment(1234), $this->order)->redirectUrl);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unusableOrders(): iterable
    {
        yield 'no id' => [['links' => [['rel' => 'payer-action', 'href' => FakePayPal::APPROVE]]]];
        yield 'an id of a slash' => [FakePayPal::createdOrder('a/b')];
        yield 'no page' => [['id' => FakePayPal::ORDER, 'links' => [['rel' => 'self', 'href' => 'https://api-m.paypal.com/']]]];
        yield 'a page elsewhere' => [FakePayPal::createdOrder(approve: 'https://evil.example/checkoutnow')];
        yield 'a page of a lookalike host' => [FakePayPal::createdOrder(approve: 'https://www.paypal.com.evil.example/checkoutnow')];
        yield 'a page over http' => [FakePayPal::createdOrder(approve: 'http://www.paypal.com/checkoutnow')];
        yield 'a page and a line feed' => [FakePayPal::createdOrder(approve: "https://www.paypal.com/checkoutnow\n")];
        yield 'a page before the address' => [FakePayPal::createdOrder(approve: 'xhttps://www.paypal.com/checkoutnow')];
        yield 'a page too long' => [FakePayPal::createdOrder(approve: 'https://www.paypal.com/'.str_repeat('a', 2001))];
        yield 'a page of nothing' => [FakePayPal::createdOrder(approve: 'https://www.paypal.com/')];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('unusableOrders')]
    public function testAnOrderWithoutItsIdOrPageFails(array $answer): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders', $answer);

        try {
            $paypal->gateway()->start($this->payment(1234), $this->order);
            self::fail('No order to hand over.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame('PayPal answered POST /v2/checkout/orders with no order and approval page of PayPal.', $payPalRequestFailed->getMessage());
            self::assertSame([200, null, null, null], [$payPalRequestFailed->status, $payPalRequestFailed->name, $payPalRequestFailed->issue, $payPalRequestFailed->debugId]);
        }
    }

    public function testAPageOfTheLongestLengthIsTaken(): void
    {
        $paypal = new FakePayPal();
        $page = 'https://www.paypal.com/'.str_repeat('a', 2000);
        $paypal->answer('POST', '/v2/checkout/orders', FakePayPal::createdOrder(approve: $page));

        self::assertSame($page, $paypal->gateway()->start($this->payment(1234), $this->order)->redirectUrl);
    }

    public function testTheCapabilitiesFollowTheCapture(): void
    {
        self::assertSame([GatewayCapability::Refund, GatewayCapability::PartialRefund], new FakePayPal()->gateway()->capabilities()->all());
        self::assertSame([GatewayCapability::Refund, GatewayCapability::PartialRefund, GatewayCapability::DelayedCapture, GatewayCapability::PartialCapture], new FakePayPal()->gateway(true)->capabilities()->all());
    }

    public function testARefundRefundsTheOrdersCaptureAndNamesTheOrder(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('captures', [FakePayPal::payment('VOIDED1', 'DECLINED'), FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED')]));
        $paypal->answer('POST', '/v2/payments/captures/'.FakePayPal::CAPTURE.'/refund', FakePayPal::refund('PENDING'), 201);

        $paypal->gateway()->refund($this->started(), Money::of(500, Currency::of('CAD')), 'refund-key-1');

        self::assertSame(['GET /v2/checkout/orders/'.FakePayPal::ORDER, 'POST /v2/payments/captures/'.FakePayPal::CAPTURE.'/refund'], $paypal->calls());
        self::assertSame(['amount' => ['currency_code' => 'CAD', 'value' => '5.00'], 'custom_id' => 'phil-order-'.FakePayPal::ORDER], $paypal->body(2));
        self::assertSame('refund-key-1', $paypal->request(2)['headers']['paypal-request-id']);
    }

    public function testARefundAskedAgainFindsTheCaptureRefunded(): void
    {
        foreach (['PARTIALLY_REFUNDED', 'REFUNDED'] as $status) {
            $paypal = new FakePayPal();
            $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('captures', [FakePayPal::payment(FakePayPal::CAPTURE, $status)]));
            $paypal->answer('POST', '/v2/payments/captures/'.FakePayPal::CAPTURE.'/refund', FakePayPal::refund(), 201);

            $paypal->gateway()->refund($this->started(), Money::of(500, Currency::of('CAD')), 'refund-key-1');

            self::assertCount(2, $paypal->calls(), $status);
        }
    }

    public function testARefundOfAnOrderWithoutACompletedCaptureFails(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('captures', [FakePayPal::payment(FakePayPal::CAPTURE, 'PENDING')]));

        try {
            $paypal->gateway()->refund($this->started(), Money::of(500, Currency::of('CAD')), 'refund-key-1');
            self::fail('Nothing to refund.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame('PayPal answered GET /v2/checkout/orders with an order without a completed capture.', $payPalRequestFailed->getMessage());
        }

        self::assertCount(1, $paypal->calls());
    }

    public function testARefundIsInTheCurrencyOfItsPayment(): void
    {
        $paypal = new FakePayPal();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A refund is in the currency of its payment.');

        $paypal->gateway()->refund($this->started(), Money::of(500, Currency::of('USD')), 'refund-key-1');
    }

    public function testAPaymentNeverHandedOverHasNothingToRefundOrCaptureOrComplete(): void
    {
        $gateway = new FakePayPal()->gateway(true);

        foreach ([
            'A payment PayPal never took has nothing to refund.' => static function (Payment $payment) use ($gateway): void {
                $gateway->refund($payment, Money::of(1, Currency::of('CAD')), 'k');
            },
            'A payment PayPal never took has nothing to capture.' => static function (Payment $payment) use ($gateway): void {
                $gateway->capture($payment, Money::of(1, Currency::of('CAD')));
            },
            'A payment never handed to PayPal has no order to complete.' => static function (Payment $payment) use ($gateway): void {
                $gateway->complete($payment);
            },
        ] as $message => $call) {
            try {
                $call($this->payment(1500));
                self::fail($message);
            } catch (LogicException $logicException) {
                self::assertSame($message, $logicException->getMessage());
            }
        }
    }

    public function testAReferenceOfAnotherShapeIsNeverPutInAPath(): void
    {
        $gateway = new FakePayPal()->gateway(true);
        $payment = $this->payment(1500);
        $payment->handOver(PaymentStart::of('../../v1/x'));

        foreach ([
            static function () use ($gateway, $payment): void {
                $gateway->refund($payment, Money::of(1, Currency::of('CAD')), 'k');
            },
            static function () use ($gateway, $payment): void {
                $gateway->capture($payment, Money::of(1, Currency::of('CAD')));
            },
            static function () use ($gateway, $payment): void {
                $gateway->complete($payment);
            },
        ] as $call) {
            try {
                $call();
                self::fail('Refused.');
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertSame('A PayPal id is 1 to 64 letters, digits or "-".', $invalidArgumentException->getMessage());
            }
        }
    }

    public function testACaptureTakesPartOfTheAuthorizationAsItsFinalCapture(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('authorizations', [FakePayPal::payment('VOIDED1', 'VOIDED'), FakePayPal::payment(FakePayPal::AUTHORIZATION, 'CREATED')]));
        $paypal->answer('POST', '/v2/payments/authorizations/'.FakePayPal::AUTHORIZATION.'/capture', ['id' => FakePayPal::CAPTURE, 'status' => 'COMPLETED'], 201);

        $payment = $this->started();

        $paypal->gateway(true)->capture($payment, Money::of(1000, Currency::of('CAD')));

        self::assertSame(['GET /v2/checkout/orders/'.FakePayPal::ORDER, 'POST /v2/payments/authorizations/'.FakePayPal::AUTHORIZATION.'/capture'], $paypal->calls());
        self::assertSame(['amount' => ['currency_code' => 'CAD', 'value' => '10.00'], 'final_capture' => true], $paypal->body(2));
        self::assertSame('phil-capture-'.$payment->id, $paypal->request(2)['headers']['paypal-request-id']);
    }

    public function testACaptureAskedAgainFindsTheAuthorizationCaptured(): void
    {
        foreach (['PENDING', 'CAPTURED', 'PARTIALLY_CAPTURED'] as $status) {
            $paypal = new FakePayPal();
            $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('authorizations', [FakePayPal::payment(FakePayPal::AUTHORIZATION, $status)]));
            $paypal->answer('POST', '/v2/payments/authorizations/'.FakePayPal::AUTHORIZATION.'/capture', ['id' => FakePayPal::CAPTURE], 201);

            $paypal->gateway(true)->capture($this->started(), Money::of(1000, Currency::of('CAD')));

            self::assertCount(2, $paypal->calls(), $status);
        }
    }

    public function testACaptureOfAnOrderWithoutAnAuthorizationFails(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, FakePayPal::order('authorizations', [FakePayPal::payment(FakePayPal::AUTHORIZATION, 'VOIDED')]));

        $this->expectException(PayPalRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('PayPal answered GET /v2/checkout/orders with an order without an authorization.');

        $paypal->gateway(true)->capture($this->started(), Money::of(1000, Currency::of('CAD')));
    }

    public function testACaptureIsInTheCurrencyOfItsPayment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A capture is in the currency of its payment.');

        new FakePayPal()->gateway(true)->capture($this->started(), Money::of(1000, Currency::of('USD')));
    }

    public function testTheOrderIsFoundInAnyPurchaseUnit(): void
    {
        $paypal = new FakePayPal();
        $order = FakePayPal::order('captures', []);
        $order['purchase_units'] = [['payments' => []], 'x', ['payments' => ['captures' => [['id' => 'a/b', 'status' => 'COMPLETED']]]], ['payments' => ['captures' => [FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED')]]]];
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, $order);
        $paypal->answer('POST', '/v2/payments/captures/'.FakePayPal::CAPTURE.'/refund', FakePayPal::refund(), 201);

        // A capture whose id is unreadable is passed over.
        $paypal->gateway()->refund($this->started(), Money::of(500, Currency::of('CAD')), 'k');

        self::assertSame('POST /v2/payments/captures/'.FakePayPal::CAPTURE.'/refund', $paypal->calls()[1]);
    }

    public function testCompleteCapturesOrAuthorizesTheApprovedOrder(): void
    {
        foreach ([[false, 'capture'], [true, 'authorize']] as [$manual, $action]) {
            $paypal = new FakePayPal();
            $paypal->answer('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/'.$action, ['id' => FakePayPal::ORDER, 'status' => 'COMPLETED'], 201);

            self::assertTrue($paypal->gateway($manual)->complete($this->started()));
            self::assertSame(['POST /v2/checkout/orders/'.FakePayPal::ORDER.'/'.$action], $paypal->calls());
            self::assertSame('{}', $paypal->request(1)['body']);
            self::assertSame('phil-complete-'.FakePayPal::ORDER, $paypal->request(1)['headers']['paypal-request-id']);
        }
    }

    public function testAnOrderCompletedBeforeCountsAsCompleted(): void
    {
        foreach (['ORDER_ALREADY_CAPTURED', 'ORDER_ALREADY_AUTHORIZED'] as $issue) {
            $paypal = new FakePayPal();
            $paypal->refuse('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/capture', 422, 'UNPROCESSABLE_ENTITY', $issue);

            self::assertTrue($paypal->gateway()->complete($this->started()), $issue);
        }
    }

    public function testAnOrderPayPalRefusesToCompleteIsNotCompleted(): void
    {
        foreach (['INSTRUMENT_DECLINED', 'ORDER_NOT_APPROVED', null] as $issue) {
            $paypal = new FakePayPal();
            $paypal->refuse('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/capture', 422, 'UNPROCESSABLE_ENTITY', $issue);

            self::assertFalse($paypal->gateway()->complete($this->started()));
        }
    }

    public function testAnOrderPayPalFailsToCompleteIsLeftToBeRetried(): void
    {
        foreach ([400, 500] as $status) {
            $paypal = new FakePayPal();
            $paypal->refuse('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/capture', $status, 'ERROR', 'ORDER_ALREADY_CAPTURED');

            try {
                $paypal->gateway()->complete($this->started());
                self::fail('Thrown.');
            } catch (PayPalRequestFailed $payPalRequestFailed) {
                self::assertSame($status, $payPalRequestFailed->status);
            }
        }
    }

    public function testAnOrderOfAnotherIntentIsNotCompleted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A PayPal order is captured or authorized: its intent is "CAPTURE" or "AUTHORIZE".');

        new PayPalOrders(new FakePayPal()->api())->complete(FakePayPal::ORDER, 'capture');
    }

    public function testAnApprovedOrderIsCompletedThenReadsAsProcessing(): void
    {
        foreach (['CAPTURE' => 'capture', 'AUTHORIZE' => 'authorize'] as $intent => $action) {
            $paypal = new FakePayPal();
            $paypal->verifies();
            $paypal->answer('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/'.$action, ['id' => FakePayPal::ORDER], 201);

            $notification = $this->read($paypal, PayPalNotifications::ORDER_APPROVED, ['id' => FakePayPal::ORDER, 'intent' => $intent]);

            self::assertSame([FakePayPal::EVENT, FakePayPal::ORDER, PaymentEvent::Processing, null], [$notification->id, $notification->externalReference, $notification->event, $notification->amount]);
            self::assertSame(['POST /v1/notifications/verify-webhook-signature', 'POST /v2/checkout/orders/'.FakePayPal::ORDER.'/'.$action], $paypal->calls());
        }
    }

    public function testAnApprovedOrderPayPalRefusesToCompleteReadsAsFailed(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();
        $paypal->refuse('POST', '/v2/checkout/orders/'.FakePayPal::ORDER.'/capture', 422, 'UNPROCESSABLE_ENTITY', 'INSTRUMENT_DECLINED');

        $notification = $this->read($paypal, PayPalNotifications::ORDER_APPROVED, ['id' => FakePayPal::ORDER, 'intent' => 'CAPTURE']);

        self::assertSame([FakePayPal::ORDER, PaymentEvent::Failed], [$notification->externalReference, $notification->event]);
    }

    public function testACompletedCaptureReadsAsCapturedForItsAmount(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();

        $notification = $this->read($paypal, PayPalNotifications::CAPTURE_COMPLETED, FakePayPal::payment(FakePayPal::CAPTURE, 'COMPLETED', '10.00'));

        self::assertSame([FakePayPal::ORDER, PaymentEvent::Captured, 1000], [$notification->externalReference, $notification->event, $notification->amount?->minorUnits]);
        self::assertSame(['POST /v1/notifications/verify-webhook-signature'], $paypal->calls());
    }

    public function testAnAuthorizationReadsAsAuthorized(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();

        $notification = $this->read($paypal, PayPalNotifications::AUTHORIZATION_CREATED, FakePayPal::payment(FakePayPal::AUTHORIZATION, 'CREATED'));

        self::assertSame([FakePayPal::ORDER, PaymentEvent::Authorized, null], [$notification->externalReference, $notification->event, $notification->amount]);
    }

    public function testARefundOfTheGatewayNamesItsOrderWithoutAskingPayPal(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();

        $notification = $this->read($paypal, PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund());

        self::assertSame([FakePayPal::ORDER, PaymentEvent::Refunded, 500], [$notification->externalReference, $notification->event, $notification->amount?->minorUnits]);
        self::assertCount(1, $paypal->calls());
    }

    public function testARefundMadeAtPayPalNamesTheOrderOfItsCapture(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();
        $paypal->answer('GET', '/v2/payments/captures/'.FakePayPal::CAPTURE, FakePayPal::payment(FakePayPal::CAPTURE, 'PARTIALLY_REFUNDED'));

        $notification = $this->read($paypal, PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(customId: null));

        self::assertSame([FakePayPal::ORDER, PaymentEvent::Refunded, 500], [$notification->externalReference, $notification->event, $notification->amount?->minorUnits]);
        self::assertSame(['POST /v1/notifications/verify-webhook-signature', 'GET /v2/payments/captures/'.FakePayPal::CAPTURE], $paypal->calls());
    }

    public function testARefundOfACaptureWithoutAnOrderIsIgnored(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();
        $paypal->answer('GET', '/v2/payments/captures/'.FakePayPal::CAPTURE, ['id' => FakePayPal::CAPTURE, 'supplementary_data' => ['related_ids' => ['order_id' => 'a/b']]]);

        $notification = $this->read($paypal, PayPalNotifications::CAPTURE_REFUNDED, FakePayPal::refund(customId: null));

        $this->assertIgnored($notification, PayPalNotifications::CAPTURE_REFUNDED);
    }

    public function testAnEventTheGatewayDoesNotActOnIsIgnoredWithoutAskingPayPalMore(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();

        $this->assertIgnored($this->read($paypal, 'CUSTOMER.DISPUTE.CREATED', ['dispute_id' => 'PP-D-1']), 'CUSTOMER.DISPUTE.CREATED');
        self::assertCount(1, $paypal->calls());
    }

    public function testAnEventPayPalDoesNotVerifyIsRefused(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies('FAILURE');

        $this->expectException(InvalidNotification::class);

        $this->read($paypal, PayPalNotifications::ORDER_APPROVED, ['id' => FakePayPal::ORDER, 'intent' => 'CAPTURE']);
    }

    private function payment(int $amount): Payment
    {
        return Payment::create($this->order, 'paypal', Money::of($amount, Currency::of('CAD')), new DateTimeImmutable('@'.FakePayPal::NOW));
    }

    private function started(): Payment
    {
        $payment = $this->payment(1500);
        $payment->handOver(PaymentStart::of(FakePayPal::ORDER, FakePayPal::APPROVE));

        return $payment;
    }

    private function assertIgnored(PaymentNotification $notification, string $type): void
    {
        self::assertTrue($notification->isIgnored());
        self::assertSame(FakePayPal::EVENT, $notification->id);
        self::assertSame($type, $notification->ignoredType);
        self::assertNull($notification->externalReference);
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function read(FakePayPal $paypal, string $type, array $resource): PaymentNotification
    {
        return $paypal->gateway()->read(FakePayPal::event($type, $resource), FakePayPal::headers());
    }
}
