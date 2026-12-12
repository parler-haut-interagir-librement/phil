<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Discovery;

use Phil\FeedImport\Discovery\DiscoveredFeed;
use Phil\FeedImport\Discovery\FeedLocator;
use Phil\FeedImport\Exception\InvalidSource;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Feed\FeedFormat;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\FeedImport\Source\FailureKind;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(FeedLocator::class)]
final class FeedLocatorTest extends TestCase
{
    /** Public addresses of the documentation range, pinned so that no test resolves a name. */
    private const array RESOLVE = [
        'example.org' => '93.184.215.15',
        'www.example.org' => '93.184.215.16',
        'internal.example.org' => '10.0.0.7',
    ];

    /**
     * @param list<MockResponse>|callable(string, string, array<array-key, mixed>): MockResponse $responses
     */
    private function locator(array|callable $responses): FeedLocator
    {
        return new FeedLocator(new SafeHttpClient(new MockHttpClient($responses), new Limits(maxRedirects: 2), self::RESOLVE));
    }

    public function testAPageGivesTheFeedsItAnnounces(): void
    {
        $accept = null;
        $locator = $this->locator(static function (string $method, string $url, array $options) use (&$accept): MockResponse {
            $headers = $options['normalized_headers'] ?? [];
            $accept = \is_array($headers) && \is_array($headers['accept'] ?? null) ? $headers['accept'][0] ?? null : null;

            return new MockResponse('<html><head><link rel="alternate" type="application/atom+xml" title="Posts" href="/atom.xml"></head></html>', ['response_headers' => ['content-type' => 'text/html; charset=utf-8']]);
        });

        self::assertEquals([new DiscoveredFeed(Url::fromString('https://example.org/atom.xml'), 'Posts', FeedFormat::Atom)], $locator->locate('https://example.org/blog'));
        self::assertSame('Accept: '.FeedLocator::ACCEPT, $accept);
    }

    public function testAnXhtmlPageIsAPage(): void
    {
        $locator = $this->locator([new MockResponse('<html><head><link rel="alternate" type="application/rss+xml" href="/rss"/></head></html>', ['response_headers' => ['content-type' => 'application/xhtml+xml']])]);

        self::assertSame('https://example.org/rss', $locator->locate('https://example.org/')[0]->url->toString());
    }

    public function testAFeedGivesItselfAtTheAddressThatAnswered(): void
    {
        $locator = $this->locator([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['location' => 'https://www.example.org/feed']]),
            new MockResponse('<rss><channel><title>News</title></channel></rss>', ['response_headers' => ['content-type' => 'application/rss+xml']]),
        ]);

        self::assertEquals([new DiscoveredFeed(Url::fromString('https://www.example.org/feed'), 'News', FeedFormat::Rss2)], $locator->locate(Url::fromString('https://example.org/feed')));
    }

    public function testAFeedLinkOfTheOldSchemeIsRead(): void
    {
        $locator = $this->locator([new MockResponse('<feed xmlns="http://www.w3.org/2005/Atom"><title>A</title></feed>')]);

        self::assertSame(FeedFormat::Atom, $locator->locate('feed://example.org/atom')[0]->format);
    }

    public function testAnythingElseGivesNoFeed(): void
    {
        $locator = $this->locator([new MockResponse('{"not": "a feed"}', ['response_headers' => ['content-type' => 'application/json']])]);

        self::assertSame([], $locator->locate('https://example.org/'));
    }

    public function testAnErrorStatusIsAFailure(): void
    {
        $this->expectException(SourceUnavailable::class);
        $this->expectExceptionMessageIsOrContains('"https://example.org/…" answered with the status 404.');

        $this->locator([new MockResponse('', ['http_code' => 404])])->locate('https://example.org/secret?token=abc');
    }

    public function testAPrivateNetworkIsRefused(): void
    {
        try {
            $this->locator([new MockResponse('')])->locate('https://internal.example.org/');
            self::fail('A private network is read.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Refused, $sourceUnavailable->kind);
        }
    }

    public function testTooManyRedirectsAreRefused(): void
    {
        $redirect = static fn (): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://example.org/loop?token=secret']]);

        try {
            $this->locator([$redirect(), $redirect(), $redirect()])->locate('https://example.org/');
            self::fail('The redirects are followed.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Refused, $sourceUnavailable->kind);
            self::assertStringNotContainsString('secret', $sourceUnavailable->getMessage());
        }
    }

    public function testAHostThatDoesNotAnswerIsUnreachable(): void
    {
        try {
            $this->locator([new MockResponse('', ['error' => 'Could not resolve host https://example.org/private?token=secret'])])->locate('https://example.org/');
            self::fail('The host answered.');
        } catch (SourceUnavailable $sourceUnavailable) {
            self::assertSame(FailureKind::Unreachable, $sourceUnavailable->kind);
            self::assertStringNotContainsString('secret', $sourceUnavailable->getMessage());
        }
    }

    public function testAnAddressThatIsNotPublicIsInvalid(): void
    {
        $this->expectException(InvalidSource::class);

        $this->locator([])->locate('ftp://example.org/');
    }

    public function testItsOwnClientReadsAsManyBytesAsTheReader(): void
    {
        $page = '<html><head><!--'.str_repeat(' ', 1100).'--><link rel="alternate" type="application/rss+xml" href="/rss"></head></html>';
        $html = ['response_headers' => ['content-type' => 'text/html']];

        self::assertSame([], FeedLocator::create(new MockHttpClient([new MockResponse($page, $html)]), new ReaderLimits(bytes: 1024), resolve: self::RESOLVE)->locate('https://example.org/'));
        self::assertCount(1, FeedLocator::create(new MockHttpClient([new MockResponse($page, $html)]), new ReaderLimits(bytes: 2048), resolve: self::RESOLVE)->locate('https://example.org/'));
    }

    public function testTheReaderGivenReadsTheFeed(): void
    {
        $locator = new FeedLocator(new SafeHttpClient(new MockHttpClient([new MockResponse(str_repeat(' ', 2000).'<rss><channel><title>A</title></channel></rss>')]), new Limits(), self::RESOLVE), new FeedReader(new ReaderLimits(bytes: 1024)));

        self::assertSame([], $locator->locate('https://example.org/'));
    }

    public function testItsOwnClientFollowsThreeRedirects(): void
    {
        $responses = static fn (int $redirects): array => [
            ...array_map(static fn (int $step): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://example.org/moved-'.$step]]), range(1, $redirects)),
            new MockResponse('<rss version="2.0"><channel><title>A</title></channel></rss>'),
        ];

        self::assertCount(1, FeedLocator::create(new MockHttpClient($responses(3)), resolve: self::RESOLVE)->locate('https://example.org/'));

        $this->expectException(SourceUnavailable::class);
        FeedLocator::create(new MockHttpClient($responses(4)), resolve: self::RESOLVE)->locate('https://example.org/');
    }

    public function testItsOwnClientChecksTheAddressesPinnedForItsHosts(): void
    {
        $this->expectExceptionObject(SourceUnavailable::of(FailureKind::Refused, '"https://internal.example.org/" is or resolves to a private, loopback, link-local or reserved network.'));

        FeedLocator::create(new MockHttpClient([new MockResponse('<rss/>')]), resolve: self::RESOLVE)->locate('https://internal.example.org/');
    }
}
