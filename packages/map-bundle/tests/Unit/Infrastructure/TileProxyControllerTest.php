<?php

declare(strict_types=1);

namespace Phil\MapBundle\Tests\Unit\Infrastructure;

use Phil\MapBundle\Domain\Exception\TileUnavailable;
use Phil\MapBundle\Domain\ValueObject\TilePath;
use Phil\MapBundle\Domain\ValueObject\TileSource;
use Phil\MapBundle\Infrastructure\Http\TileProxyController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Retry\GenericRetryStrategy;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Symfony\Component\HttpClient\ScopingHttpClient;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(TileProxyController::class)]
#[CoversClass(TileUnavailable::class)]
#[CoversClass(TilePath::class)]
final class TileProxyControllerTest extends TestCase
{
    public function testATileIsFetchedUnderTheSitesNameAndKept(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'], $options['max_redirects'], $options['timeout']];

            return new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/PNG; charset=binary']]);
        });
        $controller = new TileProxyController($this->source(), $http, new ArrayAdapter(), 'example.org maps', 3600, 1000, 2.5);

        $response = $controller(2, 1, 3);
        $again = $controller(2, 1, 3);

        self::assertSame([200, 'PNG', 'image/png', 'nosniff'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('Content-Type'), $response->headers->get('X-Content-Type-Options')]);
        self::assertSame('max-age=3600, public', $response->headers->get('Cache-Control'));
        self::assertSame('PNG', $again->getContent());
        self::assertCount(1, $requests, 'the second request is answered from the cache');
        [$method, $url, $headers, $redirects, $timeout] = $requests[0];
        self::assertSame(['GET', 'https://t.example.org/2/1/3.png', 0, 2.5], [$method, $url, $redirects, $timeout]);
        self::assertIsArray($headers);
        self::assertContains('User-Agent: example.org maps', $headers);
        self::assertContains('Accept: image/png, image/jpeg, image/webp', $headers);
        self::assertCount(2, array_filter($headers, static fn (mixed $header): bool => \is_string($header) && !str_starts_with($header, 'Accept-Encoding')), 'nothing of the visitor is forwarded');
    }

    public function testATileOutsideTheGridIsNotFetched(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => self::fail('Nothing is fetched.'));
        $controller = new TileProxyController($this->source(), $http, new ArrayAdapter(), 'ua');

        self::assertSame(404, $controller(1, 2, 0)->getStatusCode());
        self::assertSame(404, $controller(19, 0, 0)->getStatusCode());
    }

    public function testAFailureIsAnsweredBadGatewayAndNotKept(): void
    {
        $answers = [
            new MockResponse('', ['http_code' => 404]),
            new MockResponse('<html>', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'text/html']]),
            new MockResponse('PNG', ['http_code' => 200]),
            new MockResponse(str_repeat('x', 1001), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/webp']]),
            new MockResponse('', ['error' => 'connection refused']),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://elsewhere.example/']]),
            new MockResponse('JPEG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/jpeg']]),
        ];
        $controller = new TileProxyController($this->source(), new MockHttpClient($answers), new ArrayAdapter(), 'ua', 60, 1000);

        for ($i = 0; $i < 6; ++$i) {
            $response = $controller(0, 0, 0);
            self::assertSame([502, '', 'no-store, private'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('Cache-Control')], 'answer '.$i);
        }

        self::assertSame('JPEG', $controller(0, 0, 0)->getContent());
    }

    public function testTheLimitIsCheckedWhileDownloading(): void
    {
        $chunks = static function (): iterable {
            yield str_repeat('x', 600);
            yield str_repeat('x', 600);
        };
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse($chunks(), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), new ArrayAdapter(), 'ua', 60, 1000);

        self::assertSame(502, $controller(0, 0, 0)->getStatusCode());
    }

    public function testATileOfExactlyTheLimitIsAccepted(): void
    {
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse(str_repeat('x', 1000), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), new ArrayAdapter(), 'ua', 60, 1000);

        self::assertSame(200, $controller(0, 0, 0)->getStatusCode());
    }

    public function testTheDefaults(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = $options['timeout'];

            return new MockResponse(str_repeat('x', 524_288), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']]);
        });
        $response = new TileProxyController($this->source(), $http, new ArrayAdapter(), 'ua')(0, 0, 0);

        self::assertSame([200, 'max-age=604800, public'], [$response->getStatusCode(), $response->headers->get('Cache-Control')]);
        self::assertSame([5.0], $requests);
    }

    public function testTheTileIsKeptUnderAKeyOfTheSourceAndTheTile(): void
    {
        $cache = new ArrayAdapter();
        new TileProxyController($this->source(), new MockHttpClient(new MockResponse('A', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), $cache, 'ua', 3600)(2, 1, 3);

        $item = $cache->getItem('phil_map_tile.'.hash('xxh128', 'https://t.example.org/{z}/{x}/{y}.png').'.2.1.3');
        self::assertTrue($item->isHit());
        $expiry = $item->getMetadata()[ItemInterface::METADATA_EXPIRY] ?? null;
        self::assertIsFloat($expiry);
        self::assertEqualsWithDelta(time() + 3600, $expiry, 5.0);
    }

    public function testASourceTheTemplateOfWhichFailsForAnotherTileIsBadGateway(): void
    {
        $source = TileSource::of('https://t.example.org:1{x}/{z}/{y}', '© X', 18);
        $http = new MockHttpClient(static fn (): MockResponse => self::fail('Nothing is fetched.'));

        self::assertSame(502, new TileProxyController($source, $http, new ArrayAdapter(), 'ua')(18, 100_000, 0)->getStatusCode());
    }

    public function testTheLimitStopsTheDownload(): void
    {
        $produced = 0;
        $chunks = static function () use (&$produced): iterable {
            for ($i = 0; $i < 4; ++$i) {
                ++$produced;

                yield str_repeat('x', 600);
            }
        };
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse($chunks(), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), new ArrayAdapter(), 'ua', 60, 1000);

        self::assertSame(502, $controller(0, 0, 0)->getStatusCode());
        self::assertLessThan(4, $produced, 'the rest is not downloaded');
    }

    public function testOnlyAnAnswerOfStatus200IsAnImage(): void
    {
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse('', ['http_code' => 204, 'response_headers' => ['Content-Type' => 'image/png']])), new ArrayAdapter(), 'ua');

        self::assertSame(502, $controller(0, 0, 0)->getStatusCode());
    }

    public function testTheTypeIsReadWithoutItsSpaces(): void
    {
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png ; charset=binary']])), new ArrayAdapter(), 'ua');

        self::assertSame('image/png', $controller(0, 0, 0)->headers->get('Content-Type'));
    }

    public function testTheLimitByDefaultIs524288Bytes(): void
    {
        $controller = new TileProxyController($this->source(), new MockHttpClient(new MockResponse(str_repeat('x', 524_289), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), new ArrayAdapter(), 'ua');

        self::assertSame(502, $controller(0, 0, 0)->getStatusCode());
    }

    public function testTheCacheIsKeyedByTheSourceToo(): void
    {
        $cache = new ArrayAdapter();
        new TileProxyController($this->source(), new MockHttpClient(new MockResponse('A', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), $cache, 'ua')(0, 0, 0);
        $other = TileSource::of('https://other.example.org/{z}/{x}/{y}.png', 'x');

        self::assertSame('B', new TileProxyController($other, new MockHttpClient(new MockResponse('B', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']])), $cache, 'ua')(0, 0, 0)->getContent());
    }

    public function testAPathIsAskedOfTheBaseAddressOfAScopedClient(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']]);
        }, null);
        $scoped = ScopingHttpClient::forBaseUri($http, 'https://a.tiles.example.net/osm/');
        $cache = new ArrayAdapter();
        $controller = new TileProxyController($this->source(), $scoped, $cache, 'ua', 3600, 1000, 5.0, TilePath::of('tiles/{z}/{x}/{y}.png'));

        $response = $controller(2, 1, 3);

        self::assertSame([200, 'PNG'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame(['https://a.tiles.example.net/osm/tiles/2/1/3.png'], $requests, 'the path, never the address of tiles.url');
        self::assertTrue($cache->getItem('phil_map_tile.'.hash('xxh128', 'tiles/{z}/{x}/{y}.png').'.2.1.3')->isHit(), 'kept under the path');
        self::assertSame(404, $controller(1, 2, 0)->getStatusCode(), "the grid is the source's");
        self::assertCount(1, $requests);
    }

    public function testAMirrorAnswersWhenTheBaseAddressFails(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return 1 === \count($requests)
                ? new MockResponse('', ['http_code' => 503])
                : new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']]);
        }, null);
        $mirrors = new RetryableHttpClient($http, new GenericRetryStrategy(delayMs: 0), 2)
            ->withOptions(['base_uri' => ['https://a.tiles.example.net', 'https://b.tiles.example.net']]);
        $controller = new TileProxyController($this->source(), $mirrors, new ArrayAdapter(), 'ua', 60, 1000, 5.0, TilePath::of('/{z}/{x}/{y}.png'));

        $response = $controller(0, 0, 0);

        self::assertSame([200, 'PNG'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame(['https://a.tiles.example.net/0/0/0.png', 'https://b.tiles.example.net/0/0/0.png'], $requests);
    }

    public function testAnAbsoluteAddressKeepsItsHostOnEveryRetry(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return new MockResponse('', ['http_code' => 503]);
        }, null);
        $mirrors = new RetryableHttpClient($http, new GenericRetryStrategy(delayMs: 0), 1)
            ->withOptions(['base_uri' => ['https://a.tiles.example.net', 'https://b.tiles.example.net']]);

        self::assertSame(502, new TileProxyController($this->source(), $mirrors, new ArrayAdapter(), 'ua')(0, 0, 0)->getStatusCode());
        self::assertSame(['https://t.example.org/0/0/0.png', 'https://t.example.org/0/0/0.png'], $requests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedBases(): iterable
    {
        yield 'an IPv4 address' => ['https://192.0.2.1/'];
        yield 'an IPv6 address' => ['https://[2001:db8::1]/'];
        yield 'localhost, not allowed' => ['http://localhost:8080/'];
        yield 'a single name' => ['http://tiles/'];
    }

    #[DataProvider('refusedBases')]
    public function testAnAddressPhilUrlRefusesGivesNoTileAndIsNotKept(string $base): void
    {
        $requests = 0;
        $http = new MockHttpClient(static function () use (&$requests): MockResponse {
            ++$requests;

            return new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']]);
        }, null);
        $controller = new TileProxyController($this->source(), ScopingHttpClient::forBaseUri($http, $base), new ArrayAdapter(), 'ua', 60, 1000, 5.0, TilePath::of('/{z}/{x}/{y}.png'));

        foreach ([1, 2] as $attempt) {
            $response = $controller(0, 0, 0);
            self::assertSame([502, '', 'no-store, private'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('Cache-Control')]);
            self::assertSame($attempt, $requests, 'asked again: a refusal is not kept');
        }
    }

    public function testLocalhostAnswersWhenTheSourceAllowsIt(): void
    {
        $http = new MockHttpClient(new MockResponse('PNG', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'image/png']]), null);
        $source = TileSource::of('http://localhost/{z}/{x}/{y}.png', '© X', 18, true);

        self::assertSame(200, new TileProxyController($source, ScopingHttpClient::forBaseUri($http, 'http://localhost:8080/'), new ArrayAdapter(), 'ua', 60, 1000, 5.0, TilePath::of('/{z}/{x}/{y}.png'))(0, 0, 0)->getStatusCode());
    }

    public function testAPathWithoutABaseAddressIsBadGateway(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => self::fail('Nothing is fetched.'), null);

        self::assertSame(502, new TileProxyController($this->source(), $http, new ArrayAdapter(), 'ua', 60, 1000, 5.0, TilePath::of('/{z}/{x}/{y}.png'))(0, 0, 0)->getStatusCode());
    }

    public function testAnAnswerThatNamesNoAddressGivesNoTile(): void
    {
        $response = self::createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getInfo')->willReturn(null);
        $response->method('getHeaders')->willReturn(['content-type' => ['image/png']]);
        $response->method('getContent')->willReturn('PNG');
        $http = self::createStub(HttpClientInterface::class);
        $http->method('request')->willReturn($response);

        self::assertSame(502, new TileProxyController($this->source(), $http, new ArrayAdapter(), 'ua')(0, 0, 0)->getStatusCode());
    }

    private function source(): TileSource
    {
        return TileSource::of('https://t.example.org/{z}/{x}/{y}.png', '© X', 18);
    }
}
