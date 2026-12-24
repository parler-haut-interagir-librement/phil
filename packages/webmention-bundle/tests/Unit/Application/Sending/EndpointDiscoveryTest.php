<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application\Sending;

use Phil\WebmentionBundle\Application\Sending\DiscoveredBy;
use Phil\WebmentionBundle\Application\Sending\Endpoint;
use Phil\WebmentionBundle\Application\Sending\EndpointDiscovery;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EndpointDiscovery::class)]
#[CoversClass(Endpoint::class)]
final class EndpointDiscoveryTest extends TestCase
{
    private function discover(MockResponse ...$responses): ?Endpoint
    {
        return new EndpointDiscovery(Web::client(array_values($responses)))->discover(Web::url(Web::TARGET));
    }

    public function testTheLinkHeaderComesFirst(): void
    {
        $requests = [];
        $client = Web::client(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'] ?? []];

            return Web::html('<link rel="webmention" href="/from-html">', headers: ['Link' => ['<https://other.example/>; rel="me"', '</a>; rel="other", </from-header>; rel="webmention"']]);
        });

        $endpoint = new EndpointDiscovery($client)->discover(Web::url(Web::TARGET));

        self::assertSame('https://example.com/from-header', $endpoint?->url->toString());
        self::assertSame(DiscoveredBy::LinkHeader, $endpoint->discoveredBy);
        self::assertSame([['GET', Web::TARGET]], array_map(static fn (array $request): array => [$request[0], $request[1]], $requests));
        self::assertSame(['Accept: '.EndpointDiscovery::ACCEPT], array_values(array_filter((array) $requests[0][2], static fn (mixed $header): bool => \is_string($header) && str_starts_with($header, 'Accept:'))));
    }

    public function testTheFirstElementOfThePageInDocumentOrder(): void
    {
        $endpoint = $this->discover(Web::html('<body><a rel="nofollow webmention" href="https://endpoint.example/a?x=1">x</a><link rel="webmention" href="/link"><a rel="me" href="/me">me</a>'));

        self::assertSame('https://endpoint.example/a?x=1', $endpoint?->url->toString());
        self::assertSame(DiscoveredBy::AnchorElement, $endpoint->discoveredBy);

        $endpoint = $this->discover(Web::html("<head><link rel=\"stylesheet\" href=\"/s.css\"><link rel=\"Pingback\n WebMention\" href=\"wm\"></head><a rel=\"webmention\" href=\"/a\">"));

        self::assertSame('https://example.com/wm', $endpoint?->url->toString());
        self::assertSame(DiscoveredBy::LinkElement, $endpoint->discoveredBy);
    }

    public function testAnEmptyEndpointIsThePageThatAnswered(): void
    {
        $endpoint = $this->discover(new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://example.com/moved']]), Web::html('<link rel="webmention" href="">'));

        self::assertSame('https://example.com/moved', $endpoint?->url->toString());
    }

    public function testAHeaderOfARedirectedPageIsResolvedAgainstIt(): void
    {
        $endpoint = $this->discover(new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://other.example/a/b']]), Web::html('', headers: ['Link' => '<c>; rel="webmention"']));

        self::assertSame('https://other.example/a/c', $endpoint?->url->toString());
    }

    #[TestWith(['<link rel="webmention" href="http://localhost/wm">'])]
    #[TestWith(['<link rel="webmention" href="https://10.0.0.1/wm">'])]
    #[TestWith(['<link rel="webmentions" href="/wm"><a rel="webmention">x</a>'])]
    #[TestWith(['<p>none</p>'])]
    #[TestWith([''])]
    public function testNoPublicEndpoint(string $html): void
    {
        self::assertNull($this->discover(Web::html($html)));
    }

    public function testAPrivateHeaderEndpointIsNotReplacedByThePage(): void
    {
        self::assertNull($this->discover(Web::html('<link rel="webmention" href="/wm">', headers: ['Link' => '<http://localhost/>; rel="webmention"'])));
    }

    public function testOnlyAnHtmlBodyIsRead(): void
    {
        self::assertNull($this->discover(new MockResponse('<link rel="webmention" href="/wm">', ['response_headers' => ['Content-Type' => 'text/plain']])));
        self::assertSame('https://example.com/wm', $this->discover(new MockResponse('<link rel="webmention" href="/wm">', ['response_headers' => ['Content-Type' => 'application/xhtml+xml']]))?->url->toString());
        self::assertSame('https://example.com/wm', $this->discover(new MockResponse('', ['response_headers' => ['Content-Type' => 'image/png', 'Link' => '</wm>; rel=webmention']]))?->url->toString());
    }

    public function testAPageWhoseTreeWouldCostTooMuchNamesItsEndpointByItsHeaderOnly(): void
    {
        $page = Web::costlyPage('<a rel="webmention" href="/wm">mentions</a>');

        self::assertNull($this->discover(Web::html($page)));
        self::assertSame('https://example.com/wm', $this->discover(Web::html($page, headers: ['Link' => '</wm>; rel=webmention']))?->url->toString());
    }

    #[TestWith([404])]
    #[TestWith([500])]
    public function testAnErrorHasNoEndpoint(int $status): void
    {
        self::assertNull($this->discover(Web::html('<link rel="webmention" href="/wm">', $status, ['Link' => '</wm>; rel=webmention'])));
    }

    public function testAnUnreachableTargetHasNoEndpoint(): void
    {
        self::assertNull(new EndpointDiscovery(Web::client([]))->discover(Web::url('https://private.example/')));
    }
}
