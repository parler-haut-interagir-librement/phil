<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker;
use Phil\ProfilesBundle\Tests\Unit\Fixture\KeepingHttpClient;
use Phil\ProfilesBundle\Tests\Unit\Fixture\RedirectingHttpClient;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(HttpLinkChecker::class)]
final class HttpLinkCheckerTest extends TestCase
{
    public function testAnHtmlPage(): void
    {
        $response = new MockResponse(['<a rel="me" ', 'href="x">'], ['response_headers' => ['Content-Type' => 'text/html; charset=utf-8']]);
        $client = new MockHttpClient($response);

        self::assertSame('<a rel="me" href="x">', new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/')));
        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame('https://blog.example/', $response->getRequestUrl());
        $options = $response->getRequestOptions();
        self::assertIsArray($options['headers']);
        self::assertSame(3, $options['max_redirects']);
        self::assertEqualsWithDelta(5.0, $options['timeout'], 0.001);
        self::assertEqualsWithDelta(10.0, $options['max_duration'], 0.001);
        self::assertContains('User-Agent: profiles-bundle link verification', $options['headers']);
        self::assertContains('Accept: text/html, application/xhtml+xml;q=0.9', $options['headers']);
    }

    public function testTheUserAgent(): void
    {
        $response = new MockResponse('', ['response_headers' => ['Content-Type' => 'text/html']]);
        new HttpLinkChecker(new MockHttpClient($response), 'my-site')->fetch(Url::fromString('https://blog.example/'));

        $headers = $response->getRequestOptions()['headers'];
        self::assertIsArray($headers);
        self::assertContains('User-Agent: my-site', $headers);
    }

    public function testAnXhtmlPage(): void
    {
        $client = new MockHttpClient(new MockResponse('<p/>', ['response_headers' => ['Content-Type' => 'APPLICATION/XHTML+XML']]));

        self::assertSame('<p/>', new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/')));
    }

    public function testAnotherTypeOrStatus(): void
    {
        $url = Url::fromString('https://blog.example/');

        self::assertNull(new HttpLinkChecker(new MockHttpClient(new MockResponse('{}', ['response_headers' => ['Content-Type' => 'application/json']])))->fetch($url));
        self::assertNull(new HttpLinkChecker(new MockHttpClient(new MockResponse('<p>', ['response_headers' => []])))->fetch($url));
        self::assertNull(new HttpLinkChecker(new MockHttpClient(new MockResponse('<p>', ['http_code' => 404, 'response_headers' => ['Content-Type' => 'text/html']])))->fetch($url));
        self::assertNull(new HttpLinkChecker(new MockHttpClient(new MockResponse('<p>', ['http_code' => 204, 'response_headers' => ['Content-Type' => 'text/html']])))->fetch($url));
    }

    public function testAnotherTypeIsNotRead(): void
    {
        $client = new KeepingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">Me</a>', ['response_headers' => ['Content-Type' => 'application/json']])));
        $page = Url::fromString('https://blog.example/');

        self::assertNull(new HttpLinkChecker($client)->fetch($page));
        self::assertTrue($client->wasCancelled());
        self::assertFalse(new HttpLinkChecker(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">Me</a>', ['response_headers' => ['Content-Type' => 'application/json']])))->linksBack($page, Url::fromString('https://site.example/ana')));
    }

    public function testAFailure(): void
    {
        $client = new MockHttpClient(static fn (): never => throw new TransportException('down'));

        self::assertNull(new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/')));
    }

    public function testAFailureWhileReading(): void
    {
        $client = new MockHttpClient(new MockResponse(['<p>', new TransportException('cut')], ['response_headers' => ['Content-Type' => 'text/html']]));

        self::assertNull(new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/')));
    }

    public function testALinkBack(): void
    {
        $page = Url::fromString('https://blog.example/');
        $target = Url::fromString('https://site.example/ana');
        $html = ['response_headers' => ['Content-Type' => 'text/html']];

        self::assertTrue(new HttpLinkChecker(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">Me</a>', $html)))->linksBack($page, $target));
        self::assertFalse(new HttpLinkChecker(new MockHttpClient(new MockResponse('<a href="https://site.example/ana">Me</a>', $html)))->linksBack($page, $target));
        self::assertFalse(new HttpLinkChecker(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">Me</a>', ['http_code' => 404] + $html)))->linksBack($page, $target));
    }

    public function testALargePageIsCut(): void
    {
        $chunk = str_repeat('a', 100_000);
        $client = new MockHttpClient(new MockResponse(array_fill(0, 10, $chunk), ['response_headers' => ['Content-Type' => 'text/html']]));

        self::assertSame(RelMe::MAX_BYTES, \strlen((string) new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/'))));
    }

    public function testALargePageIsCancelled(): void
    {
        $client = new KeepingHttpClient(new MockHttpClient(new MockResponse(array_fill(0, 10, str_repeat('a', 100_000)), ['response_headers' => ['Content-Type' => 'text/html']])));

        new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/'));

        self::assertTrue($client->wasCancelled());
    }

    public function testAPageOfTheBoundIsCutAtOnce(): void
    {
        $client = new KeepingHttpClient(new MockHttpClient(new MockResponse(str_repeat('a', RelMe::MAX_BYTES), ['response_headers' => ['Content-Type' => 'text/html']])));

        $html = new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/'));

        self::assertSame(str_repeat('a', RelMe::MAX_BYTES), $html);
        self::assertTrue($client->wasCancelled());
    }

    public function testAPageOfTheBoundExactly(): void
    {
        $client = new MockHttpClient(new MockResponse([str_repeat('a', RelMe::MAX_BYTES - 1), 'b'], ['response_headers' => ['Content-Type' => 'text/html']]));

        self::assertSame(RelMe::MAX_BYTES, \strlen((string) new HttpLinkChecker($client)->fetch(Url::fromString('https://blog.example/'))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherOrigins(): iterable
    {
        yield 'another host' => ['https://elsewhere.example/ana'];
        yield 'a host under it' => ['https://evil.blog.example/'];
        yield 'another port' => ['https://blog.example:8443/'];
        yield 'down to http' => ['http://blog.example/'];
        yield 'no address' => [''];
        yield 'a refused address' => ['https://127.0.0.1/'];
    }

    #[DataProvider('otherOrigins')]
    public function testAPageServedFromAnotherOriginProvesNothing(string $finalUrl): void
    {
        $back = '<a rel="me" href="https://site.example/ana">Me</a>';
        $client = new KeepingHttpClient(new RedirectingHttpClient(new MockHttpClient(new MockResponse($back, ['response_headers' => ['Content-Type' => 'text/html']])), $finalUrl));
        $checker = new HttpLinkChecker($client);

        self::assertFalse($checker->linksBack(Url::fromString('https://blog.example/'), Url::fromString('https://site.example/ana')));
        self::assertTrue($client->wasCancelled());
        self::assertNull(new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse($back, ['response_headers' => ['Content-Type' => 'text/html']])), $finalUrl))->fetch(Url::fromString('https://blog.example/')));
    }

    public function testAPageServedFromTheSameOrigin(): void
    {
        $html = ['response_headers' => ['Content-Type' => 'text/html']];
        $target = Url::fromString('https://site.example/ana');

        self::assertTrue(new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">', $html)), 'https://blog.example/about'))->linksBack(Url::fromString('https://blog.example/'), $target));
        self::assertTrue(new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">', $html)), 'https://blog.example/'))->linksBack(Url::fromString('http://blog.example/'), $target));
        self::assertTrue(new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="https://site.example/ana">', $html)), 'https://blog.example:8443/b'))->linksBack(Url::fromString('https://blog.example:8443/a'), $target));
    }

    public function testRelativeLinksAreResolvedAgainstTheAddressServed(): void
    {
        $html = ['response_headers' => ['Content-Type' => 'text/html']];
        $page = Url::fromString('https://site.example/people/ana');
        $checker = new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="ana">Me</a>', $html)), 'https://site.example/members/'));

        self::assertTrue($checker->linksBack($page, Url::fromString('https://site.example/members/ana')));
        self::assertFalse(new HttpLinkChecker(new RedirectingHttpClient(new MockHttpClient(new MockResponse('<a rel="me" href="ana">Me</a>', $html)), 'https://site.example/members/'))->linksBack($page, Url::fromString('https://site.example/people/ana')));
    }
}
