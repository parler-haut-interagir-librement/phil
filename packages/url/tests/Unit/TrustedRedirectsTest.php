<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Unit;

use Phil\Url\AddressReader;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedRedirects::class)]
#[CoversClass(Url::class)]
#[CoversClass(InvalidUrl::class)]
#[CoversClass(AddressReader::class)]
final class TrustedRedirectsTest extends TestCase
{
    private const string PAGE = 'https://example.com/members/login?next=x';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function followed(): iterable
    {
        yield 'a path on the site' => ['/account', 'https://example.com/account'];
        yield 'a relative path' => ['profile', 'https://example.com/members/profile'];
        yield 'a query alone' => ['?tab=2', 'https://example.com/members/login?tab=2'];
        yield 'double dots' => ['../events', 'https://example.com/events'];
        yield 'the site written whole' => ['https://EXAMPLE.com:443/a', 'https://example.com/a'];
        yield 'a trusted origin' => ['https://shop.example.com/cart', 'https://shop.example.com/cart'];
        yield 'a trusted origin with its port' => ['http://pay.example.org:8443/', 'http://pay.example.org:8443/'];
        yield 'a fragment' => ['#top', 'https://example.com/members/login?next=x#top'];
        // The scheme of the page, without slashes, introduces a relative path, as in a browser.
        yield 'a scheme without slashes' => ['https:evil.example', 'https://example.com/members/evil.example'];
    }

    #[DataProvider('followed')]
    public function testATargetOnTheSiteOrATrustedOriginIsFollowed(string $target, string $expected): void
    {
        self::assertSame($expected, $this->redirects()->target($target, Url::fromString(self::PAGE))?->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'another host' => ['https://evil.example/'];
        yield 'a protocol-relative address' => ['//evil.example/'];
        yield 'a backslash after the slash' => ['/\\evil.example/'];
        yield 'two backslashes' => ['\\\\evil.example'];
        yield 'a tab inside the slashes' => ["/\t/evil.example"];
        yield 'a new line inside the slashes' => ["/\n/evil.example"];
        yield 'another scheme' => ['javascript:alert(1)'];
        yield 'a data address' => ['data:text/html,<script>alert(1)</script>'];
        yield 'credentials before the site' => ['https://example.com@evil.example/'];
        yield 'the site as a subdomain' => ['https://example.com.evil.example/'];
        yield 'a trusted host on another scheme' => ['http://shop.example.com/cart'];
        yield 'a trusted host on another port' => ['https://shop.example.com:8443/cart'];
        yield 'a subdomain of a trusted host' => ['https://www.shop.example.com/'];
        yield 'the site on http' => ['http://example.com/account'];
        yield 'an address too long' => ['/'.str_repeat('a', 2048)];
        yield 'an IP address' => ['https://127.0.0.1/'];
        yield 'localhost' => ['http://localhost/'];
    }

    #[DataProvider('refused')]
    public function testARedirectOffTheListIsRefused(string $target): void
    {
        $page = Url::fromString(self::PAGE);
        $home = Url::fromString('https://example.com/');

        self::assertNull($this->redirects()->target($target, $page));
        self::assertSame($home, $this->redirects()->targetOr($target, $page, $home));
    }

    public function testTheFallbackServesAMissingTarget(): void
    {
        $page = Url::fromString(self::PAGE);
        $home = Url::fromString('https://example.com/');

        self::assertSame($home, $this->redirects()->targetOr(null, $page, $home));
        self::assertSame('https://example.com/account', $this->redirects()->targetOr('/account', $page, $home)->toString());
    }

    public function testWithoutTrustedOriginsOnlyTheSiteIsFollowed(): void
    {
        $redirects = new TrustedRedirects();
        $page = Url::fromString(self::PAGE);

        self::assertNull($redirects->target('https://shop.example.com/cart', $page));
        self::assertSame('https://example.com/a', $redirects->target('/a', $page)?->toString());
    }

    public function testLocalhostIsTrustedOnlyWhenAllowed(): void
    {
        $redirects = new TrustedRedirects(['http://app.localhost:8000'], allowLocalhost: true);
        $page = Url::fromString('http://localhost:8000/login', allowLocalhost: true);

        self::assertSame('http://app.localhost:8000/', $redirects->target('http://app.localhost:8000/', $page)?->toString());
        self::assertSame('http://localhost:8000/home', $redirects->target('/home', $page)?->toString());
        self::assertNull(new TrustedRedirects()->target('/home', $page));
    }

    public function testTrustedOriginsAnswerForCors(): void
    {
        self::assertTrue($this->redirects()->trusts(Url::fromString('https://Shop.Example.com/')));
        self::assertFalse($this->redirects()->trusts(Url::fromString('https://example.com/')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOrigins(): iterable
    {
        yield 'a path' => ['https://shop.example.com/cart'];
        yield 'a query' => ['https://shop.example.com/?a=1'];
        yield 'a fragment' => ['https://shop.example.com/#a'];
    }

    #[DataProvider('notOrigins')]
    public function testATrustedOriginIsAnOriginAlone(string $origin): void
    {
        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains('"https://shop.example.com/…" is not an origin: name the scheme and the host alone, with the port if any.');

        new TrustedRedirects([$origin]);
    }

    public function testATrustedOriginIsAnAddress(): void
    {
        $this->expectException(InvalidUrl::class);

        new TrustedRedirects(['shop.example.com']);
    }

    private function redirects(): TrustedRedirects
    {
        return new TrustedRedirects(['https://shop.example.com/', 'http://pay.example.org:8443']);
    }
}
