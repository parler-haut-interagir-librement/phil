<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Integration;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalObject;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;

/**
 * Against PayPal's sandbox, over the network: an order created for a payment, to capture at once or to authorize, read
 * back waiting for its buyer, whom no test can be; and a webhook PayPal is asked to verify, which it refuses. It runs
 * only with the credentials of a sandbox REST app in `PHIL_TEST_PAYPAL_CLIENT_ID` and `PHIL_TEST_PAYPAL_CLIENT_SECRET`,
 * and always against the sandbox, never the live service.
 */
#[CoversClass(PayPalPaymentGateway::class)]
#[CoversClass(PayPalApi::class)]
#[CoversClass(WebhookVerification::class)]
final class PayPalSandboxTest extends TestCase
{
    public function testAnOrderToCaptureAtOnce(): void
    {
        $api = $this->api();
        [$payment, $order] = $this->start($api, false);

        self::assertSame('CAPTURE', $order->string('intent'));
        self::assertSame('PAYER_ACTION_REQUIRED', $order->string('status'));
        $unit = $order->list('purchase_units')[0] ?? self::fail('The order has its purchase unit.');
        self::assertSame(['CAD', '12.34'], [$unit->object('amount')->string('currency_code'), $unit->object('amount')->string('value')]);
        self::assertSame($payment->id, $unit->string('custom_id'));
    }

    public function testAnOrderToAuthorize(): void
    {
        [, $order] = $this->start($this->api(), true);

        self::assertSame('AUTHORIZE', $order->string('intent'));
    }

    public function testAWebhookPayPalNeverSentIsNotVerified(): void
    {
        $verification = new WebhookVerification($this->api(), 'WH-PHIL-TEST-NOT-A-WEBHOOK');

        $this->expectException(InvalidNotification::class);

        $verification->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', ['id' => FakePayPal::CAPTURE]), FakePayPal::headers());
    }

    /**
     * @return array{Payment, PayPalObject}
     */
    private function start(PayPalApi $api, bool $manualCapture): array
    {
        $gateway = new PayPalPaymentGateway($api, new WebhookVerification($api, 'WH-PHIL-TEST-NOT-A-WEBHOOK'), new ReturnPages('https://shop.example/orders/{order}/paid', 'https://shop.example/orders/{order}'), manualCapture: $manualCapture);
        $order = Order::open('it-'.bin2hex(random_bytes(4)), Currency::of('CAD'));
        $payment = Payment::create($order, 'paypal', Money::of(1234, Currency::of('CAD')), new DateTimeImmutable());

        $start = $gateway->start($payment, $order);

        self::assertStringStartsWith('https://www.sandbox.paypal.com/', (string) $start->redirectUrl);

        return [$payment, $api->get('/v2/checkout/orders/'.$start->externalReference)];
    }

    private function api(): PayPalApi
    {
        $clientId = getenv('PHIL_TEST_PAYPAL_CLIENT_ID');
        $clientSecret = getenv('PHIL_TEST_PAYPAL_CLIENT_SECRET');

        if (!\is_string($clientId) || '' === $clientId || !\is_string($clientSecret) || '' === $clientSecret) {
            self::markTestSkipped("Set PHIL_TEST_PAYPAL_CLIENT_ID and PHIL_TEST_PAYPAL_CLIENT_SECRET to the credentials of a sandbox REST app to run this test against PayPal's sandbox.");
        }

        return new PayPalApi(new SafeHttpClient(limits: PayPalApi::limits()), PayPalEnvironment::Sandbox, $clientId, $clientSecret, new NativeClock());
    }
}
