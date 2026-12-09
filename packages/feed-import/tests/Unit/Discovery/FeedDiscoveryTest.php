<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Discovery;

use Phil\FeedImport\Discovery\DiscoveredFeed;
use Phil\FeedImport\Discovery\FeedDiscovery;
use Phil\FeedImport\Feed\FeedFormat;
use Phil\FeedImport\Feed\Links;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedDiscovery::class)]
#[CoversClass(DiscoveredFeed::class)]
#[CoversClass(Links::class)]
final class FeedDiscoveryTest extends TestCase
{
    public function testItListsTheFeedsAPageAnnounces(): void
    {
        $html = <<<'HTML'
            <!DOCTYPE html><html><head>
            <link rel="stylesheet" type="text/css" href="/s.css">
            <link rel="alternate" type="application/rss+xml" title="  News
              and notes " href="/news.xml">
            <link rel="Alternate  Feed" type=" Application/Atom+XML " href="https://example.org/atom.xml">
            <link rel="alternate" type="application/rdf+xml" title="" href="/rdf">
            <link rel="alternate" type="application/json" href="/feed.json">
            <link rel="alternate" type="text/html" hreflang="fr" href="/fr/">
            <link rel="feed" type="application/rss+xml" href="/not-alternate.xml">
            <link rel="alternate" type="application/rss+xml" href="/news.xml">
            <link rel="alternate" type="application/rss+xml" href="javascript:alert(1)">
            <link rel="alternate" href="/no-type.xml">
            </head><body><link rel="alternate" type="application/rss+xml" href="/body.xml"></body></html>
            HTML;

        $feeds = FeedDiscovery::in($html, Url::fromString('https://example.org/blog/'));

        self::assertEquals([
            new DiscoveredFeed(Url::fromString('https://example.org/news.xml'), 'News and notes', FeedFormat::Rss2),
            new DiscoveredFeed(Url::fromString('https://example.org/atom.xml'), null, FeedFormat::Atom),
            new DiscoveredFeed(Url::fromString('https://example.org/rdf'), null, FeedFormat::Rss1),
            new DiscoveredFeed(Url::fromString('https://example.org/body.xml'), null, FeedFormat::Rss2),
        ], $feeds);
    }

    public function testTheBaseOfThePageResolvesTheAddresses(): void
    {
        $page = Url::fromString('https://example.org/blog/post');

        self::assertSame('https://cdn.example.net/feeds/news.xml', FeedDiscovery::in('<base href="https://cdn.example.net/feeds/"><link rel="alternate" type="application/rss+xml" href="news.xml">', $page)[0]->url->toString());
        self::assertSame('https://example.org/blog/news.xml', FeedDiscovery::in('<link rel="alternate" type="application/rss+xml" href="news.xml">', $page)[0]->url->toString());
        self::assertSame('https://example.org/other/news.xml', FeedDiscovery::in('<base href="/other/"><link rel="alternate" type="application/rss+xml" href="news.xml">', $page)[0]->url->toString());
    }

    public function testTheFeedsAndTheirTitlesAreBounded(): void
    {
        $html = '';

        for ($i = 0; $i < FeedDiscovery::MAX_FEEDS + 3; ++$i) {
            $html .= '<link rel="alternate" type="application/rss+xml" title="'.str_repeat('t', FeedDiscovery::TITLE_CHARS + 1).'" href="/'.$i.'.xml">';
        }

        $feeds = FeedDiscovery::in($html, Url::fromString('https://example.org/'));

        self::assertCount(FeedDiscovery::MAX_FEEDS, $feeds);
        self::assertSame(str_repeat('t', FeedDiscovery::TITLE_CHARS), $feeds[0]->title);
        self::assertSame('https://example.org/19.xml', $feeds[19]->url->toString());
    }

    public function testATitleIsCutInCharacters(): void
    {
        $feeds = FeedDiscovery::in('<link rel="alternate" type="application/atom+xml" title="'.str_repeat('é', FeedDiscovery::TITLE_CHARS + 1).'" href="/atom">', Url::fromString('https://example.org/'));

        self::assertSame(str_repeat('é', FeedDiscovery::TITLE_CHARS), $feeds[0]->title);
    }

    public function testAPageWithoutFeedsHasNone(): void
    {
        self::assertSame([], FeedDiscovery::in('', Url::fromString('https://example.org/')));
        self::assertSame([], FeedDiscovery::in('<p>Hello</p>', Url::fromString('https://example.org/')));
    }
}
