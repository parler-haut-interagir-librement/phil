<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Stripe;

use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeEvent;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeReading;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeNotifications::class)]
#[CoversClass(StripeReading::class)]
final class StripeNotificationsTest extends TestCase
{
    private const array ALL = [...StripeNotifications::PAYMENT_INTENT, ...StripeNotifications::CHECKOUT, ...StripeNotifications::REFUND, ...StripeNotifications::DISPUTE];

    /**
     * @param array<string, mixed> $object
     */
    #[DataProvider('readings')]
    public function testWhatAnEventSays(string $type, array $object, PaymentEvent $event, ?string $paymentIntent): void
    {
        $reading = $this->read(FakeStripe::event($type, $object));

        self::assertSame('evt_1QTestEvent0001', $reading->id);
        self::assertSame($type, $reading->type);
        self::assertSame($event, $reading->event);
        self::assertSame($paymentIntent, $reading->paymentIntent);
        self::assertNull($reading->amount);
        self::assertSame($object['id'], $reading->object->string('id'));
    }

    public function testAVerifiedEventIsInterpretedWithoutItsSignature(): void
    {
        $reading = StripeNotifications::interpret(StripeEvent::fromPayload(FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'))));

        self::assertSame(PaymentEvent::Captured, $reading->event);
        self::assertSame('pi_3QTestOnline0001', $reading->paymentIntent);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, PaymentEvent, ?string}>
     */
    public static function readings(): iterable
    {
        $intent = FakeStripe::object('payment_intent');
        $session = FakeStripe::object('checkout_session');
        $paid = FakeStripe::object('checkout_session', ['payment_status' => 'paid', 'payment_intent' => 'pi_3QTestOnline0001']);
        $dispute = FakeStripe::object('dispute');

        yield 'processing' => ['payment_intent.processing', $intent, PaymentEvent::Processing, 'pi_3QTestOnline0001'];
        yield 'authorized' => ['payment_intent.amount_capturable_updated', $intent, PaymentEvent::Authorized, 'pi_3QTestOnline0001'];
        yield 'succeeded' => ['payment_intent.succeeded', $intent, PaymentEvent::Captured, 'pi_3QTestOnline0001'];
        yield 'canceled' => ['payment_intent.canceled', $intent, PaymentEvent::Cancelled, 'pi_3QTestOnline0001'];
        yield 'session paid' => ['checkout.session.completed', $paid, PaymentEvent::Captured, 'pi_3QTestOnline0001'];
        yield 'session waiting' => ['checkout.session.completed', $session, PaymentEvent::Processing, null];
        yield 'session paid later' => ['checkout.session.async_payment_succeeded', $paid, PaymentEvent::Captured, 'pi_3QTestOnline0001'];
        yield 'session failed' => ['checkout.session.async_payment_failed', $session, PaymentEvent::Failed, null];
        yield 'session expired' => ['checkout.session.expired', $session, PaymentEvent::Cancelled, null];
        yield 'dispute opened' => ['charge.dispute.created', $dispute, PaymentEvent::DisputeOpened, 'pi_3QTestOnline0001'];
        yield 'dispute won' => ['charge.dispute.closed', ['status' => 'won'] + $dispute, PaymentEvent::DisputeWon, 'pi_3QTestOnline0001'];
        yield 'inquiry closed' => ['charge.dispute.closed', ['status' => 'warning_closed'] + $dispute, PaymentEvent::DisputeWon, 'pi_3QTestOnline0001'];
        yield 'dispute lost' => ['charge.dispute.closed', ['status' => 'lost'] + $dispute, PaymentEvent::DisputeLost, 'pi_3QTestOnline0001'];
        yield 'dispute of another prefix' => ['charge.dispute.created', ['id' => 'du_1QTestDispute001'] + $dispute, PaymentEvent::DisputeOpened, 'pi_3QTestOnline0001'];
        yield 'dispute on an expanded PaymentIntent' => ['charge.dispute.created', ['payment_intent' => ['id' => 'pi_3QTestOnline0001', 'object' => 'payment_intent']] + $dispute, PaymentEvent::DisputeOpened, 'pi_3QTestOnline0001'];
    }

    /**
     * A succeeded PaymentIntent is read with what Stripe received — less than its amount after a partial capture —;
     * no other event of a PaymentIntent reads `amount_received`.
     */
    #[DataProvider('paymentIntentAmounts')]
    public function testOnlyACaptureCarriesWhatWasReceived(string $type, ?int $amount): void
    {
        $reading = $this->read(FakeStripe::event($type, FakeStripe::object('payment_intent', ['amount_received' => 1_000])));

        self::assertSame($amount, $reading->amount?->minorUnits);
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function paymentIntentAmounts(): iterable
    {
        yield 'succeeded' => ['payment_intent.succeeded', 1_000];
        yield 'processing' => ['payment_intent.processing', null];
        yield 'authorized' => ['payment_intent.amount_capturable_updated', null];
        yield 'canceled' => ['payment_intent.canceled', null];
    }

    #[DataProvider('refundEvents')]
    public function testARefundIsReadUnderItsOwnId(string $type): void
    {
        $reading = $this->read(FakeStripe::event($type, FakeStripe::object('refund')));

        self::assertSame('re_3QTestRefund0001', $reading->id);
        self::assertSame(PaymentEvent::Refunded, $reading->event);
        self::assertSame('pi_3QTestOnline0001', $reading->paymentIntent);
        self::assertTrue(Money::of(500, Currency::of('CAD'))->equals($reading->amount ?? Money::zero(Currency::of('CAD'))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refundEvents(): iterable
    {
        yield 'created' => ['refund.created'];
        yield 'updated' => ['refund.updated'];
    }

    /**
     * @param array<string, mixed> $object
     */
    #[DataProvider('unreadable')]
    public function testAnEventNotReadable(string $type, array $object, string $message): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->read(FakeStripe::event($type, $object));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function unreadable(): iterable
    {
        $refund = FakeStripe::object('refund');
        $dispute = FakeStripe::object('dispute');
        $refundShape = 'A Stripe refund names its PaymentIntent, a positive amount and a known currency.';

        yield 'a PaymentIntent event about a charge' => ['payment_intent.succeeded', ['object' => 'charge', 'id' => 'ch_3QTestCharge0001'], 'The object of the Stripe event is not a payment_intent.'];
        yield 'a PaymentIntent without an id' => ['payment_intent.succeeded', ['object' => 'payment_intent'], 'The object of the Stripe event is not a payment_intent.'];
        yield 'a PaymentIntent of a session id' => ['payment_intent.succeeded', ['object' => 'payment_intent', 'id' => 'cs_test_a1'], 'is not a payment_intent'];
        yield 'a session event about a PaymentIntent' => ['checkout.session.completed', FakeStripe::object('payment_intent'), 'The object of the Stripe event is not a checkout.session.'];
        yield 'a session needing no payment' => ['checkout.session.completed', FakeStripe::object('checkout_session', ['payment_status' => 'no_payment_required']), 'A completed Checkout Session is paid, or unpaid while its payment is on its way.'];
        yield 'a refund about a dispute' => ['refund.created', $dispute, 'The object of the Stripe event is not a refund.'];
        yield 'a refund of nothing' => ['refund.created', ['amount' => 0] + $refund, $refundShape];
        yield 'a refund of an unknown currency' => ['refund.created', ['currency' => 'zzz'] + $refund, $refundShape];
        yield 'a refund in krónur' => ['refund.created', ['currency' => 'isk'] + $refund, $refundShape];
        yield 'a refund without a PaymentIntent' => ['refund.created', array_diff_key($refund, ['payment_intent' => true]), $refundShape];
        yield 'a dispute about a refund' => ['charge.dispute.created', $refund, 'The object of the Stripe event is not a dispute.'];
        yield 'a dispute without an id' => ['charge.dispute.created', array_diff_key($dispute, ['id' => true]), 'The object of the Stripe event is not a dispute.'];
        yield 'a dispute without a PaymentIntent' => ['charge.dispute.created', array_diff_key($dispute, ['payment_intent' => true]), 'A Stripe dispute names its PaymentIntent.'];
        yield 'a closed dispute still open' => ['charge.dispute.closed', $dispute, 'A closed Stripe dispute is won, lost or closed as a warning.'];
    }

    /**
     * @param array<string, mixed> $object
     */
    #[DataProvider('notYetSucceeded')]
    public function testARefundNotYetSucceededIsIgnored(string $type, array $object): void
    {
        $this->assertIgnored($this->read(FakeStripe::event($type, $object, id: 'evt_1QTestEvent0007')), $type, 'evt_1QTestEvent0007');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function notYetSucceeded(): iterable
    {
        $refund = FakeStripe::object('refund');

        yield 'a pending refund' => ['refund.created', ['status' => 'pending'] + $refund];
        yield 'a failed refund' => ['refund.updated', ['status' => 'failed'] + $refund];
        yield 'a refund without a status' => ['refund.updated', array_diff_key($refund, ['status' => true])];
    }

    public function testATypeTheEndpointDoesNotReadIsIgnored(): void
    {
        $payload = FakeStripe::event('payment_intent.payment_failed', FakeStripe::object('payment_intent'));

        $this->assertIgnored(new FakeStripe()->notifications()->read($payload, FakeStripe::sign($payload), [...self::ALL, 'payment_intent.created']), 'payment_intent.payment_failed');
    }

    public function testATypeReadElsewhereIsIgnoredByAnEndpointThatDoesNotListIt(): void
    {
        $payload = FakeStripe::event('refund.created', FakeStripe::object('refund'));

        $this->assertIgnored(new FakeStripe()->notifications()->read($payload, FakeStripe::sign($payload), StripeNotifications::PAYMENT_INTENT), 'refund.created');
    }

    public function testAnUnknownTypeListedByTheEndpointIsStillIgnored(): void
    {
        $payload = FakeStripe::event('payment_intent.created', FakeStripe::object('payment_intent'));

        $this->assertIgnored(new FakeStripe()->notifications()->read($payload, FakeStripe::sign($payload), ['payment_intent.created']), 'payment_intent.created');
    }

    public function testAnIgnoredEventOfTheOtherModeIsStillRefused(): void
    {
        $payload = FakeStripe::event('customer.created', ['id' => 'cus_TestCustomer0001', 'object' => 'customer'], livemode: true);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A live event of Stripe reached a test endpoint.');

        $this->read($payload);
    }

    public function testALiveEventOnATestEndpoint(): void
    {
        $payload = FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'), true);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A live event of Stripe reached a test endpoint.');

        new FakeStripe()->notifications()->read($payload, FakeStripe::sign($payload), self::ALL);
    }

    public function testATestEventOnALiveEndpoint(): void
    {
        $stripe = new FakeStripe();
        $payload = FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'));

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A test event of Stripe reached a live endpoint.');

        $stripe->notifications(api: $stripe->api(key: FakeStripe::LIVE_KEY))->read($payload, FakeStripe::sign($payload), self::ALL);
    }

    public function testALiveEventOnALiveEndpoint(): void
    {
        $stripe = new FakeStripe();
        $payload = FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'), true);

        self::assertSame(PaymentEvent::Captured, $stripe->notifications(api: $stripe->api(key: FakeStripe::LIVE_KEY))->read($payload, FakeStripe::sign($payload), self::ALL)->event);
    }

    public function testTheSignatureIsVerifiedBeforeTheBodyIsRead(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('No signature of the Stripe notification verifies.');

        new FakeStripe()->notifications()->read('not json', FakeStripe::sign('other'), self::ALL);
    }

    private function assertIgnored(StripeReading $reading, string $type, string $id = 'evt_1QTestEvent0001'): void
    {
        self::assertTrue($reading->isIgnored());
        self::assertSame(PaymentEvent::Ignored, $reading->event);
        self::assertSame($id, $reading->id);
        self::assertSame($type, $reading->type);
        self::assertNull($reading->paymentIntent);
        self::assertNull($reading->amount);
    }

    private function read(string $payload): StripeReading
    {
        return new FakeStripe()->notifications()->read($payload, FakeStripe::sign($payload), self::ALL);
    }
}
