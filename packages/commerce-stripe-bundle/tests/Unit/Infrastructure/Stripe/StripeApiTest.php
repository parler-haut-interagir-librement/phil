<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Stripe;

use InvalidArgumentException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeUnreachable;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\CommerceStripeBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(StripeApi::class)]
#[CoversClass(StripeRequestFailed::class)]
#[CoversClass(StripeUnreachable::class)]
final class StripeApiTest extends TestCase
{
    public function testAPostIsFormEncodedAuthenticatedAndPinnedToTheApiVersion(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerFixture('POST', '/v1/payment_intents', 'payment_intent');

        $object = $stripe->api()->post('/v1/payment_intents', ['amount' => 1500, 'metadata' => ['phil_order' => '1001'], 'payment_method_types' => ['card']], 'phil-payment-1');

        self::assertSame('pi_3QTestOnline0001', $object->string('id'));
        $request = $stripe->request(0);
        self::assertSame('POST', $request['method']);
        self::assertSame('Bearer '.FakeStripe::SECRET_KEY, $request['headers']['authorization']);
        self::assertSame(StripeApi::DEFAULT_VERSION, $request['headers']['stripe-version']);
        self::assertSame('application/x-www-form-urlencoded', $request['headers']['content-type']);
        self::assertSame('phil-payment-1', $request['headers']['idempotency-key']);
        self::assertSame('application/json', $request['headers']['accept']);
        self::assertSame('PhilCommerceStripe/0.1', $request['headers']['user-agent']);
        self::assertSame(['amount' => '1500', 'metadata' => ['phil_order' => '1001'], 'payment_method_types' => ['card']], $request['body']);
    }

    public function testAPostWithoutAKeySendsNoIdempotencyHeader(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerFixture('POST', '/v1/terminal/readers/tmr_TestReader0001/cancel_action', 'reader');

        $stripe->api()->post('/v1/terminal/readers/tmr_TestReader0001/cancel_action', []);

        self::assertArrayNotHasKey('idempotency-key', $stripe->request(0)['headers']);
    }

    public function testAGetCarriesItsQueryAndAnotherVersion(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerFixture('GET', '/v1/checkout/sessions?payment_intent=pi_3QTestOnline0001&limit=1', 'checkout_sessions_by_payment_intent');

        $list = $stripe->api(version: '2025-09-30.clover')->get('/v1/checkout/sessions', ['payment_intent' => 'pi_3QTestOnline0001', 'limit' => 1]);

        self::assertSame('cs_test_a1TestSession0001', $list->data()[0]->string('id'));
        self::assertSame('2025-09-30.clover', $stripe->request(0)['headers']['stripe-version']);
        self::assertArrayNotHasKey('content-type', $stripe->request(0)['headers']);
    }

