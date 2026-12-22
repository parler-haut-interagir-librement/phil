<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Benchmark;

use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Html\EntryHtml;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Url\Url;

/**
 * Every scheduled refresh reads a whole feed again, and a new feed purifies each of its entries: a feed of 200 entries,
 * each with a paragraph of links and an image in its content, is read, then the HTML of each entry is made safe. The
 * time must stay in proportion to the size of the feed.
 */
#[BeforeMethods('setUp')]
final class FeedImportBench
{
    private readonly FeedReader $reader;

    private readonly EntryHtml $html;

    private readonly Url $base;

    private string $xml = '';

    public function __construct()
    {
        $this->reader = new FeedReader();
        $this->html = new EntryHtml(SanitizerPurifier::defaultPolicies());
        $this->base = Url::fromString('https://feeds.example.org/news/feed.xml');
    }

    public function setUp(): void
    {
        $items = '';

        for ($i = 0; $i < 200; ++$i) {
            $content = str_repeat(\sprintf('<p>Entry %d, with <a href="/posts/%d">a link</a> and <em>emphasis</em>.</p>', $i, $i), 8).\sprintf('<img src="/img/%d.jpg" alt="Picture %d">', $i, $i);
            $items .= \sprintf('<item><title>Entry %d</title><link>/posts/%d</link><guid isPermaLink="false">entry-%d</guid><pubDate>Sat, 05 Dec 2026 10:00:00 GMT</pubDate><description>%s</description><content:encoded><![CDATA[%s]]></content:encoded><category>news</category></item>', $i, $i, $i, htmlspecialchars('<p>Summary '.$i.'</p>', \ENT_QUOTES | \ENT_XML1), $content);
        }

        $this->xml = '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>News</title><link>/</link>'.$items.'</channel></rss>';
    }

    #[Revs(5)]
    #[Iterations(5)]
    public function benchReadAFeed(): void
    {
        $this->reader->read($this->xml, $this->base);
    }

    #[Revs(2)]
    #[Iterations(3)]
    public function benchReadAndPurifyAFeed(): void
    {
        foreach ($this->reader->read($this->xml, $this->base)->entries as $entry) {
            $this->html->clean($entry->content, $entry->base);
        }
    }
}
