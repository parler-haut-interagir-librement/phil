<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use Generator;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Contract\AccessTokenProviderInterface;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Exception\RequestFailed;
use Phil\SearchConsole\Exception\SearchConsoleException;
use Phil\SearchConsole\Exception\Unreachable;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * Reads Google Search Console for any property the account can read: the properties, the search analytics — clicks,
 * impressions, click rate and position by query, page, country, device, appearance, day or hour —, the sitemaps, and
 * what the index knows of one address. It only reads: it submits no sitemap and adds no property, and asks for the
 * read-only scope.
 *
 * Each request goes through phil/safe-http to Google's API, with the access token the provider gives, and its JSON
 * answer is read field by field. The client keeps nothing between requests; the application keeps the rows, since
 * Google keeps sixteen months of them.
 */
final readonly class SearchConsoleClient
{
    public const string API = 'https://www.googleapis.com/webmasters/v3';

    public const string INSPECTION = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';

    /** The rows `rows()` reads at most, unless told otherwise: about what Google gives a day for a type of search. */
    public const int DEFAULT_MAX_ROWS = 50_000;

    public function __construct(
        private SafeHttpClient $client,
        private AccessTokenProviderInterface $tokens,
    ) {
    }

    /**
     * The limits of a request to Search Console: a page of 25,000 rows weighs a few megabytes, and Google may take
     * several seconds to count them.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 30.0, maxDuration: 60.0, maxBytes: 16 * 1024 * 1024, maxRedirects: 0, userAgent: 'PhilSearchConsole/0.1');
    }

    /**
     * The properties of the account, those whose address phil/url cannot read left out.
     *
     * @return list<Site>
     *
     * @throws SearchConsoleException
     */
    public function sites(): array
    {
        $answer = $this->request('GET', self::API.'/sites', 'sites.list');

        return array_values(array_filter(array_map(Site::read(...), $answer->objects('siteEntry'))));
    }

    /**
     * One page of a search analytics report.
     *
     * @throws SearchConsoleException
     */
    public function searchAnalytics(Property $property, SearchAnalyticsQuery $query): SearchAnalyticsReport
    {
        $answer = $this->request('POST', self::API.'/sites/'.rawurlencode($property->siteUrl).'/searchAnalytics/query', 'searchAnalytics.query', $query->toArray());

        return SearchAnalyticsReport::read($answer, $query);
    }

    /**
     * Every row of a report, page after page from the query's first row, until a page is not full or `$maxRows` rows
     * are read. Each page is a request, counted by Google's quota.
     *
     * @return Generator<int, Row>
     *
     * @throws InvalidQuery           when `$maxRows` is below 1
     * @throws SearchConsoleException
     */
    public function rows(Property $property, SearchAnalyticsQuery $query, int $maxRows = self::DEFAULT_MAX_ROWS): Generator
    {
        if ($maxRows < 1) {
            throw new InvalidQuery(\sprintf('A read holds 1 row or more, %d asked.', $maxRows));
        }

        $read = 0;

        do {
            $report = $this->searchAnalytics($property, $query);

            foreach ($report->rows as $row) {
                yield $row;

                if (++$read >= $maxRows) {
                    return;
                }
            }

            $query = $query->startingAt($query->startRow + $query->rowLimit);
        } while ($report->hasMore());
    }

    /**
     * The sitemaps submitted for a property, or those an index lists when `$index` names one.
     *
     * @return list<Sitemap>
     *
     * @throws SearchConsoleException
     */
    public function sitemaps(Property $property, ?string $index = null): array
    {
        $address = self::API.'/sites/'.rawurlencode($property->siteUrl).'/sitemaps';

        if (null !== $index) {
            $address .= '?sitemapIndex='.rawurlencode($this->covered($property, $index)->toString());
        }

        return array_map(Sitemap::read(...), $this->request('GET', $address, 'sitemaps.list')->objects('sitemap'));
    }

    /**
     * What the index knows of one address of the property.
     *
     * @param string|null $languageCode the language of the messages, a BCP 47 tag such as `fr-CA`
     *
     * @throws InvalidQuery           when the address is not one of the property's, or the language is no tag
     * @throws SearchConsoleException
     */
    public function inspect(Property $property, string $address, ?string $languageCode = null): UrlInspection
    {
        $url = $this->covered($property, $address)->toString();

        if (null !== $languageCode && 1 !== preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/D', $languageCode)) {
            throw new InvalidQuery('A language is a BCP 47 tag, such as "fr-CA".');
        }

        $body = ['inspectionUrl' => $url, 'siteUrl' => $property->siteUrl] + (null === $languageCode ? [] : ['languageCode' => $languageCode]);

        return UrlInspection::read($this->request('POST', self::INSPECTION, 'urlInspection.index.inspect', $body), $url);
    }

    private function covered(Property $property, string $address): Url
    {
        try {
            $url = Url::fromString($address);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidQuery(\sprintf('The address is not one phil/url reads: %s', $invalidUrl->getMessage()), 0, $invalidUrl);
        }

        if (!$property->covers($url)) {
            throw new InvalidQuery(\sprintf('The address is not one of the property %s.', $property->siteUrl));
        }

        return $url;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, string $address, string $endpoint, ?array $body = null): Answer
    {
        $headers = ['Authorization' => 'Bearer '.$this->tokens->accessToken()];

        if (null !== $body) {
            $headers['Content-Type'] = 'application/json';
        }

        try {
            $response = $this->client->send($method, $address, $headers, null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), new ReadRule('application/json'));
        } catch (SafeHttpException $safeHttpException) {
            throw Unreachable::because($endpoint, $safeHttpException);
        }

        if (!$response->isSuccessful()) {
            throw $this->failure($endpoint, $response->status, $response->body, $response->header('retry-after'));
        }

        if (!$response->complete) {
            throw UnreadableAnswer::at($endpoint, 'it is longer than the limits');
        }

        return Answer::decode($endpoint, $response->body);
    }

    private function failure(string $endpoint, int $status, string $body, ?string $retryAfter): RequestFailed
    {
        try {
            $error = Answer::decode($endpoint, $body)->object('error');
            $googleStatus = $error->optionalString('status');
            $message = $error->optionalString('message');
            $reasons = $error->objects('errors');
            $reason = [] === $reasons ? null : $reasons[0]->optionalString('reason');
        } catch (UnreadableAnswer) {
            $googleStatus = null;
            $message = null;
            $reason = null;
        }

        return RequestFailed::answered($endpoint, $status, $googleStatus, $reason, $message, null !== $retryAfter && ctype_digit($retryAfter) && \strlen($retryAfter) <= 6 ? (int) $retryAfter : null);
    }
}
