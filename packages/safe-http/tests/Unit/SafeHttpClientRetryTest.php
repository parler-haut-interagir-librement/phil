<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use ArrayObject;
use Override;
use Phil\SafeHttp\Exception\FetchFailed;
use Phil\SafeHttp\Exception\RefusedAddress;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\Retries;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine;
use Random\Randomizer;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(SafeHttpClient::class)]
final class SafeHttpClientRetryTest extends TestCase
{
    private const array RESOLVE = [
        'example.com' => '93.184.215.14',
        'www.example.com' => '93.184.215.14',
        'internal.example' => '10.0.0.7',
    ];

    private const string START = '2026-12-10 12:00:00 UTC';

    /** @var ArrayObject<int, string> the method and URL of each request sent */
    private ArrayObject $sent;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->sent = new ArrayObject();
        $this->clock = new MockClock(self::START);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function client(array $responses, Retries $retries = new Retries(2), Limits $limits = new Limits()): SafeHttpClient
    {
        $sent = $this->sent;

        // The highest draw: each wait is the whole backoff, so that the waits can be added up.
        $highest = new Randomizer(new class implements Engine {
            #[Override]
            public function generate(): string
            {
                return "\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF";
            }
        });

        return new SafeHttpClient(new MockHttpClient(static function (string $method, string $url) use ($sent, &$responses): MockResponse {
            $sent[] = $method.' '.$url;

            return array_shift($responses) ?? new MockResponse('');
        }), $limits, self::RESOLVE, $retries, $this->clock, $highest);
    }

    private function waited(): float
    {
        return round((float) $this->clock->now()->format('U.u') - (float) new MockClock(self::START)->now()->format('U.u'), 3);
    }

    /**
     * @param array<string, string> $headers
     */
    private function answer(int $status, array $headers = []): MockResponse
    {
        return new MockResponse('body '.$status, ['http_code' => $status, 'response_headers' => ['Content-Type' => 'text/plain', ...$headers]]);
    }

