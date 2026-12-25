<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Feed;

use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\FeedImport\Feed\Dates;
use Phil\FeedImport\Feed\Enclosure;
use Phil\FeedImport\Feed\Feed;
use Phil\FeedImport\Feed\FeedEntry;
use Phil\FeedImport\Feed\FeedFormat;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\Links;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\FeedImport\Feed\RejectedEntry;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedReader::class)]
#[CoversClass(Feed::class)]
#[CoversClass(FeedEntry::class)]
#[CoversClass(Enclosure::class)]
#[CoversClass(RejectedEntry::class)]
#[CoversClass(UnreadableFeed::class)]
#[CoversClass(Links::class)]
#[CoversClass(Dates::class)]
final class FeedReaderTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2).'/Fixtures/'.$name);
    }

    private function rss(string $items, string $channel = ''): string
    {
        return '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>T</title>'.$channel.$items.'</channel></rss>';
    }

    private function atom(string $entries, string $feed = ''): string
    {
        return '<feed xmlns="http://www.w3.org/2005/Atom"><title>T</title>'.$feed.$entries.'</feed>';
    }

    public function testItReadsAnRss2Feed(): void
    {
        $feed = new FeedReader()->read($this->fixture('rss2.xml'), Url::fromString('https://library.example.org/news/feed.xml'));

        self::assertSame(FeedFormat::Rss2, $feed->format);
        self::assertSame('The Library News', $feed->title);
        self::assertSame('https://library.example.org/news/', $feed->link?->toString());
        self::assertSame('https://library.example.org/news/feed.xml', $feed->self?->toString());
        self::assertSame(['https://hub.example.net/'], array_map(static fn (Url $hub): string => $hub->toString(), $feed->hubs));
        self::assertSame(5400, $feed->ttl);
        self::assertFalse($feed->truncated);
        self::assertCount(3, $feed->entries);
        self::assertEquals([new RejectedEntry(3, RejectedEntry::EMPTY)], $feed->rejected);

        [$club, $closed, $note] = $feed->entries;
        self::assertSame(0, $club->position);
        self::assertSame('news-42', $club->id);
        self::assertSame('https://library.example.org/news/reading-club', $club->link?->toString());
        self::assertSame('Reading club & tea', $club->title);
        self::assertSame('<p>Every <em>Tuesday</em>.</p>', $club->summary);
        self::assertStringStartsWith('<p>Every <em>Tuesday</em>, <a href="rooms/blue">', (string) $club->content);
        self::assertSame(['desk@library.example.org (Front desk)', 'Ann Example'], $club->authors);
        self::assertSame('2026-12-01T23:30:00+00:00', $club->published?->format(\DATE_ATOM));
        self::assertNull($club->updated);
        self::assertSame(['Events', 'Clubs'], $club->categories);
        self::assertEquals([new Enclosure(Url::fromString('https://library.example.org/audio/club.mp3'), 'audio/mpeg', 12345)], $club->enclosures);
        self::assertSame('https://library.example.org/news/feed.xml', $club->base);

        // A guid that is a permalink is the link when the item has none.
        self::assertSame('https://library.example.org/news/closed', $closed->link?->toString());
        self::assertSame(2, $note->position);
        self::assertNull($note->title);
        self::assertSame('A note with neither title nor link.', $note->summary);
    }

    public function testItReadsAnAtomFeed(): void
    {
        $feed = new FeedReader()->read($this->fixture('atom.xml'), Url::fromString('https://other.example.org/feed'));

        self::assertSame(FeedFormat::Atom, $feed->format);
        self::assertSame('A blog', $feed->title);
        // The page of the feed, not its JSON twin listed first.
        self::assertSame('https://blog.example.com/', $feed->link?->toString());
        self::assertSame('https://blog.example.com/atom.xml', $feed->self?->toString());
        self::assertSame([], $feed->hubs);
        self::assertNull($feed->ttl);

        [$first, $second, $third] = $feed->entries;
        self::assertSame('urn:uuid:1225c695-cfb8-4ebb-aaaa-80da344efa6a', $first->id);
        self::assertSame('https://blog.example.com/posts/first.html', $first->link?->toString());
        self::assertSame('Tags & <angles>', $first->title);
        self::assertSame('Less &lt; more', $first->summary);
        self::assertSame('<p>Read <a href="../about">about</a> it.</p>', $first->content);
        self::assertSame(['Bea Writer'], $first->authors);
        self::assertSame('2026-12-02T13:00:00+00:00', $first->published?->format(\DATE_ATOM));
        self::assertSame('2026-12-03T10:15:30+00:00', $first->updated?->format(\DATE_ATOM));
        self::assertSame(['PHP', 'feeds'], $first->categories);
        self::assertEquals([new Enclosure(Url::fromString('https://blog.example.com/posts/first.png'), 'image/png', 2048)], $first->enclosures);
        self::assertSame('https://blog.example.com/posts/', $first->base);

        self::assertSame('An XHTML title', $second->title);
        self::assertSame('<p>Second</p>', $second->content);
        self::assertSame(['Carl Guest'], $second->authors);
        self::assertNull($second->summary);

        // Content given by reference is not fetched.
        self::assertNull($third->content);
        self::assertNull($third->link);
        self::assertSame(['Bea Writer'], $third->authors);
    }

    public function testItReadsAnRss1Feed(): void
    {
        $feed = new FeedReader()->read($this->fixture('rss1.xml'));

        self::assertSame(FeedFormat::Rss1, $feed->format);
        self::assertSame('A journal', $feed->title);
        self::assertSame('https://journal.example.org/', $feed->link?->toString());
        self::assertCount(1, $feed->entries);
        $entry = $feed->entries[0];
        self::assertSame('https://journal.example.org/notes/1', $entry->id);
        self::assertSame('https://journal.example.org/notes/1', $entry->link?->toString());
        self::assertSame('First note', $entry->title);
        self::assertSame('Short.', $entry->summary);
        self::assertSame(['Dee'], $entry->authors);
        self::assertSame(['notes'], $entry->categories);
        self::assertSame('2026-11-30T20:00:00+00:00', $entry->published?->format(\DATE_ATOM));
        // Read without an address, nothing resolves against the working directory.
        self::assertNull($entry->base);
    }

    public function testItReadsRss090(): void
    {
        $xml = '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://my.netscape.com/rdf/simple/0.9/"><channel><title>Old</title><link>https://old.example.org/</link></channel><item><title>One</title><link>https://old.example.org/1</link></item></rdf:RDF>';
        $feed = new FeedReader()->read($xml);

        self::assertSame(FeedFormat::Rss1, $feed->format);
        self::assertSame('Old', $feed->title);
        self::assertSame('https://old.example.org/1', $feed->entries[0]->link?->toString());
        self::assertNull($feed->entries[0]->id);
    }

    public function testRelativeAddressesWithoutABaseAreLeftOut(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><title>A</title><link>/a</link><enclosure url="/b.mp3"/></item>', '<link>/</link>'));

        self::assertNull($feed->link);
        self::assertNull($feed->entries[0]->link);
        self::assertSame([], $feed->entries[0]->enclosures);
    }

    public function testAnRssChannelMayGiveItsPageByAnAtomLink(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><title>A</title><atom:link rel="alternate" href="https://example.org/a"/></item>', '<atom:link href="https://example.org/"/>'));

        self::assertSame('https://example.org/', $feed->link?->toString());
        self::assertSame('https://example.org/a', $feed->entries[0]->link?->toString());
    }

    public function testAGuidThatIsNotAPermalinkIsNeverTheLink(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><guid isPermaLink=" FALSE ">https://example.org/a</guid></item>'));

        self::assertSame('https://example.org/a', $feed->entries[0]->id);
        self::assertNull($feed->entries[0]->link);
    }

    public function testTheTtlIsReadInMinutes(): void
    {
        self::assertSame(60, new FeedReader()->read($this->rss('', '<ttl>1</ttl>'))->ttl);
        self::assertSame(59_999_940, new FeedReader()->read($this->rss('', '<ttl>999999</ttl>'))->ttl);
        self::assertNull(new FeedReader()->read($this->rss('', '<ttl>1000000</ttl>'))->ttl);
        self::assertNull(new FeedReader()->read($this->rss('', '<ttl>-5</ttl>'))->ttl);
        self::assertSame(0, new FeedReader()->read($this->rss('', '<ttl>0</ttl>'))->ttl);
        self::assertNull(new FeedReader()->read($this->rss('', '<ttl>-1</ttl>'))->ttl);
        self::assertNull(new FeedReader()->read($this->rss('', '<ttl>soon</ttl>'))->ttl);
        self::assertNull(new FeedReader()->read($this->rss(''))->ttl);
    }

    public function testEntriesPastTheBoundAreNotRead(): void
    {
        $reader = new FeedReader(new ReaderLimits(entries: 2));

        $feed = $reader->read($this->rss(str_repeat('<item><title>A</title></item>', 3)));
        self::assertCount(2, $feed->entries);
        self::assertTrue($feed->truncated);

        $feed = $reader->read($this->rss(str_repeat('<item><title>A</title></item>', 2)));
        self::assertCount(2, $feed->entries);
        self::assertFalse($feed->truncated);
    }

    public function testAnEntryWhoseHtmlPassesTheBoundIsRejected(): void
    {
        $reader = new FeedReader(new ReaderLimits(contentBytes: 1024));
        $exact = str_repeat('a', 1024);
        $over = str_repeat('a', 1025);

        $feed = $reader->read($this->rss('<item><title>A</title><description>'.$exact.'</description><content:encoded>'.$exact.'</content:encoded></item><item><title>B</title><description>'.$over.'</description></item><item><title>C</title><content:encoded>'.$over.'</content:encoded></item>'));

        self::assertCount(1, $feed->entries);
        self::assertEquals([new RejectedEntry(1, RejectedEntry::TOO_LARGE), new RejectedEntry(2, RejectedEntry::TOO_LARGE)], $feed->rejected);
    }

    public function testAnEntryWithOnlyAnIdentifierALinkOrContentIsKept(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><guid isPermaLink="false">only-id</guid></item><item><link>https://example.org/only-link</link></item><item><content:encoded>only content</content:encoded></item><item><category>nothing else</category></item>'));

        self::assertSame(['only-id', null, null], array_map(static fn (FeedEntry $entry): ?string => $entry->id, $feed->entries));
        self::assertSame('https://example.org/only-link', $feed->entries[1]->link?->toString());
        self::assertSame('only content', $feed->entries[2]->content);
        self::assertEquals([new RejectedEntry(3, RejectedEntry::EMPTY)], $feed->rejected);
    }

    public function testTextsAreKeptOnOneLineAndCut(): void
    {
        $long = str_repeat('é', FeedReader::TITLE_CHARS + 5);
        $name = str_repeat('n', FeedReader::NAME_CHARS + 5);
        $feed = new FeedReader()->read($this->rss('<item><title>'.$long.'</title><dc:creator>'.$name.'</dc:creator><guid> a&#x9;b  c </guid><category>  x
            y </category></item>'));
        $entry = $feed->entries[0];

        self::assertSame(str_repeat('é', FeedReader::TITLE_CHARS), $entry->title);
        self::assertSame([str_repeat('n', FeedReader::NAME_CHARS)], $entry->authors);
        self::assertSame('a b c', $entry->id);
        self::assertSame(['x y'], $entry->categories);
    }

    public function testListsAreBoundedAndWithoutDuplicates(): void
    {
        $items = '';

        for ($i = 0; $i < 25; ++$i) {
            $items .= '<category>c'.$i.'</category><dc:creator>a'.$i.'</dc:creator><enclosure url="https://example.org/'.$i.'.mp3"/>';
        }

        $entry = new FeedReader()->read($this->rss('<item><title>A</title><category>c0</category>'.$items.'</item>'))->entries[0];

        self::assertCount(FeedReader::MAX_LIST, $entry->categories);
        self::assertSame('c0', $entry->categories[0]);
        self::assertSame('c1', $entry->categories[1]);
        self::assertCount(FeedReader::MAX_LIST, $entry->authors);
        self::assertCount(FeedReader::MAX_LIST, $entry->enclosures);
        self::assertSame('https://example.org/0.mp3', $entry->enclosures[0]->url->toString());
    }

    public function testEnclosuresKeepOnlyWellFormedTypesAndLengths(): void
    {
        $entry = new FeedReader()->read($this->rss('<item><title>A</title><enclosure url="https://example.org/a" type="audio" length="12a"/><enclosure url="https://example.org/b" type=" VIDEO/MP4 " length=" 7 "/><enclosure url="https://example.org/c" length="1234567890123456"/></item>'))->entries[0];

        self::assertNull($entry->enclosures[0]->type);
        self::assertNull($entry->enclosures[0]->length);
        self::assertSame('video/mp4', $entry->enclosures[1]->type);
        self::assertSame(7, $entry->enclosures[1]->length);
        self::assertNull($entry->enclosures[2]->length);
    }

    public function testAtomTextConstructs(): void
    {
        $feed = new FeedReader()->read($this->atom('<entry><id>a</id><title type=" HTML ">&lt;i&gt;Tom &amp;amp; Jerry&lt;/i&gt;</title><summary type="html">&lt;p&gt;x&lt;/p&gt;</summary><content type="text/plain">a &lt; b</content></entry><entry><id>b</id><title type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml"/></title><summary type="xhtml"><p xmlns="http://www.w3.org/1999/xhtml">no div</p></summary><content type="xhtml"><div xmlns="http://www.w3.org/1999/xhtml"> </div></content></entry>'));
        [$a, $b] = $feed->entries;

        self::assertSame('Tom & Jerry', $a->title);
        self::assertSame('<p>x</p>', $a->summary);
        self::assertSame('a &lt; b', $a->content);
        self::assertNull($b->title);
        self::assertNull($b->summary);
        self::assertNull($b->content);
    }

    public function testAtomLinksAndCategories(): void
    {
        $feed = new FeedReader()->read($this->atom('<entry><id>a</id><link rel="alternate" type="application/pdf" href="https://example.org/a.pdf"/><link rel=" ALTERNATE " type="TEXT/HTML" href="https://example.org/a"/><link rel="enclosure" href="javascript:x"/><link rel="Enclosure" href="https://example.org/e"/><category term="t" label=" "/><category label="L"/></entry><entry><id>b</id><link rel="alternate" type="application/pdf" href="https://example.org/b.pdf"/><link rel="edit" href="https://example.org/edit"/><link href="not a url"/></entry>', '<link rel="hub" href="https://hub1.example.net/"/><link rel="hub" href="https://hub2.example.net/"/><link rel="self" href="javascript:x"/>'));
        [$a, $b] = $feed->entries;

        self::assertSame(['https://hub1.example.net/', 'https://hub2.example.net/'], array_map(static fn (Url $hub): string => $hub->toString(), $feed->hubs));
        self::assertNull($feed->self);
        self::assertSame('https://example.org/a', $a->link?->toString());
        self::assertSame(['https://example.org/e'], array_map(static fn (Enclosure $enclosure): string => $enclosure->url->toString(), $a->enclosures));
        self::assertSame(['t', 'L'], $a->categories);
        // An alternate of another type, when it is the only one.
        self::assertSame('https://example.org/b.pdf', $b->link?->toString());
    }

    public function testAnEntryWithItsOwnAuthorsDoesNotInheritTheFeeds(): void
    {
        $feed = new FeedReader()->read($this->atom('<entry><id>a</id><author><name>Own</name></author><author><name> </name></author></entry>', '<author><name>Feed</name></author>'));

        self::assertSame(['Own'], $feed->entries[0]->authors);
    }

    public function testElementsOfAnotherNamespaceAreIgnored(): void
    {
        $feed = new FeedReader()->read('<rss xmlns:x="urn:x"><channel><x:title>No</x:title><title>Yes</title><item><x:title>No</x:title><x:guid>no</x:guid><x:pubDate>Tue, 01 Dec 2026 18:30:00 GMT</x:pubDate><x:enclosure url="https://example.org/x"/><x:author>no</x:author><link>https://example.org/1</link></item></channel></rss>');
        $entry = $feed->entries[0];

        self::assertSame('Yes', $feed->title);
        self::assertNull($entry->title);
        self::assertNull($entry->id);
        self::assertNull($entry->published);
        self::assertSame([], $entry->enclosures);
        self::assertSame([], $entry->authors);
    }

    public function testDublinCoreGivesTheDateWhenPubDateIsMissingOrUnreadable(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><title>A</title><pubDate>someday</pubDate><dc:date>2026-12-01</dc:date><atom:updated>2026-12-02T00:00:00Z</atom:updated></item>'));

        self::assertSame('2026-12-01', $feed->entries[0]->published?->format('Y-m-d'));
        self::assertSame('2026-12-02', $feed->entries[0]->updated?->format('Y-m-d'));
    }

    public function testTheBytesAreBoundedBeforeParsing(): void
    {
        $reader = new FeedReader(new ReaderLimits(bytes: 1024));
        $xml = $this->rss('<item><title>'.str_repeat('a', 1024 - \strlen($this->rss('<item><title></title></item>'))).'</title></item>');
        self::assertSame(1024, \strlen($xml));
        self::assertCount(1, $reader->read($xml)->entries);

        try {
            $reader->read($xml.' ');
            self::fail('A feed past the bound is read.');
        } catch (UnreadableFeed $unreadableFeed) {
            self::assertTrue($unreadableFeed->tooLarge);
            self::assertSame('The feed holds 1025 bytes, more than the 1024 the reader reads.', $unreadableFeed->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, non-empty-string}>
     */
    public static function refused(): iterable
    {
        yield 'an entity' => ['<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY a "aaaa">]><rss><channel><title>&a;</title></channel></rss>', 'The feed declares entities or an internal document type, which the reader never expands.'];
        yield 'an entity in lowercase' => ['<!doctype rss [<!entity a "x">]><rss/>', 'The feed declares entities or an internal document type, which the reader never expands.'];
        yield 'an internal subset' => ['<!DOCTYPE rss [ <!ELEMENT rss ANY> ]><rss/>', 'The feed declares entities or an internal document type, which the reader never expands.'];
        yield 'an entity in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE rss [<!ENTITY a "aaaa">]><rss><channel><title>&a;</title></channel></rss>'))."\0", 'The feed declares entities or an internal document type, which the reader never expands.'];
        yield 'an empty text' => ["  \n", 'The feed is not well-formed XML: the text is empty.'];
        yield 'broken XML' => ['<rss><channel>', 'The feed is not well-formed XML: '];
        yield 'an HTML page' => ['<html><body>Hi</body></html>', 'The document is not an RSS or Atom feed: its root element is "html".'];
        yield 'an rss without a channel' => ['<rss><item/></rss>', 'The document is not an RSS or Atom feed: its root element is "rss".'];
        yield 'an rss in a namespace' => ['<rss xmlns="urn:x"><channel/></rss>', 'The document is not an RSS or Atom feed: its root element is "rss".'];
        yield 'an RDF without a channel' => ['<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"/>', 'The document is not an RSS or Atom feed: its root element is "RDF".'];
        yield 'an RDF in another namespace' => ['<RDF xmlns="urn:x"><channel xmlns="http://purl.org/rss/1.0/"/></RDF>', 'The document is not an RSS or Atom feed: its root element is "RDF".'];
        yield 'a channel under another root' => ['<foo><channel><title>T</title></channel></foo>', 'The document is not an RSS or Atom feed: its root element is "foo".'];
        yield 'a feed outside Atom' => ['<feed><entry/></feed>', 'The document is not an RSS or Atom feed: its root element is "feed".'];
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('refused')]
    public function testItRefuses(string $xml, string $message): void
    {
        try {
            new FeedReader()->read($xml);
            self::fail('The text is read.');
        } catch (UnreadableFeed $unreadableFeed) {
            self::assertStringStartsWith($message, $unreadableFeed->getMessage());
            self::assertFalse($unreadableFeed->tooLarge);
        }
    }

    public function testAMalformedFeedNamesTheParsersError(): void
    {
        $this->expectExceptionMessageMatches('/^The feed is not well-formed XML: .+\.$/');

        new FeedReader()->read('<rss><channel></rss>');
    }

    public function testTheErrorsOfLibxmlAreLeftAsTheyWere(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            new FeedReader()->read('<rss><channel>');
        } catch (UnreadableFeed) {
        }

        self::assertFalse(libxml_use_internal_errors($previous));
        self::assertFalse(libxml_get_last_error());
    }

    public function testADoctypeWithoutAnInternalSubsetIsRead(): void
    {
        $feed = new FeedReader()->read('<?xml version="1.0"?><!DOCTYPE rss PUBLIC "-//Netscape Communications//DTD RSS 0.91//EN" "http://my.netscape.com/publish/formats/rss-0.91.dtd"><rss version="0.91"><channel><title>Old</title></channel></rss>');

        self::assertSame('Old', $feed->title);
    }

    public function testAnRss1ChannelComesBeforeAnRss090One(): void
    {
        $feed = new FeedReader()->read('<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><channel xmlns="http://my.netscape.com/rdf/simple/0.9/"><title>Old</title></channel><channel xmlns="http://purl.org/rss/1.0/"><title>New</title></channel></rdf:RDF>');

        self::assertSame('New', $feed->title);
    }

    public function testTheRssElementsComeFirst(): void
    {
        $feed = new FeedReader()->read($this->rss(
            '<item><link>https://example.org/link</link><guid>https://example.org/guid</guid><atom:link href="https://example.org/atom"/><pubDate>Tue, 01 Dec 2026 18:30:00 GMT</pubDate><dc:date>2026-11-01T00:00:00Z</dc:date></item>'
            .'<item><guid>https://example.org/guid</guid><atom:link href="https://example.org/atom"/></item>',
            '<link>https://example.org/page</link><atom:link href="https://example.org/atom-page"/>',
        ));
        [$a, $b] = $feed->entries;

        self::assertSame('https://example.org/page', $feed->link?->toString());
        self::assertSame('https://example.org/link', $a->link?->toString());
        self::assertSame('2026-12-01T18:30:00+00:00', $a->published?->format(\DATE_ATOM));
        self::assertSame('https://example.org/guid', $b->link?->toString());
    }

    public function testAnHttpAddressIsABase(): void
    {
        $feed = new FeedReader()->read($this->rss('<item><title>A</title><link>a</link></item>'), Url::fromString('http://example.org/news/feed.xml'));

        self::assertSame('http://example.org/news/a', $feed->entries[0]->link?->toString());
    }

    public function testTextsAreTrimmed(): void
    {
        $entry = new FeedReader()->read($this->rss('<item><title>A</title><description>  &lt;p&gt;x&lt;/p&gt;  </description></item>'))->entries[0];

        self::assertSame('<p>x</p>', $entry->summary);
    }

    public function testEnclosureLengthsAreBounded(): void
    {
        $entry = new FeedReader()->read($this->rss('<item><title>A</title><enclosure url="https://example.org/a" length="999999999999999"/><enclosure url="https://example.org/b" length="1000000000000000"/><enclosure url="https://example.org/c" length="0"/><enclosure url="https://example.org/d" length="-1"/></item>'))->entries[0];

        self::assertSame([999_999_999_999_999, null, 0, null], array_map(static fn (Enclosure $enclosure): ?int => $enclosure->length, $entry->enclosures));
    }

    public function testAtomAttributesAreTrimmed(): void
    {
        $entry = new FeedReader()->read($this->atom('<entry xml:base="HTTPS://example.org/a/"><id>a</id><link rel="alternate" type="application/json" href="data.json"/><link rel="alternate" type=" text/html " href="page"/><link rel=" enclosure " href="e.mp3"/><category term=" feeds "/></entry>'))->entries[0];

        self::assertSame('https://example.org/a/page', $entry->link?->toString());
        self::assertSame(['https://example.org/a/e.mp3'], array_map(static fn (Enclosure $enclosure): string => $enclosure->url->toString(), $entry->enclosures));
        self::assertSame(['feeds'], $entry->categories);
    }

    public function testAtomTextsKeepTheirQuotes(): void
    {
        $entry = new FeedReader()->read($this->atom('<entry><id>a</id><title type="html">&lt;p&gt; It&amp;apos;s &amp;quot;x&amp;quot; &lt;/p&gt;</title><summary>He said "it\'s"</summary></entry>'))->entries[0];

        self::assertSame('It\'s "x"', $entry->title);
        self::assertSame('He said &quot;it&apos;s&quot;', $entry->summary);
    }

    public function testABaseLongerThanAnAddressIsNoBase(): void
    {
        $longest = 'https://example.org/'.str_repeat('a', Url::MAX_LENGTH - 21).'/';

        self::assertSame(Url::MAX_LENGTH, \strlen($longest));
        self::assertSame('https://example.org/page', Links::resolve('/page', $longest));
        self::assertNull(Links::resolve('/page', $longest.'b'));
        self::assertSame('https://example.org/page', Links::resolve('https://example.org/page', $longest.'b'));

        $feed = new FeedReader()->read($this->atom('<entry xml:base="'.$longest.'b"><id>a</id><link href="/page"/></entry><entry xml:base="'.$longest.'b"><id>b</id><link href="https://example.org/b"/></entry>'));

        self::assertNull($feed->entries[0]->link);
        self::assertSame('https://example.org/b', $feed->entries[1]->link?->toString());
    }

    public function testEachBaseResolvesItsOwnAddresses(): void
    {
        self::assertSame('https://a.example/x', Links::resolve('x', 'https://a.example/'));
        self::assertSame('https://b.example/x', Links::resolve('x', 'https://b.example/'));
        self::assertSame('https://a.example/y', Links::resolve('y', 'https://a.example/'));
        self::assertNull(Links::resolve('y', null));
        self::assertSame('https://a.example/z', Links::resolve('z', 'https://a.example/'));
    }

    public function testAtomLinksPastTheBoundAreNotRead(): void
    {
        $hubs = '';
        $enclosures = '';

        for ($i = 0; $i < 25; ++$i) {
            $hubs .= '<link rel="edit" href="https://example.org/edit/'.$i.'"/><link rel="hub" href="javascript:'.$i.'"/><link rel="hub" type="application/json" href="https://hub'.$i.'.example.net/"/>';
            $enclosures .= '<link rel="enclosure" href="javascript:'.$i.'"/><link rel="enclosure" href="https://example.org/'.$i.'.mp3"/>';
        }

        $feed = new FeedReader()->read($this->atom('<entry><id>a</id>'.$enclosures.'<link rel="alternate" href="https://example.org/a"/></entry>', $hubs));
        $kept = array_map(static fn (Url $hub): string => $hub->toString(), $feed->hubs);

        self::assertCount(FeedReader::MAX_LIST, $kept);
        self::assertSame('https://hub0.example.net/', $kept[0]);
        self::assertSame('https://hub19.example.net/', $kept[FeedReader::MAX_LIST - 1]);
        self::assertSame('https://example.org/a', $feed->entries[0]->link?->toString());
        self::assertCount(FeedReader::MAX_LIST, $feed->entries[0]->enclosures);
        self::assertSame('https://example.org/19.mp3', $feed->entries[0]->enclosures[FeedReader::MAX_LIST - 1]->url->toString());
    }

    public function testRssEnclosuresPastTheBoundAreNotRead(): void
    {
        $items = '';

        for ($i = 0; $i < 25; ++$i) {
            $items .= '<enclosure url="javascript:'.$i.'"/><enclosure url="https://example.org/'.$i.'.mp3"/>';
        }

        $entry = new FeedReader()->read($this->rss('<item><title>A</title>'.$items.'</item>'))->entries[0];

        self::assertCount(FeedReader::MAX_LIST, $entry->enclosures);
        self::assertSame('https://example.org/19.mp3', $entry->enclosures[FeedReader::MAX_LIST - 1]->url->toString());
    }
}
