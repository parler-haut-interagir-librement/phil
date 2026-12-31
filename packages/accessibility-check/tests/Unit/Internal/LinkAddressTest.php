<?php

declare(strict_types=1);

namespace Phil\AccessibilityCheck\Tests\Unit\Internal;

use Phil\AccessibilityCheck\Internal\LinkAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkAddress::class)]
final class LinkAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'nothing' => ['', ''];
        yield 'a page' => ['/news/autumn-2026', '/news/autumn-2026'];
        yield 'a page of a site' => ['https://a.test:8443/news/2026/', 'https://a.test:8443/news/2026/'];
        yield 'a host alone' => ['https://a.test', 'https://a.test'];
        yield 'without a scheme' => ['//a.test/logo.png', '//a.test/logo.png'];
        yield 'relative' => ['../notes/v2/h1.mp4', '../notes/v2/h1.mp4'];
        yield 'letters of any language' => ['/caf%C3%A9/été', '/caf%C3%A9/été'];
        yield 'separators around words' => ['/_drafts_/-a-', '/_drafts_/-a-'];
        yield 'four digits in all' => ['/top-10-of-26', '/top-10-of-26'];
        yield 'a section' => ['/help#opening-hours', '/help#opening-hours'];
        yield 'the page itself' => ['#', '#'];
        yield 'an empty query' => ['/help?', '/help?'];

        yield 'a query' => ['/help?id=ana', '/help?…'];
        yield 'a query and a section' => ['/help?id=ana#top', '/help?…#top'];
        yield 'a question mark in a query' => ['/help?a?b', '/help?…'];
        yield 'an identifier' => ['https://a.test/leave/UID1234', 'https://a.test/leave/…'];
        yield 'an identifier before a page' => ['/u/UID1234/leave.html', '/u/…/leave.html'];
        yield 'an identifier in a fragment' => ['/leave#UID1234', '/leave#…'];
        yield 'a second fragment sign' => ['/leave#top#UID', '/leave#…'];
        yield 'an identifier alone' => ['UID1234', '…'];
        yield 'a number' => ['/users/42', '/users/…'];
        yield 'a number of four digits' => ['/users/1899', '/users/…'];
        yield 'a number that starts as a year' => ['/users/20261', '/users/…'];
        yield 'a number that ends as a year' => ['/users/12026', '/users/…'];
        yield 'five digits in all' => ['/ana-514-55', '/…'];
        yield 'a unique identifier' => ['/f47ac10b-58cc-4372-a567-0e02b2c3d479', '/…'];
        yield 'a token of letters' => ['/leave/kQzvBt', '/leave/…'];
        yield 'a word of 24 letters' => ['/'.str_repeat('a', 24), '/'.str_repeat('a', 24)];
        yield 'a word of 25 letters' => ['/'.str_repeat('a', 25), '/…'];
        yield 'an address of a person' => ['/leave/ana@a.test', '/leave/…'];
        yield 'an encoded address of a person' => ['/leave/ana%40a.test', '/leave/…'];
        yield 'an encoded slash' => ['/leave/a%2Fb', '/leave/…'];
        yield 'an encoded line feed' => ['/leave/a%0A', '/leave/…'];
        yield 'a space' => ['/leave/ana%2042', '/leave/…'];
        yield 'bytes that are not text' => ["/leave/\xFF", '/leave/…'];
        yield 'a backslash' => ['https:\\\\a.test\\UID1234', 'https:…'];
        yield 'a backslash after the host' => ['https://a.test\\UID1234', 'https://a.test…'];

        yield 'user information' => ['https://ana:secret@a.test/news', 'https://a.test/news'];
        yield 'two at signs' => ['https://ana@home:secret@a.test', 'https://a.test'];
        yield 'an at sign in a path' => ['https://a.test/@ana', 'https://a.test/…'];
        yield 'a mailbox' => ['mailto:ana@a.test', 'mailto:…'];
        yield 'a scheme in capitals' => ['MAILTO:ana@a.test', 'MAILTO:…'];
        yield 'a telephone' => ['tel:+15145550100', 'tel:…'];
        yield 'a web address in capitals' => ['HTTPS://A.test/UID1234', 'HTTPS://A.test/…'];
        yield 'a colon in a path' => ['/notes:ana', '/…'];
        yield 'a scheme alone' => ['mailto:', '…'];
        yield 'spaces and control characters' => [" ht\ntps://a.test/UID1234\t", 'https://a.test/…'];
        yield 'an address on several lines' => ["https://a.test/a b/\u{2028}", 'https://a.test/…/…'];
    }

    #[DataProvider('addresses')]
    public function testWhatMayBeProperToAPersonIsLeftOut(string $address, string $shown): void
    {
        self::assertSame($shown, LinkAddress::shown($address));
    }

    public function testEachAddressOfATextIsShownSo(): void
    {
        self::assertSame(
            '<mailto:…>, <https://a.test/leave/…>, UID1234 and/or 2x: url("/…"), …; //a.test/…',
            LinkAddress::in('<mailto:leave+ana@a.test>, <https://a.test/leave/UID1234>, UID1234 and/or 2x: url("/UID1234"), ana@a.test; //a.test/a,UID1234'),
        );
        self::assertSame("one\ntwo", LinkAddress::in("one\ntwo"));
    }
}
