<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Functional\App;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The other sites the test application reads, answered by the MockHttpClient of the bundle's client: the pages a test
 * puts here by address, 404 for any other, and every request kept in order.
 */
final class OtherSites
{
    /** @var array<string, MockResponse> */
    public static array $pages = [];

    /** @var list<array{string, string, string}> method, address and body */
    public static array $requests = [];

    /**
     * @param array<string, mixed> $options
     */
    public static function respond(string $method, string $url, array $options): MockResponse
    {
        $body = $options['body'] ?? '';
        self::$requests[] = [$method, $url, \is_string($body) ? $body : ''];

        return self::$pages[$method.' '.$url] ?? new MockResponse('', ['http_code' => 404]);
    }

    public static function reset(): void
    {
        self::$pages = [];
        self::$requests = [];
    }
}
