<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use Phil\VerificationMarks\DomainName;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\WebAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Uri\WhatWg\Url;

#[CoversClass(WebAddress::class)]
#[CoversClass(DomainName::class)]
#[CoversClass(InvalidMark::class)]
final class AddressesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function addresses(): iterable
    {
        yield 'lowercased scheme and host' => ['HTTPS://Example.ORG/@Ana', 'https://example.org/@Ana'];
        yield 'trailing slash dropped' => ['https://example.org/@ana/', 'https://example.org/@ana'];
        yield 'root' => ['https://example.org', 'https://example.org'];
        yield 'fragment dropped' => ['https://example.org/@ana#top', 'https://example.org/@ana'];
        yield 'query kept with its slash' => ['https://example.org/a/?q=1', 'https://example.org/a/?q=1'];
        yield 'empty query kept' => ['https://example.org/a/?', 'https://example.org/a/?'];
        yield 'http' => ['http://example.org/a', 'http://example.org/a'];
        yield 'white space around' => [' https://example.org/a ', 'https://example.org/a'];
        yield 'international host' => ['https://café.example/', 'https://xn--caf-dma.example'];
        yield 'mailto' => ['mailto:ana@example.org', null];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'relative' => ['/@ana', null];
        yield 'not an address' => ['https://', null];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsComparedInItsNormalForm(string $address, ?string $expected): void
    {
        self::assertSame($expected, WebAddress::normalize($address));
    }

    public function testARelativeAddressIsResolvedAgainstTheBase(): void
    {
        $base = Url::parse('https://ana.example/blog/post');
        self::assertInstanceOf(Url::class, $base);

        self::assertSame('https://ana.example/@ana', WebAddress::normalize('/@ana/', $base));
        self::assertSame('https://ana.example/blog/about', WebAddress::normalize('about', $base));
    }

    public function testAnAddressIsBounded(): void
    {
        $prefix = 'https://example.org/';
        $longest = $prefix.str_repeat('a', WebAddress::MAX_LENGTH - \strlen($prefix));

        self::assertSame($longest, WebAddress::normalize($longest));
        self::assertNull(WebAddress::normalize($longest.'a'));
    }

    public function testOfRefusesWhatIsNotAnAddress(): void
    {
        self::assertSame('https://example.org/a', WebAddress::of('https://example.org/a/', 'The site address'));

        $this->expectExceptionObject(InvalidMark::because('The site address is an absolute http or https address of 2048 bytes at most.'));

        WebAddress::of('ftp://example.org/', 'The site address');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function domains(): iterable
    {
        yield 'plain' => ['example.org', 'example.org'];
        yield 'uppercase' => ['EXAMPLE.Org', 'example.org'];
        yield 'trailing dot' => ['example.org.', 'example.org'];
        yield 'white space around' => [' example.org ', 'example.org'];
        yield 'international' => ['Café.Example', 'xn--caf-dma.example'];
        yield 'subdomain' => ['blog.ana.example', 'blog.ana.example'];
        yield 'hyphen inside' => ['a-b.example', 'a-b.example'];
        yield 'one-letter labels' => ['a.b', 'a.b'];
        yield 'label of 63' => [str_repeat('a', 63).'.example', str_repeat('a', 63).'.example'];
    }

    #[DataProvider('domains')]
    public function testADomainIsReadInItsAsciiForm(string $domain, string $expected): void
    {
        self::assertSame($expected, DomainName::of($domain));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDomains(): iterable
    {
        yield 'empty' => [''];
        yield 'without a dot' => ['localhost'];
        yield 'IPv4' => ['192.0.2.1'];
        yield 'IPv4 in hexadecimal' => ['0x7f.1'];
        yield 'IPv6' => ['[::1]'];
        yield 'port' => ['example.org:443'];
        yield 'address' => ['https://example.org'];
        yield 'path' => ['example.org/about'];
        yield 'backslash' => ['example.org\\about'];
        yield 'query' => ['example.org?a'];
        yield 'fragment' => ['example.org#a'];
        yield 'user' => ['ana@example.org'];
        yield 'space inside' => ['exa mple.org'];
        yield 'percent' => ['ex%41mple.org'];
        yield 'empty label' => ['a..example'];
        yield 'leading hyphen' => ['-a.example'];
        yield 'trailing hyphen' => ['a-.example'];
        yield 'last label leading hyphen' => ['a.-example'];
        yield 'last label trailing hyphen' => ['a.example-'];
        yield 'label of 64' => [str_repeat('a', 64).'.example'];
        yield 'last label of 64' => ['a.'.str_repeat('a', 64)];
        yield 'underscore' => ['a_b.example'];
        yield 'too long' => [str_repeat(str_repeat('a', 62).'.', 4).'ab'];
        yield 'line break' => ["example.org\nevil.example"];
        yield 'line break before the final dot' => ["example.org\n."];
        yield 'forbidden code point' => ['exa<mple.org'];
        yield 'invalid UTF-8' => ["caf\xe9.example"];
    }

    #[DataProvider('invalidDomains')]
    public function testAnInvalidDomainIsRefused(string $domain): void
    {
        $this->expectExceptionObject(InvalidMark::because('A domain is a name of 253 characters at most with at least one dot, such as "example.org", without scheme, port or path.'));

        DomainName::of($domain);
    }

    public function testTheLongestDomainIsKept(): void
    {
        $domain = str_repeat(str_repeat('a', 62).'.', 4).'a';
        self::assertSame(253, \strlen($domain));

        self::assertSame($domain, DomainName::of($domain));
    }
}
