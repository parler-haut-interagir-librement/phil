<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Fixtures;

use Closure;
use DateTimeImmutable;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Mention;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The other sites of the tests: a SafeHttpClient on Symfony's MockHttpClient, its hosts pinned to public addresses of
 * the documentation range so that no test resolves a name, and mentions ready to verify.
 */
final class Web
{
    public const string SOURCE = 'https://source.example/notes/1';

    public const string TARGET = 'https://example.com/post';

    public const string ID = '0123456789abcdef0123456789abcdef';

    public const array RESOLVE = [
        'source.example' => '93.184.215.14',
        'www.source.example' => '93.184.215.14',
        'example.com' => '93.184.215.15',
        'endpoint.example' => '93.184.215.16',
        'friend.example' => '93.184.215.17',
        'other.example' => '93.184.215.18',
        'private.example' => '10.0.0.7',
    ];

    private function __construct()
    {
    }

    /**
     * @param list<MockResponse>|Closure(string, string, array<string, mixed>): MockResponse $responses
     */
    public static function client(array|Closure $responses, Limits $limits = new Limits()): SafeHttpClient
    {
        return new SafeHttpClient(new MockHttpClient($responses), $limits, self::RESOLVE);
    }

    public static function html(string $body, int $status = 200, array $headers = []): MockResponse
    {
        return new MockResponse($body, ['http_code' => $status, 'response_headers' => ['Content-Type' => 'text/html; charset=UTF-8', ...$headers]]);
    }

    /**
     * A page of 9 KiB whose tree would take more than 128 MiB: 250 formatting elements opened again in each paragraph.
     */
    public static function costlyPage(string $content = ''): string
    {
        return '<p>'.$content.implode('', array_map(static fn (int $number): string => '<b a='.$number.'>', range(1, 250))).str_repeat('<p>x', 1700);
    }

    public static function url(string $url): Url
    {
        return Url::fromString($url, allowLocalhost: true);
    }

    public static function at(string $time = '2026-12-05 10:00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    public static function mention(string $source = self::SOURCE, string $target = self::TARGET, string $id = self::ID, string $time = '2026-12-05 10:00:00'): Mention
    {
        return Mention::received($id, self::url($source), self::url($target), self::at($time));
    }
}