    public function testAGetWithoutAQuery(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerFixture('GET', '/v1/payment_intents/pi_3QTestOnline0001', 'payment_intent');

        self::assertSame('pi_3QTestOnline0001', $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001')->string('id'));
    }

    public function testARefusalNamesStripesStatusTypeCodeAndRequestNeverTheKey(): void
    {
        $stripe = new FakeStripe();
        $logger = new RecordingLogger();
        $stripe->answer('POST', '/v1/payment_intents', FakeStripe::fixture('error_card_declined'), 402, 'req_Declined01');

        try {
            $stripe->api($logger)->post('/v1/payment_intents', ['amount' => 1500]);
            self::fail('A refusal throws.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame(402, $stripeRequestFailed->status);
            self::assertSame('card_error', $stripeRequestFailed->type);
            self::assertSame('card_declined', $stripeRequestFailed->errorCode);
            self::assertSame('req_Declined01', $stripeRequestFailed->requestId);
            self::assertSame('Stripe answered 402 to POST /v1/payment_intents (card_error, card_declined).', $stripeRequestFailed->getMessage());
        }

        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::WARNING, $logger->records[0]['level']);
        self::assertSame('Stripe answered 402 to POST /v1/payment_intents: card_error card_declined, request req_Declined01.', $logger->records[0]['message']);
        self::assertSame('Stripe answered {status} to {method} {path}: {type} {code}, request {request}.', $logger->records[0]['template']);
        self::assertContainsOnlyScalar($logger->records[0]['context']);
        self::assertStringNotContainsString(FakeStripe::SECRET_KEY, serialize($logger->records));
    }

    public function testARefusalWithoutAnErrorObject(): void
    {
        $stripe = new FakeStripe();
        $logger = new RecordingLogger();
        $stripe->answerWith('GET', '/v1/payment_intents/pi_3QTestOnline0001', new MockResponse('<html>Bad gateway</html>', ['http_code' => 502, 'response_headers' => ['content-type: text/html']]));

        try {
            $stripe->api($logger)->get('/v1/payment_intents/pi_3QTestOnline0001');
            self::fail('A refusal throws.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame(502, $stripeRequestFailed->status);
            self::assertNull($stripeRequestFailed->type);
            self::assertNull($stripeRequestFailed->errorCode);
            self::assertNull($stripeRequestFailed->requestId);
            self::assertSame('Stripe answered 502 to GET /v1/payment_intents/pi_3QTestOnline0001 (no type, no code).', $stripeRequestFailed->getMessage());
        }

        self::assertSame('Stripe answered 502 to GET /v1/payment_intents/pi_3QTestOnline0001: - -, request -.', $logger->records[0]['message']);
    }

    public function testTheQueryIsNotLogged(): void
    {
        $stripe = new FakeStripe();
        $logger = new RecordingLogger();

        try {
            $stripe->api($logger)->get('/v1/checkout/sessions', ['payment_intent' => 'pi_3QTestOnline0001']);
            self::fail('A missing resource throws.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame('Stripe answered 404 to GET /v1/checkout/sessions (invalid_request_error, resource_missing).', $stripeRequestFailed->getMessage());
        }

        self::assertSame('/v1/checkout/sessions', $logger->records[0]['context']['path']);
    }

    public function testASuccessThatIsNotAnObject(): void
    {
        $stripe = new FakeStripe();
        $logger = new RecordingLogger();
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0001', '"a string"');

        try {
            $stripe->api($logger)->get('/v1/payment_intents/pi_3QTestOnline0001');
            self::fail('An answer that is not an object throws.');
        } catch (StripeRequestFailed $stripeRequestFailed) {
            self::assertSame('Stripe answered GET /v1/payment_intents/pi_3QTestOnline0001 with no object.', $stripeRequestFailed->getMessage());
            self::assertSame('req_Test0001', $stripeRequestFailed->requestId);
            self::assertSame(200, $stripeRequestFailed->status);
        }

        self::assertSame('Stripe answered GET /v1/payment_intents/pi_3QTestOnline0001 with no object, request req_Test0001.', $logger->records[0]['message']);
    }

    public function testASuccessThatIsNotJson(): void
    {
        $stripe = new FakeStripe();
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0001', '{"id": ');

        $this->expectException(StripeRequestFailed::class);

        $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001');
    }

    public function testAnAnswerCutAtTheLimitIsNotRead(): void
    {
        $stripe = new FakeStripe();
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0001', '{"id":"pi_1","pad":"'.str_repeat('a', 1_100_000).'"}');

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001');
    }

    public function testAnAnswerCutAfterAWholeObjectIsNotReadEither(): void
    {
        // What was read is a whole JSON object, but the body went on past the limit.
        $stripe = new FakeStripe();
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0001', '{"id":"pi_1"}'.str_repeat(' ', 1_100_000));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001');
    }

    public function testAnAnswerThatIsNotJsonByItsTypeIsNotRead(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerWith('GET', '/v1/payment_intents/pi_3QTestOnline0001', new MockResponse('{"id":"pi_1"}', ['response_headers' => ['content-type: text/html']]));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001');
    }

    public function testAnAnswerIsReadTo64LevelsOfJson(): void
    {
        // 63 nested objects are 64 levels as json_decode() counts them: the most it reads.
        $stripe = new FakeStripe();
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0001', $this->nested(63));
        $stripe->answer('GET', '/v1/payment_intents/pi_3QTestOnline0002', $this->nested(64));

        self::assertSame('pi_1', $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0001')->string('id'));

        $this->expectException(StripeRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $stripe->api()->get('/v1/payment_intents/pi_3QTestOnline0002');
    }

    public function testAnUnexpectedAnswerIsASuccessUnlessItsStatusIsGiven(): void
    {
        self::assertSame(200, StripeRequestFailed::unexpected('GET', '/v1/payment_intents', 'no object')->status);
    }

    public function testAnUnreachableStripe(): void
    {
        $stripe = new FakeStripe();
        $logger = new RecordingLogger();
        $stripe->answerWith('POST', '/v1/refunds', new MockResponse('', ['error' => 'Connection timed out']));

        try {
            $stripe->api($logger)->post('/v1/refunds', ['amount' => 500], 'refund-1');
            self::fail('An unreachable Stripe throws.');
        } catch (StripeUnreachable $stripeUnreachable) {
            self::assertSame('Stripe could not be reached for POST /v1/refunds.', $stripeUnreachable->getMessage());
            self::assertNotNull($stripeUnreachable->getPrevious());
            self::assertSame(0, $stripeUnreachable->getCode());
        }

        self::assertSame(LogLevel::ERROR, $logger->records[0]['level']);
        self::assertSame('Stripe could not be reached for POST /v1/refunds.', $logger->records[0]['message']);
    }

    public function testTheModeComesFromTheKey(): void
    {
        $stripe = new FakeStripe();

        self::assertFalse($stripe->api()->livemode());
        self::assertTrue($stripe->api(key: FakeStripe::LIVE_KEY)->livemode());
        self::assertTrue($stripe->api(key: FakeStripe::RESTRICTED_LIVE_KEY)->livemode());
        self::assertFalse($stripe->api(key: 'rk_test_51Restricted0001')->livemode());
        self::assertSame(StripeApi::DEFAULT_VERSION, $stripe->api()->apiVersion());
    }

    public function testTheLimits(): void
    {
        $limits = StripeApi::limits();

        self::assertSame(30.0, $limits->timeout);
        self::assertSame(60.0, $limits->maxDuration);
        self::assertSame(1_048_576, $limits->maxBytes);
        self::assertSame(0, $limits->maxRedirects);
    }

    #[DataProvider('refusedKeys')]
    public function testARefusedKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A Stripe secret key starts with');

        new FakeStripe()->api(key: $key);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedKeys(): iterable
    {
        yield 'publishable' => ['pk_test_51TestKeyOfThePackage0001'];
        yield 'too short' => ['sk_test_1234567'];
        yield 'other mode' => ['sk_prod_51TestKeyOfThePackage0001'];
        yield 'a line break' => ["sk_test_51TestKeyOfThePackage0001\n"];
        yield 'a prefix' => ['xsk_test_51TestKeyOfThePackage0001'];
    }

    #[DataProvider('refusedVersions')]
    public function testARefusedVersion(string $version): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A Stripe API version is a date');

        new FakeStripe()->api(version: $version);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedVersions(): iterable
    {
        yield 'a name' => ['basil'];
        yield 'a line break' => ["2025-03-31\n"];
        yield 'capitals' => ['2025-03-31.Basil'];
        yield 'a prefix' => ['v2025-03-31'];
    }

    public function testADateAloneIsAVersion(): void
    {
        self::assertSame('2024-06-20', new FakeStripe()->api(version: '2024-06-20')->apiVersion());
    }

    #[DataProvider('refusedPaths')]
    public function testARefusedPath(string $path): void
    {
        $stripe = new FakeStripe();

        try {
            $stripe->api()->post($path, []);
            self::fail('A refused path throws.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('A path of Stripe\'s API starts with "/v1/".', $invalidArgumentException->getMessage());
        }

        self::assertSame([], $stripe->requests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPaths(): iterable
    {
        yield 'another host' => ['//evil.example/v1/charges'];
        yield 'no version' => ['/charges'];
        yield 'a dot segment' => ['/v1/../admin'];
        yield 'a line break' => ["/v1/charges\n"];
        yield 'a prefix' => ['x/v1/charges'];
    }

    #[DataProvider('refusedIdempotencyKeys')]
    public function testARefusedIdempotencyKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('An idempotency key is 1 to 255 visible ASCII characters.');

        new FakeStripe()->api()->post('/v1/refunds', [], $key);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdempotencyKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['refund 1'];
        yield 'too long' => [str_repeat('k', 256)];
        yield 'a line break' => ["refund-1\n"];
    }

    public function testTheLongestIdempotencyKey(): void
    {
        $stripe = new FakeStripe();
        $stripe->answerFixture('POST', '/v1/refunds', 'refund');

        $stripe->api()->post('/v1/refunds', [], str_repeat('k', 255));

        self::assertSame(str_repeat('k', 255), $stripe->request(0)['headers']['idempotency-key']);
    }

    /**
     * An object with an identifier, holding objects nested to the count given, the deepest one empty.
     */
    private function nested(int $objects): string
    {
        return '{"id":"pi_1","a":'.str_repeat('{"a":', $objects - 2).'{}'.str_repeat('}', $objects - 2).'}';
    }
}
