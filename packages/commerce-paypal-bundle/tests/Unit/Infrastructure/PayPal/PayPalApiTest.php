<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\PayPal;

use InvalidArgumentException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalUnreachable;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use Phil\CommercePaypalBundle\Tests\Fixture\RecordingLogger;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PayPalApi::class)]
#[CoversClass(PayPalRequestFailed::class)]
#[CoversClass(PayPalUnreachable::class)]
#[CoversClass(PayPalEnvironment::class)]
final class PayPalApiTest extends TestCase
{
    public function testATokenOfTheClientCredentialsAuthenticatesEveryRequest(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, ['id' => FakePayPal::ORDER]);
        $paypal->answer('POST', '/v2/checkout/orders', ['id' => FakePayPal::ORDER], 201);

        $api = $paypal->api();

        self::assertSame(FakePayPal::ORDER, $api->get('/v2/checkout/orders/'.FakePayPal::ORDER)->string('id'));
        self::assertSame(FakePayPal::ORDER, $api->post('/v2/checkout/orders', ['intent' => 'CAPTURE', 'url' => 'https://a/b'], 'phil-payment-1')->string('id'));

        $token = $paypal->request(0);
        self::assertSame(['POST', 'https://api-m.sandbox.paypal.com/v1/oauth2/token'], [$token['method'], $token['url']]);
        self::assertSame('Basic QWJDZFRlc3RDbGllbnRJZE9mVGhlUGFja2FnZTAwMDE6RWZHaFRlc3RDbGllbnRTZWNyZXRPZlBhY2thZ2UwMDAx', $token['headers']['authorization']);
        self::assertSame('application/x-www-form-urlencoded', $token['headers']['content-type']);
        self::assertSame('grant_type=client_credentials', $token['body']);

        self::assertCount(3, $paypal->requests, 'One token for both requests.');
        $get = $paypal->request(1);
        self::assertSame('Bearer '.FakePayPal::TOKEN, $get['headers']['authorization']);
        self::assertSame('application/json', $get['headers']['accept']);
        self::assertArrayNotHasKey('paypal-request-id', $get['headers']);
        self::assertSame('', $get['body']);

