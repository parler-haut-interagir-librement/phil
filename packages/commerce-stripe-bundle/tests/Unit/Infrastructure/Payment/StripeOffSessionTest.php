<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Payment;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceStripeBundle\Infrastructure\Payment\CheckoutPages;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeObject;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The capabilities the gateway declares by its configuration, a saved method charged without the buyer, and the
 * saving of that method.
 */
#[CoversClass(StripePaymentGateway::class)]
#[CoversClass(StripeSavedMethods::class)]
#[CoversClass(StripeApi::class)]
#[CoversClass(StripeRequestFailed::class)]
#[CoversClass(StripeObject::class)]
#[CoversClass(StripeNotifications::class)]
final class StripeOffSessionTest extends TestCase
{
    private const string LIST = '/v1/payment_intents?customer=cus_QTestCustomer0001&limit=25';

    private FakeStripe $stripe;

    private Order $order;

    #[Override]
    protected function setUp(): void
    {
        $this->stripe = new FakeStripe();
        $this->order = Order::open('1001', Currency::of('CAD'));
    }

    public function testTheCapabilitiesFollowTheConfiguration(): void
    {
        $api = $this->stripe->api();
        $notifications = $this->stripe->notifications();
        $pages = new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart');

        self::assertSame(
            [GatewayCapability::Refund, GatewayCapability::PartialRefund, GatewayCapability::OffSessionCharge],
            new StripePaymentGateway($api, $notifications)->capabilities()->all(),
        );
        self::assertSame(
            [GatewayCapability::Refund, GatewayCapability::PartialRefund, GatewayCapability::DelayedCapture, GatewayCapability::PartialCapture, GatewayCapability::OffSessionCharge],
            new StripePaymentGateway($api, $notifications, manualCapture: true)->capabilities()->all(),
        );
        self::assertSame(
            [GatewayCapability::Refund, GatewayCapability::PartialRefund],
            new StripePaymentGateway($api, $notifications, checkout: $pages)->capabilities()->all(),
        );
    }

    /**
     * A PaymentIntent confirmed at once, off session, for the saved customer and method; charged again, it is asked
     * under the same key, so that Stripe charges once.
     */
    public function testASavedMethodIsChargedOffSession(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');

        $payment = $this->payment();
        $gateway = new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications());

        $start = $gateway->chargeOffSession($payment, $this->order, $this->saved());
        $gateway->chargeOffSession($payment, $this->order, $this->saved());

