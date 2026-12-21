<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Unit;

use Phil\Url\AddressReader;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Exception\UrlException;
use Phil\Url\HostDisplay;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Url::class)]
#[CoversClass(InvalidUrl::class)]
#[CoversClass(AddressReader::class)]
#[CoversClass(HostDisplay::class)]
final class UrlTest extends TestCase
{
    public function testAnAddressIsReadInParts(): void
    {
        $url = Url::fromString('https://www.example.com:8443/shop/tea?colour=green#top');

        self::assertSame(['https', 'www.example.com', 8443, '/shop/tea', 'colour=green', 'top'], [$url->scheme, $url->host, $url->port, $url->path, $url->query, $url->fragment]);
        self::assertSame('https://www.example.com:8443/shop/tea?colour=green#top', $url->toString());
        self::assertSame('https://www.example.com:8443/shop/tea?colour=green#top', (string) $url);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function normalised(): iterable
    {
        yield 'case' => ['HTTPS://Example.COM/Shop', 'https://example.com/Shop'];
        yield 'a scheme in mixed case' => ['hTtPs://example.com/', 'https://example.com/'];
        yield 'no path' => ['https://example.com', 'https://example.com/'];
        yield 'the https port' => ['https://example.com:443/a', 'https://example.com/a'];
        yield 'the http port' => ['http://example.com:80/a', 'http://example.com/a'];
        yield 'another port' => ['http://example.com:443/a', 'http://example.com:443/a'];
        yield 'an international host' => ['https://bücher.example/', 'https://xn--bcher-kva.example/'];
        yield 'a trailing dot' => ['https://example.com./', 'https://example.com/'];
        yield 'spaces around' => ['  https://example.com/a  ', 'https://example.com/a'];
        yield 'an empty query' => ['https://example.com/?', 'https://example.com/'];
        yield 'an empty fragment' => ['https://example.com/a#', 'https://example.com/a'];
        yield 'a label of digits inside the host' => ['https://www.1.example/', 'https://www.1.example/'];
        yield 'a dot segment' => ['https://example.com/a/./b', 'https://example.com/a/b'];
        yield 'a dot segment last' => ['https://example.com/a/.', 'https://example.com/a/'];
        yield 'a double dot segment' => ['https://example.com/a/../b', 'https://example.com/b'];
        yield 'a double dot segment last' => ['https://example.com/a/b/..', 'https://example.com/a/'];
        yield 'double dots above the root' => ['https://example.com/../../b', 'https://example.com/b'];
        yield 'an encoded dot segment' => ['https://example.com/a/%2e/b', 'https://example.com/a/b'];
        yield 'a double dot encoded in lowercase' => ['https://example.com/a/%2e%2e/b', 'https://example.com/b'];
        yield 'a double dot encoded in uppercase' => ['https://example.com/a/%2E%2E/b', 'https://example.com/b'];
        yield 'a double dot, its second dot encoded' => ['https://example.com/a/.%2e/b', 'https://example.com/b'];
        yield 'a double dot, its first dot encoded' => ['https://example.com/a/%2e./b', 'https://example.com/b'];
        yield 'backslashes' => ['https://example.com\\a\\b', 'https://example.com/a/b'];
        yield 'backslashes around double dots' => ['https://example.com/a\\..\\b', 'https://example.com/b'];
        yield 'a backslash, then double dots' => ['https://example.com/a/\\../b', 'https://example.com/a/b'];
        yield 'an encoded slash' => ['https://example.com/a%2Fb', 'https://example.com/a%2Fb'];
        yield 'an encoded slash after double dots' => ['https://example.com/docs/..%2Fadmin', 'https://example.com/docs/..%2Fadmin'];
        yield 'a tag in the path' => ['https://example.com/<script>', 'https://example.com/%3Cscript%3E'];
        yield 'quotes in the path' => ['https://example.com/"a"\'b\'', "https://example.com/%22a%22'b'"];
        yield 'braces and backticks in the path' => ['https://example.com/{a}`b`', 'https://example.com/%7Ba%7D%60b%60'];
        yield 'a tag and quotes in the query' => ['https://example.com/?q=<b>"\'', 'https://example.com/?q=%3Cb%3E%22%27'];
        yield 'a tag and quotes in the fragment' => ['https://example.com/#<b>"\'`', "https://example.com/#%3Cb%3E%22'%60"];
        yield 'letters in the path, query and fragment' => ['https://example.com/thé?thé=vert#thé', 'https://example.com/th%C3%A9?th%C3%A9=vert#th%C3%A9'];
        yield 'an escape kept as written' => ['https://example.com/%7e%41', 'https://example.com/%7e%41'];
        yield 'a dot segment in the query kept' => ['https://example.com/a?next=/b/../c', 'https://example.com/a?next=/b/../c'];
    }

    #[DataProvider('normalised')]
    public function testAnAddressIsNormalised(string $text, string $written): void
    {
        self::assertSame($written, Url::fromString($text)->toString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no scheme' => ['example.com', '"example.com" is not an http or https address.'];
        yield 'another scheme' => ['ftp://example.com/', '"ftp://example.com/" is not an http or https address.'];
        yield 'a scheme with a prefix' => ['xhttps://example.com/', '"xhttps://example.com/" is not an http or https address.'];
        yield 'a query and no host' => ['https://?q=1', '"https:///…" is not an http or https address.'];
        yield 'a scheme inside' => ['see https://example.com/', '"see https:/…" is not an http or https address.'];
        yield 'a space' => ['https://example.com/a b', '"https://example.com/…" is not an http or https address.'];
        yield 'no host' => ['https:///path', '"https:///…" is not an http or https address.'];
        yield 'a user' => ['https://ada@example.com/', 'A web address carries no user name nor password.'];
        yield 'a password' => ['https://:secret@example.com/', 'A web address carries no user name nor password.'];
        yield 'a bare name' => ['https://localhost/', '"localhost" is not a host name.'];
        yield 'a name under localhost' => ['http://app.localhost:8000/', '"app.localhost" is not a host name.'];
        yield 'localhost with a trailing dot' => ['http://localhost./', '"localhost." is not a host name.'];
        yield 'an IPv4 address' => ['http://192.168.0.1/', '"192.168.0.1" is not a host name.'];
        yield 'the loopback address' => ['http://127.0.0.1:8000/', '"127.0.0.1" is not a host name.'];
        yield 'a short IPv4 address' => ['http://127.1/', '"127.0.0.1" is not a host name.'];
        yield 'an IPv6 address' => ['http://[::1]/', '"[::1]" is not a host name.'];
        yield 'a top-level domain of digits' => ['https://shop.123/', '"https://shop.123/" is not an http or https address.'];
        yield 'port 0' => ['https://example.com:0/', '0 is not a port a web address can name.'];
        yield 'a port too high' => ['https://example.com:65536/', '"https://example.com:65536/" is not an http or https address.'];
        yield 'an underscore' => ['https://my_shop.example/', '"my_shop.example" is not a host name.'];
        yield 'a dash first' => ['https://-shop.example/', '"-shop.example" is not a host name.'];
        yield 'hyphens in third and fourth place' => ['https://ab--shop.example/', '"ab--shop.example" is not a host name.'];
        yield 'hyphens in third and fourth place, a later label' => ['https://shop.ab--c.example/', '"shop.ab--c.example" is not a host name.'];
        yield 'three hyphens from the second place' => ['https://a---b.example/', '"a---b.example" is not a host name.'];
        yield 'a long label' => ['https://'.str_repeat('a', 64).'.example/', \sprintf('"%s.example" is not a host name.', str_repeat('a', 64))];
        yield 'a long label in the middle' => ['https://www.'.str_repeat('b', 64).'.example/', \sprintf('"www.%s.example" is not a host name.', str_repeat('b', 64))];
        yield 'a dot for host' => ['https://.', '"." is not a host name.'];
        yield 'two dots for host' => ['https://..', '".." is not a host name.'];
        yield 'three dots for host' => ['https://...', '"..." is not a host name.'];
        yield 'a dot for host, then a path' => ['https://./path', '"." is not a host name.'];
        yield 'a dot for host, then a port' => ['https://.:8080/', '"." is not a host name.'];
        yield 'dots for host, then a query' => ['http://...?q=1', '"..." is not a host name.'];
        yield 'a dot for host, then a fragment' => ['https://.#top', '"." is not a host name.'];
        yield 'an empty label inside' => ['https://shop..example/', '"shop..example" is not a host name.'];
        yield 'an empty label first' => ['https://.example.com/', '".example.com" is not a host name.'];
        yield 'two trailing dots' => ['https://example.com../', '"example.com.." is not a host name.'];
        yield 'a user, the scheme in capitals' => ['HTTPS://ada@example.com/', 'A web address carries no user name nor password.'];
        yield 'an empty user' => ['https://@example.com/', 'A web address carries no user name nor password.'];
        yield 'a user before a backslash' => ['https://ada@example.com\\a', 'A web address carries no user name nor password.'];
        yield 'a backslash for host' => ['https://\\example.com/', '"https:///…" is not an http or https address.'];
        yield 'a short IPv4 address in hexadecimal' => ['http://0x7f.1/', '"127.0.0.1" is not a host name.'];
        yield 'an encoded slash in the host' => ['https://ex%2Fample.com/', '"https://ex%2Fample.com/" is not an http or https address.'];
        yield 'a null byte in the host' => ["https://ex\0ample.com/", 'is not an http or https address.'];
    }

    #[DataProvider('refused')]
    public function testOtherTextsAreRefused(string $text, string $message): void
    {
        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains($message);

        Url::fromString($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function localhosts(): iterable
    {
        yield 'localhost' => ['http://localhost:8000/a', 'http://localhost:8000/a'];
        yield 'localhost in capitals, a trailing dot' => ['HTTP://LocalHost./', 'http://localhost/'];
        yield 'a name under localhost' => ['https://app.localhost/', 'https://app.localhost/'];
        yield 'names under localhost' => ['https://shop.app.Localhost:8443/', 'https://shop.app.localhost:8443/'];
    }

    #[DataProvider('localhosts')]
    public function testLocalhostIsAcceptedWhenAllowed(string $text, string $written): void
    {
        self::assertSame($written, Url::fromString($text, allowLocalhost: true)->toString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notLocalhost(): iterable
    {
        yield 'the loopback address' => ['http://127.0.0.1/', '"127.0.0.1" is not a host name.'];
        yield 'the IPv6 loopback address' => ['http://[::1]/', '"[::1]" is not a host name.'];
        yield 'a name that starts like localhost' => ['http://localhostx/', '"localhostx" is not a host name.'];
        yield 'a name that ends like localhost' => ['http://mylocalhost/', '"mylocalhost" is not a host name.'];
        yield 'another bare name' => ['http://intranet/', '"intranet" is not a host name.'];
        yield 'an empty label under localhost' => ['http://.localhost/', '".localhost" is not a host name.'];
        yield 'an underscore under localhost' => ['http://my_app.localhost/', '"my_app.localhost" is not a host name.'];
        yield 'a user' => ['http://ada@localhost/', 'A web address carries no user name nor password.'];
    }

    #[DataProvider('notLocalhost')]
    public function testAllowingLocalhostAllowsNothingElse(string $text, string $message): void
    {
        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains($message);

        Url::fromString($text, allowLocalhost: true);
    }

    public function testAnAddressHas2048CharactersAtMost(): void
    {
        $prefix = 'https://example.com/';
        self::assertSame(2048, \strlen(Url::fromString($prefix.str_repeat('a', 2048 - \strlen($prefix)))->toString()));

        try {
            Url::fromString($prefix.str_repeat('a', 2049 - \strlen($prefix)));
            self::fail('A long address was accepted.');
        } catch (InvalidUrl $invalidUrl) {
            self::assertSame('A web address is 2048 characters at most; this one is 2049.', $invalidUrl->getMessage());
        }

        self::assertSame(\sprintf('"%s" is not an http or https address.', str_repeat('é', 100)), InvalidUrl::notAUrl(str_repeat('é', 150))->getMessage());
        self::assertSame(\sprintf('"%s" is not a host name.', str_repeat('é', 100)), InvalidUrl::host(str_repeat('é', 150))->getMessage());
        self::assertInstanceOf(UrlException::class, InvalidUrl::credentials());
    }

    /**
     * A message may reach a log: an address refused is shown by its origin alone, since its user information, its path,
     * its query and its fragment often hold a token or an e-mail address.
     */
    public function testAMessageShowsAnAddressWithoutItsSecrets(): void
    {
        self::assertSame('"ftp://example.com/…" is not an http or https address.', InvalidUrl::notAUrl('ftp://ada:s3cr3t@example.com/a?token=s3cr3t#x')->getMessage());
        self::assertSame('"//example.com/…" is not an http or https address.', InvalidUrl::notAUrl('//ada@example.com/')->getMessage());
        self::assertSame('"see https:/…" is not an http or https address.', InvalidUrl::notAUrl('see https://ada@example.com/#ada@example.com')->getMessage());
        self::assertSame('"https://example.com/…" is not an http or https address.', InvalidUrl::notAUrl("https://example.com/a\r\nb\x7F")->getMessage());
        self::assertSame('"/…" is not an http or https address.', InvalidUrl::notAUrl('/a/b@c')->getMessage());
        self::assertSame('https://example.com/… is not a Facebook address.', InvalidUrl::notOfType('https://example.com/p?u=ada@example.com', 'Facebook')->getMessage());
        self::assertSame('"//whisper/…" leaves the service at http://whisper:8080.', InvalidUrl::leavesService('//whisper/a?key=s3cr3t', 'http://whisper:8080')->getMessage());
        self::assertSame(\sprintf('"%s" leaves the service at http://w.', str_repeat('é', 100)), InvalidUrl::leavesService(str_repeat('é', 150), 'http://w')->getMessage());
        self::assertSame(\sprintf('%s is not a X address.', str_repeat('é', 100)), InvalidUrl::notOfType(str_repeat('é', 150), 'X')->getMessage());
    }

    public function testATextLongerThanTheLimitIsRefusedEvenWhenItsNormalisedFormIsShort(): void
    {
        $text = 'https://example.com/'.str_repeat('./', 1100);

        $this->expectException(InvalidUrl::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A web address is 2048 characters at most; this one is %d.', \strlen($text)));

        Url::fromString($text);
    }

    public function testAnAddressLongerOnceEncodedIsRefused(): void
    {
        $prefix = 'https://example.com/';
        $text = $prefix.str_repeat('<', 1000);
        self::assertLessThanOrEqual(2048, \strlen($text));

        try {
            Url::fromString($text);
            self::fail('An address longer once encoded was accepted.');
        } catch (InvalidUrl $invalidUrl) {
            self::assertSame(\sprintf('A web address is 2048 characters at most; this one is %d.', \strlen($prefix) + 3000), $invalidUrl->getMessage());
        }

        self::assertSame(2048, \strlen(Url::fromString($prefix.str_repeat('a', 2025).'<')->toString()));
    }

    public function testAPathAllowedByPrefixCannotClimbOutOfIt(): void
    {
        foreach (['https://example.com/docs/../admin', 'https://example.com/docs/%2e%2e/admin', 'https://example.com/docs\\..\\admin', 'https://example.com/docs/.%2E/admin'] as $text) {
            $url = Url::fromString($text);

            self::assertSame('/admin', $url->path, $text);
            self::assertSame(['admin'], $url->segments(), $text);
            self::assertFalse(str_starts_with($url->path, '/docs/'), $text);
            self::assertTrue($url->equals(Url::fromString('https://example.com/admin')), $text);
        }

        self::assertSame(['docs', '..%2Fadmin'], Url::fromString('https://example.com/docs/..%2Fadmin')->segments());
    }

    public function testAnInternationalHostComesBackTheSame(): void
    {
        $url = Url::fromString('https://Bücher.Example/thé');

        self::assertSame('xn--bcher-kva.example', $url->host);
        self::assertSame('https://xn--bcher-kva.example/th%C3%A9', $url->toString());
        self::assertTrue($url->equals(Url::fromString($url->toString())));
        self::assertSame(\extension_loaded('intl') ? 'bücher.example/thé' : 'xn--bcher-kva.example/thé', $url->display());
    }

    /**
     * A name of lowercase letters, digits and hyphens is its own ASCII form, unless a label holds hyphens in third and
     * fourth place; hyphens elsewhere are letters like the others.
     *
     * @return iterable<string, array{string}>
     */
    public static function hyphenatedHosts(): iterable
    {
        yield 'two hyphens from the second place' => ['a--b.example'];
        yield 'two hyphens from the fifth place' => ['abcd--e.example'];
        yield 'one hyphen in third place' => ['ab-c.example'];
        yield 'hyphens in fifth and sixth place, a later label' => ['shop.abab--c.example'];
        yield 'a label in ASCII form' => ['xn--bcher-kva.example'];
    }

    #[DataProvider('hyphenatedHosts')]
    public function testHyphensOutsideThirdAndFourthPlaceAreKept(string $host): void
    {
        self::assertSame($host, Url::fromString('https://'.$host.'/')->host);
    }

    public function testALongHostIsRefused(): void
    {
        $host = implode('.', array_fill(0, 4, str_repeat('a', 63))).'.ex';
        self::assertGreaterThan(253, \strlen($host));

        $this->expectException(InvalidUrl::class);

        Url::fromString('https://'.$host.'/');
    }

    public function testAHostOf253CharactersIsAccepted(): void
    {
        $host = implode('.', array_fill(0, 3, str_repeat('a', 63))).'.'.str_repeat('b', 61);
        self::assertSame(253, \strlen($host));

        self::assertSame($host, Url::fromString('https://'.$host.'/')->host);
    }

    public function testEqualAddressesAreEqual(): void
    {
        self::assertTrue(Url::fromString('HTTPS://Example.com:443')->equals(Url::fromString('https://example.com/')));
        self::assertFalse(Url::fromString('https://example.com/a')->equals(Url::fromString('https://example.com/b')));
    }

    public function testAHostIsOnADomainOrUnderIt(): void
    {
        $url = Url::fromString('https://m.facebook.com/shop');

        self::assertTrue($url->isOn('facebook.com'));
        self::assertTrue($url->isOn('example.com', 'FACEBOOK.COM'));
        self::assertTrue($url->isOn('m.facebook.com'));
        self::assertFalse($url->isOn('book.com'));
        self::assertFalse($url->isOn());
        self::assertFalse(Url::fromString('https://notfacebook.com/')->isOn('facebook.com'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displays(): iterable
    {
        // Without ext-intl, no spoof checker can vouch for an international host: it is displayed in ASCII.
        $intl = \extension_loaded('intl');

        yield 'a home page' => ['https://www.example.com/', 'example.com'];
        yield 'a page' => ['https://example.com/shop/', 'example.com/shop'];
        yield 'a query' => ['http://www.example.com/shop?tea=1#top', 'example.com/shop?tea=1'];
        yield 'a port' => ['https://example.com:8443/', 'example.com:8443'];
        yield 'www inside' => ['https://shop.www.example/', 'shop.www.example'];
        yield 'an international host' => ['https://www.bücher.example/bücher', $intl ? 'bücher.example/bücher' : 'xn--bcher-kva.example/bücher'];
        yield 'an international host in ASCII' => ['https://xn--bcher-kva.example/', $intl ? 'bücher.example' : 'xn--bcher-kva.example'];
        yield 'digits in a label' => ['https://1password.com/', '1password.com'];
        yield 'a host passing for another' => ['https://xn--pple-43d.com/', 'xn--pple-43d.com'];
        yield 'a host in one script' => ['https://xn--80adxhks.xn--p1ai/', $intl ? 'москва.рф' : 'xn--80adxhks.xn--p1ai'];
        yield 'letters in the path and query' => ['https://example.com/thé?q=café', 'example.com/thé?q=café'];
        yield 'letters whose bytes pass for controls' => ['https://example.com/voilà/5€', 'example.com/voilà/5€'];
        yield 'escapes of ASCII kept' => ['https://example.com/a%20b%3C?q=%2F', 'example.com/a%20b%3C?q=%2F'];
        yield 'an escape that is no UTF-8 kept' => ['https://example.com/%C3', 'example.com/%C3'];
        yield 'an invisible letter kept encoded' => ['https://example.com/a%E2%80%AEb', 'example.com/a%E2%80%AEb'];
        yield 'a non-breaking space kept encoded' => ['https://example.com/a%C2%A0b', 'example.com/a%C2%A0b'];
    }

    #[DataProvider('displays')]
    public function testAnAddressIsDisplayedAsPeopleReadIt(string $text, string $display): void
    {
        self::assertSame($display, Url::fromString($text)->display());
    }

    /**
     * Under `C.UTF-8`, PCRE builds its character classes from the locale: a byte 0xA0, the second of `à`, is then a
     * space for `\s`. An address reads the same whatever the locale.
     */
    #[DataProvider('displays')]
    public function testAnAddressReadsTheSameWhateverTheLocale(string $text, string $display): void
    {
        $written = Url::fromString($text)->toString();

        if (false === setlocale(\LC_CTYPE, 'C.UTF-8', 'en_US.UTF-8', 'fr_CA.UTF-8')) {
            self::markTestSkipped('No UTF-8 locale on this system.');
        }

        try {
            self::assertSame($written, Url::fromString($text)->toString());
            self::assertSame($display, Url::fromString($text)->display());
        } finally {
            // Back to `C`, the locale PCRE assumes: restoring `C.UTF-8` makes it build locale tables, where a byte such as
            // 0xA0 is a space, and the tests that run after read `à` as holding one.
            setlocale(\LC_CTYPE, 'C');
        }
    }

    public function testWhitespaceIsAsciiWhitespace(): void
    {
        foreach (["\t", "\n", "\x0B", "\f", "\r", ' '] as $space) {
            try {
                Url::fromString('https://example.com/a'.$space.'b');
                self::fail(\sprintf('The whitespace %s was read.', bin2hex($space)));
            } catch (InvalidUrl $invalidUrl) {
                self::assertStringContainsString('is not an http or https address.', $invalidUrl->getMessage());
            }
        }

        self::assertSame('https://example.com/a%C2%A0b%C2%85', Url::fromString("https://example.com/a\u{A0}b\u{85}")->toString());
    }

    public function testThePathIsCutInSegments(): void
    {
        self::assertSame(['@ada', 'posts'], Url::fromString('https://example.social//@ada/posts/')->segments());
        self::assertSame([], Url::fromString('https://example.social')->segments());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function references(): iterable
    {
        yield 'a file beside the page' => ['programme.pdf', 'https://revue.example/dossiers/hiver/programme.pdf'];
        yield 'a file in a folder' => ['images/affiche.jpg', 'https://revue.example/dossiers/hiver/images/affiche.jpg'];
        yield 'a parent folder' => ['../ete/', 'https://revue.example/dossiers/ete/'];
        yield 'a path of the site' => ['/apropos', 'https://revue.example/apropos'];
        yield 'another host, same scheme' => ['//cdn.example/a.js', 'https://cdn.example/a.js'];
        yield 'an absolute address' => ['http://autre.example/x', 'http://autre.example/x'];
        yield 'a query' => ['?page=2', 'https://revue.example/dossiers/hiver/?page=2'];
        yield 'an anchor' => ['#notes', 'https://revue.example/dossiers/hiver/#notes'];
        yield 'nothing' => ['', 'https://revue.example/dossiers/hiver/'];
        yield 'a space escaped' => ['mon fichier.pdf', 'https://revue.example/dossiers/hiver/mon%20fichier.pdf'];
    }

    #[DataProvider('references')]
    public function testAReferenceIsResolvedAsABrowserResolvesALink(string $reference, string $resolved): void
    {
        self::assertSame($resolved, Url::fromString('https://revue.example/dossiers/hiver/')->resolve($reference)->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedReferences(): iterable
    {
        yield 'another scheme' => ['mailto:redaction@revue.example'];
        yield 'a script' => ['javascript:alert(1)'];
        yield 'credentials' => ['//user:secret@revue.example/'];
        yield 'an IP address' => ['//192.168.0.1/'];
        yield 'localhost' => ['//localhost/'];
        yield 'no host' => ['https://'];
    }

    #[DataProvider('refusedReferences')]
    public function testAReferenceThatIsNoWebAddressIsRefused(string $reference): void
    {
        $this->expectException(InvalidUrl::class);

        Url::fromString('https://revue.example/')->resolve($reference);
    }

    public function testAReferenceLongerThanTheLimitIsRefusedBeforeItIsResolved(): void
    {
        self::assertSame(2048, \strlen(Url::fromString('https://revue.example/')->resolve(str_repeat('a', 2026))->toString()));

        try {
            Url::fromString('https://revue.example/')->resolve(str_repeat('a', 2048));
            self::fail('A resolved address longer than the limit is refused.');
        } catch (InvalidUrl $invalidUrl) {
            self::assertStringContainsString('2070', $invalidUrl->getMessage());
        }

        try {
            Url::fromString('https://revue.example/')->resolve(str_repeat('a', 2049));
            self::fail('A reference longer than the limit is refused.');
        } catch (InvalidUrl $invalidUrl) {
            self::assertStringContainsString('is not an http or https address', $invalidUrl->getMessage());
        }
    }

    public function testLocalhostIsResolvedWhenAllowed(): void
    {
        self::assertSame('http://app.localhost/a/b', Url::fromString('http://app.localhost/a/', allowLocalhost: true)->resolve('b', allowLocalhost: true)->toString());

        $this->expectException(InvalidUrl::class);

        Url::fromString('http://app.localhost/a/', allowLocalhost: true)->resolve('b');
    }
}
