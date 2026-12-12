<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Source;

use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\FeedImport\Source\FailureKind;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\FetchValidators;
use Phil\FeedImport\Source\HttpFeedFetcher;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(HttpFeedFetcher::class)]
#[CoversClass(SourceUnavailable::class)]
final class HttpFeedFetcherTest extends TestCase
{
    /** Public addresses of the documentation range, pinned so that no test resolves a name. */
    private const array RESOLVE = [
        'example.org' => '93.184.215.15',
        'mirror.example.org' => '93.184.215.16',
        'internal.example.org' => '10.0.0.7',
    ];

    /**
     * @param list<MockResponse>|callable(string, string, array<array-key, mixed>): MockResponse $responses
     */
    private function fetcher(array|callable $responses, int $bytes = 1_048_576): HttpFeedFetcher
    {
        return new HttpFeedFetcher(new SafeHttpClient(new MockHttpClient($responses), new Limits(maxBytes: $bytes, maxRedirects: 1), self::RESOLVE));
    }

    private function source(string $url = 'https://example.org/feed.xml?token=secret'): FeedSource
    {
        return FeedSource::of('news', $url);
    }

    public function testItReadsAFeedConditionally(): void
    {
        $sent = [];
        $fetcher = $this->fetcher(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = $options['headers'] ?? [];

            return new MockResponse('<rss/>', ['response_headers' => ['etag' => '"v2"', 'last-modified' => 'Sat, 05 Dec 2026 10:00:00 GMT']]);
        });

        $fetched = $fetcher->fetch($this->source(), new FetchValidators('"v1"', 'Fri, 04 Dec 2026 10:00:00 GMT'));

