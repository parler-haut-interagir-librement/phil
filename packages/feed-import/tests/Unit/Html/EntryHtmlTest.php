<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Html;

use Phil\FeedImport\Feed\Links;
use Phil\FeedImport\Html\EntryHtml;
use Phil\FeedImport\Html\ImagePolicy;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\Level;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntryHtml::class)]
#[CoversClass(Links::class)]
final class EntryHtmlTest extends TestCase
{
    private const string BASE = 'https://library.example.org/news/feed.xml';

    private function html(ImagePolicy $images = ImagePolicy::Link, Level $level = Level::Forum): EntryHtml
    {
        return new EntryHtml(SanitizerPurifier::defaultPolicies(), $level, $images);
    }

    public function testLinksAreMadeAbsoluteAndWhatRunsIsRemoved(): void
    {
        self::assertSame(
            '<p>Every <em>Tuesday</em>, <a href="https://library.example.org/news/rooms/blue">blue</a> <a href="https://elsewhere.example.net/">out</a> <a>js</a></p>',
            $this->html()->clean('<p>Every <em>Tuesday</em>, <a href="rooms/blue" onclick="x()">blue</a> <a href="https://elsewhere.example.net/">out</a> <a href="javascript:alert(1)">js</a></p><script>alert(1)</script><iframe src="x"></iframe>', self::BASE),
        );
    }

    public function testImagesBecomeLinksByDefault(): void
    {
        self::assertSame(
            '<a href="https://library.example.org/img/club.jpg">The club</a><a href="https://library.example.org/big.jpg">Small</a><a href="https://library.example.org/noalt.png">https://library.example.org/noalt.png</a>no src',
            new EntryHtml(SanitizerPurifier::defaultPolicies())->clean('<img src="/img/club.jpg" alt=" The club " srcset="a.jpg 2x"><a href="/big.jpg"><img src="/small.jpg" alt="Small"></a><img src="/noalt.png"><img alt="no src">', self::BASE),
        );
    }

    public function testImagesMayBeKept(): void
    {
        self::assertSame(
            '<img src="https://library.example.org/img/club.jpg" alt="The club" /><img alt="x" />',
            $this->html(ImagePolicy::Keep)->clean('<img src="/img/club.jpg" alt="The club" srcset="/a.jpg 2x"><img src="javascript:x" alt="x">', self::BASE),
        );
    }

    public function testImagesMayBeDropped(): void
    {
        self::assertSame('The club<a href="https://library.example.org/big.jpg">x</a>', $this->html(ImagePolicy::Drop)->clean('<img src="/img/club.jpg" alt="The club"><a href="/big.jpg">x<img src="/small.jpg"></a>', self::BASE));
    }

    public function testAnAddressThatCannotBeResolvedIsRemoved(): void
    {
        self::assertSame('<p><a>a</a></p>', $this->html()->clean('<p><a href="relative">a</a></p>', null));
    }

    public function testTheLevelIsThePurifiers(): void
    {
        self::assertSame('<b>x</b> y', $this->html(level: Level::Basic)->clean('<p><b>x</b> <a href="/y">y</a></p>', self::BASE));
    }

    public function testNothingLeftIsNull(): void
    {
        self::assertNull($this->html()->clean('<script>x</script>', self::BASE));
        self::assertNull($this->html()->clean(" \n ", self::BASE));
        self::assertNull($this->html()->clean(null, self::BASE));
    }

    public function testThePurifierHasTheLastWord(): void
    {
        $purifier = new class implements HtmlPurifier {
            public ?string $given = null;

            public function purify(string $html, Level $level): string
            {
                $this->given = $html.'|'.$level->value;

                return ' purified ';
            }
        };

        self::assertSame('purified', new EntryHtml($purifier, Level::All)->clean('<p>x</p>', self::BASE));
        self::assertSame('<p>x</p>|all', $purifier->given);
    }

    public function testSrcsetIsRemovedBeforeThePurifier(): void
    {
        $purifier = new class implements HtmlPurifier {
            public function purify(string $html, Level $level): string
            {
                return $html;
            }
        };

        self::assertSame(
            '<img src="https://library.example.org/a.jpg"><source>',
            new EntryHtml($purifier, Level::All, ImagePolicy::Keep)->clean('<img src="/a.jpg" srcset="/b.jpg 2x"><source srcset="/c.jpg">', self::BASE),
        );
    }
}