    public function testAnUnavailableServiceIsAskedAgainUntilItAnswers(): void
    {
        $response = $this->client([$this->answer(503), $this->answer(502), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame([200, 'body 200'], [$response->status, $response->body]);
        self::assertCount(3, $this->sent);
        self::assertSame(0.6, $this->waited());
    }

    public function testTheAnswerThatIsRetriedIsCancelled(): void
    {
        $inner = new class(new MockHttpClient([self::answer(503), self::answer(200)])) implements HttpClientInterface {
            use DecoratorTrait;

            /** @var list<ResponseInterface> */
            public array $sent = [];

            /**
             * @param array<array-key, mixed> $options
             */
            #[Override]
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                return $this->sent[] = $this->client->request($method, $url, $options);
            }
        };
        new SafeHttpClient($inner, new Limits(), self::RESOLVE, new Retries(2), $this->clock)->get('https://example.com/feed');

        self::assertSame([true, false], array_map(static fn (ResponseInterface $response): mixed => $response->getInfo('canceled'), $inner->sent));
    }

    public function testTheLastAnswerIsReturnedOnceTheRetriesAreSpent(): void
    {
        $response = $this->client([$this->answer(504), $this->answer(504), $this->answer(503), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame([503, 'body 503'], [$response->status, $response->body]);
        self::assertCount(3, $this->sent);
    }

    public function testOneRetryAllowedIsOneRetryMade(): void
    {
        $response = $this->client([$this->answer(503), $this->answer(503), $this->answer(200)], new Retries(1))->get('https://example.com/feed');

        self::assertSame(503, $response->status);
        self::assertCount(2, $this->sent);
        self::assertSame(0.2, $this->waited());
    }

    public function testNoRetryWithoutRetries(): void
    {
        $response = $this->client([$this->answer(503), $this->answer(200)], new Retries())->get('https://example.com/feed');

        self::assertSame(503, $response->status);
        self::assertCount(1, $this->sent);
        self::assertSame(0.0, $this->waited());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function final(): iterable
    {
        yield '200' => [200];
        yield '404' => [404];
        yield '500' => [500];
        yield '501' => [501];
        yield '505' => [505];
    }

    #[DataProvider('final')]
    public function testAnotherAnswerIsNotRetried(int $status): void
    {
        $response = $this->client([$this->answer($status), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame($status, $response->status);
        self::assertCount(1, $this->sent);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function methods(): iterable
    {
        yield 'HEAD' => ['HEAD', [], 2];
        yield 'OPTIONS' => ['OPTIONS', [], 2];
        yield 'PUT' => ['PUT', [], 2];
        yield 'DELETE' => ['DELETE', [], 2];
        yield 'POST' => ['POST', [], 1];
        yield 'PATCH' => ['PATCH', [], 1];
        yield 'POST with an Idempotency-Key' => ['POST', ['Idempotency-Key' => 'order-7'], 2];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('methods')]
    public function testOnlyARequestThatSendsNothingTwiceIsRetried(string $method, array $headers, int $sent): void
    {
        $this->client([$this->answer(503), $this->answer(200)])->send($method, 'https://example.com/orders/7', $headers, 'HEAD' === $method ? '' : '{}');

        self::assertCount($sent, $this->sent);
    }

    public function testARetryAfterInSecondsIsWaited(): void
    {
        $response = $this->client([$this->answer(429, ['Retry-After' => '3']), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame(200, $response->status);
        self::assertSame(3.0, $this->waited());
    }

    public function testARetryAfterDateIsWaited(): void
    {
        $response = $this->client([$this->answer(503, ['Retry-After' => 'Thu, 10 Dec 2026 12:00:04 GMT']), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame(200, $response->status);
        self::assertSame(4.0, $this->waited());
    }

    public function testARetryAfterPastTheWholeDurationEndsTheRetries(): void
    {
        $response = $this->client([$this->answer(503, ['Retry-After' => '10']), $this->answer(200)], limits: new Limits(maxDuration: 10.0))->get('https://example.com/feed');

        self::assertSame([503, 'body 503'], [$response->status, $response->body]);
        self::assertCount(1, $this->sent);
        self::assertSame(0.0, $this->waited());
    }

    public function testABackoffPastTheWholeDurationEndsTheRetries(): void
    {
        $response = $this->client([$this->answer(503), $this->answer(200)], new Retries(2, 1.0, 1.0), new Limits(maxDuration: 0.5))->get('https://example.com/feed');

        self::assertSame(503, $response->status);
        self::assertCount(1, $this->sent);
    }

    public function testTheRetryAfterOfA502IsNotWaited(): void
    {
        $this->client([$this->answer(502, ['Retry-After' => '5']), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame(0.2, $this->waited());
    }

    public function testATransportErrorIsRetried(): void
    {
        $response = $this->client([new MockResponse('', ['error' => 'Connection reset']), $this->answer(200)])->get('https://example.com/feed');

        self::assertSame(200, $response->status);
        self::assertCount(2, $this->sent);
        self::assertSame(0.2, $this->waited());
    }

    public function testTheLastTransportErrorIsThrownOnceTheRetriesAreSpent(): void
    {
        $client = $this->client([new MockResponse('', ['error' => 'reset one']), new MockResponse('', ['error' => 'reset two']), new MockResponse('', ['error' => 'reset three'])]);

        try {
            $client->get('https://example.com/feed');
            self::fail('The read should have failed.');
        } catch (FetchFailed $fetchFailed) {
            self::assertStringContainsString('reset three', $fetchFailed->getMessage());
        }

        self::assertCount(3, $this->sent);
    }

    public function testATransportErrorOfAPostIsNotRetried(): void
    {
        $this->expectException(FetchFailed::class);

        try {
            $this->client([new MockResponse('', ['error' => 'Connection reset']), $this->answer(200)])->send('POST', 'https://example.com/orders', [], '{}');
        } finally {
            self::assertCount(1, $this->sent);
        }
    }

    public function testAPrivateAddressIsNotRetried(): void
    {
        $this->expectException(RefusedAddress::class);

        try {
            $this->client([$this->answer(200)])->get('https://internal.example/');
        } finally {
            self::assertCount(0, $this->sent);
            self::assertSame(0.0, $this->waited());
        }
    }

    public function testHeadersPastTheLimitsAreNotRetried(): void
    {
        $many = [];

        for ($i = 0; $i < 30; ++$i) {
            $many['X-Header-'.$i] = 'value';
        }

        $this->expectException(FetchFailed::class);
        $this->expectExceptionMessageIsOrContains('sent headers past');

        try {
            $this->client([$this->answer(200, $many), $this->answer(200)], limits: new Limits(maxHeaders: 10))->get('https://example.com/feed');
        } finally {
            self::assertCount(1, $this->sent);
        }
    }

    public function testARetryFollowsTheRedirectAgainFromWhereItLanded(): void
    {
        $response = $this->client([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://www.example.com/feed']]),
            $this->answer(503),
            $this->answer(200),
        ])->get('https://example.com/feed');

        self::assertSame(200, $response->status);
        self::assertSame(['GET https://example.com/feed', 'GET https://www.example.com/feed', 'GET https://www.example.com/feed'], $this->sent->getArrayCopy());
    }
}