        $post = $paypal->request(2);
        self::assertSame('Bearer '.FakePayPal::TOKEN, $post['headers']['authorization']);
        self::assertSame('application/json', $post['headers']['content-type']);
        self::assertSame('phil-payment-1', $post['headers']['paypal-request-id']);
        self::assertSame('{"intent":"CAPTURE","url":"https://a/b"}', $post['body'], 'Slashes are not escaped.');
    }

    public function testAStringBodyIsSentAsItIs(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/notifications/verify-webhook-signature', ['verification_status' => 'SUCCESS']);

        $paypal->api()->post('/v1/notifications/verify-webhook-signature', '{"a": 1.50}');

        self::assertSame('{"a": 1.50}', $paypal->request(1)['body']);
    }

    public function testTheLiveEnvironmentHasItsOwnHost(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/'.FakePayPal::ORDER, ['id' => FakePayPal::ORDER]);

        $api = $paypal->api(environment: PayPalEnvironment::Live);

        $api->get('/v2/checkout/orders/'.FakePayPal::ORDER);

        self::assertSame(PayPalEnvironment::Live, $api->environment());
        self::assertSame('https://api-m.paypal.com/v1/oauth2/token', $paypal->request(0)['url']);
        self::assertSame('https://api-m.paypal.com/v2/checkout/orders/'.FakePayPal::ORDER, $paypal->request(1)['url']);
    }

    public function testTheTokenIsAskedAgainAMinuteBeforeItExpires(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/oauth2/token', ['access_token' => 'first-token', 'expires_in' => 3600]);
        $paypal->answer('POST', '/v1/oauth2/token', ['access_token' => 'second-token', 'expires_in' => 3600]);
        $this->orderA($paypal, 3);
        $api = $paypal->api();

        $api->get('/v2/checkout/orders/A');

        $paypal->clock->sleep(3600 - 61);
        $api->get('/v2/checkout/orders/A');
        $paypal->clock->sleep(1);
        $api->get('/v2/checkout/orders/A');

        self::assertSame(
            ['POST /v1/oauth2/token', 'GET /v2/checkout/orders/A', 'GET /v2/checkout/orders/A', 'POST /v1/oauth2/token', 'GET /v2/checkout/orders/A'],
            array_map(static fn (array $request): string => $request['method'].' '.$request['path'], $paypal->requests),
        );
        self::assertSame('Bearer first-token', $paypal->request(2)['headers']['authorization']);
        self::assertSame('Bearer second-token', $paypal->request(4)['headers']['authorization']);
    }

    public function testARequestRefusedForItsTokenIsSentOnceMoreWithANewOne(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/oauth2/token', ['access_token' => 'revoked-token', 'expires_in' => 3600]);
        $paypal->refuse('GET', '/v2/checkout/orders/A', 401, 'AUTHENTICATION_FAILURE');
        $paypal->answer('GET', '/v2/checkout/orders/A', ['id' => 'A']);

        self::assertSame('A', $paypal->api()->get('/v2/checkout/orders/A')->string('id'));
        self::assertSame('Bearer revoked-token', $paypal->request(1)['headers']['authorization']);
        self::assertSame('Bearer '.FakePayPal::TOKEN, $paypal->request(3)['headers']['authorization']);
        self::assertCount(4, $paypal->requests);
    }

    public function testARequestRefusedTwiceForItsTokenFails(): void
    {
        $paypal = new FakePayPal();
        $paypal->refuse('GET', '/v2/checkout/orders/A', 401, 'AUTHENTICATION_FAILURE');
        $paypal->refuse('GET', '/v2/checkout/orders/A', 401, 'AUTHENTICATION_FAILURE');

        try {
            $paypal->api()->get('/v2/checkout/orders/A');
            self::fail('A request refused twice fails.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame(401, $payPalRequestFailed->status);
        }

        self::assertCount(4, $paypal->requests);
    }

    public function testARefusalNamesPayPalsStatusErrorIssueAndDebugIdAndIsLoggedWithoutTheBody(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders/A/capture', ['name' => 'UNPROCESSABLE_ENTITY', 'error' => 'not_this_one', 'debug_id' => 'not-this-one', 'message' => 'Secret '.FakePayPal::CLIENT_SECRET, 'details' => [['issue' => 'INSTRUMENT_DECLINED'], ['issue' => 'OTHER']]], 422, 'debug0001');

        $logger = new RecordingLogger();

        try {
            $paypal->api($logger)->post('/v2/checkout/orders/A/capture', ['note' => 'buyer@example.com']);
            self::fail('A refusal throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame([422, 'UNPROCESSABLE_ENTITY', 'INSTRUMENT_DECLINED', 'debug0001'], [$payPalRequestFailed->status, $payPalRequestFailed->name, $payPalRequestFailed->issue, $payPalRequestFailed->debugId]);
            self::assertSame('PayPal answered 422 to POST /v2/checkout/orders/A/capture (UNPROCESSABLE_ENTITY, INSTRUMENT_DECLINED).', $payPalRequestFailed->getMessage());
        }

        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertSame('PayPal answered 422 to POST /v2/checkout/orders/A/capture: UNPROCESSABLE_ENTITY INSTRUMENT_DECLINED, debug id debug0001.', $logger->records[0]['message']);
    }

    public function testTheDebugIdOfTheBodyIsReadWithoutTheHeader(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('GET', '/v2/checkout/orders/A', new MockResponse('{"name":"INTERNAL_SERVER_ERROR","debug_id":"bodydebug"}', ['http_code' => 500, 'response_headers' => ['content-type: application/json']]));

        $logger = new RecordingLogger();

        try {
            $paypal->api($logger)->get('/v2/checkout/orders/A');
            self::fail('A failure throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame([500, 'INTERNAL_SERVER_ERROR', null, 'bodydebug'], [$payPalRequestFailed->status, $payPalRequestFailed->name, $payPalRequestFailed->issue, $payPalRequestFailed->debugId]);
            self::assertSame('PayPal answered 500 to GET /v2/checkout/orders/A (INTERNAL_SERVER_ERROR, no issue).', $payPalRequestFailed->getMessage());
        }

        self::assertSame('PayPal answered 500 to GET /v2/checkout/orders/A: INTERNAL_SERVER_ERROR -, debug id bodydebug.', $logger->records[0]['message']);
    }

    public function testARefusalWithoutABodyNamesNothingItDoesNotHave(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('GET', '/v2/checkout/orders/A', new MockResponse('', ['http_code' => 503, 'response_headers' => ['content-type: application/json']]));

        $logger = new RecordingLogger();

        try {
            $paypal->api($logger)->get('/v2/checkout/orders/A');
            self::fail('A failure throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame([503, null, null, null], [$payPalRequestFailed->status, $payPalRequestFailed->name, $payPalRequestFailed->issue, $payPalRequestFailed->debugId]);
            self::assertSame('PayPal answered 503 to GET /v2/checkout/orders/A (no name, no issue).', $payPalRequestFailed->getMessage());
        }

        self::assertSame('PayPal answered 503 to GET /v2/checkout/orders/A: - -, debug id -.', $logger->records[0]['message']);
    }

    public function testTheTokensOwnErrorIsNamed(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/oauth2/token', ['error' => 'invalid_client', 'error_description' => 'Client Authentication failed'], 401);

        try {
            $paypal->api()->get('/v2/checkout/orders/A');
            self::fail('A token refused throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame([401, 'invalid_client'], [$payPalRequestFailed->status, $payPalRequestFailed->name]);
            self::assertStringNotContainsString(FakePayPal::CLIENT_SECRET, $payPalRequestFailed->getMessage());
        }

        self::assertCount(1, $paypal->requests, 'The token refused, nothing else is sent.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableTokens(): iterable
    {
        yield 'no token' => ['{"expires_in":3600}'];
        yield 'a token of control characters' => ['{"access_token":"a b","expires_in":3600}'];
        yield 'a token and a line feed' => ['{"access_token":"token\\n","expires_in":3600}'];
        yield 'a token too long' => ['{"access_token":"'.str_repeat('a', 4097).'","expires_in":3600}'];
        yield 'no lifetime' => ['{"access_token":"token"}'];
        yield 'a lifetime as a string' => ['{"access_token":"token","expires_in":"3600"}'];
        yield 'a lifetime within the margin' => ['{"access_token":"token","expires_in":60}'];
        yield 'not an object' => ['"token"'];
        yield 'not JSON' => ['token'];
    }

    #[DataProvider('unusableTokens')]
    public function testAnUnusableTokenFails(string $answer): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/oauth2/token', $answer);

        $logger = new RecordingLogger();

        try {
            $paypal->api($logger)->get('/v2/checkout/orders/A');
            self::fail('An unusable token throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame(200, $payPalRequestFailed->status);
        }

        self::assertSame('warning', $logger->records[0]['level']);
        self::assertStringStartsWith('PayPal answered POST /v1/oauth2/token with no ', $logger->records[0]['message']);
    }

    public function testATokenOfTheLongestLengthAndJustBeyondTheMarginIsKept(): void
    {
        $paypal = new FakePayPal();
        $token = str_repeat('t', 4096);
        $paypal->answer('POST', '/v1/oauth2/token', ['access_token' => $token, 'expires_in' => 61]);
        $this->orderA($paypal, 2);
        $api = $paypal->api();

        $api->get('/v2/checkout/orders/A');

        self::assertSame('Bearer '.$token, $paypal->request(1)['headers']['authorization']);
        $api->get('/v2/checkout/orders/A');
        self::assertCount(3, $paypal->requests, 'Kept for one second.');
    }

    public function testAnAnswerThatIsNoObjectFails(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/A', '[1');

        $logger = new RecordingLogger();

        try {
            $paypal->api($logger)->get('/v2/checkout/orders/A');
            self::fail('An answer that is no object throws.');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            self::assertSame('PayPal answered GET /v2/checkout/orders/A with no object.', $payPalRequestFailed->getMessage());
            self::assertSame('f1a2b3c4d5e6', $payPalRequestFailed->debugId);
        }

        self::assertSame('PayPal answered GET /v2/checkout/orders/A with no object, debug id f1a2b3c4d5e6.', $logger->records[0]['message']);
    }

    public function testAnAnswerOfAnotherMediaTypeIsNotRead(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('GET', '/v2/checkout/orders/A', new MockResponse('{"id":"A"}', ['response_headers' => ['content-type: text/html']]));

        $this->expectException(PayPalRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $paypal->api()->get('/v2/checkout/orders/A');
    }

    public function testAnAnswerCutShortIsNotReadEvenWhenWhatCameIsAnObject(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('GET', '/v2/checkout/orders/A', new MockResponse('{"id":"A"}'.str_repeat(' ', 1_048_600), ['response_headers' => ['content-type: application/json']]));

        $this->expectException(PayPalRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $paypal->api()->get('/v2/checkout/orders/A');
    }

    public function testAnAnswerIsReadToADepthOf64(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/A', '{"id":"A","deep":'.str_repeat('[', 62).str_repeat(']', 62).'}');
        $paypal->answer('GET', '/v2/checkout/orders/B', '{"id":"B","deep":'.str_repeat('[', 63).str_repeat(']', 63).'}');

        $api = $paypal->api();

        self::assertSame('A', $api->get('/v2/checkout/orders/A')->string('id'));
        $this->expectException(PayPalRequestFailed::class);
        $api->get('/v2/checkout/orders/B');
    }

    public function testAnUnexpectedAnswerIsOneOfASuccessByDefault(): void
    {
        $unexpected = PayPalRequestFailed::unexpected('GET', '/v2/checkout/orders/A', 'no order');

        self::assertSame(['PayPal answered GET /v2/checkout/orders/A with no order.', 200, null, null, null], [$unexpected->getMessage(), $unexpected->status, $unexpected->name, $unexpected->issue, $unexpected->debugId]);
    }

    public function testAScalarAnswerIsNoObject(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('GET', '/v2/checkout/orders/A', '12');

        $this->expectException(PayPalRequestFailed::class);

        $paypal->api()->get('/v2/checkout/orders/A');
    }

    public function testAnAnswerCutShortIsNoObject(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('GET', '/v2/checkout/orders/A', new MockResponse('{"id":"'.str_repeat('a', 1_048_600).'"}', ['response_headers' => ['content-type: application/json']]));

        $this->expectException(PayPalRequestFailed::class);
        $this->expectExceptionMessageIsOrContains('with no object');

        $paypal->api()->get('/v2/checkout/orders/A');
    }

    public function testPayPalNotReachedIsLoggedAndThrown(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['error' => 'Connection refused']));
        $api = new PayPalApi(new SafeHttpClient($client, PayPalApi::limits(), FakePayPal::RESOLVE), PayPalEnvironment::Sandbox, FakePayPal::CLIENT_ID, FakePayPal::CLIENT_SECRET, new MockClock(), $logger);

        try {
            $api->get('/v2/checkout/orders/A');
            self::fail('PayPal not reached throws.');
        } catch (PayPalUnreachable $payPalUnreachable) {
            self::assertSame('PayPal could not be reached for POST /v1/oauth2/token.', $payPalUnreachable->getMessage());
            self::assertSame(0, $payPalUnreachable->getCode());
            self::assertNotNull($payPalUnreachable->getPrevious());
        }

        self::assertSame(['error', 'PayPal could not be reached for POST /v1/oauth2/token.'], [$logger->records[0]['level'], $logger->records[0]['message']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function paths(): iterable
    {
        yield 'another version' => ['/v3/orders'];
        yield 'no version' => ['/orders'];
        yield 'a query' => ['/v2/checkout/orders?page=2'];
        yield 'another host' => ['//evil.example/v2/orders'];
        yield 'a dot' => ['/v2/checkout/../orders'];
        yield 'a line feed' => ["/v2/checkout/orders\n"];
        yield 'nothing after the version' => ['/v2/'];
    }

    #[DataProvider('paths')]
    public function testOnlyAPathOfTheApiIsCalled(string $path): void
    {
        $paypal = new FakePayPal();

        try {
            $paypal->api()->get($path);
            self::fail('Another path is refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('A path of PayPal\'s API starts with "/v1/" or "/v2/", then letters, digits, "_", "-" and "/".', $invalidArgumentException->getMessage());
        }

        self::assertSame([], $paypal->requests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requestIds(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['a b'];
        yield 'a line feed at the end' => ["abc\n"];
        yield 'too long' => [str_repeat('a', 109)];
    }

    #[DataProvider('requestIds')]
    public function testARequestIdIsVisibleAsciiOf108CharactersAtMost(string $requestId): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A PayPal request id is 1 to 108 visible ASCII characters.');

        new FakePayPal()->api()->post('/v2/checkout/orders', [], $requestId);
    }

    public function testARequestIdOf108CharactersIsSent(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v2/checkout/orders', ['id' => 'A']);

        $paypal->api()->post('/v2/checkout/orders', [], str_repeat('a', 108));

        self::assertSame(str_repeat('a', 108), $paypal->request(1)['headers']['paypal-request-id']);
        self::assertSame('[]', $paypal->request(1)['body']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function credentials(): iterable
    {
        yield 'a short id' => [str_repeat('a', 15), FakePayPal::CLIENT_SECRET];
        yield 'a long id' => [str_repeat('a', 129), FakePayPal::CLIENT_SECRET];
        yield 'an id with a colon' => ['AbCdTestClientIdOf:Package0001', FakePayPal::CLIENT_SECRET];
        yield 'an id with a line feed' => [FakePayPal::CLIENT_ID."\n", FakePayPal::CLIENT_SECRET];
        yield 'a short secret' => [FakePayPal::CLIENT_ID, str_repeat('a', 15)];
        yield 'a secret with a space' => [FakePayPal::CLIENT_ID, 'EfGhTestClient SecretOfPackage'];
        yield 'a secret with a line feed' => [FakePayPal::CLIENT_ID, "\n".FakePayPal::CLIENT_SECRET];
        yield 'a secret and a line feed' => [FakePayPal::CLIENT_ID, FakePayPal::CLIENT_SECRET."\n"];
        yield 'a long secret' => [FakePayPal::CLIENT_ID, str_repeat('a', 129)];
    }

    #[DataProvider('credentials')]
    public function testCredentialsHaveTheShapeOfPayPals(string $clientId, string $clientSecret): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A PayPal client id and secret are 16 to 128 letters, digits, "_" or "-"');

        new PayPalApi(new SafeHttpClient(), PayPalEnvironment::Sandbox, $clientId, $clientSecret, new MockClock());
    }

    public function testCredentialsOfTheBoundsAreTaken(): void
    {
        $api = new PayPalApi(new SafeHttpClient(), PayPalEnvironment::Sandbox, str_repeat('a', 16), str_repeat('_-', 64), new MockClock());

        self::assertSame(PayPalEnvironment::Sandbox, $api->environment());
    }

    public function testTheLimitsCallPayPalWithoutARedirect(): void
    {
        $limits = PayPalApi::limits();

        self::assertSame([30.0, 60.0, 1_048_576, 0, 'PhilCommercePaypal/0.1'], [$limits->timeout, $limits->maxDuration, $limits->maxBytes, $limits->maxRedirects, $limits->userAgent]);
    }

    private function orderA(FakePayPal $paypal, int $times): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $paypal->answer('GET', '/v2/checkout/orders/A', ['id' => 'A']);
        }
    }
}
