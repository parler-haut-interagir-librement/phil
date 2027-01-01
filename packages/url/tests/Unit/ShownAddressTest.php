<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Unit;

use Phil\Url\ShownAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShownAddress::class)]
final class ShownAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'an origin' => ['https://example.com', 'https://example.com'];
        yield 'the root' => ['https://example.com/', 'https://example.com/'];
        yield 'a port' => ['https://example.com:8443/', 'https://example.com:8443/'];
        yield 'an IPv6 host' => ['http://[2001:db8::1]:8080/x', 'http://[2001:db8::1]:8080/…'];
        yield 'a path' => ['https://example.com/feed.ics', 'https://example.com/…'];
        yield 'a private Google feed' => ['https://calendar.google.com/calendar/ical/ada%40example.com/private-0123456789abcdef/basic.ics', 'https://calendar.google.com/…'];
        yield 'a query' => ['https://example.com?token=t0k3n', 'https://example.com/…'];
        yield 'a query after the root' => ['https://example.com/?token=t0k3n', 'https://example.com/…'];
        yield 'a fragment' => ['https://example.com#access_token=t0k3n', 'https://example.com/…'];
        yield 'user information' => ['https://user:pa55@example.com', 'https://example.com/…'];
        yield 'user information and the root' => ['https://user:pa55@example.com/', 'https://example.com/…'];
        yield 'an at sign in the password' => ['https://ada:p@ss@example.com/', 'https://example.com/…'];
        yield 'an at sign in the path' => ['https://example.com/@ada/posts', 'https://example.com/…'];
        yield 'a backslash for a slash' => ['https://example.com\\feed\\t0k3n', 'https://example.com/…'];
        yield 'a scheme in capitals' => ['HTTPS://Example.com/x', 'HTTPS://Example.com/…'];
        yield 'another scheme' => ['webcal://example.com/feed.ics', 'webcal://example.com/…'];
        yield 'no scheme' => ['//example.com/feed', '//example.com/…'];
        yield 'no host' => ['https:///feed', 'https:///…'];
        yield 'a scheme without a host' => ['mailto:ada@example.com', 'mailto:…'];
        yield 'a scheme alone' => ['mailto:', 'mailto:'];
        yield 'a scheme in capitals without a host' => ['MAILTO:ada@example.com', 'MAILTO:…'];
        yield 'a long scheme without a host' => [str_repeat('a', 97).':x', str_repeat('a', 97).':…'];
        yield 'a colon in a path of a site' => ['/a/b:c', '/…'];
        yield 'a host and a path' => ['example.com/feed?token=t0k3n', 'example.com/…'];
        yield 'an e-mail address' => ['ada@example.com', 'example.com/…'];
        yield 'a path of a site' => ['/account/reset/t0k3n', '/…'];
        yield 'a slash' => ['/', '/'];
        yield 'a query alone' => ['?token=t0k3n', '/…'];
        yield 'a word' => ['x', 'x'];
        yield 'nothing' => ['', ''];
        yield 'a line break in the host' => ["https://exa\r\nmple.com\x7F", 'https://example.com'];
        yield 'a line break in the path' => ["https://example.com/a\nb", 'https://example.com/…'];
        yield 'a long host' => ['https://'.str_repeat('é', 120).'.example/x', 'https://'.str_repeat('é', 92)];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsShownByItsOrigin(string $address, string $shown): void
    {
        self::assertSame($shown, ShownAddress::of($address));
    }

    public function testAShownAddressIsOneHundredCharactersAtMost(): void
    {
        self::assertSame(100, ShownAddress::MAX_LENGTH);
        self::assertSame('https://'.str_repeat('a', 86).'.com/…', ShownAddress::of('https://'.str_repeat('a', 86).'.com/x'));
        self::assertSame('https://'.str_repeat('a', 87).'.com/', ShownAddress::of('https://'.str_repeat('a', 87).'.com/x'));
    }

    public function testTheAddressesOfATextAreShownByTheirOrigin(): void
    {
        self::assertSame(
            'Timeout was reached for "https://example.com/…". Then https://cdn.example/… failed, as did <webcal://feeds.example/…> and \'ftp://files.example\'',
            ShownAddress::in("Timeout was reached for \"https://u:p@example.com/feed?key=k3y\".\nThen https://cdn.example/x#sig=s1g failed, as did <webcal://feeds.example/ada@example.com/basic.ics> and 'ftp://files.example'"),
        );
        self::assertSame("It's 'https://example.com/…', then 'https://b.example/…'.", ShownAddress::in("It's 'https://example.com/a', then 'https://b.example/b'."));
        self::assertSame('Host example.com is down', ShownAddress::in('Host example.com is down'));
        self::assertSame('a b c', ShownAddress::in("a\r\nb\x7Fc"));
        self::assertSame('xhttps://example.com/…', ShownAddress::in('xhttps://example.com/feed'));
    }

    /**
     * An apostrophe is a character of a path and of a query, which the WHATWG parser leaves as it is.
     */
    public function testAnApostropheInAnAddressHidesWhatFollowsIt(): void
    {
        self::assertSame('Could not reach https://example.com/… now', ShownAddress::in("Could not reach https://example.com/l'agenda/t0k3n?key=k3y now"));
        self::assertSame('Timeout for "https://example.com/…".', ShownAddress::in("Timeout for \"https://example.com/l'agenda?key=k3y\"."));
        self::assertSame("Timeout for 'https://example.com/…'.", ShownAddress::in("Timeout for 'https://example.com/l'agenda?key=k3y'."));
        self::assertSame("('https://example.com/…')", ShownAddress::in("('https://example.com/l'agenda')"));
        self::assertSame("'https://example.com/…'", ShownAddress::in("'https://example.com/?a='b'"));
    }
}
