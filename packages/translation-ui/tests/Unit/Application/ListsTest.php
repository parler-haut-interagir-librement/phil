<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\ListPlace;
use Phil\TranslationUi\Application\PublicationPage;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Application\QueuePage;
use Phil\TranslationUi\Application\ReviewQueue;
use Phil\TranslationUi\Domain\Enum\PublicationState;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\ValueObject\PublicationLine;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListPlace::class)]
#[CoversClass(PublicationPage::class)]
#[CoversClass(PublicationReport::class)]
#[CoversClass(QueuePage::class)]
#[CoversClass(ReviewQueue::class)]
final class ListsTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testFiftyTextsFitOnAPageAndTheNextOneStartsAnother(): void
    {
        $this->contents(1, 50);
        self::assertNull($this->missing()->next);
        self::assertCount(50, $this->missing()->views);

        $this->contents(1, 51);
        $page = $this->missing();
        self::assertCount(50, $page->views);
        self::assertSame([0, 50], $page->next);
        self::assertSame(['Text 50 of 0'], $this->sources($this->missing(0, 50)));
        self::assertNull($this->missing(0, 50)->next);
    }

    public function testAContentCutInTwoPagesGoesOnWhereItStopped(): void
    {
        $this->contents(2, 30);
        $page = $this->missing();

        self::assertSame([1, 20], $page->next);
        $next = $this->sources($this->missing(1, 20));
        self::assertCount(10, $next);
        self::assertSame('Text 20 of 1', $next[0]);

        $this->contents(3, 30);
        self::assertCount(40, $this->missing(1, 20)->views, 'the place in the first content does not hold for the next one');
    }

    public function testApprovingTextsOfAPageDoesNotSkipTheNextOnes(): void
    {
        $this->contents(1, 60);
        $page = $this->world->documents->all['c0'];

        foreach (range(1, 60) as $number) {
            $this->world->translate($page, 'fr', 'Texte '.$number, 'p'.$number.'/text');
        }

        $first = $this->queue()->page(LanguageTag::of('fr'), QueueFilter::ToReview);
        self::assertSame([0, 50], $first->next);

        foreach (range(1, 10) as $number) {
            $this->world->review($page, 'fr', 'p'.$number.'/text');
        }

        self::assertCount(10, $this->queue()->page(LanguageTag::of('fr'), QueueFilter::ToReview, ...$first->next)->views);
    }

    public function testFiftyContentsWithNothingAreReadAtOnce(): void
    {
        $this->contents(50, 0);
        $this->world->documents->add('last', Documents::page('Here'));
        $page = $this->missing();

        self::assertSame([[], [50, 0]], [$page->views, $page->next]);
        self::assertSame(['Here'], $this->sources($this->missing(50)));
        self::assertNull($this->missing(1)->next);
    }

    public function testTheContentsNotMeantForTheLanguageOrGoneAreLeftOut(): void
    {
        $this->world->documents->add('de', Documents::page('A'), languages: ['de']);
        $this->world->documents->add('fr', Documents::page('B'), 'fr');
        $this->world->documents->add('c', Documents::page('C'));

        self::assertSame(['C'], $this->sources($this->missing()));

        $lists = $this->world->site->references(LanguageTag::of('fr'));
        self::assertSame(['de', 'fr', 'c'], $lists);
    }

    #[DataProvider('places')]
    public function testAPlaceOutOfTheListIsNoError(int $from, int $skip, int $count): void
    {
        $this->contents(1, 2);

        self::assertCount($count, $this->missing($from, $skip)->views);
        self::assertNull($this->missing($from, $skip)->next);
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function places(): iterable
    {
        yield 'seven digits' => [1_000_000, 0, 0];
        yield 'the greatest number' => [\PHP_INT_MAX, 0, 0];
        yield 'a text far away' => [0, 1_000_000, 0];
        yield 'before the start' => [-1_000_000, -5, 2];
    }

    #[DataProvider('starts')]
    public function testThePlaceOfAPage(int $expected, int $asked, int $count): void
    {
        self::assertSame($expected, ListPlace::of($asked, $count, 25));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function starts(): iterable
    {
        yield 'the first' => [0, 0, 60];
        yield 'before' => [0, -25, 60];
        yield 'the second' => [25, 25, 60];
        yield 'any place' => [30, 30, 60];
        yield 'the last' => [50, 50, 60];
        yield 'inside the last' => [50, 55, 60];
        yield 'after' => [50, 1_000_000, 60];
        yield 'after a full page' => [25, 1_000_000, 50];
        yield 'an empty list' => [0, 1_000_000, 0];
        yield 'one content' => [0, 25, 1];
    }

    public function testTheContentsNotWhollyReadable(): void
    {
        $documents = $this->world->documents;
        $this->world->translate($documents->add('whole', Documents::page('A')), 'fr', 'Un');
        $this->world->translate($documents->add('part', Documents::page('A', 'B')), 'fr', 'Un');

        $documents->add('none', Documents::page('B'), isPublished: false);
        $documents->add('canadian', Documents::page('B'), 'fr-CA');
        $documents->add('german', Documents::page('B'), languages: ['de']);
        $documents->add('silent', Documents::page());

        $report = new PublicationReport($this->world->site, $this->world->reader);

        $page = $report->page(LanguageTag::of('fr'));
        self::assertSame([['part', PublicationState::Partial], ['none', PublicationState::None], ['german', PublicationState::NotPlanned]], $this->lines($page));
        self::assertSame([6, 0, null], [$page->read, $page->from, $page->next]);

        $page = $report->page(LanguageTag::of('fr'), true);
        self::assertSame([['none', PublicationState::None]], $this->lines($page));
        self::assertSame(1, $page->read);

        self::assertNull($report->line($documents->all['canadian'], LanguageTag::of('fr')));
    }

    public function testAContentReadThroughTheParentLanguageIsNoted(): void
    {
        $this->world->translate($this->world->page('A'), 'fr', 'Un');
        $line = new PublicationReport($this->world->site, $this->world->reader)->line($this->world->documents->all['page:1'], LanguageTag::of('fr-CA'));

        self::assertSame(PublicationState::Inherited, $line?->state);
    }

    public function testTheReportGoesPageByPage(): void
    {
        $this->contents(101, 1);
        $report = new PublicationReport($this->world->site, $this->world->reader);

        $first = $report->page(LanguageTag::of('fr'));
        self::assertSame([50, 50, 50], [\count($first->lines), $first->read, $first->next]);
        self::assertSame('c0', $first->lines[0]->document->reference);
        $second = $report->page(LanguageTag::of('fr'), from: 50);
        self::assertSame([50, 100, 'c50'], [$second->from, $second->next, $second->lines[0]->document->reference]);

        foreach ([100, 1_000_000, \PHP_INT_MAX] as $from) {
            $last = $report->page(LanguageTag::of('fr'), from: $from);
            self::assertSame([1, 100, null], [$last->read, $last->from, $last->next]);
        }

        $this->contents(50, 1);
        self::assertNull($report->page(LanguageTag::of('fr'))->next);
    }

    private function contents(int $count, int $texts): void
    {
        $this->world->documents->all = [];

        for ($place = 0; $place < $count; ++$place) {
            $this->world->documents->add('c'.$place, Documents::page(...array_map(static fn (int $text): string => 'Text '.$text.' of '.$place, 0 === $texts ? [] : range(0, $texts - 1))));
        }
    }

    private function queue(): ReviewQueue
    {
        return new ReviewQueue($this->world->site, $this->world->reader);
    }

    private function missing(int $from = 0, int $skip = 0): QueuePage
    {
        return $this->queue()->page(LanguageTag::of('fr'), QueueFilter::Missing, $from, $skip);
    }

    /**
     * @return list<string>
     */
    private function sources(QueuePage $page): array
    {
        return array_map(static fn (SegmentView $view): string => $view->segment->source, $page->views);
    }

    /**
     * @return list<array{string, PublicationState}>
     */
    private function lines(PublicationPage $page): array
    {
        return array_map(static fn (PublicationLine $line): array => [$line->document->reference, $line->state], $page->lines);
    }
}
