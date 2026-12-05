<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Terminal;

use InvalidArgumentException;
use Override;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePosBundle\Application\TerminalCharge;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeTerminal::class)]
final class StripeTerminalTest extends TestCase
{
    private FakeStripe $stripe;

    #[Override]
    protected function setUp(): void
    {
        $this->stripe = new FakeStripe();
    }

    public function testItsName(): void
    {
        self::assertSame('stripe', $this->terminal()->name());
        self::assertSame('stripe_front_2', new StripeTerminal($this->stripe->api(), $this->stripe->notifications(), 'stripe_front_2')->name());
    }

    /**
     * @param list<string> $types
     */
    #[DataProvider('refusedSettings')]
    public function testRefusedSettings(string $name, array $types, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new StripeTerminal($this->stripe->api(), $this->stripe->notifications(), $name, $types);
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function refusedSettings(): iterable
    {
        $name = 'A payment terminal adapter is named in up to 32 lowercase letters, digits or "_".';

        yield 'an empty name' => ['', ['card_present'], $name];
        yield 'a name in capitals' => ['Stripe', ['card_present'], $name];
        yield 'a name too long' => [str_repeat('s', 33), ['card_present'], $name];
        yield 'a name with a line break' => ["stripe\n", ['card_present'], $name];
        yield 'no type' => ['stripe', [], 'A Stripe Terminal reader takes one card-present type or more.'];
        yield 'an online type' => ['stripe', ['card'], 'A Stripe Terminal reader takes "card_present" and "interac_present" payments.'];
    }

    public function testTheLongestName(): void
    {
        self::assertSame(str_repeat('s', 32), new StripeTerminal($this->stripe->api(), $this->stripe->notifications(), str_repeat('s', 32))->name());
    }

    public function testPresentingAChargeHandsAPaymentIntentToTheReader(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'terminal_payment_intent');
        $this->stripe->answerFixture('POST', '/v1/terminal/readers/tmr_TestReader0001/process_payment_intent', 'reader');

        $reference = new StripeTerminal($this->stripe->api(), $this->stripe->notifications(), 'stripe', ['card_present', 'card_present', 'interac_present'])->present($this->charge());

        self::assertSame('pi_3QTestTerminal01', $reference);
        self::assertCount(2, $this->stripe->requests);
        $intent = $this->stripe->request(0);
        self::assertSame('/v1/payment_intents', $intent['path']);
        self::assertSame('phil-terminal-'.FakeStripe::TERMINAL_PAYMENT, $intent['headers']['idempotency-key']);
        self::assertSame([
            'amount' => '2500',
            'currency' => 'cad',
            'payment_method_types' => ['card_present', 'interac_present'],
            'capture_method' => 'automatic',
            'metadata' => ['phil_payment' => FakeStripe::TERMINAL_PAYMENT, 'phil_order' => '2002', 'phil_channel' => 'terminal'],
        ], $intent['body']);
        $reader = $this->stripe->request(1);
        self::assertSame('POST', $reader['method']);
        self::assertSame('/v1/terminal/readers/tmr_TestReader0001/process_payment_intent', $reader['path']);
        self::assertSame(['payment_intent' => 'pi_3QTestTerminal01'], $reader['body']);
        self::assertArrayNotHasKey('idempotency-key', $reader['headers']);
    }

