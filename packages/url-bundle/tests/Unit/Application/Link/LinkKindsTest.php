<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit\Application\Link;

use InvalidArgumentException;
use Phil\Url\TrackingParameters;
use Phil\UrlBundle\Application\Link\EmailLink;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\Link\LinkKind;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Phil\UrlBundle\Application\Link\PhoneLink;
use Phil\UrlBundle\Application\Link\WebLink;
use Phil\UrlBundle\Tests\Unit\Fixtures\PageLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkKinds::class)]
#[CoversClass(Link::class)]
#[CoversClass(WebLink::class)]
#[CoversClass(EmailLink::class)]
#[CoversClass(PhoneLink::class)]
final class LinkKindsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, ?string, ?string}>
     */
    public static function links(): iterable
    {
        yield 'a web address' => ['url', 'https://www.example.com/shop/', 'https://www.example.com/shop/', 'example.com/shop'];
        yield 'a web address without its scheme' => ['url', 'example.com/a?utm_source=x', 'https://example.com/a?utm_source=x', 'example.com/a?utm_source=x'];
        yield 'a scheme later in the address' => ['url', 'example.com/a?next=mailto:b', 'https://example.com/a?next=mailto:b', 'example.com/a?next=mailto:b'];
        yield 'an e-mail address with an @ quoted' => ['email', '"a@b"@example.com', 'mailto:%22a%40b%22@example.com', '"a@b"@example.com'];
        yield 'a web address in uppercase' => ['url', 'HTTP://Example.com', 'http://example.com/', 'example.com'];
        yield 'another scheme' => ['url', 'javascript:alert(1)', null, null];
        yield 'a scheme without slashes' => ['url', 'mailto:ada@example.com', null, null];
        yield 'no address' => ['url', 'not an address', null, null];
        yield 'localhost' => ['url', 'http://localhost/', null, null];
        yield 'an e-mail address' => ['email', 'ada@Example.COM', 'mailto:ada@example.com', 'ada@Example.COM'];
        yield 'an e-mail address with a question mark' => ['email', 'a?subject=x#y@example.com', 'mailto:a%3Fsubject%3Dx%23y@example.com', 'a?subject=x#y@example.com'];
        yield 'no e-mail address' => ['email', 'ada@', null, null];
        yield 'a phone number' => ['phone', '+1 (514) 555-0123', 'tel:+15145550123', '+1 (514) 555-0123'];
        yield 'a phone number with dots' => ['phone', '514.555.0123', 'tel:5145550123', '514.555.0123'];
        yield 'an emergency number' => ['phone', '911', 'tel:911', '911'];
        yield 'two digits' => ['phone', '12', null, null];
        yield 'fifteen digits' => ['phone', '+123456789012345', 'tel:+123456789012345', '+123456789012345'];
        yield 'sixteen digits' => ['phone', '1234567890123456', null, null];
        yield 'a plus inside' => ['phone', '514+555', null, null];
        yield 'letters' => ['phone', '1-800-FLOWERS', null, null];
        yield 'a new line after' => ['sms', "5145550123\n", 'sms:5145550123', '5145550123'];
        yield 'a text message' => ['sms', '+1 514 555 0123', 'sms:+15145550123', '+1 514 555 0123'];
        yield 'a page of the application' => ['page', '42', '/pages/42', 'Page 42'];
        yield 'no page' => ['page', 'x', null, null];
        yield 'no kind' => ['ftp', 'ftp://example.com/', null, null];
        yield 'nothing' => ['url', '  ', null, null];
    }

    #[DataProvider('links')]
    public function testEachKindMakesItsAddress(string $kind, string $value, ?string $href, ?string $text): void
    {
        $link = $this->kinds()->link($kind, $value);

        self::assertSame($href, $link?->href);
        self::assertSame($text, $link?->text);
    }

    public function testTheAttributesAreKept(): void
    {
        $link = $this->kinds()->link('url', ' https://example.com/guide.pdf#old ', ' Guide ', true, ' The guide ', ' Download the guide ', true, '#chapitre-2', ['nofollow', 'nofollow', 'ugc']);

        self::assertInstanceOf(Link::class, $link);
        self::assertSame(
            ['url', 'https://example.com/guide.pdf#old', 'https://example.com/guide.pdf#chapitre-2', 'Guide', true, 'The guide', 'Download the guide', true, 'chapitre-2', ['nofollow', 'ugc']],
            [$link->kind, $link->value, $link->href, $link->text, $link->newWindow, $link->title, $link->ariaLabel, $link->download, $link->anchor, $link->rel],
        );
        self::assertSame('nofollow ugc noopener noreferrer', $link->relation());
        self::assertSame('noopener noreferrer', new Link('url', 'x', 'https://x.example/', 'x', true, rel: ['noopener'])->relation());
        self::assertSame([false, false], [new Link('url', 'x', 'https://x.example/', 'x')->newWindow, new Link('url', 'x', 'https://x.example/', 'x')->download]);
    }

    public function testBlankAttributesAreNone(): void
    {
        $link = $this->kinds()->link('page', '7', ' ', false, '', ' ', false, ' ');
        $defaults = $this->kinds()->link('page', '7');
        self::assertSame([false, false], [$defaults?->newWindow, $defaults?->download]);

        self::assertSame(['Page 7', null, null, null, '/pages/7', null], [$link?->text, $link?->title, $link?->ariaLabel, $link?->anchor, $link?->href, $link?->relation()]);
        self::assertSame('noopener noreferrer', $this->kinds()->link('page', '7', newWindow: true)?->relation());
        self::assertSame('/pages/7#%C3%A9t%C3%A9', $this->kinds()->link('page', '7', anchor: 'été')?->href);
    }

    /**
     * @return iterable<string, array{?string, list<string>}>
     */
    public static function refusedAttributes(): iterable
    {
        yield 'an anchor with a space' => ['a b', []];
        yield 'an anchor with a quote' => ['a"b', []];
        yield 'an anchor too long' => [str_repeat('a', 101), []];
        yield 'an anchor with a new line inside' => ["a\nb", []];
        yield 'a hash alone' => ['#', []];
        yield 'an unknown relation' => [null, ['nofollow', 'opener']];
    }

    /**
     * @param list<string> $rel
     */
    #[DataProvider('refusedAttributes')]
    public function testAnAttributeOutOfItsRulesRefusesTheLink(?string $anchor, array $rel): void
    {
        self::assertNull($this->kinds()->link('page', '7', anchor: $anchor, rel: $rel));
    }

    public function testTheKindsAreOfferedInTheirOrder(): void
    {
        self::assertSame(['url', 'email', 'phone', 'sms', 'page'], array_keys($this->kinds()->offered()));
        self::assertSame(['email', 'page'], array_keys($this->kinds()->offered(['page', 'email', 'ftp'])));
        self::assertSame(['phil_url.link.url', 'phil_url.link.email', 'phil_url.link.phone', 'phil_url.link.sms'], array_map(static fn (LinkKind $kind): string => $kind->label(), array_values($this->kinds()->offered(['url', 'email', 'phone', 'sms']))));
    }

    public function testTrackingIsTakenOutWhenAsked(): void
    {
        $kinds = new LinkKinds([new WebLink(tracking: new TrackingParameters())]);

        self::assertSame('https://example.com/a', $kinds->link('url', 'example.com/a?utm_source=x')?->href);
        self::assertSame('http://localhost/', new LinkKinds([new WebLink(allowLocalhost: true)])->link('url', 'http://localhost')?->href);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'uppercase' => ['Page'];
        yield 'empty' => [''];
        yield 'a space' => ['a page'];
        yield 'a new line after' => ["page\n"];
        yield 'too long' => [str_repeat('a', 41)];
        yield 'twice' => ['url'];
    }

    #[DataProvider('badNames')]
    public function testAKindHasAName(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is no name for a kind of link: one per kind, of lowercase letters, digits, "-" and "_".', $name));

        new LinkKinds([new WebLink(), new PageLink($name)]);
    }

    public function testAWebAddressThatIsNoneIsShownAsWritten(): void
    {
        self::assertSame('not an address', new WebLink()->text('not an address'));
    }

    public function testAPhoneNumberEndsWithItsDigits(): void
    {
        self::assertNull(new PhoneLink()->href("911\n"));
    }

    public function testANameOfFortyCharactersIsAName(): void
    {
        self::assertArrayHasKey(str_repeat('a', 40), new LinkKinds([new PageLink(str_repeat('a', 40))])->offered());
    }

    private function kinds(): LinkKinds
    {
        return new LinkKinds([new WebLink(), new EmailLink(), new PhoneLink(), new PhoneLink(sms: true), new PageLink()]);
    }
}
