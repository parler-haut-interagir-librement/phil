<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit\Feed;

use DateTimeImmutable;
use Phil\FeedBundle\Domain\ValueObject\Channel;
use Phil\FeedBundle\Domain\ValueObject\FeedItem;
use Phil\FeedBundle\Domain\ValueObject\FeedQuery;
use Phil\Publishing\Contract\PageEvent;
use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Category;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\Feed\ReleaseNotesFeed;
use Phil\ReleaseNotes\InMemoryReleaseNotesStore;
use Phil\ReleaseNotes\NoteLine;
use Phil\ReleaseNotes\ReleaseNote;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReleaseNotesFeed::class)]
final class ReleaseNotesFeedTest extends TestCase
{
    private InMemoryReleaseNotesStore $store;

    private Channel $channel;

    private ReleaseNotesFeed $feed;

    protected function setUp(): void
    {
        $this->store = new InMemoryReleaseNotesStore();
        $this->channel = new Channel('Quoi de neuf', Url::fromString('https://example.org/quoi-de-neuf'), language: 'fr-CA');
        $this->feed = new ReleaseNotesFeed($this->store, 'release-notes-fr', 'fr_CA', $this->channel);
    }

    public function testItIsTheFeedItIsNamedWithTheChannelGiven(): void
    {
        self::assertSame('release-notes-fr', $this->feed->name());
        self::assertSame($this->channel, $this->feed->channel());
    }

    public function testEachNoteForMembersIsAnEntryOfItsCategoryNewestFirst(): void
    {
        $older = $this->note('Les sondages ont une date de fin.', Category::Improved, '2026-11-01 09:00');
        $newer = $this->note('Les [membres](/doc) reçoivent un résumé.', Category::New, '2026-12-01 09:00');
        $this->note('La purge des journaux est réglable.', Category::New, '2026-12-02 09:00', Audience::Admins);
        $this->store->add(new ReleaseNote(new NoteLine('Polls end.'), 'en', new DateTimeImmutable('2026-12-03 09:00 UTC')));

        $page = $this->feed->items(new FeedQuery(10));

        self::assertFalse($page->hasNextPage);
        self::assertSame(['Les [membres](/doc) reçoivent un résumé.', 'Les sondages ont une date de fin.'], array_map(static fn (FeedItem $item): string => $item->title, $page->items));
        $item = $page->items[0];
        self::assertSame('https://example.org/quoi-de-neuf#note-'.$newer->id, $item->id);
        self::assertSame('https://example.org/quoi-de-neuf#note-'.$newer->id, $item->url->toString());
        self::assertEquals($newer->publishedAt, $item->published);
        self::assertSame('new', $item->categories[0]->term);
        self::assertCount(1, $item->categories);
        self::assertSame('fr-CA', $item->language);
        self::assertSame('improved', $page->items[1]->categories[0]->term);
        self::assertSame('https://example.org/quoi-de-neuf#note-'.$older->id, $page->items[1]->id);
    }

    public function testAPageSaysWhetherAnOlderOneFollows(): void
    {
        foreach (range(1, 5) as $day) {
            $this->note('Note '.$day, Category::Fixed, \sprintf('2026-12-%02d 09:00', $day));
        }

        $first = $this->feed->items(new FeedQuery(2));
        $second = $this->feed->items(new FeedQuery(2, 2));
        $last = $this->feed->items(new FeedQuery(2, 3));
        $exact = $this->feed->items(new FeedQuery(5));

        self::assertSame(['Note 5', 'Note 4'], array_map(static fn (FeedItem $item): string => $item->title, $first->items));
        self::assertTrue($first->hasNextPage);
        self::assertSame(['Note 3', 'Note 2'], array_map(static fn (FeedItem $item): string => $item->title, $second->items));
        self::assertTrue($second->hasNextPage);
        self::assertSame(['Note 1'], array_map(static fn (FeedItem $item): string => $item->title, $last->items));
        self::assertFalse($last->hasNextPage);
        self::assertCount(5, $exact->items);
        self::assertFalse($exact->hasNextPage);
    }

    public function testAPageReadsTheNotesBeforeItAndOneMoreOnly(): void
    {
        $store = new class implements ReleaseNotesStore {
            /** @var list<int> */
            public array $limits = [];

            public function add(ReleaseNote $note): bool
            {
                return true;
            }

            public function latest(string $locale, array $audiences, int $limit): array
            {
                $this->limits[] = $limit;

                return [];
            }

            public function countSince(string $locale, array $audiences, ?DateTimeImmutable $since): int
            {
                return 0;
            }
        };
        $feed = new ReleaseNotesFeed($store, 'release-notes-fr', 'fr', $this->channel);

        $feed->items(new FeedQuery(10));
        $feed->items(new FeedQuery(10, 3));

        self::assertSame([11, 31], $store->limits);
    }

    public function testNoPageOfPhilPublishingChangesTheFeed(): void
    {
        $page = self::createStub(PageEvent::class);

        self::assertFalse($this->feed->includes($page));
    }

    public function testAMalformedLocaleIsRefused(): void
    {
        $this->expectException(InvalidReleaseNote::class);

        new ReleaseNotesFeed($this->store, 'release-notes', 'fr-CA', $this->channel);
    }

    private function note(string $text, Category $category, string $at, Audience $audience = Audience::Members): ReleaseNote
    {
        $note = new ReleaseNote(new NoteLine($text, $category, $audience), 'fr_CA', new DateTimeImmutable($at.' UTC'));
        $this->store->add($note);

        return $note;
    }
}
