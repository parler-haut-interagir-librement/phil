<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit\Infrastructure;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\LocaleOrigins;
use Phil\UrlBundle\Infrastructure\Twig\LinkExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkExtension::class)]
#[CoversClass(Link::class)]
final class LinkExtensionTest extends TestCase
{
    public function testALinkIsAWholeTag(): void
    {
        $extension = new LinkExtension();

        self::assertSame('<a href="https://example.com/">example.com</a>', $extension->tag(new Link('url', 'example.com', 'https://example.com/', 'example.com')));
        self::assertSame(
            '<a href="https://example.com/?a=1&amp;b=&quot;2&quot;" target="_blank" rel="ugc noopener noreferrer" title="It&apos;s &lt;here&gt;" aria-label="The &quot;guide&quot;" download>&lt;script&gt;alert(1)&lt;/script&gt;</a>',
            $extension->tag(new Link('url', 'x', 'https://example.com/?a=1&b="2"', '<script>alert(1)</script>', true, "It's <here>", 'The "guide"', true, null, ['ugc'])),
        );
        self::assertSame('', $extension->tag(null));
    }

    public function testALinkToAnInternationalKindCarriesItForTheColourOfItsBrand(): void
    {
        $extension = new LinkExtension();

        self::assertSame(
            '<a href="https://www.youtube.com/@phil" target="_blank" rel="noopener noreferrer" data-url-type="youtube">YouTube</a>',
            $extension->tag(new Link('url', 'youtube.com/@phil', 'https://www.youtube.com/@phil', 'YouTube', true)),
        );
        self::assertSame('<a href="https://mastodon.social/@phil" data-url-type="mastodon">@phil</a>', $extension->tag(new Link('url', 'x', 'https://mastodon.social/@phil', '@phil')));
        self::assertSame('<a href="https://x.com/phil" data-url-type="x">X</a>', $extension->tag(new Link('url', 'x', 'https://x.com/phil', 'X')));
    }

    public function testAWebsiteOrAnotherSchemeCarriesNoKind(): void
    {
        $extension = new LinkExtension(allowLocalhost: true);

        self::assertSame('<a href="https://example.com/@phil/shop">Shop</a>', $extension->tag(new Link('url', 'x', 'https://example.com/@phil/shop', 'Shop')));
        self::assertSame('<a href="mailto:phil@youtube.com">Write</a>', $extension->tag(new Link('email', 'phil@youtube.com', 'mailto:phil@youtube.com', 'Write')));
        self::assertSame('<a href="#facebook">Up</a>', $extension->tag(new Link('anchor', 'facebook', '#facebook', 'Up')));
        self::assertSame('<a href="http://localhost/facebook">Local</a>', $extension->tag(new Link('url', 'x', 'http://localhost/facebook', 'Local')));
    }

    public function testTheCanonicalIsOnTheDomainOfItsLanguage(): void
    {
        $extension = new LinkExtension(new LocaleOrigins(['fr' => 'https://exemple.ca', 'en' => 'https://example.ca']));

        self::assertSame('https://example.ca/sheets/42', $extension->canonical('https://exemple.ca/sheets/42', 'en'));
        self::assertSame('', $extension->canonical('/a', 'de'));
        self::assertSame('', new LinkExtension()->canonical('/a', 'fr'));
    }

    public function testTheSiteTagsItsOwnLinks(): void
    {
        $extension = new LinkExtension();

        self::assertSame('https://example.com/?utm_source=newsletter&utm_medium=email&utm_campaign=fall&utm_term=t&utm_content=c', $extension->campaign('https://example.com', 'newsletter', 'email', 'fall', 't', 'c'));
        self::assertSame('https://example.com/a?utm_source=s&utm_medium=m&utm_campaign=n', $extension->campaign(Url::fromString('https://example.com/a'), 's', 'm', 'n'));
        self::assertSame('not an address', $extension->campaign('not an address', 's', 'm', 'n'));
        self::assertSame('http://localhost/?utm_source=s&utm_medium=m&utm_campaign=n', new LinkExtension(allowLocalhost: true)->campaign('http://localhost', 's', 'm', 'n'));
        self::assertSame('http://localhost', $extension->campaign('http://localhost', 's', 'm', 'n'));

        $long = Url::fromString('https://example.com/?q='.str_repeat('a', 2000));
        self::assertSame($long->toString(), $extension->campaign($long, 's', 'm', 'n'));
    }

    public function testACampaignWithoutItsValuesIsAnError(): void
    {
        $this->expectException(InvalidUrl::class);

        new LinkExtension()->campaign('not an address', '', 'm', 'n');
    }
}
