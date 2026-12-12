<?php

declare(strict_types=1);

namespace Phil\FeedImport\Source;

use Override;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\SafeHttp\Exception\RefusedAddress;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Exception\TooManyRedirects;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\ShownAddress;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A feed read by its address, through `phil/safe-http`: no private network, every redirect checked, time and bytes
 * bounded. The read is conditional when validators are given — `If-None-Match`, `If-Modified-Since` —, and a
 * `304 Not Modified` changes nothing. A `429` or a `503` with a `Retry-After` in seconds passes that delay on. A failure
 * names the feed by the origin of its address alone, `/…` standing for the rest, since a private feed keeps its token
 * there.
 */
final readonly class HttpFeedFetcher implements FeedFetcher
{
    public const string ACCEPT = 'application/atom+xml, application/rss+xml, application/rdf+xml;q=0.9, application/xml;q=0.8, text/xml;q=0.8, */*;q=0.1';

    public function __construct(
        private SafeHttpClient $client,
    ) {
    }

    /**
     * A fetcher on its own client: 10 seconds to connect and wait, 30 for the whole read, as many bytes as the reader
     * reads, and 3 redirects.
     *
     * @param array<string, string> $resolve fixed addresses for host names, as `SafeHttpClient` takes them
     */
    public static function create(?HttpClientInterface $client = null, ReaderLimits $limits = new ReaderLimits(), int $redirects = 3, array $resolve = []): self
    {
        return new self(new SafeHttpClient($client, new Limits(timeout: 10.0, maxDuration: 30.0, maxBytes: max(Limits::MIN_BYTES, $limits->bytes), maxRedirects: $redirects, userAgent: 'PhilFeedImport/0.1'), $resolve));
    }

    #[Override]
    public function fetch(FeedSource $source, ?FetchValidators $validators = null): Fetched
    {
        $validators ??= new FetchValidators();
        $shown = ShownAddress::of($source->url->toString());

        try {
            $response = $this->client->send('GET', $source->url, $validators->headers(), '', new ReadRule(self::ACCEPT));
        } catch (RefusedAddress|TooManyRedirects $refused) {
            throw SourceUnavailable::of(FailureKind::Refused, ShownAddress::in($refused->getMessage()), $refused);
        } catch (SafeHttpException $failed) {
            throw SourceUnavailable::of(FailureKind::Unreachable, ShownAddress::in($failed->getMessage()), $failed);
        }

        $answered = new FetchValidators($response->header('etag'), $response->header('last-modified'));

        if (304 === $response->status) {
            return Fetched::notModified($answered->isEmpty() ? $validators : $answered);
        }

        if (!$response->isSuccessful()) {
            $retryAfter = \in_array($response->status, [429, 503], true) ? $this->seconds($response->header('retry-after')) : null;

            throw SourceUnavailable::status($shown, $response->status, $retryAfter);
        }

        if (!$response->complete) {
            throw SourceUnavailable::of(FailureKind::TooLarge, \sprintf('"%s" answered with more bytes than allowed.', $shown));
        }

        return Fetched::body($response->body, $response->url, $answered);
    }

    private function seconds(?string $value): ?int
    {
        $value = trim((string) $value);

        return 1 === preg_match('/^\d{1,9}$/', $value) ? (int) $value : null;
    }
}
