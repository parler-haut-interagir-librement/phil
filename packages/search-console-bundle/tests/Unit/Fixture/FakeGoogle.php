<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Fixture;

use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\StaticAccessToken;
use Phil\SearchConsole\SearchConsoleClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Google's API as the tests answer it: each request recorded, its body decoded, and answered by the next answer queued.
 */
final class FakeGoogle
{
    public const array RESOLVE = [
        'www.googleapis.com' => '93.184.215.20',
        'searchconsole.googleapis.com' => '93.184.215.21',
        'oauth2.googleapis.com' => '93.184.215.22',
    ];

    /** @var list<array{method: string, url: string, body: array<string, mixed>}> */
    public array $requests = [];

    /** @var list<MockResponse> */
    private array $answers = [];

    public function answer(MockResponse ...$answers): self
    {
        array_push($this->answers, ...$answers);

        return $this;
    }

    /**
     * A search analytics page: one row per entry of `$rows`, keys then clicks and impressions.
     *
     * @param list<array{list<string>, int, int}> $rows
     * @param array<string, string>               $metadata
     */
    public function page(array $rows, array $metadata = []): self
    {
        return $this->answer(self::json([
            'rows' => array_map(static fn (array $row): array => ['keys' => $row[0], 'clicks' => $row[1], 'impressions' => $row[2], 'ctr' => 0 === $row[2] ? 0 : $row[1] / $row[2], 'position' => 4.5], $rows),
            'responseAggregationType' => 'byProperty',
            'metadata' => (object) $metadata,
        ]));
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }

    public function http(): SafeHttpClient
    {
        return new SafeHttpClient(new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = \is_string($options['body'] ?? null) && '' !== $options['body'] ? json_decode($options['body'], true) : [];
            /** @var array<string, mixed> $body */
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => $body];

            return array_shift($this->answers) ?? self::json(['error' => ['message' => 'No answer queued.']], 500);
        }), SearchConsoleClient::limits(), self::RESOLVE);
    }

    public function client(): SearchConsoleClient
    {
        return new SearchConsoleClient($this->http(), new StaticAccessToken('ya29.token'));
    }
}
