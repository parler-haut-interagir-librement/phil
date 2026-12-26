<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Functional\App;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sites of http://localhost that reach one another without a socket: a request to a port goes to the kernel of that port.
 */
final class Network
{
    /** @var array<int, SiteKernel> */
    private static array $sites = [];

    /** @var list<string> the requests between the sites, with their answers */
    private static array $exchanges = [];

    public static function open(SiteKernel ...$sites): void
    {
        self::$sites = [];
        self::$exchanges = [];

        foreach ($sites as $site) {
            self::$sites[$site->port()] = $site;
        }
    }

    /**
     * @return list<string>
     */
    public static function exchanges(): array
    {
        return self::$exchanges;
    }

    public static function client(): HttpClientInterface
    {
        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? '';
            $request = Request::create($url, $method, content: \is_string($body) ? $body : '');

            foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $header) {
                if (\is_string($header) && 2 === \count($parts = explode(': ', $header, 2))) {
                    $request->headers->set($parts[0], $parts[1]);
                }
            }

            $response = self::$sites[(int) $request->getPort()]->handle($request);
            self::$exchanges[] = \sprintf('%s :%s%s %d', $method, $request->getPort(), $request->getPathInfo(), $response->getStatusCode());

            return new MockResponse((string) $response->getContent(), ['http_code' => $response->getStatusCode(), 'response_headers' => ['Content-Type' => (string) $response->headers->get('Content-Type')]]);
        });
    }
}
