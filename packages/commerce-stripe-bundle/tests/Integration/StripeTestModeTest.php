<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Integration;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;

/**
 * Against Stripe's test mode, over the network: a PaymentIntent created for a payment, read back, then cancelled. It
 * runs only with a test key in `PHIL_TEST_STRIPE_SECRET_KEY` (`sk_test_…`), and never with a live key.
 */
#[CoversClass(StripePaymentGateway::class)]
#[CoversClass(StripeApi::class)]
final class StripeTestModeTest extends TestCase
{
    public function testAPaymentIntentInTestMode(): void
    {
        $key = getenv('PHIL_TEST_STRIPE_SECRET_KEY');

        if (!\is_string($key) || !str_starts_with($key, 'sk_test_')) {
            self::markTestSkipped('Set PHIL_TEST_STRIPE_SECRET_KEY to a test key (sk_test_…) to run this test against Stripe.');
        }

        $api = new StripeApi(new SafeHttpClient(limits: StripeApi::limits()), $key);
        $gateway = new StripePaymentGateway($api, new StripeNotifications(new WebhookSignature(['whsec_NotUsedByThisTestAtAll0001'], new NativeClock()), $api));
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
}
