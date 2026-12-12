<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Integration;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeEvent;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;

/**
 * Against Stripe's test mode, over the network: a PaymentIntent created for a payment, read back, then cancelled; and
 * a PaymentIntent authorized by Stripe's test card, then captured for part of it; and the test card saved, then
 * charged without the buyer. It runs only with a test key in
 * `PHIL_TEST_STRIPE_SECRET_KEY` (`sk_test_…`), and never with a live key.
 */
#[CoversClass(StripePaymentGateway::class)]
#[CoversClass(StripeApi::class)]
#[CoversClass(StripeSavedMethods::class)]
final class StripeTestModeTest extends TestCase
{
    public function testAPaymentIntentInTestMode(): void
    {
        $api = $this->api();
        $gateway = new StripePaymentGateway($api, $this->notifications($api));
        $order = Order::open('it-'.bin2hex(random_bytes(4)), Currency::of('CAD'));
        $payment = Payment::create($order, 'card', Money::of(1234, Currency::of('CAD')), new DateTimeImmutable());

        $start = $gateway->start($payment, $order);
        $intent = $api->get('/v1/payment_intents/'.$start->externalReference);

        self::assertSame(1234, $intent->int('amount'));
        self::assertSame('cad', $intent->string('currency'));
        self::assertSame($payment->id, $intent->object('metadata')->string('phil_payment'));
        self::assertFalse($intent->bool('livemode'));

        self::assertSame('canceled', $api->post('/v1/payment_intents/'.$start->externalReference.'/cancel', [])->string('status'));
    }

    /**
     * Authorized for 12.34 CAD by `pm_card_visa`, Stripe's test card, then captured for 10.00 CAD: Stripe receives
     * what was captured, holds nothing more, and announces the capture with the amount received.
     */
    public function testAPartialCaptureInTestMode(): void
    {
        $api = $this->api();
        $gateway = new StripePaymentGateway($api, $this->notifications($api), manualCapture: true);
        $order = Order::open('it-'.bin2hex(random_bytes(4)), Currency::of('CAD'));
        $payment = Payment::create($order, 'card', Money::of(1234, Currency::of('CAD')), new DateTimeImmutable());
        $start = $gateway->start($payment, $order);
        $payment->handOver($start);

        $authorized = $api->post('/v1/payment_intents/'.$start->externalReference.'/confirm', ['payment_method' => 'pm_card_visa']);

        self::assertSame('requires_capture', $authorized->string('status'));
        self::assertSame(1234, $authorized->int('amount_capturable'));

        $gateway->capture($payment, Money::of(1000, Currency::of('CAD')));
        $captured = $api->get('/v1/payment_intents/'.$start->externalReference);

        self::assertSame('succeeded', $captured->string('status'));
        self::assertSame(1000, $captured->int('amount_received'));
        self::assertSame(0, $captured->int('amount_capturable'));

        $notification = StripeNotifications::interpret(StripeEvent::fromPayload(json_encode([
            'id' => 'evt_partial_capture',
            'object' => 'event',
            'type' => 'payment_intent.succeeded',
            'livemode' => false,
            'data' => ['object' => ['id' => $captured->string('id'), 'object' => 'payment_intent', 'amount_received' => $captured->int('amount_received'), 'currency' => $captured->string('currency')]],
        ], \JSON_THROW_ON_ERROR)));

        self::assertSame(1000, $notification->amount?->minorUnits);
    }

    /**
     * A card saved by a SetupIntent with `pm_card_visa`, Stripe's test card, then charged without the buyer: the
     * PaymentIntent succeeds at once for the customer and the method saved.
     */
    public function testASavedCardChargedOffSessionInTestMode(): void
    {
        $api = $this->api();
        $methods = new StripeSavedMethods($api);
        $customer = $methods->customer('it-'.bin2hex(random_bytes(4)));
        [$setupIntent] = $methods->setUp($customer, 'card', 'it-'.bin2hex(random_bytes(8)));

        self::assertNull(new StripeSavedMethods($api)->saved($setupIntent), 'Nothing is saved before the buyer confirms.');

        $api->post('/v1/setup_intents/'.$setupIntent.'/confirm', ['payment_method' => 'pm_card_visa']);
        $saved = $methods->saved($setupIntent);

        self::assertNotNull($saved);
        self::assertSame([$customer, 'card'], [$saved->customerReference, $saved->method]);

        $gateway = new StripePaymentGateway($api, $this->notifications($api));
        $order = Order::open('it-'.bin2hex(random_bytes(4)), Currency::of('CAD'));
        $payment = Payment::create($order, 'card', Money::of(1234, Currency::of('CAD')), new DateTimeImmutable());
        $charged = $api->get('/v1/payment_intents/'.$gateway->chargeOffSession($payment, $order, $saved)->externalReference);

        self::assertSame('succeeded', $charged->string('status'));
        self::assertSame(1234, $charged->int('amount_received'));
        self::assertSame($customer, $charged->string('customer'));
        self::assertSame($saved->methodReference, $charged->string('payment_method'));
        self::assertSame('true', $charged->object('metadata')->string('phil_off_session'));
    }

    private function api(): StripeApi
    {
        $key = getenv('PHIL_TEST_STRIPE_SECRET_KEY');

        if (!\is_string($key) || !str_starts_with($key, 'sk_test_')) {
            self::markTestSkipped('Set PHIL_TEST_STRIPE_SECRET_KEY to a test key (sk_test_…) to run this test against Stripe.');
        }

        return new StripeApi(new SafeHttpClient(limits: StripeApi::limits()), $key);
    }

    private function notifications(StripeApi $api): StripeNotifications
    {
        return new StripeNotifications(new WebhookSignature(['whsec_NotUsedByThisTestAtAll0001'], new NativeClock()), $api);
    }
}
