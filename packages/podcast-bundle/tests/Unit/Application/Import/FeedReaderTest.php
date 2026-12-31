<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application\Import;

use DateTimeZone;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Application\Import\FeedReader;
use Phil\PodcastBundle\Application\Import\RemoteFeed;
use Phil\PodcastBundle\Application\Import\RemoteItem;
use Phil\PodcastBundle\Application\Import\RemoteText;
use Phil\PodcastBundle\Application\Import\SkippedItem;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedReader::class)]
#[CoversClass(RemoteFeed::class)]
#[CoversClass(RemoteItem::class)]
#[CoversClass(RemoteText::class)]
#[CoversClass(SkippedItem::class)]
final class FeedReaderTest extends TestCase
{
    use AssertsRefusal;

    private const string ENCLOSURE = '<enclosure url="https://cdn.example/a.mp3" length="1000" type="audio/mpeg"/>';

    private const string DATE = '<pubDate>Mon, 01 Mar 2027 08:00:00 -0500</pubDate>';

    private const string CHANNEL = '<title>The Show</title><description>About</description><language>en</language><itunes:image href="https://old.example/c.png"/><itunes:category text="Arts"/>';

    public function testAWholeFeed(): void
    {
        $xml = <<<'XML'

            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:itunes="http://www.itunes.com/DTDs/Podcast-1.0.dtd" xmlns:podcast="https://github.com/Podcastindex-org/podcast-namespace/blob/main/docs/1.0.md" xmlns:other="https://other.example">
              <channel>
                <other:title>Not this one</other:title>
                <title> The Show </title>
                <atom:link rel="self" href="https://old.example/feed"/>
                <atom:link rel=" NEXT " href=" https://old.example/feed?page=2 "/>
                <link>https://old.example</link>
                <description><![CDATA[<p>First.</p><p>See <a class="x" href="https://ada.example/a">the <a href='https://ada.example/b'>page</a>.</p>]]></description>
                <language>fr-CA</language>
                <copyright>© Ada</copyright>
                <itunes:author>Ada</itunes:author>
                <itunes:type>Serial</itunes:type>
                <itunes:image href="https://old.example/c.png"/>
                <itunes:explicit>Yes</itunes:explicit>
                <itunes:category text=" Leisure "><itunes:category text=" Games "/></itunes:category>
                <itunes:category text="Arts"><itunes:category text="Retired"/></itunes:category>
                <itunes:category text="Retired"/>
                <itunes:category text="History"/>
                <itunes:category text="Music"/>
                <podcast:guid>917393E3-1b1e-5cef-ace4-edaa54e1f810</podcast:guid>
                <podcast:locked owner="ada@old.example">Yes</podcast:locked>
                <podcast:funding url="https://give.example/">Give</podcast:funding>
                <podcast:funding url="https://give.example/b"> </podcast:funding>
                <podcast:funding url="ftp://give.example/">Refused</podcast:funding>
                <podcast:person role=" " group=" ">Ada</podcast:person>
                <podcast:person role="Audio Editor" group="Misc." href="https://bob.example/" img="javascript:alert(1)">Bob</podcast:person>
                <podcast:person role="???">Refused</podcast:person>
                <item>
                  <title>One</title>
                  <guid isPermaLink="false"> A b </guid>
                  <pubDate>Mon, 01 Mar 2027 08:00:00 -0500</pubDate>
                  <description>Notes</description>
                  <enclosure url=" https://cdn.example/a.mp3?x=1 " length=" 1000 " type="audio/mpeg"/>
                  <itunes:duration>1:02:03</itunes:duration>
                  <itunes:episodeType>Bonus</itunes:episodeType>
                  <itunes:season>2</itunes:season>
                  <itunes:episode>3</itunes:episode>
                  <itunes:explicit>clean</itunes:explicit>
                  <itunes:image href="https://old.example/i.png"/>
                  <podcast:person role="guest">Eve</podcast:person>
                  <podcast:transcript url="https://old.example/a.vtt" type=" text/vtt " language=" fr "/>
                  <podcast:transcript url="nowhere" type="text/vtt"/>
                  <podcast:transcript url="https://old.example/a.srt" type="application/srt" language="?"/>
                  <podcast:chapters url="https://old.example/a.json" type="application/json+chapters"/>
                </item>
              </channel>
            </rss>
            XML;
        $feed = new FeedReader()->read($xml, 'https://old.example/feed');

        self::assertEquals(new ShowDetails('The Show', "First.\n\nSee the page (https://ada.example/b).", 'fr-CA', 'Ada', 'https://old.example/c.png', [new Category('Leisure', 'Games'), new Category('Arts'), new Category('History')], true, ShowType::Serial, 'https://old.example/', '© Ada', [new Funding('https://give.example/', 'Give'), new Funding('https://give.example/b', 'https://give.example/b')], [new Person('Ada'), new Person('Bob', 'audio editor', 'misc.', 'https://bob.example/')]), $feed->details);
        self::assertSame(['https://old.example/feed', '917393e3-1b1e-5cef-ace4-edaa54e1f810', true, 'https://old.example/feed?page=2', []], [$feed->address, $feed->guid, $feed->locked, $feed->next, $feed->skipped]);
        self::assertCount(1, $feed->items);
        $item = $feed->items[0];
        self::assertEquals(new EpisodeDetails('One', 'Notes', EpisodeType::Bonus, 2, 3, false, 'https://old.example/i.png', [new Person('Eve', 'guest')]), $item->details);
        self::assertSame(['A b', '2027-03-01T13:00:00+00:00', 'https://cdn.example/a.mp3?x=1', AudioFormat::Mp3, 1000, 3_723_000], [$item->guid, $item->publishedAt->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM), $item->audio, $item->format, $item->bytes, $item->duration]);
        self::assertEquals([new RemoteText('https://old.example/a.vtt', 'text/vtt', 'fr'), new RemoteText('https://old.example/a.srt', 'application/srt', '?')], $item->transcripts);
        self::assertEquals(new RemoteText('https://old.example/a.json', 'application/json+chapters'), $item->chapters);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => ["  \n"];
        yield 'not XML' => ['<rss>'];
        yield 'a page' => ['<html><body/></html>'];
        yield 'a document type' => ['<!DOCTYPE rss [<!ENTITY a "a">]><rss><channel><title>&a;</title></channel></rss>'];
        yield 'a file of the server' => ['<!DOCTYPE rss [<!ENTITY a SYSTEM "file:///etc/hosts">]><rss><channel><title>&a;</title></channel></rss>'];
    }

    #[DataProvider('unreadable')]
    public function testWhatIsNotAFeedIsRefused(string $xml): void
    {
        $before = libxml_use_internal_errors(true);
        libxml_clear_errors();
        self::assertRefused(Refusal::FeedUnreadable, static fn (): RemoteFeed => new FeedReader()->read($xml, 'https://old.example/feed'));
        self::assertSame([], libxml_get_errors());
        self::assertTrue(libxml_use_internal_errors(false));
        self::assertRefused(Refusal::FeedUnreadable, static fn (): RemoteFeed => new FeedReader()->read('<html/>', 'https://old.example/feed'));
        self::assertFalse(libxml_use_internal_errors($before));
    }

    public function testOtherEncodings(): void
    {
        $xml = '<?xml version="1.0" encoding="%s"?><rss xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"><channel>'.str_replace('The Show', 'Émile', self::CHANNEL).'</channel></rss>';

        foreach (['ISO-8859-1' => '', 'UTF-8' => "\u{FEFF}", 'UTF-16' => "\u{FEFF}"] as $encoding => $mark) {
            $bytes = mb_convert_encoding($mark.\sprintf($xml, $encoding), 'UTF-16' === $encoding ? 'UTF-16BE' : $encoding, 'UTF-8');
            self::assertSame('Émile', new FeedReader()->read($bytes, 'https://old.example/feed')->details?->title, $encoding);
        }
    }

    public function testWhatThePodcastLacks(): void
    {
        $feed = self::feed('', self::CHANNEL);
        self::assertSame(['The Show', false, ShowType::Episodic, null, null, [], []], [$feed->details?->author, $feed->details?->explicit, $feed->details?->type, $feed->details?->website, $feed->details?->copyright, $feed->details?->funding, $feed->details?->persons]);
        self::assertSame([null, false, null, []], [$feed->guid, $feed->locked, $feed->next, $feed->items]);
        self::assertTrue($feed->details?->locked, 'closed to the imports of others once here');

        foreach (['title', 'description', 'language'] as $tag) {
            self::assertNull(self::feed('', (string) preg_replace('#<'.$tag.'>.*?</'.$tag.'>#', '', self::CHANNEL))->details, $tag);
        }

        self::assertNull(self::feed('', str_replace('Arts', 'Retired', self::CHANNEL))->details);
        $withoutCover = str_replace('<itunes:image href="https://old.example/c.png"/>', '', self::CHANNEL);
        self::assertNull(self::feed('', $withoutCover)->details);
        self::assertSame('https://old.example/r.png', self::feed('', $withoutCover.'<image><url>https://old.example/r.png</url></image>')->details?->image);
        self::assertSame('Short', self::feed('', str_replace('<description>About</description>', '<description> </description><itunes:summary>Short</itunes:summary>', self::CHANNEL))->details?->description);
        self::assertNull(self::feed('', self::CHANNEL.'<atom:link rel="self" href="a"/>')->next);
        self::assertFalse(self::feed('', self::CHANNEL.'<podcast:locked>no</podcast:locked>')->locked);
    }

    public function testWhatIsTooLongOrTooMuchIsCut(): void
    {
        $person = '<podcast:person>'.str_repeat('é', 129).'</podcast:person>';
        $feed = self::feed(
            str_repeat('<item><title>'.str_repeat('é', 256).'</title><description>'.str_repeat('é', 20_001).'</description>'.self::ENCLOSURE.self::DATE.str_repeat($person, 31).'</item>', 1),
            str_replace(['The Show', 'About'], [str_repeat('é', 256), str_repeat('é', 4001)], self::CHANNEL).str_repeat($person, 31).str_repeat('<podcast:funding url="https://give.example/">'.str_repeat('é', 129).'</podcast:funding>', 6).'<itunes:author>'.str_repeat('é', 256).'</itunes:author><copyright>'.str_repeat('é', 256).'</copyright>',
        );
        $details = $feed->details;
        self::assertNotNull($details);
        $cut = static fn (int $max): string => str_repeat('é', $max - 1).'…';
        self::assertSame([$cut(255), $cut(4000), $cut(255), $cut(255), 5, $cut(128), 30, $cut(128)], [$details->title, $details->description, $details->author, $details->copyright, \count($details->funding), $details->funding[0]->label, \count($details->persons), $details->persons[0]->name]);
        self::assertSame([$cut(255), $cut(20_000), 30], [$feed->items[0]->details->title, $feed->items[0]->details->notes, \count($feed->items[0]->details->persons)]);
        self::assertSame($cut(20_000), self::item('<description>&lt;p&gt; &lt;/p&gt;'.str_repeat('é', 20_001).'</description>')->details->notes);
        self::assertSame([str_repeat('é', 128), str_repeat('é', 128)], [self::item('<podcast:person> '.str_repeat('é', 128).' </podcast:person>')->details->persons[0]->name, self::feed('', self::CHANNEL.'<podcast:funding url="https://give.example/"> '.str_repeat('é', 128).' </podcast:funding>')->details?->funding[0]->label]);
        self::assertSame(str_repeat('é', 255), self::item('<title>'.str_repeat('é', 255).'</title>')->details->title);
        self::assertSame(str_repeat('é', 253).'…', self::item('<title>'.str_repeat('é', 253).'  '.str_repeat('é', 9).'</title>')->details->title);
    }

    public function testAnItemWithoutWhatAnEpisodeNeedsIsSkipped(): void
    {
        $title = '<title>A</title>';
        $long = str_repeat('é', 256);
        $feed = self::feed(implode('', array_map(static fn (string $item): string => '<item>'.$item.'</item>', [
            $title.self::DATE,
            $title.self::DATE.'<enclosure url="https://127.0.0.1/a.mp3" type="audio/mpeg"/>',
            $title.self::DATE.'<enclosure url="https://cdn.example/a.mp4" type="video/mp4"/>',
            $title.self::DATE.'<enclosure url="https://cdn.example/a.opus" type="audio/ogg"/>',
            $title.self::ENCLOSURE,
            self::DATE.self::ENCLOSURE,
            '<title>'.$long.'</title>',
            $title.self::DATE.self::ENCLOSURE,
        ])));
        self::assertEquals([
            new SkippedItem('A', Refusal::AudioMissing),
            new SkippedItem('A', Refusal::Link),
            new SkippedItem('A', Refusal::AudioType),
            new SkippedItem('A', Refusal::AudioType),
            new SkippedItem('A', Refusal::PublishedAt),
            new SkippedItem('', Refusal::Line),
            new SkippedItem(str_repeat('é', 254).'…', Refusal::AudioMissing),
        ], $feed->skipped);
        self::assertCount(1, $feed->items);
    }

    public function testTheGuidIsKeptToTheLetterOrIsTheAddressAsWritten(): void
    {
        self::assertSame('https://CDN.example/A.mp3', self::item('<enclosure url=" https://CDN.example/A.mp3 " type="audio/mpeg"/>', false)->guid);
        self::assertSame('Ab', self::item('<guid>Ab</guid>')->guid);
        self::assertSame('https://cdn.example/A.mp3', self::item('<enclosure url=" https://CDN.example/A.mp3 " type="audio/mpeg"/>', false)->audio);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function dates(): iterable
    {
        yield 'an offset' => ['Mon, 01 Mar 2027 08:00:00 -0500', '2027-03-01 13:00:00'];
        yield 'GMT' => ['Mon, 01 Mar 2027 08:00:00 GMT', '2027-03-01 08:00:00'];
        yield 'EST' => ['Mon, 01 Mar 2027 08:00:00 EST', '2027-03-01 13:00:00'];
        yield 'without the day' => ['1 Mar 2027 08:00:00 +0000', '2027-03-01 08:00:00'];
        yield 'without the seconds' => ['Mon, 1 Mar 2027 08:00 +0000', '2027-03-01 08:00:00'];
        yield 'another day than its own' => ['Sunday, 01 Mar 2027 08:00:00 +0000', '2027-03-01 08:00:00'];
        yield 'a day with a point' => ['Mon., 01 Mar 2027 08:00:00 +0000', '2027-03-01 08:00:00'];
        yield 'a year of two digits' => ['05 Oct 17 10:00:00 GMT', '2017-10-05 10:00:00'];
        yield 'two digits, no seconds' => ['05 Oct 17 10:00 GMT', '2017-10-05 10:00:00'];
        yield 'the last century' => ['05 Oct 99 10:00:00 GMT', '1999-10-05 10:00:00'];
        yield 'RFC 3339' => ['2027-03-01T08:00:00-05:00', '2027-03-01 13:00:00'];
        yield 'RFC 3339, milliseconds' => ['2027-03-01T08:00:00.250Z', '2027-03-01 08:00:00'];
        yield 'none' => ['', null];
        yield 'a day that does not exist' => ['31 Feb 2027 08:00:00 GMT', null];
        yield 'another language' => ['lun., 01 mars 2027 08:00:00 GMT', null];
        yield 'words' => ['yesterday', null];
    }

    #[DataProvider('dates')]
    public function testTheDateOfAnEpisode(string $written, ?string $expected): void
    {
        $feed = self::feed('<item><title>A</title>'.self::ENCLOSURE.'<pubDate>'.$written.'</pubDate></item>');
        self::assertSame($expected, ($feed->items[0] ?? null)?->publishedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function durations(): iterable
    {
        foreach (['3723' => 3723, '62:03' => 3723, '1:02:03' => 3723, '3723.5' => 3723, '1' => 1, '604800' => 604_800, '168:00:00' => 604_800, '604801' => null, '0' => null, '00:00' => null, '' => null, '1h' => null, '-5' => null, '1:2:3:4' => null, '1234567' => null] as $written => $seconds) {
            yield '"'.$written.'"' => [(string) $written, null === $seconds ? null : $seconds * 1000];
        }
    }

    #[DataProvider('durations')]
    public function testTheDurationOfAnEpisode(string $written, ?int $expected): void
    {
        self::assertSame($expected, self::item('<itunes:duration>'.$written.'</itunes:duration>')->duration);
    }

    /**
     * @return iterable<string, array{string, AudioFormat}>
     */
    public static function formats(): iterable
    {
        yield 'MP3' => ['url="https://cdn.example/a" type="audio/mpeg"', AudioFormat::Mp3];
        yield 'M4A' => ['url="https://cdn.example/a" type="audio/x-m4a"', AudioFormat::Aac];
        yield 'audio/m4a' => ['url="https://cdn.example/a" type=" Audio/M4A "', AudioFormat::Aac];
        yield 'its type before its name' => ['url="https://cdn.example/a.m4a" type="audio/mpeg"', AudioFormat::Mp3];
        yield 'by its name, MP3' => ['url="https://cdn.example/x/a.MP3?y=a.m4a" type="application/octet-stream"', AudioFormat::Mp3];
        yield 'by its name, M4A' => ['url="https://cdn.example/a.m4a"', AudioFormat::Aac];
    }

    #[DataProvider('formats')]
    public function testTheFormatOfTheAudio(string $attributes, AudioFormat $expected): void
    {
        self::assertSame($expected, self::item('<enclosure '.$attributes.'/>', false)->format);
    }

    public function testWhatTheFeedDoesNotSayIsNotKnown(): void
    {
        foreach (['', 'length="0"', 'length="-1"', 'length="12a"'] as $length) {
            self::assertNull(self::item('<enclosure url="https://cdn.example/a.mp3" '.$length.'/>', false)->bytes);
        }

        self::assertSame(1, self::item('<enclosure url="https://cdn.example/a.mp3" length=" 1 "/>', false)->bytes);
        $item = self::item('');
        self::assertSame([null, null, null, null, null, EpisodeType::Full, null, [], null], [$item->details->notes, $item->details->season, $item->details->number, $item->details->explicit, $item->details->image, $item->details->type, $item->duration, $item->transcripts, $item->chapters]);

        foreach (['0', '100000', '1.5', 'three', '99999999999'] as $number) {
            self::assertNull(self::item('<itunes:episode>'.$number.'</itunes:episode>')->details->number);
        }

        self::assertSame([4, 5], [self::item('<podcast:season>4</podcast:season>')->details->season, self::item('<podcast:episode>5</podcast:episode>')->details->number]);
        self::assertSame([true, true, false, false, false, null], array_map(static fn (string $said): ?bool => self::item('<itunes:explicit>'.$said.'</itunes:explicit>')->details->explicit, ['true', 'Explicit', 'false', 'no', 'Clean', 'maybe']));
        self::assertSame('B', self::feed('<item><itunes:title>B</itunes:title>'.self::ENCLOSURE.self::DATE.'</item>')->items[0]->details->title);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function notes(): iterable
    {
        yield 'plain text' => ["a\r\nb\rc", "a\nb\nc"];
        yield 'entities' => ['a &amp; b &lt;3&nbsp;c', 'a & b <3 c'];
        yield 'quotes' => ['it&apos;s &quot;a&quot;&#39;', 'it\'s "a"\''];
        yield 'paragraphs' => ["<p>a</p>\n\n<p>b<br/>\nc<BR>d</p>\n\n\n\n", "a\n\nb\nc\nd"];
        yield 'a list' => ['<ul><li class="x">a</li><li>b</li></ul>c', "- a\n- b\n\nc"];
        yield 'headings' => ['<h2>a</h2>b<div>c</div>d', "a\n\nbc\n\nd"];
        yield 'a link' => ["<a href='https://ada.example/'>Ada</a>", 'Ada (https://ada.example/)'];
        yield 'a link named by its address' => ['<a href="https://ada.example/"> https://ada.example/ </a>', 'https://ada.example/'];
        yield 'a link named by its address, a space in it' => ['<a href="https://ada.example/ ">https://ada.example/</a>', 'https://ada.example/'];
        yield 'a link without words' => ['<a href="https://ada.example/"> </a>', 'https://ada.example/'];
        yield 'a script' => ['a<script>b</script>', 'ab'];
        yield 'nothing left' => ['<p> </p>', null];
    }

    #[DataProvider('notes')]
    public function testTheNotesBecomePlainText(string $html, ?string $expected): void
    {
        self::assertSame($expected, self::item('<description><![CDATA['.$html.']]></description>')->details->notes);
    }

    public function testTheRichNotesAreKeptBesideThePlainOnes(): void
    {
        $encoded = '<content:encoded><![CDATA[<p>All of <a href="https://ada.example/">it</a></p><script>x</script>]]></content:encoded>';
        $details = self::item('<description>Short</description>'.$encoded)->details;
        self::assertSame(['Short', '<p>All of <a href="https://ada.example/">it</a></p>'], [$details->notes, $details->richNotes]);
        self::assertSame("All of it (https://ada.example/)\n\nx", self::item($encoded)->details->notes, 'the only notes there are');
        self::assertNull(self::item('<description>&lt;p&gt;Short&lt;/p&gt;</description>')->details->richNotes);
        $long = self::item('<description>Short</description><content:encoded>'.str_repeat('a', 100_001).'</content:encoded>')->details;
        self::assertSame(['Short', null], [$long->notes, $long->richNotes], 'too long, they do not stop the episode');
        self::assertSame(100_000, \strlen((string) self::item('<content:encoded>'.str_repeat('a', 100_000).'</content:encoded>')->details->richNotes));
    }

    public function testATranscriptSaysItIsCaptions(): void
    {
        $said = array_map(static fn (string $rel): bool => self::item('<podcast:transcript url="https://old.example/a" type="text/vtt" '.$rel.'/>')->transcripts[0]->captions, ['rel=" Captions "', 'rel="other"', '']);
        self::assertSame([true, false, false], $said);
    }

    /**
     * Written to be slow to read: open tags that never close, by the thousands.
     */
    public function testHostileNotesAreReadQuickly(): void
    {
        $start = hrtime(true);

        foreach (['<a href="https://a.example', '<a ', '<li ', '<br', "\n\n\n", '<a href="https://a.example">'] as $piece) {
            self::item('<description><![CDATA['.str_repeat($piece, 60_000).']]></description>');
        }

        self::assertLessThan(5.0, (hrtime(true) - $start) / 1e9);
    }

    private static function feed(string $items, string $channel = self::CHANNEL): RemoteFeed
    {
        return new FeedReader()->read('<rss xmlns:atom="http://www.w3.org/2005/Atom" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:podcast="https://podcastindex.org/namespace/1.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>'.$channel.$items.'</channel></rss>', 'https://old.example/feed');
    }

    private static function item(string $tags, bool $withAudio = true): RemoteItem
    {
        $title = str_contains($tags, '<title>') ? '' : '<title>A</title>';
        $feed = self::feed('<item>'.$title.self::DATE.($withAudio ? self::ENCLOSURE : '').$tags.'</item>');

        return $feed->items[0] ?? self::fail('Skipped: '.($feed->skipped[0]->refusal->value ?? 'nothing'));
    }
}
