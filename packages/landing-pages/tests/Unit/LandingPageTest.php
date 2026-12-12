<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\Schedule;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Question;
use Phil\LandingPages\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LandingPage::class)]
#[CoversClass(InvalidLandingPage::class)]
final class LandingPageTest extends TestCase
{
    public function testAMinimalPage(): void
    {
        $page = new LandingPage('launch', ' Launch ', [new Hero('New')]);

        self::assertSame('launch', $page->slug);
        self::assertSame('Launch', $page->title);
        self::assertNull($page->description);
        self::assertEquals(new Schedule(), $page->schedule);
        self::assertFalse($page->noindex);
        self::assertNull($page->afterExpiry);
        self::assertNull($page->campaign);
        self::assertSame(['Launch', 'New'], $page->texts());
    }

    public function testTheTextsAreAList(): void
    {
        self::assertSame(['Launch', 'spring', 'New'], new LandingPage('launch', 'Launch', [new Hero('New')], campaign: 'spring')->texts());
    }

    public function testAFullPage(): void
    {
        $page = Pages::full();

        self::assertSame('Three days of games in Québec.', $page->description);
        self::assertTrue($page->noindex);
        self::assertSame('/festival', $page->afterExpiry);
        self::assertSame('festival-2027', $page->campaign);
        self::assertCount(6, $page->sections);
        self::assertSame(['Festival 2027', 'Three days of games in Québec.', 'festival-2027', 'Play with us', "Three days,\nthree hundred tables.", 'Register', 'The main hall'], \array_slice($page->texts(), 0, 7));
    }

    public function testTheAdministrationReordersTheSections(): void
    {
        $page = Pages::full();
        $reordered = $page->withSections(array_reverse($page->sections));

        self::assertSame(array_reverse($page->sections), $reordered->sections);
        self::assertSame($page->slug, $reordered->slug);
        self::assertSame($page->title, $reordered->title);
        self::assertSame($page->description, $reordered->description);
        self::assertSame($page->schedule, $reordered->schedule);
        self::assertSame($page->noindex, $reordered->noindex);
        self::assertSame($page->afterExpiry, $reordered->afterExpiry);
        self::assertSame($page->campaign, $reordered->campaign);
    }

    public function testAPageIsIndexableWhenLiveAndNotLeftOut(): void
    {
        $schedule = new Schedule(new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-02-01'));
        $page = new LandingPage('launch', 'Launch', [new Hero('New')], schedule: $schedule);
        $live = new DateTimeImmutable('2027-01-15');

        self::assertTrue($page->isIndexableAt($live));
        self::assertFalse($page->isIndexableAt(new DateTimeImmutable('2026-12-31')));
        self::assertFalse($page->isIndexableAt(new DateTimeImmutable('2027-02-01')));
        self::assertFalse(new LandingPage('launch', 'Launch', [new Hero('New')], schedule: $schedule, noindex: true)->isIndexableAt($live));
    }

    #[DataProvider('slugs')]
    public function testASlugIsWordsJoinedByDashes(string $slug): void
    {
        self::assertSame($slug, Pages::minimal($slug)->slug);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function slugs(): iterable
    {
        yield 'one word' => ['launch'];
        yield 'words' => ['festival-2027-spring'];
        yield 'longest' => [str_repeat('a', 100)];
    }

    #[DataProvider('refusedSlugs')]
    public function testASlugIsLowercaseWords(string $slug): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The slug of a page is up to 100 lowercase letters and digits, in words joined by "-".'));

        Pages::minimal($slug);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSlugs(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Launch'];
        yield 'leading dash' => ['-launch'];
        yield 'trailing dash' => ['launch-'];
        yield 'double dash' => ['a--b'];
        yield 'slash' => ['a/b'];
        yield 'trailing line break' => ["launch\n"];
        yield 'too long' => [str_repeat('a', 101)];
    }

    public function testAPageHoldsASection(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('A page holds at least one section.'));

        new LandingPage('launch', 'Launch', []);
    }

    /**
     * @param Closure(): mixed $build
     */
    #[DataProvider('refusedParts')]
    public function testEveryPartIsChecked(Closure $build, string $reason): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because($reason));

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refusedParts(): iterable
    {
        $sections = [new Faq([new Question('A', 'B')])];

        yield 'title' => [static fn (): LandingPage => new LandingPage('a', ' ', $sections), 'The title of a page is not blank.'];
        yield 'description' => [static fn (): LandingPage => new LandingPage('a', 'A', $sections, "\x00"), 'The description of a page holds no control character.'];
        yield 'after expiry' => [static fn (): LandingPage => new LandingPage('a', 'A', $sections, afterExpiry: 'javascript:alert(1)'), 'The address an expired page sends to is a path of the site or an address in http, https, mailto, tel.'];
        yield 'campaign' => [static fn (): LandingPage => new LandingPage('a', 'A', $sections, campaign: "\x00"), 'The campaign of a page holds no control character.'];
    }
}
