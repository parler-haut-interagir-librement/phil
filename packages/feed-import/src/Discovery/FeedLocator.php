<?php

declare(strict_types=1);

namespace Phil\FeedImport\Discovery;

use Phil\FeedImport\Exception\InvalidSource;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\FeedImport\Source\FailureKind;
use Phil\FeedImport\Source\FeedSource;
use Phil\SafeHttp\Exception\RefusedAddress;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Exception\TooManyRedirects;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\ShownAddress;
use Phil\Url\Url;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The feeds behind an address a person gives, for them to choose from: the feed itself when the address is a feed,
 * the feeds its page announces when it is an HTML page, none otherwise. The address is read through `phil/safe-http`,
 * as every feed is.
 */
final readonly class FeedLocator
{
    public const string ACCEPT = 'text/html, application/xhtml+xml;q=0.9, application/atom+xml, application/rss+xml, application/xml;q=0.8, */*;q=0.1';

    public function __construct(
        private SafeHttpClient $client,
        private FeedReader $reader = new FeedReader(),
    ) {
    }

    /**
     * A locator on its own client: 10 seconds to connect and wait, 20 for the whole read, as many bytes as the reader
     * reads, and 3 redirects.
     *
     * @param array<string, string> $resolve fixed addresses for host names, as `SafeHttpClient` takes them
     */
    public static function create(?HttpClientInterface $client = null, ReaderLimits $limits = new ReaderLimits(), array $resolve = []): self
    {
        return new self(
            new SafeHttpClient($client, new Limits(timeout: 10.0, maxDuration: 20.0, maxBytes: $limits->bytes, maxRedirects: 3, userAgent: 'PhilFeedImport/0.1'), $resolve),
            new FeedReader($limits),
        );
    }

    /**
     * @return list<DiscoveredFeed>
     *
     * @throws InvalidSource     when the address is not a public web address
     * @throws SourceUnavailable when the address gives no answer to read
     */
    public function locate(Url|string $address): array
    {
        $url = FeedSource::of('locate', $address)->url;
        $shown = ShownAddress::of($url->toString());

        try {
            $response = $this->client->send('GET', $url, [], '', new ReadRule(self::ACCEPT));
        } catch (RefusedAddress|TooManyRedirects $refused) {
            throw SourceUnavailable::of(FailureKind::Refused, ShownAddress::in($refused->getMessage()), $refused);
        } catch (SafeHttpException $failed) {
            throw SourceUnavailable::of(FailureKind::Unreachable, ShownAddress::in($failed->getMessage()), $failed);
        }

        if (!$response->isSuccessful()) {
            throw SourceUnavailable::status($shown, $response->status);
        }

        if (\in_array($response->mediaType(), ['text/html', 'application/xhtml+xml'], true)) {
            return FeedDiscovery::in($response->body, $response->url);
        }

        try {
            $feed = $this->reader->read($response->body, $response->url);
        } catch (UnreadableFeed) {
            return [];
        }

        return [new DiscoveredFeed($response->url, $feed->title, $feed->format)];
    }
}
