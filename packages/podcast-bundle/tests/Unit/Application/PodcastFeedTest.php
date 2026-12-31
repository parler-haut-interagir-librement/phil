<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Phil\Audio\AudioFormat;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Infrastructure\Http\RoutedPodcastUrls;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PodcastFeed::class)]
#[CoversClass(RoutedPodcastUrls::class)]
final class PodcastFeedTest extends WorldTestCase
{
    /**
     * The whole of a feed, as a directory reads it: every tag, and their order.
     */
    public function testTheFeedOfAnEverydayPodcast(): void
    {
        $person = new Person('Ada', 'guest', 'cast', 'https://ada.example/', 'https://ada.example/a.png');
        $show = $this->world->podcast(details: new ShowDetails("Tom & <Jerry>'s", "One\nTwo & <b>", 'fr-CA', 'Ada', 'https://site.example/c.png', [new Category('Leisure', 'Games'), new Category('History')], true, ShowType::Serial, 'https://ada.example/', '© Ada', [new Funding('https://give.example/', 'Give')], [$person], false));
        $id = $this->world->published('one', new EpisodeDetails('One', "A\nB <i>", EpisodeType::Bonus, 2, 3, false, 'https://site.example/i.png', [new Person('Bob')]), '2027-03-01 08:00 -05:00')->id;
        $this->world->texts->saveTranscript($id, 'fr', "WEBVTT\n\n00:00.000 --> 00:01.000\nAllo\n", TranscriptFormat::WebVtt);
        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);

        $base = 'https://site.example/podcasts/show';