        self::assertSame('<rss/>', $fetched->body);
        self::assertSame('https://example.org/feed.xml?token=secret', $fetched->url?->toString());
        self::assertSame('"v2"', $fetched->validators->etag);
        self::assertSame('Sat, 05 Dec 2026 10:00:00 GMT', $fetched->validators->lastModified);
        self::assertIsArray($sent);
        self::assertContains('If-None-Match: "v1"', $sent);
        self::assertContains('If-Modified-Since: Fri, 04 Dec 2026 10:00:00 GMT', $sent);
        self::assertContains('Accept: '.HttpFeedFetcher::ACCEPT, $sent);
    }

    public function testTheAddressThatAnsweredIsTheBase(): void
    {
        $fetched = $this->fetcher([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['location' => 'https://mirror.example.org/feed']]),
            new MockResponse('<rss/>'),
        ])->fetch($this->source());

        self::assertSame('https://mirror.example.org/feed', $fetched->url?->toString());
    }

    public function testNotModifiedKeepsTheValidatorsWhenNoneAreAnswered(): void
    {
        $validators = new FetchValidators('"v1"');

        $fetched = $this->fetcher([new MockResponse('', ['http_code' => 304])])->fetch($this->source(), $validators);
        self::assertTrue($fetched->isNotModified());
        self::assertSame($validators, $fetched->validators);

        $fetched = $this->fetcher([new MockResponse('', ['http_code' => 304, 'response_headers' => ['etag' => '"v2"']])])->fetch($this->source(), $validators);
        self::assertSame('"v2"', $fetched->validators->etag);
    }

    public function testWithoutValidatorsTheReadIsPlain(): void
    {
        $sent = [];
        $this->fetcher(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = $options['headers'] ?? [];

            return new MockResponse('<rss/>');
        })->fetch($this->source());

        self::assertIsArray($sent);
        self::assertSame([], preg_grep('/^If-/', array_filter($sent, \is_string(...))));
    }

    /**
     * @return iterable<string, array{int, array<string, string>, ?int}>
     */
    public static function statuses(): iterable
    {
        yield 'too many requests, with a delay' => [429, ['retry-after' => ' 120 '], 120];
        yield 'unavailable, with a delay' => [503, ['retry-after' => '30'], 30];
        yield 'unavailable, with a date' => [503, ['retry-after' => 'Sat, 05 Dec 2026 10:00:00 GMT'], null];
        yield 'unavailable, without a delay' => [503, [], null];
        yield 'a delay too long to read' => [429, ['retry-after' => '1234567890'], null];
        yield 'not found, whatever it says' => [404, ['retry-after' => '60'], null];
        yield 'a server error' => [500, ['retry-after' => '60'], null];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('statuses')]
    public function testAnErrorStatusIsAFailure(int $status, array $headers, ?int $retryAfter): void
    {
        try {
            $this->fetcher([new MockResponse('', ['http_code' => $status, 'response_headers' => $headers])])->fetch($this->source());
            self::fail('The error is read.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Status, $sourceUnavailable->kind);
            self::assertSame($status, $sourceUnavailable->status);
            self::assertSame($retryAfter, $sourceUnavailable->retryAfter);
            self::assertSame(\sprintf('"https://example.org/…" answered with the status %d.', $status), $sourceUnavailable->getMessage());
        }
    }

    public function testAnAnswerPastTheBytesIsTooLarge(): void
    {
        try {
            $this->fetcher([new MockResponse(str_repeat('a', 2000))], 1024)->fetch($this->source());
            self::fail('The answer is read.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::TooLarge, $sourceUnavailable->kind);
            self::assertSame('"https://example.org/…" answered with more bytes than allowed.', $sourceUnavailable->getMessage());
            self::assertNull($sourceUnavailable->status);
        }
    }

    public function testAPrivateNetworkIsRefused(): void
    {
        try {
            $this->fetcher([new MockResponse('')])->fetch($this->source('https://internal.example.org/feed?token=secret'));
            self::fail('A private network is read.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Refused, $sourceUnavailable->kind);
            self::assertStringNotContainsString('secret', $sourceUnavailable->getMessage());
            self::assertNotNull($sourceUnavailable->getPrevious());
        }
    }

    public function testTooManyRedirectsAreRefused(): void
    {
        $redirect = static fn (): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://example.org/loop?token=secret']]);

        try {
            $this->fetcher([$redirect(), $redirect()])->fetch($this->source());
            self::fail('The redirects are followed.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Refused, $sourceUnavailable->kind);
            self::assertStringNotContainsString('secret', $sourceUnavailable->getMessage());
        }
    }

    public function testAHostThatDoesNotAnswerIsUnreachable(): void
    {
        try {
            $this->fetcher([new MockResponse('', ['error' => 'Could not reach https://example.org/feed.xml?token=secret'])])->fetch($this->source());
            self::fail('The host answered.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Unreachable, $sourceUnavailable->kind);
            self::assertStringNotContainsString('secret', $sourceUnavailable->getMessage());
            self::assertNotNull($sourceUnavailable->getPrevious());
        }
    }

    public function testItsOwnClientReadsAsManyBytesAsTheReader(): void
    {
        $body = str_repeat(' ', 1500);

        try {
            HttpFeedFetcher::create(new MockHttpClient([new MockResponse($body)]), new ReaderLimits(bytes: 1024), resolve: self::RESOLVE)->fetch($this->source());
            self::fail('The answer is read whole.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::TooLarge, $sourceUnavailable->kind);
        }

        self::assertSame($body, HttpFeedFetcher::create(new MockHttpClient([new MockResponse($body)]), new ReaderLimits(bytes: 2048), resolve: self::RESOLVE)->fetch($this->source())->body);
    }

    public function testItsOwnClientFollowsTheRedirectsGiven(): void
    {
        $responses = static fn (): array => [new MockResponse('', ['http_code' => 301, 'response_headers' => ['location' => 'https://example.org/moved']]), new MockResponse('<rss/>')];

        self::assertSame('<rss/>', HttpFeedFetcher::create(new MockHttpClient($responses()), resolve: self::RESOLVE)->fetch($this->source())->body);

        $this->expectException(SourceUnavailable::class);
        HttpFeedFetcher::create(new MockHttpClient($responses()), redirects: 0, resolve: self::RESOLVE)->fetch($this->source());
    }

    public function testItsOwnClientFollowsThreeRedirectsByDefault(): void
    {
        $responses = static fn (int $redirects): array => [
            ...array_map(static fn (int $step): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://example.org/moved-'.$step]]), range(1, $redirects)),
            new MockResponse('<rss/>'),
        ];

        self::assertSame('<rss/>', HttpFeedFetcher::create(new MockHttpClient($responses(3)), resolve: self::RESOLVE)->fetch($this->source())->body);

        $this->expectException(SourceUnavailable::class);
        HttpFeedFetcher::create(new MockHttpClient($responses(4)), resolve: self::RESOLVE)->fetch($this->source());
    }

    public function testItsOwnClientChecksTheAddressesPinnedForItsHosts(): void
    {
        $this->expectExceptionObject(SourceUnavailable::of(FailureKind::Refused, '"https://internal.example.org/…" is or resolves to a private, loopback, link-local or reserved network.'));

        HttpFeedFetcher::create(new MockHttpClient([new MockResponse('<rss/>')]), resolve: self::RESOLVE)->fetch($this->source('https://internal.example.org/feed.xml'));
    }
}