        self::assertSame('pi_3QTestOnline0001', $start->externalReference);
        self::assertNull($start->redirectUrl);
        self::assertNull($start->clientSecret);
        self::assertSame([
            'amount' => '1500',
            'currency' => 'cad',
            'customer' => 'cus_QTestCustomer0001',
            'payment_method' => 'pm_1QTestCard0001',
            'payment_method_types' => ['card'],
            'off_session' => 'true',
            'confirm' => 'true',
            'metadata' => ['phil_payment' => $payment->id, 'phil_order' => '1001', 'phil_channel' => 'online', 'phil_off_session' => 'true'],
        ], $this->stripe->request(0)['body']);
        self::assertSame('/v1/payment_intents', $this->stripe->request(0)['path']);
        self::assertSame('phil-payment-'.$payment->id, $this->stripe->request(0)['headers']['idempotency-key']);
        self::assertSame($this->stripe->request(0), $this->stripe->request(1));
    }

    public function testAnOffSessionChargeMayOnlyAuthorize(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');

        new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), manualCapture: true)->chargeOffSession($this->payment(), $this->order, $this->saved());

        self::assertSame('manual', $this->stripe->request(0)['body']['capture_method'] ?? null);
    }

    /**
     * The bank asks the buyer to authenticate: Stripe answers 402 with the PaymentIntent it created, which names the
     * payment, and its `payment_intent.payment_failed` fails it.
     */
    public function testAChargeThatNeedsTheBuyerStillNamesItsPaymentIntent(): void
    {
        $this->stripe->answerFixture('POST', '/v1/payment_intents', 'error_authentication_required', 402);
        $gateway = new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications());

        $start = $gateway->chargeOffSession($this->payment(), $this->order, $this->saved());

        self::assertSame('pi_3QTestOffSession0001', $start->externalReference);

        $payload = FakeStripe::event('payment_intent.payment_failed', FakeStripe::object('payment_intent', [
            'id' => 'pi_3QTestOffSession0001',
            'status' => 'requires_payment_method',
            'metadata' => ['phil_channel' => 'online', 'phil_off_session' => 'true'],
        ]));
        $notification = $gateway->read($payload, FakeStripe::sign($payload));

        self::assertSame('pi_3QTestOffSession0001', $notification->externalReference);
        self::assertSame(PaymentEvent::Failed, $notification->event);
        self::assertNull($notification->amount);
    }

    /**
     * The buyer, in their browser, may try another card on the same PaymentIntent: its failed attempt changes nothing.
     */
    public function testAFailedAttemptOfTheBuyerIsIgnored(): void
    {
        $gateway = new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications());

        foreach ([['phil_channel' => 'online'], ['phil_channel' => 'online', 'phil_off_session' => '1']] as $metadata) {
            $payload = FakeStripe::event('payment_intent.payment_failed', FakeStripe::object('payment_intent', ['metadata' => $metadata]));
            $notification = $gateway->read($payload, FakeStripe::sign($payload));

            self::assertTrue($notification->isIgnored());
            self::assertSame('payment_intent.payment_failed', $notification->ignoredType);
        }
    }

    public function testAFailureOffSessionIsIgnoredByACheckoutGateway(): void
    {
        $gateway = new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), checkout: new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart'));
        $payload = FakeStripe::event('payment_intent.payment_failed', FakeStripe::object('payment_intent', ['metadata' => ['phil_off_session' => 'true']]));

        self::assertTrue($gateway->read($payload, FakeStripe::sign($payload))->isIgnored());
        self::assertSame([], $this->stripe->requests);
    }

    public function testAFailureOffSessionOfAnotherObjectIsRefused(): void
    {
        $payload = FakeStripe::event('payment_intent.payment_failed', FakeStripe::object('setup_intent', ['metadata' => ['phil_off_session' => 'true']]));

        $this->expectException(InvalidNotification::class);

        new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications())->read($payload, FakeStripe::sign($payload));
    }

    /**
     * @return iterable<string, array{int, string, bool}>
     */
    public static function refusals(): iterable
    {
        yield 'a card declined' => [402, 'card_error', true];
        yield 'an invalid request' => [400, 'invalid_request_error', true];
        yield 'an unknown customer' => [404, 'invalid_request_error', true];
        yield 'an idempotency key used otherwise' => [400, 'idempotency_error', false];
        yield 'an idempotency key in use' => [409, 'idempotency_error', false];
        yield 'an API key refused' => [401, 'invalid_request_error', false];
        yield 'a limit reached' => [429, 'invalid_request_error', false];
        yield 'an error of Stripe' => [500, 'api_error', false];
    }

    /**
     * Only a refusal that created nothing fails the payment; after any other, Stripe may have charged it.
     */
    #[DataProvider('refusals')]
    public function testARefusalWithoutAPaymentIntent(int $status, string $type, bool $certain): void
    {
        $this->stripe->answer('POST', '/v1/payment_intents', json_encode(['error' => ['type' => $type]], \JSON_THROW_ON_ERROR), $status);

        try {
            $this->gateway()->chargeOffSession($this->payment(), $this->order, $this->saved());
            self::fail('The refusal was not thrown.');
        } catch (ChargeRefused $refusal) {
            self::assertTrue($certain);
            self::assertInstanceOf(StripeRequestFailed::class, $refusal->getPrevious());
        } catch (StripeRequestFailed $refusal) {
            self::assertFalse($certain);
            self::assertSame($status, $refusal->status);
            self::assertFalse($refusal->createdNothing());
        }
    }

    public function testADeclinedPaymentIntentIsNotNothing(): void
    {
        self::assertFalse(StripeRequestFailed::refused('POST', '/v1/payment_intents', 402, 'card_error', null, null, 'pi_1')->createdNothing());
        self::assertTrue(StripeRequestFailed::refused('POST', '/v1/payment_intents', 402, 'card_error', null, null)->createdNothing());
    }

    /**
     * The answer of the first try was lost: the customer's PaymentIntents tell whether it charged, page by page.
     */
    public function testAChargeWhoseAnswerWasLostIsFoundByItsPayment(): void
    {
        $payment = $this->payment();
        $this->answerList('', [['id' => 'pi_other1', 'metadata' => ['phil_payment' => 'another']], ['id' => 'pi_other2']], true);
        $this->answerList('&starting_after=pi_other2', [['id' => 'pi_other3'], ['id' => 'pi_lost', 'metadata' => ['phil_payment' => $payment->id]], ['id' => 'pi_other4']], true);

        self::assertSame('pi_lost', $this->gateway()->findOffSessionCharge($payment, $this->saved())?->externalReference);
        self::assertCount(2, $this->stripe->requests);
    }

    public function testAChargeStripeNeverMadeIsNotFound(): void
    {
        $this->answerList('', [['id' => 'pi_other1', 'metadata' => ['phil_payment' => 'another']]], false);

        self::assertNull($this->gateway()->findOffSessionCharge($this->payment(), $this->saved()));
        self::assertCount(1, $this->stripe->requests);
    }

    public function testACustomerWithoutAPaymentIntentHoldsNoCharge(): void
    {
        $this->answerList('', [], true);

        self::assertNull($this->gateway()->findOffSessionCharge($this->payment(), $this->saved()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableLists(): iterable
    {
        yield 'another object' => ['{"object":"payment_intent","data":[]}', 'no list'];
        yield 'an item that is not a PaymentIntent' => ['{"object":"list","data":[{"id":"ch_1"}]}', 'no PaymentIntent'];
    }

    /**
     * Read as "nothing", it would charge the card again.
     */
    #[DataProvider('unreadableLists')]
    public function testAListThatCannotBeReadIsNotNothing(string $answer, string $what): void
    {
        $this->stripe->answer('GET', self::LIST, $answer);

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered GET /v1/payment_intents with '.$what.'.');

        $this->gateway()->findOffSessionCharge($this->payment(), $this->saved());
    }

    public function testAReferenceThatIsNotStripesWasNeverCharged(): void
    {
        self::assertNull($this->gateway()->findOffSessionCharge($this->payment(), SavedPaymentMethod::of('card', 'CUST-1', 'pm_1')));
        self::assertSame([], $this->stripe->requests);
    }

    public function testANotificationRepeatsThePayment(): void
    {
        $payload = FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent', ['metadata' => ['phil_channel' => 'online', 'phil_payment' => 'payment-1']]));

        self::assertSame('payment-1', $this->gateway()->read($payload, FakeStripe::sign($payload))->paymentId);
    }

    public function testAnAnswerWithoutAPaymentIntentIsUnexpected(): void
    {
        $this->stripe->answer('POST', '/v1/payment_intents', '{"id":"seti_1QTestSetup0001","object":"setup_intent"}');

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered POST /v1/payment_intents with no PaymentIntent.');

        new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications())->chargeOffSession($this->payment(), $this->order, $this->saved());
    }

    /**
     * @return iterable<string, array{SavedPaymentMethod, string}>
     */
    public static function foreignReferences(): iterable
    {
        yield 'a customer of another processor' => [SavedPaymentMethod::of('card', 'CUST-1', 'pm_1QTestCard0001'), 'cus_'];
        yield 'a method of another processor' => [SavedPaymentMethod::of('card', 'cus_QTestCustomer0001', 'card_1QTest'), 'pm_'];
    }

    #[DataProvider('foreignReferences')]
    public function testReferencesThatAreNotStripesAskNothing(SavedPaymentMethod $saved, string $prefix): void
    {
        try {
            new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications())->chargeOffSession($this->payment(), $this->order, $saved);
            self::fail('The charge was asked.');
        } catch (ChargeRefused $chargeRefused) {
            self::assertSame(\sprintf('A Stripe id starting with "%s", then letters, digits or "_", is expected.', $prefix), $chargeRefused->getPrevious()?->getMessage());
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testACheckoutGatewayChargesNothingOffSession(): void
    {
        $gateway = new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications(), checkout: new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart'));

        try {
            $gateway->chargeOffSession($this->payment(), $this->order, $this->saved());
            self::fail('The charge was asked.');
        } catch (LogicException $logicException) {
            self::assertSame('A gateway of hosted Checkout pages reads the notifications of sessions: it charges no saved method.', $logicException->getMessage());
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testACustomerIsCreatedOnceForItsReference(): void
    {
        $this->stripe->answerFixture('POST', '/v1/customers', 'customer');

        self::assertSame('cus_QTestCustomer0001', $this->methods()->customer('customer-42'));
        self::assertSame(['metadata' => ['phil_customer' => 'customer-42']], $this->stripe->request(0)['body']);
        self::assertSame('phil-customer-customer-42', $this->stripe->request(0)['headers']['idempotency-key']);
    }

    public function testACustomerAnswerWithoutACustomerIsUnexpected(): void
    {
        $this->stripe->answer('POST', '/v1/customers', '{"id":"pm_1QTestCard0001"}');

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered POST /v1/customers with no customer.');

        $this->methods()->customer('customer-42');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedCustomerReferences(): iterable
    {
        yield 'empty' => [''];
        yield 'an email' => ['buyer@example.com'];
        yield 'a space' => ['customer 42'];
        yield '65 characters' => [str_repeat('a', 65)];
        yield 'followed by a line' => ["customer-42\n"];
    }

    #[DataProvider('refusedCustomerReferences')]
    public function testACustomerReferenceIsOpaqueAndShort(string $reference): void
    {
        try {
            $this->methods()->customer($reference);
            self::fail('The customer was created.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('A customer reference is 1 to 64 letters, digits, "_", ".", ":" or "-".', $invalidArgumentException->getMessage());
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testTheLongestCustomerReference(): void
    {
        $this->stripe->answerFixture('POST', '/v1/customers', 'customer');
        $reference = 'Az09_.:-'.str_repeat('a', 56);

        $this->methods()->customer($reference);

        self::assertSame(['metadata' => ['phil_customer' => $reference]], $this->stripe->request(0)['body']);
    }

    public function testASetupIntentForUseOffSession(): void
    {
        $this->stripe->answerFixture('POST', '/v1/setup_intents', 'setup_intent');

        self::assertSame(['seti_1QTestSetup0001', 'seti_1QTestSetup0001_secret_QTestSecret'], $this->methods()->setUp('cus_QTestCustomer0001', 'acss_debit', 'consent-7'));
        self::assertSame([
            'customer' => 'cus_QTestCustomer0001',
            'payment_method_types' => ['acss_debit'],
            'usage' => 'off_session',
            'metadata' => ['phil_channel' => 'online'],
        ], $this->stripe->request(0)['body']);
        self::assertSame('phil-setup-consent-7', $this->stripe->request(0)['headers']['idempotency-key']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unexpectedSetups(): iterable
    {
        yield 'no id' => ['{"client_secret":"seti_1QTestSetup0001_secret_x"}'];
        yield 'no secret' => ['{"id":"seti_1QTestSetup0001"}'];
        yield 'the secret of another' => ['{"id":"seti_1QTestSetup0001","client_secret":"seti_1QTestSetup0002_secret_x"}'];
        yield 'the id without the secret marker' => ['{"id":"seti_1QTestSetup0001","client_secret":"seti_1QTestSetup0001x"}'];
        yield 'the secret before the id' => ['{"id":"seti_1QTestSetup0001","client_secret":"x_seti_1QTestSetup0001_secret_x"}'];
    }

    #[DataProvider('unexpectedSetups')]
    public function testAnUnexpectedSetupIntent(string $answer): void
    {
        $this->stripe->answer('POST', '/v1/setup_intents', $answer);

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered POST /v1/setup_intents with no SetupIntent and client secret.');

        $this->methods()->setUp('cus_QTestCustomer0001', 'card', 'consent-7');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedSetups(): iterable
    {
        yield 'a customer of another processor' => ['CUST-1', 'card'];
        yield 'a method type with a capital' => ['cus_QTestCustomer0001', 'Card'];
        yield 'a method type starting with a digit' => ['cus_QTestCustomer0001', '1card'];
        yield 'a method type of 33 characters' => ['cus_QTestCustomer0001', str_repeat('a', 33)];
        yield 'a method type followed by a line' => ['cus_QTestCustomer0001', "card\n"];
    }

    #[DataProvider('refusedSetups')]
    public function testASetupWithWhatIsNotStripesAsksNothing(string $customer, string $method): void
    {
        try {
            $this->methods()->setUp($customer, $method, 'consent-7');
            self::fail('The setup was asked.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->stripe->requests);
    }

    public function testTheMethodASucceededSetupSaved(): void
    {
        $this->stripe->answerFixture('GET', '/v1/setup_intents/seti_1QTestSetup0001', 'setup_intent');

        $saved = $this->methods()->saved('seti_1QTestSetup0001');

        self::assertEquals($this->saved(), $saved);
    }

    /**
     * The type is the first string of `payment_method_types`, whatever comes before it.
     */
    public function testTheTypeIsTheFirstStringOfTheTypes(): void
    {
        $this->stripe->answer('GET', '/v1/setup_intents/seti_1QTestSetup0001', (string) json_encode(FakeStripe::object('setup_intent', ['payment_method_types' => [7, 'acss_debit', 'card']])));

        self::assertSame('acss_debit', $this->methods()->saved('seti_1QTestSetup0001')?->method);
    }

    public function testASetupNotYetSucceededSavedNothing(): void
    {
        $this->stripe->answer('GET', '/v1/setup_intents/seti_1QTestSetup0001', (string) json_encode(FakeStripe::object('setup_intent', ['status' => 'requires_payment_method'])));

        self::assertNull($this->methods()->saved('seti_1QTestSetup0001'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function incompleteSetups(): iterable
    {
        yield 'no customer' => [['customer' => null]];
        yield 'no payment method' => [['payment_method' => null]];
        yield 'no type' => [['payment_method_types' => [7]]];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('incompleteSetups')]
    public function testASucceededSetupWithoutWhatItSavedIsUnexpected(array $overrides): void
    {
        $this->stripe->answer('GET', '/v1/setup_intents/seti_1QTestSetup0001', (string) json_encode(FakeStripe::object('setup_intent', $overrides)));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('Stripe answered GET /v1/setup_intents with a succeeded SetupIntent without its customer and payment method.');

        $this->methods()->saved('seti_1QTestSetup0001');
    }

    public function testASetupOfAnotherKindIsNotAsked(): void
    {
        $this->expectException(InvalidArgumentException::class);

        try {
            $this->methods()->saved('pi_3QTestOnline0001');
        } finally {
            self::assertSame([], $this->stripe->requests);
        }
    }

    private function methods(): StripeSavedMethods
    {
        return new StripeSavedMethods($this->stripe->api());
    }

    private function saved(): SavedPaymentMethod
    {
        return SavedPaymentMethod::of('card', 'cus_QTestCustomer0001', 'pm_1QTestCard0001');
    }

    private function payment(): Payment
    {
        return Payment::create($this->order, 'card', Money::of(1500, Currency::of('CAD')), new DateTimeImmutable('@'.FakeStripe::NOW));
    }

    private function gateway(): StripePaymentGateway
    {
        return new StripePaymentGateway($this->stripe->api(), $this->stripe->notifications());
    }

    /**
     * @param list<array<string, mixed>> $intents
     */
    private function answerList(string $after, array $intents, bool $more): void
    {
        $this->stripe->answer('GET', self::LIST.$after, json_encode(['object' => 'list', 'data' => $intents, 'has_more' => $more], \JSON_THROW_ON_ERROR));
    }
}