        self::assertSame(<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:podcast="https://podcastindex.org/namespace/1.0">
              <channel>
                <title>Tom &amp; &lt;Jerry&gt;'s</title>
                <link>https://ada.example/</link>
                <description>One&lt;br&gt;
            Two &amp;amp; &amp;lt;b&amp;gt;</description>
                <language>fr-ca</language>
                <lastBuildDate>Sat, 20 Mar 2027 12:00:00 +0000</lastBuildDate>
                <copyright>© Ada</copyright>
                <atom:link rel="self" type="application/rss+xml" href="{$base}/feed.xml"/>
                <itunes:author>Ada</itunes:author>
                <itunes:type>serial</itunes:type>
                <itunes:image href="https://site.example/c.png"/>
                <itunes:explicit>true</itunes:explicit>
                <itunes:category text="Leisure">
                  <itunes:category text="Games"/>
                </itunes:category>
                <itunes:category text="History"/>
                <podcast:guid>{$show->guid}</podcast:guid>
                <podcast:locked>no</podcast:locked>
                <podcast:funding url="https://give.example/">Give</podcast:funding>
                <podcast:person role="guest" group="cast" img="https://ada.example/a.png" href="https://ada.example/">Ada</podcast:person>
                <item>
                  <title>One</title>
                  <link>{$base}/episodes/one</link>
                  <guid isPermaLink="false">{$id}</guid>
                  <pubDate>Mon, 01 Mar 2027 13:00:00 +0000</pubDate>
                  <description>A&lt;br&gt;
            B &amp;lt;i&amp;gt;</description>
                  <enclosure url="{$base}/episodes/one/audio.mp3" length="1440000" type="audio/mpeg"/>
                  <itunes:duration>90</itunes:duration>
                  <itunes:episodeType>bonus</itunes:episodeType>
                  <itunes:explicit>false</itunes:explicit>
                  <itunes:season>2</itunes:season>
                  <itunes:episode>3</itunes:episode>
                  <itunes:image href="https://site.example/i.png"/>
                  <podcast:transcript url="{$base}/episodes/one/transcript.fr.vtt" type="text/vtt" language="fr"/>
                  <podcast:transcript url="{$base}/episodes/one/transcript.fr.srt" type="application/x-subrip" language="fr"/>
                  <podcast:transcript url="{$base}/episodes/one/transcript.fr.json" type="application/json" language="fr"/>
                  <podcast:chapters url="{$base}/episodes/one/chapters.json" type="application/json+chapters"/>
                  <podcast:person role="host" group="cast">Bob</podcast:person>
                </item>
              </channel>
            </rss>

            XML, $this->world->feed->write($show));
    }

    public function testThePublicFeedSaysNothingOfTheOthers(): void
    {
        $show = $this->world->podcast();
        $this->world->published();
        $this->world->reserved('whisper');
        $this->world->draft('draft');
        $this->world->published('soon', at: '2027-04-01');

        $xml = $this->world->feed->write($show);
        self::assertSame(['One'], $this->texts($xml, '//item/title'));

        foreach (['whisper', 'draft', 'soon', 'subscriber', 'private', 'owner', 'itunes:block', 'new-feed-url'] as $hidden) {
            self::assertStringNotContainsStringIgnoringCase($hidden, $xml);
        }

        self::assertSame(['yes'], $this->texts($xml, '//podcast:locked'));
        self::assertSame(['https://site.example/podcasts/show'], $this->texts($xml, '/rss/channel/link'));
    }

    public function testAPrivateFeedHoldsThemAllWithItsToken(): void
    {
        $show = $this->world->podcast(details: new ShowDetails('The Show', 'a', 'en', 'Ada', 'https://site.example/c.png', [new Category('History')], locked: false));
        $this->world->published();
        $id = $this->world->reserved()->id;
        $this->world->texts->saveTranscript($id, 'fr', "WEBVTT\n\n00:00.000 --> 00:01.000\nAllo\n", TranscriptFormat::WebVtt);
        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);

        $token = $this->world->token();
        $xml = $this->world->feed->write($show, $token);

        self::assertCount(2, $this->texts($xml, '/rss/channel/item/title'), 'one beside the other');
        self::assertSame(['application/x-subrip', 'text/vtt'], array_map(PodcastFeed::transcriptType(...), [TranscriptFormat::Srt, TranscriptFormat::WebVtt]));
        self::assertSame([[], ['Yes'], ['yes']], [$this->texts($xml, '//podcast:guid'), $this->texts($xml, '//itunes:block'), $this->texts($xml, '//podcast:locked')]);
        self::assertSame(['Secret' => 'https://site.example/podcasts/show', 'One' => 'https://site.example/podcasts/show/episodes/one'], array_combine($this->texts($xml, '//item/title'), $this->texts($xml, '//item/link')));
        $private = 'https://site.example/podcasts/show/private/'.$token.'/';
        self::assertSame([
            $private.'feed.xml',
            $private.'episodes/secret/audio.mp3',
            $private.'episodes/secret/transcript.fr.vtt',
            $private.'episodes/secret/transcript.fr.srt',
            $private.'episodes/secret/transcript.fr.json',
            $private.'episodes/secret/chapters.json',
            $private.'episodes/one/audio.mp3',
        ], $this->texts($xml, '//atom:link/@href | //enclosure/@url | //podcast:transcript/@url | //podcast:chapters/@url'));
    }

    public function testAPodcastThatCameFromElsewhereSaysItsNewAddress(): void
    {
        $show = new Podcast('01a2afb6-1e0b-7b55-88f5-c554316961c1', 'moved', '917393e3-1b1e-5cef-ace4-edaa54e1f810', World::show(), $this->world->clock->now(), 'https://old.example/feed');
        $this->world->podcastRows->add($show);
        self::assertSame(['https://site.example/podcasts/moved/feed.xml'], $this->texts($this->world->feed->write($show), '//itunes:new-feed-url'));
        self::assertSame([], $this->texts($this->world->feed->write($show, $this->world->token(show: 'moved')), '//itunes:new-feed-url'));
    }

    public function testWhatXmlCannotSayIsLeftOut(): void
    {
        $show = $this->world->podcast(details: World::show("a ]]> \u{FFFE}b 🎲"));
        $this->world->published('one', new EpisodeDetails("\u{FFFF}Émile & \"Zoé\"", "x\ty"));
        $xml = $this->world->feed->write($show);
        self::assertSame(['a ]]> b 🎲'], $this->texts($xml, '/rss/channel/title'));
        self::assertSame(['Émile & "Zoé"'], $this->texts($xml, '//item/title'));
        self::assertSame(["x\ty"], $this->texts($xml, '//item/description'));
    }

    public function testTheRichNotesAreInTheirOwnTag(): void
    {
        $this->world->published('plain', new EpisodeDetails('Plain', 'Text'), '2027-03-01');
        $show = $this->world->podcast();
        $token = $this->world->token();
        self::assertStringNotContainsString('content', $this->world->feed->write($show), 'without rich notes, nothing says so');

        $html = '<p>See <a href="https://ada.example/">]]&gt; Ada</a> 🎲</p>';
        $this->world->published('rich', new EpisodeDetails('Rich', 'See Ada', richNotes: $html.'<script>x</script>'), '2027-03-03');
        $this->world->published('only', new EpisodeDetails('Only', richNotes: $html), '2027-03-02');

        foreach ([null, $token] as $feed) {
            $xml = $this->world->feed->write($show, $feed);
            self::assertStringContainsString(' xmlns:podcast="https://podcastindex.org/namespace/1.0" xmlns:content="http://purl.org/rss/1.0/modules/content/">', $xml);
            self::assertSame([$html, $html], $this->texts($xml, '//item/content:encoded'));
            self::assertSame(['See Ada', $html, 'Text'], $this->texts($xml, '//item/description'));
            self::assertSame([$html], $this->texts($xml, '//item[1]/description/following-sibling::*[1]'));
        }
    }

    /**
     * Among the episodes for the subscribers only, they change nothing of the public feed.
     */
    public function testTheRichNotesOfTheSubscribersStayInTheirFeed(): void
    {
        $this->world->published('secret', new EpisodeDetails('Secret', audience: Audience::Subscribers, richNotes: '<p>Hidden</p>'));
        $this->world->published();

        $show = $this->world->podcast();
        self::assertStringNotContainsString('content', $this->world->feed->write($show));
        self::assertSame(['<p>Hidden</p>'], $this->texts($this->world->feed->write($show, $this->world->token()), '//content:encoded'));
    }

    public function testOnlyCaptionsSayTheyAre(): void
    {
        $id = $this->world->published()->id;
        $said = "WEBVTT\n\n00:00.000 --> 00:01.000\n[a bell] Hello\n";
        $this->world->texts->saveTranscript($id, 'en', $said, TranscriptFormat::WebVtt, true);
        $this->world->texts->saveTranscript($id, 'fr', $said, TranscriptFormat::WebVtt);

        $captions = fn (): array => $this->texts($this->world->feed->write($this->world->podcast()), '//podcast:transcript[@rel="captions"]/@url');
        $base = 'https://site.example/podcasts/show/episodes/one/transcript.';
        self::assertSame([$base.'en.vtt', $base.'en.srt', $base.'en.json'], $captions());
        self::assertSame([$id => ['en' => true, 'fr' => false]], $this->world->episodeRows->captionsByLanguage([$id]));
        $this->world->texts->saveTranscript($id, 'en', $said, TranscriptFormat::WebVtt);
        $this->world->texts->saveTranscript($id, 'fr', $said, TranscriptFormat::WebVtt, true);
        self::assertSame([$base.'fr.vtt', $base.'fr.srt', $base.'fr.json'], $captions(), 'the one kept in its place says it anew');
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function durations(): iterable
    {
        yield 'a millisecond' => [1, '1'];
        yield 'rounded down' => [2_499, '2'];
        yield 'rounded up' => [2_500, '3'];
    }

    #[DataProvider('durations')]
    public function testTheDurationIsInWholeSeconds(int $milliseconds, string $expected): void
    {
        $id = $this->world->published()->id;
        $this->world->audio->keep($id, $this->world->file(Audio::mp4()), $milliseconds);
        $xml = $this->world->feed->write($this->world->podcast());
        self::assertSame([$expected, 'audio/x-m4a'], $this->texts($xml, '//itunes:duration | //enclosure/@type', sorted: true));
    }

    public function testAnEpisodeWithoutNotesIsDescribedByItsTitle(): void
    {
        $this->world->published('one', new EpisodeDetails('A & B'));
        $this->world->podcasts->update($this->world->podcast()->id, World::show(explicit: true));

        $xml = $this->world->feed->write($this->world->podcast());
        self::assertSame(['A &amp; B'], $this->texts($xml, '//item/description'));
        self::assertSame(['true'], $this->texts($xml, '//item/itunes:explicit'), 'as the podcast says');
        self::assertSame([], $this->texts($xml, '//item/itunes:season | //item/itunes:episode | //item/itunes:image | //copyright'));
    }

    public function testTheFeedHoldsTheNewestEpisodes(): void
    {
        $this->enter(new World(items: 2));
        $show = $this->world->podcast();

        foreach (['2027-01-01', '2027-03-01', '2027-02-01'] as $index => $date) {
            $this->world->published('e'.$index, at: $date);
        }

        self::assertSame(['E1', 'E2'], $this->texts($this->world->feed->write($show), '//item/title'));
    }

    public function testTheLastChangeIsTheLatestOfAll(): void
    {
        $show = $this->world->podcast();
        $built = fn (): array => $this->texts($this->world->feed->write($show), '//lastBuildDate');
        self::assertSame(['Sat, 20 Mar 2027 12:00:00 +0000'], $built());
        $id = $this->world->published('one', at: '2027-03-20 14:00 UTC')->id;
        $this->world->published('older', at: '2027-01-01');
        $this->world->clock->modify('2027-03-20 15:00 UTC');
        self::assertSame(['Sat, 20 Mar 2027 14:00:00 +0000'], $built(), 'when an episode came out by itself');
        $this->world->audio->link($id, 'https://cdn.example/b.mp3', AudioFormat::Mp3, 1, 1);
        self::assertSame(['Sat, 20 Mar 2027 15:00:00 +0000'], $built());
        $this->world->clock->modify('2027-03-20 16:00 UTC');
        $this->world->podcasts->update($show->id, World::show());
        self::assertSame(['Sat, 20 Mar 2027 16:00:00 +0000'], $built());
    }

    /**
     * @return list<string>
     */
    private function texts(string $xml, string $path, bool $sorted = false): array
    {
        self::assertNotSame('', $xml);
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xml));
        $query = new DOMXPath($document);

        foreach (['atom' => PodcastFeed::ATOM, 'itunes' => PodcastFeed::ITUNES, 'podcast' => PodcastFeed::PODCAST, 'content' => PodcastFeed::CONTENT] as $prefix => $uri) {
            $query->registerNamespace($prefix, $uri);
        }

        $texts = [];
        $nodes = $query->query($path);
        self::assertInstanceOf(DOMNodeList::class, $nodes);

        foreach ($nodes as $node) {
            $texts[] = (string) $node->nodeValue;
        }

        if ($sorted) {
            sort($texts);
        }

        self::assertInstanceOf(DOMElement::class, $document->documentElement);

        return $texts;
    }
}
