<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Payment;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use Override;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceStripeBundle\Infrastructure\Payment\CheckoutPages;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripePaymentGateway::class)]
final class StripePaymentGatewayTest extends TestCase
{
    private FakeStripe $stripe;

    private Order $order;

    #[Override]
    protected function setUp(): void
    {
        $this->stripe = new FakeStripe();
        $this->order = Order::open('1001', Currency::of('CAD'));
    }

    public function testTheMethodsItAnswersFor(): void
    {
        $gateway = $this->gateway(methods: ['card', 'link', 'card']);

        self::assertTrue($gateway->supports('card'));
        self::assertTrue($gateway->supports('link'));
        self::assertFalse($gateway->supports('interac'));
        self::assertFalse($this->gateway()->supports('link'));
        self::assertTrue(new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications())->supports('card'), 'Cards by default.');
    }

    /**
     * @param list<string> $methods
     */
    #[DataProvider('refusedMethods')]
    public function testRefusedMethods(array $methods, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->gateway(methods: $methods);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedMethods(): iterable
    {
        yield 'none' => [[], 'The Stripe gateway answers for one payment method type or more.'];
        yield 'capitals' => [['Card'], 'A Stripe payment method type is up to 32 lowercase letters'];
        yield 'too long' => [[str_repeat('a', 33)], 'A Stripe payment method type is up to 32 lowercase letters'];
        yield 'a leading digit' => [['3ds'], 'A Stripe payment method type is up to 32 lowercase letters'];
        yield 'a line break' => [["card\n"], 'A Stripe payment method type is up to 32 lowercase letters'];
    }

    public function testTheLongestMethod(): void
    {
        self::assertTrue($this->gateway(methods: [str_repeat('a', 32)])->supports(str_repeat('a', 32)));
    }

    public function testAPaymentIntentForThePaymentsAmount(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');
        $payment = $this->payment(1500);

        $start = $this->gateway()->start($payment, $this->order);

        self::assertSame('pi_3QTestOnline0001', $start->externalReference);
        self::assertSame('pi_3QTestOnline0001_secret_TestSecret0001', $start->clientSecret);
        self::assertNull($start->redirectUrl);
        $request = $this->stripe->request(0);
        self::assertSame('POST', $request['method']);
        self::assertSame('/v1/payment_intents', $request['path']);
        self::assertSame('phil-payment-'.$payment->id, $request['headers']['idempotency-key']);
        self::assertSame([
            'amount' => '1500',
            'currency' => 'cad',
            'payment_method_types' => ['card'],
            'metadata' => ['phil_payment' => $payment->id, 'phil_order' => '1001', 'phil_channel' => 'online'],
        ], $request['body']);
    }

    public function testAPaymentIntentThatOnlyAuthorizes(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');
        $payment = $this->payment(1500);

        $this->manualGateway()->start($payment, $this->order);

        self::assertSame([
            'amount' => '1500',
            'currency' => 'cad',
            'capture_method' => 'manual',
            'payment_method_types' => ['card'],
            'metadata' => ['phil_payment' => $payment->id, 'phil_order' => '1001', 'phil_channel' => 'online'],
        ], $this->stripe->request(0)['body']);
    }

    public function testAManualCaptureIsNotForACheckout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A hosted Stripe Checkout captures at once: a manual capture is for a PaymentIntent.');

        new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), ['card'], new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart'), true);
    }

    /**
     * A capture of part of the authorization: Stripe releases the rest; asked twice, it is asked under the same key, so
     * that Stripe captures once.
     */
    public function testACaptureOfPartOfTheAuthorization(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents/pi_3QTestOnline0001/capture', 'payment_intent');
        $this->stripe->answerFixture('POST', '/v1/payment_intents/pi_3QTestOnline0001/capture', 'payment_intent');

        $payment = $this->started('pi_3QTestOnline0001');

        $this->manualGateway()->capture($payment, Money::of(1_000, Currency::of('CAD')));
        $this->manualGateway()->capture($payment, Money::of(1_000, Currency::of('CAD')));

        self::assertCount(2, $this->stripe->requests);

        foreach ($this->stripe->requests as $request) {
            self::assertSame('POST', $request['method']);
            self::assertSame('/v1/payment_intents/pi_3QTestOnline0001/capture', $request['path']);
            self::assertSame('phil-capture-'.$payment->id, $request['headers']['idempotency-key']);
            self::assertSame(['amount_to_capture' => '1000'], $request['body']);
        }
    }

    public function testACaptureOfAPaymentNeverStarted(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A payment Stripe never took has nothing to capture.');

        $this->manualGateway()->capture($this->payment(1500), Money::of(500, Currency::of('CAD')));
    }

    public function testACaptureInAnotherCurrency(): void
    {
        try {
            $this->manualGateway()->capture($this->started('pi_3QTestOnline0001'), Money::of(500, Currency::of('USD')));
            self::fail('A capture in another currency is refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('A capture is in the currency of its payment.', $invalidArgumentException->getMessage());
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testACaptureOfASessionAsksNothing(): void
    {
        try {
            $this->gateway()->capture($this->started('cs_test_a1TestSession0001', 'https://checkout.stripe.com/c/pay/cs_test_a1TestSession0001'), Money::of(500, Currency::of('CAD')));
            self::fail('A Checkout Session is not captured.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testACaptureRefusedByStripe(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents/pi_3QTestOnline0001/capture', 'error_card_declined', 402);

        $this->expectException(StripeRequestFailed::class);

        $this->manualGateway()->capture($this->started('pi_3QTestOnline0001'), Money::of(500, Currency::of('CAD')));
    }

    public function testStartingTwiceAsksWithTheSameKey(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');

        $payment = $this->payment(1500);

        $first = $this->gateway()->start($payment, $this->order);
        $second = $this->gateway()->start($payment, $this->order);

        self::assertSame($first->externalReference, $second->externalReference);
        self::assertSame($this->stripe->request(0)['headers']['idempotency-key'], $this->stripe->request(1)['headers']['idempotency-key']);
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('unexpectedIntents')]
    public function testAnUnexpectedPaymentIntent(array $answer): void
    {
        $this->stripe->answer('POST', '/v1/payment_intents', json_encode($answer, \JSON_THROW_ON_ERROR));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered POST /v1/payment_intents with no PaymentIntent and client secret.');

        $this->gateway()->start($this->payment(1500), $this->order);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unexpectedIntents(): iterable
    {
        yield 'no id' => [FakeStripe::object('payment_intent', ['id' => null])];
        yield 'no secret' => [FakeStripe::object('payment_intent', ['client_secret' => null])];
        yield 'the secret of another PaymentIntent' => [FakeStripe::object('payment_intent', ['client_secret' => 'pi_3QOther_secret_x'])];
        yield 'a secret that only starts with the id' => [FakeStripe::object('payment_intent', ['client_secret' => 'pi_3QTestOnline0001x'])];
    }

    public function testAPaymentRefusedByStripe(): void
    {
        $this->stripe->answer('POST', '/v1/payment_intents', FakeStripe::fixture('error_idempotency'), 400);

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered 400 to POST /v1/payment_intents (idempotency_error, no code).');

        $this->gateway()->start($this->payment(1500), $this->order);
    }

    public function testAPaymentInACurrencyStripeCountsOtherwiseAsksNothing(): void
    {
        $order = Order::open('1002', Currency::of('ISK'));
        $payment = Payment::create($order, 'card', Money::of(1000, Currency::of('ISK')), new DateTimeImmutable('@'.FakeStripe::NOW));

        try {
            $this->gateway()->start($payment, $order);
            self::fail('A payment in krónur is refused.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testACheckoutSessionForThePaymentsAmount(): void
    {
        $this->stripe->answerFixture('POST', '/v1/checkout/sessions', 'checkout_session');
        $payment = $this->payment(1500, 'link');

        $start = $this->checkoutGateway(['card', 'link'])->start($payment, $this->order);

        self::assertSame('cs_test_a1TestSession0001', $start->externalReference);
        self::assertSame('https://checkout.stripe.com/c/pay/cs_test_a1TestSession0001', $start->redirectUrl);
        self::assertNull($start->clientSecret);
        $request = $this->stripe->request(0);
        self::assertSame('phil-payment-'.$payment->id, $request['headers']['idempotency-key']);
        $metadata = ['phil_payment' => $payment->id, 'phil_order' => '1001', 'phil_channel' => 'online'];
        self::assertSame([
            'mode' => 'payment',
            'client_reference_id' => $payment->id,
            'line_items' => [['quantity' => '1', 'price_data' => ['amount' => '1500', 'currency' => 'cad', 'unit_amount' => '1500', 'product_data' => ['name' => 'Order 1001']]]],
            'payment_method_types' => ['link'],
            'success_url' => 'https://shop.example/orders/1001/paid?session={CHECKOUT_SESSION_ID}',
            'cancel_url' => 'https://shop.example/orders/1001',
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
        ], $request['body']);
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('unexpectedSessions')]
    public function testAnUnexpectedSession(array $answer): void
    {
        $this->stripe->answer('POST', '/v1/checkout/sessions', json_encode($answer, \JSON_THROW_ON_ERROR));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered POST /v1/checkout/sessions with no Checkout Session and https address.');

        $this->checkoutGateway()->start($this->payment(1500), $this->order);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unexpectedSessions(): iterable
    {
        yield 'no id' => [FakeStripe::object('checkout_session', ['id' => null])];
        yield 'no address' => [FakeStripe::object('checkout_session', ['url' => null])];
        yield 'a plain http address' => [FakeStripe::object('checkout_session', ['url' => 'http://checkout.stripe.com/c/pay/cs_test_a1'])];
        yield 'an address with a space' => [FakeStripe::object('checkout_session', ['url' => 'https://checkout.stripe.com/c/pay/cs test'])];
        yield 'an address too long' => [FakeStripe::object('checkout_session', ['url' => 'https://'.str_repeat('a', 2041)])];
        yield 'a prefixed address' => [FakeStripe::object('checkout_session', ['url' => 'javascript:https://checkout.stripe.com'])];
        yield 'an address with a line break' => [FakeStripe::object('checkout_session', ['url' => "https://checkout.stripe.com/c/pay/cs_test_a1\n"])];
    }

    public function testTheLongestAddress(): void
    {
        $this->stripe->answer('POST', '/v1/checkout/sessions', json_encode(FakeStripe::object('checkout_session', ['url' => 'https://'.str_repeat('a', 240)]), \JSON_THROW_ON_ERROR));

        self::assertSame('https://'.str_repeat('a', 240), $this->checkoutGateway()->start($this->payment(1500), $this->order)->redirectUrl);
    }

    public function testARefundCarriesTheIdempotencyKeyItIsGiven(): void
    {
        $this->stripe->answerFixture('POST', '/v1/refunds', 'refund');
        $this->stripe->answerFixture('POST', '/v1/refunds', 'refund');

        $payment = $this->started('pi_3QTestOnline0001');

        $this->gateway()->refund($payment, Money::of(500, Currency::of('CAD')), 'refund-0193-1');
        $this->gateway()->refund($payment, Money::of(500, Currency::of('CAD')), 'refund-0193-1');

        self::assertCount(2, $this->stripe->requests);

        foreach ($this->stripe->requests as $request) {
            self::assertSame('POST', $request['method']);
            self::assertSame('/v1/refunds', $request['path']);
            self::assertSame('refund-0193-1', $request['headers']['idempotency-key']);
            self::assertSame([
                'payment_intent' => 'pi_3QTestOnline0001',
                'amount' => '500',
                'metadata' => ['phil_payment' => $payment->id, 'phil_reference' => 'pi_3QTestOnline0001', 'phil_channel' => 'online'],
            ], $request['body']);
        }
    }

    public function testARefundOfACheckoutPaymentFindsItsPaymentIntent(): void
    {
        $this->stripe->answer('GET', '/v1/checkout/sessions/cs_test_a1TestSession0001', json_encode(FakeStripe::object('checkout_session', ['payment_intent' => 'pi_3QTestOnline0001']), \JSON_THROW_ON_ERROR));
        $this->stripe->answerFixture('POST', '/v1/refunds', 'refund');

        $payment = $this->started('cs_test_a1TestSession0001', 'https://checkout.stripe.com/c/pay/cs_test_a1TestSession0001');

        $this->checkoutGateway()->refund($payment, Money::of(500, Currency::of('CAD')), 'refund-2');

        self::assertSame('GET', $this->stripe->request(0)['method']);
        self::assertSame('pi_3QTestOnline0001', $this->stripe->request(1)['body']['payment_intent'] ?? null);
        self::assertSame('refund-2', $this->stripe->request(1)['headers']['idempotency-key']);
        self::assertSame(['phil_payment' => $payment->id, 'phil_reference' => 'cs_test_a1TestSession0001', 'phil_channel' => 'online'], $this->stripe->request(1)['body']['metadata'] ?? null);
    }

    public function testARefundOfASessionWithoutAPaymentIntent(): void
    {
        $this->stripe->answerFixture('GET', '/v1/checkout/sessions/cs_test_a1TestSession0001', 'checkout_session');
        $payment = $this->started('cs_test_a1TestSession0001', 'https://checkout.stripe.com/c/pay/cs_test_a1TestSession0001');

        try {
            $this->checkoutGateway()->refund($payment, Money::of(500, Currency::of('CAD')), 'refund-3');
            self::fail('A session without a PaymentIntent has nothing to refund.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame('Stripe answered GET /v1/checkout/sessions with a session without a PaymentIntent.', $stripeRequestFailed->getMessage());
        }

        self::assertCount(1, $this->stripe->requests);
    }

    public function testARefundOfAPaymentNeverStarted(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A payment Stripe never took has nothing to refund.');

        $this->gateway()->refund($this->payment(1500), Money::of(500, Currency::of('CAD')), 'refund-4');
    }

    public function testARefundInAnotherCurrency(): void
    {
        try {
            $this->gateway()->refund($this->started('pi_3QTestOnline0001'), Money::of(500, Currency::of('USD')), 'refund-5');
            self::fail('A refund in another currency is refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('A refund is in the currency of its payment.', $invalidArgumentException->getMessage());
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testARefundOfAReferenceOfAnotherMode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->gateway()->refund($this->started('cs_test_a1TestSession0001', 'https://checkout.stripe.com/c/pay/cs_test_a1TestSession0001'), Money::of(500, Currency::of('CAD')), 'refund-6');
    }

    #[DataProvider('paymentIntentEvents')]
    public function testANotificationOfAPaymentIntent(string $type, PaymentEvent $event): void
    {
        $notification = $this->read($this->gateway(), $type, FakeStripe::object('payment_intent'));

        self::assertSame('evt_1QTestEvent0001', $notification->id);
        self::assertSame('pi_3QTestOnline0001', $notification->externalReference);
        self::assertSame($event, $notification->event);
        self::assertNull($notification->amount);
    }

    /**
     * @return iterable<string, array{string, PaymentEvent}>
     */
    public static function paymentIntentEvents(): iterable
    {
        yield 'processing' => ['payment_intent.processing', PaymentEvent::Processing];
        yield 'succeeded' => ['payment_intent.succeeded', PaymentEvent::Captured];
        yield 'canceled' => ['payment_intent.canceled', PaymentEvent::Cancelled];
    }

    /**
     * A PaymentIntent captured for part of its authorization says so by its `amount_received`.
     */
    public function testACaptureNotificationCarriesWhatWasReceived(): void
    {
        $notification = $this->read($this->manualGateway(), 'payment_intent.succeeded', FakeStripe::object('payment_intent', ['amount_received' => 1_000, 'capture_method' => 'manual', 'status' => 'succeeded']));

        self::assertSame(PaymentEvent::Captured, $notification->event);
        self::assertInstanceOf(Money::class, $notification->amount);
        self::assertSame(1_000, $notification->amount->minorUnits);
        self::assertSame('CAD', $notification->amount->currency->code);
    }

    /**
     * Only a capture reads `amount_received`, here filled on an authorization to show it is not read.
     */
    public function testAnAuthorizationCarriesNoAmount(): void
    {
        $notification = $this->read($this->manualGateway(), 'payment_intent.amount_capturable_updated', FakeStripe::object('payment_intent', ['amount_capturable' => 1_500, 'amount_received' => 1_500, 'status' => 'requires_capture']));

        self::assertSame(PaymentEvent::Authorized, $notification->event);
        self::assertNull($notification->amount);
    }

    public function testARefundNotificationOfAPaymentIntent(): void
    {
        $notification = $this->read($this->gateway(), 'refund.updated', FakeStripe::object('refund', ['metadata' => []]));

        self::assertSame('re_3QTestRefund0001', $notification->id);
        self::assertSame('pi_3QTestOnline0001', $notification->externalReference);
        self::assertSame(PaymentEvent::Refunded, $notification->event);
        self::assertSame(500, $notification->amount?->minorUnits);
        self::assertSame([], $this->stripe->requests);
    }

    public function testADisputeOfAPaymentIntent(): void
    {
        $notification = $this->read($this->gateway(), 'charge.dispute.created', FakeStripe::object('dispute'));

        self::assertSame('pi_3QTestOnline0001', $notification->externalReference);
        self::assertSame(PaymentEvent::DisputeOpened, $notification->event);
    }

    public function testAPaymentIntentEventIsIgnoredInCheckoutMode(): void
    {
        $this->assertIgnored($this->read($this->checkoutGateway(), 'payment_intent.succeeded', FakeStripe::object('payment_intent')), 'payment_intent.succeeded');
    }

    public function testASessionEventIsIgnoredInPaymentIntentMode(): void
    {
        $this->assertIgnored($this->read($this->gateway(), 'checkout.session.completed', FakeStripe::object('checkout_session')), 'checkout.session.completed');
    }

    public function testAnEventOfAnotherTypeIsIgnored(): void
    {
        $this->assertIgnored($this->read($this->gateway(), 'customer.created', ['id' => 'cus_TestCustomer0001', 'object' => 'customer']), 'customer.created');
    }

    public function testAPendingRefundIsIgnored(): void
    {
        $this->assertIgnored($this->read($this->gateway(), 'refund.created', FakeStripe::object('refund', ['status' => 'pending'])), 'refund.created');
    }

    public function testAPaymentIntentOfATillIsIgnored(): void
    {
        $this->assertIgnored($this->read($this->gateway(), 'payment_intent.succeeded', FakeStripe::object('terminal_payment_intent')), 'payment_intent.succeeded');
    }

    public function testARefundOfATillIsIgnoredInCheckoutModeWithoutARequest(): void
    {
        $refund = FakeStripe::object('refund', ['metadata' => ['phil_channel' => 'terminal', 'phil_payment' => '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b']]);

        // A succeeded refund keeps its own id, under which Stripe may announce it twice.
        $this->assertIgnored($this->read($this->checkoutGateway(), 'refund.updated', $refund), 'refund.updated', 're_3QTestRefund0001');

        $this->expectException(OutOfBoundsException::class);
        $this->stripe->request(0);
    }

    public function testASessionNotification(): void
    {
        $notification = $this->read($this->checkoutGateway(), 'checkout.session.completed', FakeStripe::object('checkout_session', ['payment_status' => 'paid', 'payment_intent' => 'pi_3QTestOnline0001']));

        self::assertSame('cs_test_a1TestSession0001', $notification->externalReference);
        self::assertSame(PaymentEvent::Captured, $notification->event);
    }

    public function testARefundOfASessionMadeByTheGatewayNamesItsSession(): void
    {
        $notification = $this->read($this->checkoutGateway(), 'refund.created', FakeStripe::object('refund', ['metadata' => ['phil_channel' => 'online', 'phil_reference' => 'cs_test_a1TestSession0001']]));

        self::assertSame('cs_test_a1TestSession0001', $notification->externalReference);
        self::assertSame(PaymentEvent::Refunded, $notification->event);
        self::assertSame([], $this->stripe->requests);
    }

    public function testARefundOfASessionMadeElsewhereFindsItsSession(): void
    {
        $this->stripe->answerFixture('GET', '/v1/checkout/sessions?payment_intent=pi_3QTestOnline0001&limit=1', 'checkout_sessions_by_payment_intent');

        $notification = $this->read($this->checkoutGateway(), 'refund.created', FakeStripe::object('refund', ['metadata' => ['phil_reference' => 'pi_3QTestOnline0001']]));

        self::assertSame('cs_test_a1TestSession0001', $notification->externalReference);
        self::assertCount(1, $this->stripe->requests);
    }

    public function testADisputeOfASession(): void
    {
        $this->stripe->answerFixture('GET', '/v1/checkout/sessions?payment_intent=pi_3QTestOnline0001&limit=1', 'checkout_sessions_by_payment_intent');

        $notification = $this->read($this->checkoutGateway(), 'charge.dispute.closed', FakeStripe::object('dispute', ['status' => 'lost']));

        self::assertSame('cs_test_a1TestSession0001', $notification->externalReference);
        self::assertSame(PaymentEvent::DisputeLost, $notification->event);
    }

    public function testADisputeOfNoSessionIsIgnored(): void
    {
        $this->stripe->answer('GET', '/v1/checkout/sessions?payment_intent=pi_3QTestOnline0001&limit=1', '{"object":"list","data":[],"has_more":false}');

        $this->assertIgnored($this->read($this->checkoutGateway(), 'charge.dispute.created', FakeStripe::object('dispute'), 'evt_1QTestEvent0009'), 'charge.dispute.created', 'evt_1QTestEvent0009');
    }

    public function testAForgedNotification(): void
    {
        $payload = FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'));

        $this->expectException(InvalidNotification::class);

        $this->gateway()->read($payload, FakeStripe::sign($payload, 'whsec_AnAttackerChoseThisSecret00'));
    }

    /**
     * @param list<string> $methods
     */
    private function gateway(array $methods = ['card']): StripePaymentGateway
    {
        return new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), $methods);
    }

    private function manualGateway(): StripePaymentGateway
    {
        return new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), ['card'], manualCapture: true);
    }

    /**
     * @param list<string> $methods
     */
    private function checkoutGateway(array $methods = ['card']): StripePaymentGateway
    {
        return new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), $methods, new CheckoutPages(
            'https://shop.example/orders/{order}/paid?session={CHECKOUT_SESSION_ID}',
            'https://shop.example/orders/{order}',
        ));
    }

    private function payment(int $amount, string $method = 'card'): Payment
    {
        return Payment::create($this->order, $method, Money::of($amount, Currency::of('CAD')), new DateTimeImmutable('@'.FakeStripe::NOW));
    }

    private function started(string $reference, ?string $redirect = null): Payment
    {
        $payment = $this->payment(1500);
        $payment->handOver(PaymentStart::of($reference, $redirect, null === $redirect ? $reference.'_secret_x' : null));

        return $payment;
    }

    private function assertIgnored(PaymentNotification $notification, string $type, string $id = 'evt_1QTestEvent0001'): void
    {
        self::assertTrue($notification->isIgnored());
        self::assertSame($id, $notification->id);
        self::assertSame($type, $notification->ignoredType);
        self::assertNull($notification->externalReference);
    }

    /**
     * @param array<string, mixed> $object
     */
    private function read(StripePaymentGateway $gateway, string $type, array $object, string $id = 'evt_1QTestEvent0001'): PaymentNotification
    {
        $payload = FakeStripe::event($type, $object, id: $id);

        return $gateway->read($payload, FakeStripe::sign($payload));
    }
}
