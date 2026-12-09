<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit;

use DateTimeImmutable;
use Phil\FeedImport\EntryDraft;
use Phil\FeedImport\Exception\InvalidLimits;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\FeedImport\Feed\RejectedEntry;
use Phil\FeedImport\FeedImporter;
use Phil\FeedImport\Html\EntryHtml;
use Phil\FeedImport\ImportOutcome;
use Phil\FeedImport\ImportRules;
use Phil\FeedImport\Source\FailureKind;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\Fetched;
use Phil\FeedImport\Source\FetchValidators;
use Phil\FeedImport\State\RefreshPolicy;
use Phil\FeedImport\State\SourceState;
use Phil\FeedImport\Tests\Double\InMemorySourceStateStore;
use Phil\FeedImport\Tests\Double\QueuedFeedFetcher;
use Phil\FeedImport\WebSubHint;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\Level;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(FeedImporter::class)]
#[CoversClass(ImportOutcome::class)]
#[CoversClass(EntryDraft::class)]
#[CoversClass(ImportRules::class)]
#[CoversClass(WebSubHint::class)]
#[CoversClass(InvalidLimits::class)]
final class FeedImporterTest extends TestCase
{
    private InMemorySourceStateStore $states;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->states = new InMemorySourceStateStore();
        $this->clock = new MockClock('2026-12-05 12:00:00 UTC');
    }

    /**
     * @param list<Fetched|SourceUnavailable> $answers
     */
    private function importer(array $answers, ImportRules $rules = new ImportRules(), ?HtmlPurifier $purifier = null, FeedReader $reader = new FeedReader()): FeedImporter
    {
        return new FeedImporter(new QueuedFeedFetcher($answers), $this->states, new EntryHtml($purifier ?? SanitizerPurifier::defaultPolicies()), $this->clock, $reader, new RefreshPolicy(), $rules);
    }

    private function source(): FeedSource
    {
        return FeedSource::of('library', 'https://library.example.org/news/feed.xml?token=secret');
    }

    private function body(string $xml, ?FetchValidators $validators = null): Fetched
    {
        return Fetched::body($xml, Url::fromString('https://library.example.org/news/feed.xml'), $validators ?? new FetchValidators());
    }

    /**
     * @param array<string, string> $items by guid, the title
     */
    private function rss(array $items, string $channel = ''): string
    {
        $xml = '';

        foreach ($items as $guid => $item) {
            $xml .= '<item>'.(str_starts_with($guid, '#') ? '' : '<guid isPermaLink="false">'.$guid.'</guid>').$item.'</item>';
        }

        return '<rss xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>News</title>'.$channel.$xml.'</channel></rss>';
    }

    /**
     * @param list<EntryDraft> $drafts
     *
     * @return list<?string>
     */
    private function titles(array $drafts): array
    {
        return array_map(static fn (EntryDraft $draft): ?string => $draft->title, $drafts);
    }

    public function testTheFirstReadImportsTheEntriesOldestFirst(): void
    {
        $fixture = (string) file_get_contents(__DIR__.'/../Fixtures/rss2.xml');
        $validators = new FetchValidators('"v1"');
        $outcome = $this->importer([$this->body($fixture, $validators)])->refresh($this->source());

        self::assertTrue($outcome->wasRead());
        self::assertFalse($outcome->isFailure());
        self::assertSame('The Library News', $outcome->feed?->title);
        // The note without a date comes first: the newest first, then those without a date, then the list reversed.
        self::assertSame([null, 'Reading club & tea', 'Closed on Friday'], $this->titles($outcome->added));
        self::assertSame([], $outcome->changed);
        self::assertSame(0, $outcome->skipped);
        self::assertEquals([new RejectedEntry(3, RejectedEntry::EMPTY)], $outcome->rejected);
        self::assertEquals(new WebSubHint(Url::fromString('https://hub.example.net/'), Url::fromString('https://library.example.org/news/feed.xml')), $outcome->webSub);

        $club = $outcome->added[1];
        self::assertSame('library', $club->sourceId);
        self::assertSame('id:news-42', $club->key);
        self::assertSame('news-42', $club->id);
        self::assertSame('https://library.example.org/news/reading-club', $club->link?->toString());
        self::assertSame('<p>Every <em>Tuesday</em>.</p>', $club->summaryHtml);
        self::assertSame('<p>Every <em>Tuesday</em>, <a href="https://library.example.org/news/rooms/blue">in the blue room</a>.</p><a href="https://library.example.org/img/club.jpg">The club</a>', $club->contentHtml);
        self::assertSame($club->contentHtml, $club->bodyHtml());
        self::assertSame(['desk@library.example.org (Front desk)', 'Ann Example'], $club->authors);
        self::assertSame('2026-12-01T23:30:00+00:00', $club->published?->format(\DATE_ATOM));
        self::assertNull($club->updated);
        self::assertSame(['Events', 'Clubs'], $club->categories);
        self::assertCount(1, $club->enclosures);
        self::assertSame('The library is closed.', $outcome->added[2]->bodyHtml());

        $state = $this->states->load('library');
        self::assertInstanceOf(SourceState::class, $state);
        self::assertSame($outcome->state, $state);
        self::assertSame(['id:news-42', 'id:https://library.example.org/news/closed'], \array_slice(array_keys($state->seen), 0, 2));
        self::assertCount(3, $state->seen);
        self::assertSame($validators, $state->validators);
        self::assertSame(5400, $state->ttl);
        self::assertEquals($this->clock->now(), $state->changedAt);
        self::assertSame(0, $state->unchangedReads);
    }

    public function testAnEntrySeenIsNeverImportedTwiceAndAChangedOneIsReported(): void
    {
        $importer = $this->importer([
            $this->body($this->rss(['a' => '<title>A</title>', 'b' => '<title>B</title>'])),
            $this->body($this->rss(['c' => '<title>C</title>', 'a' => '<title>A</title>', 'b' => '<title>B, corrected</title>'])),
            $this->body($this->rss(['c' => '<title>C</title>', 'a' => '<title>A</title>', 'b' => '<title>B, corrected</title>'])),
        ]);

        $importer->refresh($this->source());

        $this->clock->sleep(3600);
        $second = $importer->refresh($this->source());

        self::assertSame(['C'], $this->titles($second->added));
        self::assertSame(['B, corrected'], $this->titles($second->changed));
        self::assertSame(['id:c', 'id:a', 'id:b'], array_keys($second->state->seen));
        self::assertNull($second->webSub);

        $third = $importer->refresh($this->source());
        self::assertSame([], $third->added);
        self::assertSame([], $third->changed);
        self::assertSame(1, $third->state->unchangedReads);
        self::assertEquals(new DateTimeImmutable('2026-12-05 13:00:00 UTC'), $third->state->changedAt);
    }

    public function testAnEntryThatLeavesTheFeedIsRememberedNotRemoved(): void
    {
        $importer = $this->importer([
            $this->body($this->rss(['a' => '<title>A</title>', 'b' => '<title>B</title>'])),
            $this->body($this->rss(['c' => '<title>C</title>'])),
            $this->body($this->rss(['b' => '<title>B</title>', 'c' => '<title>C</title>'])),
        ]);

        $importer->refresh($this->source());
        self::assertSame(['id:c', 'id:a', 'id:b'], array_keys($importer->refresh($this->source())->state->seen));
        $third = $importer->refresh($this->source());

        self::assertSame([], $third->added);
        self::assertSame(['id:b', 'id:c', 'id:a'], array_keys($third->state->seen));
    }

    public function testEntriesWithoutAnIdentifierAreToldApartByTheirLink(): void
    {
        $importer = $this->importer([
            $this->body($this->rss(['#1' => '<title>A</title><link>https://library.example.org/a</link>', '#2' => '<title>A again</title><link>https://library.example.org/a</link>'])),
            $this->body($this->rss(['#1' => '<title>A</title><link>https://library.example.org/a</link>'])),
        ]);

        $first = $importer->refresh($this->source());
        self::assertSame(['A'], $this->titles($first->added));
        self::assertSame(['link:https://library.example.org/a'], array_keys($first->state->seen));
        self::assertSame([], $importer->refresh($this->source())->added);
    }

    public function testTheRulesBoundTheNewEntries(): void
    {
        $items = [];

        for ($day = 1; $day <= 5; ++$day) {
            $items['d'.$day] = \sprintf('<title>Day %d</title><pubDate>%02d Dec 2026 10:00:00 GMT</pubDate>', $day, $day);
        }

        $outcome = $this->importer([$this->body($this->rss($items))], new ImportRules(maxNew: 2))->refresh($this->source());

        self::assertSame(['Day 4', 'Day 5'], $this->titles($outcome->added));
        self::assertSame(3, $outcome->skipped);
        self::assertCount(5, $outcome->state->seen);
    }

    public function testTheRulesSkipOldEntriesButKeepThoseWithoutADate(): void
    {
        $outcome = $this->importer([$this->body($this->rss([
            'old' => '<title>Old</title><pubDate>01 Nov 2026 10:00:00 GMT</pubDate>',
            'edge' => '<title>Edge</title><pubDate>28 Nov 2026 12:00:00 GMT</pubDate>',
            'undated' => '<title>Undated</title>',
            'new' => '<title>New</title><pubDate>04 Dec 2026 10:00:00 GMT</pubDate>',
        ]))], new ImportRules(maxAgeDays: 7))->refresh($this->source());

        self::assertSame(['Undated', 'Edge', 'New'], $this->titles($outcome->added));
        self::assertSame(1, $outcome->skipped);
        self::assertCount(4, $outcome->state->seen);
    }

    public function testTheEntriesRememberedAreBounded(): void
    {
        $first = [];
        $second = [];

        for ($i = 0; $i < 150; ++$i) {
            $first['a'.$i] = '<title>A</title>';
            $second['b'.$i] = '<title>B</title>';
        }

        $importer = $this->importer([$this->body($this->rss($first)), $this->body($this->rss($second))], new ImportRules(maxNew: 1000, maxSeen: 200), reader: new FeedReader(new ReaderLimits(entries: 1000)));
        $importer->refresh($this->source());

        $seen = $importer->refresh($this->source())->state->seen;

        self::assertCount(200, $seen);
        self::assertSame('id:b0', array_key_first($seen));
        self::assertSame('id:a49', array_key_last($seen));
    }

    public function testNotModifiedChangesNothingButTheDates(): void
    {
        $validators = new FetchValidators('"v2"');
        $importer = $this->importer([$this->body($this->rss(['a' => '<title>A</title>'])), Fetched::notModified($validators)]);
        $importer->refresh($this->source());

        $outcome = $importer->refresh($this->source());

        self::assertFalse($outcome->wasRead());
        self::assertNull($outcome->feed);
        self::assertSame([], $outcome->added);
        self::assertSame($validators, $outcome->state->validators);
        self::assertSame(['id:a'], array_keys($outcome->state->seen));
        self::assertSame(1, $outcome->state->unchangedReads);
        self::assertSame($outcome->state, $this->states->load('library'));
    }

    public function testTheValidatorsOfTheLastAnswerAreSentBack(): void
    {
        $fetcher = new QueuedFeedFetcher([$this->body($this->rss([]), new FetchValidators('"v1"')), Fetched::notModified(new FetchValidators('"v1"'))]);
        $importer = new FeedImporter($fetcher, $this->states, new EntryHtml(SanitizerPurifier::defaultPolicies()), $this->clock);
        $importer->refresh($this->source());
        $importer->refresh($this->source());

        self::assertTrue($fetcher->validators[0]?->isEmpty());
        self::assertSame('"v1"', $fetcher->validators[1]?->etag);
    }

    public function testAFailureKeepsWhatWasSeenAndDatesItself(): void
    {
        $importer = $this->importer([
            $this->body($this->rss(['a' => '<title>A</title>'])),
            SourceUnavailable::status('"https://library.example.org/…"', 503, 120),
            SourceUnavailable::status('"https://library.example.org/…"', 503, 999_999_999),
        ]);
        $importer->refresh($this->source());

        $outcome = $importer->refresh($this->source());

        self::assertTrue($outcome->isFailure());
        self::assertFalse($outcome->wasRead());
        self::assertSame(['id:a'], array_keys($outcome->state->seen));
        self::assertSame(FailureKind::Status, $outcome->state->failure?->kind);
        self::assertSame(503, $outcome->state->failure->status);
        self::assertEquals($this->clock->now(), $outcome->state->failure->at);
        self::assertEquals(new DateTimeImmutable('2026-12-05 12:02:00 UTC'), $outcome->state->retryAt);
        self::assertSame(1, $outcome->state->failures);

        $third = $importer->refresh($this->source());
        self::assertEquals(new DateTimeImmutable('2026-12-12 12:00:00 UTC'), $third->state->retryAt);
        self::assertSame(2, $third->state->failures);
    }

    public function testAFailureWithoutADelayHasNoRetryMoment(): void
    {
        $outcome = $this->importer([SourceUnavailable::of(FailureKind::Unreachable, 'down')])->refresh($this->source());

        self::assertNull($outcome->state->retryAt);
        self::assertSame('down', $outcome->state->failure?->message);
        self::assertNull($outcome->state->failure->status);
    }

    /**
     * @return iterable<string, array{string, FailureKind, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'a page' => ['<html/>', FailureKind::Invalid, '"https://library.example.org/…" is not a feed the reader accepts: The document is not an RSS or Atom feed: its root element is "html".'];
        yield 'too large' => [str_repeat(' ', 1025), FailureKind::TooLarge, '"https://library.example.org/…" is not a feed the reader accepts: The feed holds 1025 bytes, more than the 1024 the reader reads.'];
    }

    #[DataProvider('unreadable')]
    public function testAFeedTheReaderRefusesIsAFailure(string $body, FailureKind $kind, string $message): void
    {
        $outcome = $this->importer([$this->body($body)], reader: new FeedReader(new ReaderLimits(bytes: 1024)))->refresh($this->source());

        self::assertTrue($outcome->isFailure());
        self::assertSame($kind, $outcome->state->failure?->kind);
        self::assertSame($message, $outcome->state->failure->message);
    }

    public function testAnEntryThePurifierRefusesIsRejectedAndRemembered(): void
    {
        $purifier = new class implements HtmlPurifier {
            public function purify(string $html, Level $level): string
            {
                if (str_contains($html, 'huge')) {
                    throw InputTooLarge::of(10, 1);
                }

                return $html;
            }
        };
        $outcome = $this->importer([$this->body($this->rss(['a' => '<title>A</title><description>fine</description>', 'b' => '<title>B</title><description>huge</description>']))], purifier: $purifier)->refresh($this->source());

        self::assertSame(['A'], $this->titles($outcome->added));
        self::assertEquals([new RejectedEntry(1, RejectedEntry::TOO_LARGE)], $outcome->rejected);
        self::assertSame(['id:a', 'id:b'], array_keys($outcome->state->seen));
    }

    public function testAChangedEntryThePurifierRefusesIsRejected(): void
    {
        $purifier = new class implements HtmlPurifier {
            public function purify(string $html, Level $level): string
            {
                return str_contains($html, 'huge') ? throw InputTooLarge::of(10, 1) : $html;
            }
        };
        $importer = $this->importer([
            $this->body($this->rss(['a' => '<title>A</title><description>fine</description>'])),
            $this->body($this->rss(['a' => '<title>A</title><description>huge</description>'])),
        ], purifier: $purifier);
        $importer->refresh($this->source());

        $outcome = $importer->refresh($this->source());

        self::assertSame([], $outcome->changed);
        self::assertEquals([new RejectedEntry(0, RejectedEntry::TOO_LARGE)], $outcome->rejected);
        self::assertSame(1, $outcome->state->unchangedReads);
    }

    public function testAFeedPushedByAHubIsImported(): void
    {
        $importer = $this->importer([$this->body($this->rss(['a' => '<title>A</title>']), new FetchValidators('"v1"'))]);
        $importer->refresh($this->source());

        $this->clock->sleep(60);
        $outcome = $importer->receive($this->source(), $this->rss(['b' => '<title>B</title><link>/b</link>', 'a' => '<title>A</title>']));

        self::assertSame(['B'], $this->titles($outcome->added));
        self::assertSame('https://library.example.org/b', $outcome->added[0]->link?->toString());
        self::assertSame('"v1"', $outcome->state->validators->etag);
        self::assertEquals(new DateTimeImmutable('2026-12-05 12:01:00 UTC'), $outcome->state->checkedAt);
        self::assertSame($outcome->state, $this->states->load('library'));
    }

    public function testAFeedPushedFirstStartsTheState(): void
    {
        $outcome = $this->importer([])->receive($this->source(), $this->rss(['a' => '<title>A</title>']));

        self::assertSame(['A'], $this->titles($outcome->added));
    }

    public function testAPushedTextThatIsNotAFeedIsRefused(): void
    {
        $this->expectException(UnreadableFeed::class);

        $this->importer([])->receive($this->source(), '<html/>');
    }

    public function testOnlyTheSourcesDueAreRead(): void
    {
        $other = FeedSource::of('other', 'https://other.example.org/feed');
        $importer = $this->importer([$this->body($this->rss(['a' => '<title>A</title>'])), $this->body($this->rss([])), $this->body($this->rss([]))]);

        self::assertCount(2, $importer->refreshDue([$this->source(), $other]));
        self::assertSame([], $importer->refreshDue([$this->source(), $other]));

        $this->clock->sleep(3600);
        $outcomes = $importer->refreshDue([$this->source()]);
        self::assertCount(1, $outcomes);
        self::assertSame('library', $outcomes[0]->state->sourceId);
    }

    public function testAHubWithoutASelfLinkGivesNoHint(): void
    {
        $outcome = $this->importer([$this->body($this->rss([], '<atom:link rel="hub" href="https://hub.example.net/"/>'))])->refresh($this->source());

        self::assertNull($outcome->webSub);
    }

    /**
     * @return iterable<string, array{int, ?int, int, string}>
     */
    public static function invalidRules(): iterable
    {
        yield 'no new entry' => [0, null, 2000, 'The new entries of a read must be between 1 and 1000, 0 given.'];
        yield 'too many new entries' => [1001, null, 2000, 'The new entries of a read must be between 1 and 1000, 1001 given.'];
        yield 'an age of zero' => [50, 0, 2000, 'The age of a new entry, in days, must be between 1 and 36500, 0 given.'];
        yield 'an age too long' => [50, 36_501, 2000, 'The age of a new entry, in days, must be between 1 and 36500, 36501 given.'];
        yield 'too few remembered' => [50, null, 99, 'The entries remembered per source must be between 100 and 10000, 99 given.'];
        yield 'too many remembered' => [50, null, 10_001, 'The entries remembered per source must be between 100 and 10000, 10001 given.'];
    }

    #[DataProvider('invalidRules')]
    public function testTheRulesAreBounded(int $maxNew, ?int $maxAgeDays, int $maxSeen, string $message): void
    {
        $this->expectException(InvalidLimits::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ImportRules($maxNew, $maxAgeDays, $maxSeen);
    }

    public function testTheRulesAcceptTheirBounds(): void
    {
        $low = new ImportRules(1, 1, 100);
        $high = new ImportRules(1000, 36_500, 10_000);

        self::assertSame([1, 1, 100], [$low->maxNew, $low->maxAgeDays, $low->maxSeen]);
        self::assertSame([1000, 36_500, 10_000], [$high->maxNew, $high->maxAgeDays, $high->maxSeen]);
        self::assertSame([50, null, 2000], [new ImportRules()->maxNew, new ImportRules()->maxAgeDays, new ImportRules()->maxSeen]);
    }

    public function testTheAddressThatAnsweredIsTheBase(): void
    {
        $moved = Fetched::body($this->rss(['a' => '<title>A</title><link>item/a</link>']), Url::fromString('https://mirror.example.org/feeds/news.xml'));
        $outcome = $this->importer([$moved])->refresh($this->source());

        self::assertSame('https://mirror.example.org/feeds/item/a', $outcome->added[0]->link?->toString());
    }

    public function testAnEntryGivenTwiceCountsOnceAndTheNextAreRead(): void
    {
        $xml = '<rss><channel><title>News</title><item><guid>a</guid><title>A</title></item><item><guid>a</guid><title>A again</title></item><item><guid>b</guid><title>B</title></item></channel></rss>';
        $outcome = $this->importer([$this->body($xml)])->refresh($this->source());

        self::assertSame(['B', 'A'], $this->titles($outcome->added));
    }

    public function testAnOutcomeWithoutAReadSkipsNothing(): void
    {
        $outcome = ImportOutcome::unchanged(new SourceState('library'));

        self::assertSame([null, [], [], 0, [], null], [$outcome->feed, $outcome->added, $outcome->changed, $outcome->skipped, $outcome->rejected, $outcome->webSub]);
    }
}