    public function testADeviceThatIsNotAReaderIsRefusedBeforeAnyRequest(): void
    {
        try {
            $this->terminal()->present(new TerminalCharge(FakeStripe::TERMINAL_PAYMENT, '2002', '../../v1/charges', Money::of(2500, Currency::of('CAD'))));
            self::fail('A device that is not a reader is refused.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testAPaymentIntentStripeDoesNotGive(): void
    {
        $this->stripe->answer('POST', '/v1/payment_intents', '{"object":"payment_intent"}');

        try {
            $this->terminal()->present($this->charge());
            self::fail('No PaymentIntent, no reader.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame('Stripe answered POST /v1/payment_intents with no PaymentIntent.', $stripeRequestFailed->getMessage());
        }

        self::assertCount(1, $this->stripe->requests);
    }

    public function testABusyReader(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'terminal_payment_intent');
        $this->stripe->answer('POST', '/v1/terminal/readers/tmr_TestReader0001/process_payment_intent', '{"error":{"type":"invalid_request_error","code":"terminal_reader_busy"}}', 400);

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('terminal_reader_busy');

        $this->terminal()->present($this->charge());
    }

    public function testCancellingWithdrawsWhatTheReaderShows(): void
    {
        $this->stripe->answerFixture('POST', '/v1/terminal/readers/tmr_TestReader0001/cancel_action', 'reader');

        $this->terminal()->cancel('tmr_TestReader0001', 'pi_3QTestTerminal01');

        self::assertCount(1, $this->stripe->requests);
        self::assertSame('/v1/terminal/readers/tmr_TestReader0001/cancel_action', $this->stripe->request(0)['path']);
        self::assertSame([], $this->stripe->request(0)['body']);
    }

    public function testCancellingAReferenceThatIsNotAPaymentIntent(): void
    {
        try {
            $this->terminal()->cancel('tmr_TestReader0001', 'fake_1_x');
            self::fail('A reference that is not a PaymentIntent is refused.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testARefundCarriesThePaymentAndTheIdempotencyKey(): void
    {
        $this->stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestTerminal01', 'terminal_payment_intent');
        $this->stripe->answerFixture('POST', '/v1/refunds', 'refund');

        $this->terminal()->refund('pi_3QTestTerminal01', Money::of(1000, Currency::of('CAD')), 'pos-refund-7');

        self::assertSame('GET', $this->stripe->request(0)['method']);
        $refund = $this->stripe->request(1);
        self::assertSame('/v1/refunds', $refund['path']);
        self::assertSame('pos-refund-7', $refund['headers']['idempotency-key']);
        self::assertSame([
            'payment_intent' => 'pi_3QTestTerminal01',
            'amount' => '1000',
            'metadata' => ['phil_payment' => FakeStripe::TERMINAL_PAYMENT, 'phil_reference' => 'pi_3QTestTerminal01', 'phil_channel' => 'terminal'],
        ], $refund['body']);
    }

    public function testARefundOfAnOnlinePaymentIsRefused(): void
    {
        $this->stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestOnline0001', 'payment_intent');

        try {
            $this->terminal()->refund('pi_3QTestOnline0001', Money::of(1000, Currency::of('CAD')), 'pos-refund-8');
            self::fail('A PaymentIntent of the online shop is not refunded from the till.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('Only a PaymentIntent a till created is refunded from the till.', $invalidArgumentException->getMessage());
        }

        self::assertCount(1, $this->stripe->requests);
    }

    public function testRecognisesStripesSignature(): void
    {
        self::assertTrue($this->terminal()->recognises(FakeStripe::sign('{}')));
        self::assertFalse($this->terminal()->recognises(['x-fake-terminal-signature' => ['abc']]));
    }

    #[DataProvider('paymentIntentEvents')]
    public function testANotificationOfAPaymentIntentNamesThePayment(string $type, PaymentEvent $event): void
    {
        $notification = $this->read($type, FakeStripe::object('terminal_payment_intent'));

        self::assertSame('evt_1QTestEvent0001', $notification->id);
        self::assertSame(FakeStripe::TERMINAL_PAYMENT, $notification->externalReference);
        self::assertSame($event, $notification->event);
        self::assertSame([], $this->stripe->requests);
    }

    /**
     * @return iterable<string, array{string, PaymentEvent}>
     */
    public static function paymentIntentEvents(): iterable
    {
        yield 'succeeded' => ['payment_intent.succeeded', PaymentEvent::Captured];
        yield 'canceled' => ['payment_intent.canceled', PaymentEvent::Cancelled];
    }

    public function testAnOnlinePaymentIntentIsIgnoredWithoutARequest(): void
    {
        $this->assertIgnored($this->read('payment_intent.succeeded', FakeStripe::object('payment_intent')), 'payment_intent.succeeded');
        self::assertSame([], $this->stripe->requests);
    }

    public function testACheckoutEventIsIgnoredWithoutARequest(): void
    {
        $this->assertIgnored($this->read('checkout.session.completed', FakeStripe::object('checkout_session')), 'checkout.session.completed');
        self::assertSame([], $this->stripe->requests);
    }

    public function testAPendingRefundIsIgnoredWithoutARequest(): void
    {
        $this->assertIgnored($this->read('refund.created', FakeStripe::object('refund', ['status' => 'pending'])), 'refund.created');
        self::assertSame([], $this->stripe->requests);
    }

    public function testARefundTheTillMade(): void
    {
        $notification = $this->read('refund.created', FakeStripe::object('refund', [
            'payment_intent' => 'pi_3QTestTerminal01',
            'metadata' => ['phil_payment' => FakeStripe::TERMINAL_PAYMENT, 'phil_reference' => 'pi_3QTestTerminal01', 'phil_channel' => 'terminal'],
        ]));

        self::assertSame('re_3QTestRefund0001', $notification->id);
        self::assertSame(FakeStripe::TERMINAL_PAYMENT, $notification->externalReference);
        self::assertSame(PaymentEvent::Refunded, $notification->event);
        self::assertSame(500, $notification->amount?->minorUnits);
        self::assertSame([], $this->stripe->requests);
    }

    public function testARefundMadeElsewhereAsksItsPaymentIntent(): void
    {
        $this->stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestTerminal01', 'terminal_payment_intent');

        $notification = $this->read('refund.updated', FakeStripe::object('refund', ['payment_intent' => 'pi_3QTestTerminal01', 'metadata' => []]));

        self::assertSame(FakeStripe::TERMINAL_PAYMENT, $notification->externalReference);
        self::assertSame('/v1/payment_intents/pi_3QTestTerminal01', $this->stripe->request(0)['path']);
    }

    public function testARefundOfTheOnlineShopIsIgnored(): void
    {
        $this->stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestOnline0001', 'payment_intent');

        $this->assertIgnored($this->read('refund.created', FakeStripe::object('refund')), 'refund.created', 're_3QTestRefund0001');
    }

    public function testADisputeAsksItsPaymentIntent(): void
    {
        $this->stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestTerminal01', 'terminal_payment_intent');

        $notification = $this->read('charge.dispute.closed', FakeStripe::object('dispute', ['payment_intent' => 'pi_3QTestTerminal01', 'status' => 'won']));

        self::assertSame(FakeStripe::TERMINAL_PAYMENT, $notification->externalReference);
        self::assertSame(PaymentEvent::DisputeWon, $notification->event);
    }

    public function testAPaymentIdThatANotificationCannotHold(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('The Stripe event does not name a payment.');

        $this->read('payment_intent.succeeded', FakeStripe::object('terminal_payment_intent', ['metadata' => ['phil_channel' => 'terminal', 'phil_payment' => 'a payment']]));
    }

    private function assertIgnored(PaymentNotification $notification, string $type, string $id = 'evt_1QTestEvent0001'): void
    {
        self::assertTrue($notification->isIgnored());
        self::assertSame($id, $notification->id);
        self::assertSame($type, $notification->ignoredType);
        self::assertNull($notification->externalReference);
    }

    private function terminal(): StripeTerminal
    {
        return new StripeTerminal($this->stripe->api(), $this->stripe->notifications());
    }

    private function charge(): TerminalCharge
    {
        return new TerminalCharge(FakeStripe::TERMINAL_PAYMENT, '2002', 'tmr_TestReader0001', Money::of(2500, Currency::of('CAD')));
    }

    /**
     * @param array<string, mixed> $object
     */
    private function read(string $type, array $object): PaymentNotification
    {
        $payload = FakeStripe::event($type, $object);

        return $this->terminal()->read($payload, FakeStripe::sign($payload));
    }
}
