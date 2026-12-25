<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Criterion;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Moderation;
use Phil\Listings\ModerationReason;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdBoardTest extends TestCase
{
    use AssertsRefusal;

    public function testAnAdIsShownToWhoMaySeeIt(): void
    {
        $world = new World();
        $world->draft('draft');
        $world->ad();

        $id = World::id('ad-1');
        $bob = World::member('bob');

        self::assertSame('ad-1', $world->board->show($id)->id);
        self::assertSame('ad-1', $world->board->show($id, $bob)->id);
        self::assertSame('draft', $world->board->show(World::id('draft'), World::member('ada'))->id);

        foreach ([null, $bob] as $viewer) {
            self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show(World::id('draft'), $viewer));
        }

        $world->community->blocks = [['ada', 'bob']];
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show($id, $bob));
        self::assertSame('ad-1', $world->board->show($id, World::member('eve'))->id);
        self::assertSame('ad-1', $world->board->show($id, World::member('ada'))->id);

        $world->community->suspended = ['ada'];
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show($id));
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show($id, World::member('eve')));
        self::assertSame('ad-1', $world->board->show($id, World::member('ada'))->id);
    }

    public function testAnAcceptedMemberStillReadsTheAdOnceItEnded(): void
    {
        $world = new World(closedDays: 0);
        $world->ad('closed');
        $world->ad('expired');
        $world->ad('removed');

        foreach (['closed', 'expired', 'removed'] as $ad) {
            $world->accepted('bob', $ad);
            $world->respond('eve', $ad);
        }

        $world->ads->close(World::id('closed'), World::member('ada'), Outcome::Sold);
        $world->ads->remove(World::id('removed'), ModerationReason::of('stolen'));
        $world->travel('+31 days');

        // Expired by the clock alone, then by the sweep.
        self::assertSame('expired', $world->board->show(World::id('expired'), World::member('bob'))->id);
        $world->upkeep->sweep(10);

        foreach (['closed', 'expired'] as $ad) {
            self::assertSame($ad, $world->board->show(World::id($ad), World::member('bob'))->id);
            self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show(World::id($ad), World::member('eve')));
            self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show(World::id($ad)));
        }

        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show(World::id('removed'), World::member('bob')));
        $world->community->blocks = [['ada', 'bob']];
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->show(World::id('closed'), World::member('bob')));
    }

    public function testTheExactPlaceIsForTheAcceptedMembers(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->accepted('bob');
        $world->respond('eve');

        self::assertSame(
            ['12 Example Street', '12 Example Street', null, null],
            array_map(static fn (?MemberId $viewer): ?string => $world->board->location($ad, $viewer)->exact, [World::member('ada'), World::member('bob'), World::member('eve'), null]),
        );
        self::assertSame('Rosemont', $world->board->location($ad)->area);
        self::assertNull($world->board->location($world->ad('ad-2'), World::member('bob'))->exact);
    }

    public function testTheAdOfTheAuthorAndOfTheTeam(): void
    {
        $world = new World();
        $world->draft();

        $jobs = new World($world->entityManager->getConnection(), create: false, kind: 'jobs');

        self::assertSame('ad-1', $world->board->own(World::id('ad-1'), World::member('ada'))->id);
        self::assertSame('ad-1', $world->board->any(World::id('ad-1'))->id);
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->own(World::id('ad-1'), World::member('bob')));
        self::assertThrows(UnknownAd::class, static fn (): Ad => $world->board->any(World::id('none')));
        self::assertThrows(UnknownAd::class, static fn (): Ad => $jobs->board->any(World::id('ad-1')));
    }

    /**
     * @param array<array-key, mixed> $query
     * @param list<string>            $found
     */
    #[DataProvider('searches')]
    public function testASearch(array $query, array $found): void
    {
        $world = $this->market();

        self::assertSame($found, World::ids($world->board->search($world->board->read($query))->ads));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, list<string>}>
     */
    public static function searches(): iterable
    {
        yield 'everything, newest first' => [[], ['swap', 'mail', 'free', 'chess', 'dice']];

        yield 'empty values and unknown keys' => [['category' => '', 'price' => '', 'min' => ' ', 'area' => '', 'q' => '', 'field' => ['condition' => ''], 'page' => ['x']], ['swap', 'mail', 'free', 'chess', 'dice']];

        yield 'a category' => [['category' => 'toys'], ['free']];

        yield 'a field' => [['category' => 'games', 'field' => ['condition' => 'new']], ['mail', 'chess']];

        yield 'a field, one of a list' => [['category' => 'games', 'field' => ['condition' => ['', 'new', 'used']]], ['swap', 'mail', 'chess', 'dice']];

        yield 'a list with nothing in it' => [['category' => 'games', 'field' => ['condition' => ['']]], ['swap', 'mail', 'chess', 'dice']];

        yield 'two fields' => [['category' => 'games', 'field' => ['condition' => 'new', 'players' => '4-6']], []];

        yield 'a range of players' => [['category' => 'games', 'field' => ['players' => '2-3']], ['chess']];

        yield 'a field of another category, ignored' => [['category' => 'toys', 'field' => ['condition' => 'new']], ['free']];

        yield 'a field without a category, ignored' => [['field' => ['condition' => 'nothing']], ['swap', 'mail', 'free', 'chess', 'dice']];

        yield 'a kind of price' => [['price' => 'free'], ['free']];

        yield 'kinds of price' => [['price' => ['free', 'swap', '', 'free']], ['swap', 'free']];

        yield 'at least an amount' => [['min' => '20.00'], ['chess']];

        yield 'at most an amount' => [['max' => '20'], ['dice']];

        yield 'between two amounts' => [['min' => '5.00', 'max' => '30.00', 'currency' => 'CAD'], ['chess', 'dice']];

        yield 'another currency' => [['min' => '5.00', 'currency' => 'USD'], ['mail']];

        yield 'an area, whatever its case, with what is sent' => [['area' => 'MONTRÉAL'], ['mail', 'chess']];

        yield 'an area typed on a Mac' => [['area' => "montre\u{301}al"], ['mail', 'chess']];

        yield 'an area alone' => [['area' => 'Montréal', 'mail' => '0'], ['chess']];

        yield 'nothing sent' => [['mail' => '0'], ['swap', 'free', 'chess', 'dice']];

        yield 'what is sent as well' => [['mail' => '1'], ['swap', 'mail', 'free', 'chess', 'dice']];

        yield 'an event' => [['event' => 'spring'], ['dice']];

        yield 'words of the title and the description' => [['q' => ' CARVED   Chess '], ['chess']];

        yield 'words that are not all there' => [['q' => 'carved dice'], []];

        yield 'a word typed on a Mac' => [['q' => "E\u{301}checs"], ['chess']];

        yield 'a word made of the title and the description' => [['q' => 'sethand'], []];

        yield 'words of one line only' => [['q' => 'set hand'], ['chess']];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    #[DataProvider('refusedQueries')]
    public function testAValueRefused(array $query): void
    {
        $world = new World();

        self::assertThrows(InvalidQuery::class, static fn (): AdQuery => $world->board->read($query));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function refusedQueries(): iterable
    {
        foreach (['category', 'currency', 'min', 'max', 'area', 'mail', 'event', 'q'] as $key) {
            yield $key.' in a list' => [[$key => ['a']]];
        }

        yield 'an unknown category' => [['category' => 'cars']];

        yield 'an unknown kind of price' => [['price' => 'cheap']];

        yield 'a kind of price in a list' => [['price' => [['free']]]];

        yield 'five kinds of price' => [['price' => ['free', 'free', 'free', 'free', 'free']]];

        yield 'an amount in scientific notation' => [['min' => '1e5']];

        yield 'an amount with a comma' => [['max' => '12,50']];

        yield 'an unknown currency' => [['min' => '1.00', 'currency' => 'EUR']];

        yield 'an unknown currency without amount' => [['currency' => 'eur']];

        yield 'a minimum above the maximum' => [['min' => '3.00', 'max' => '2.00']];

        yield 'fields that are not a list' => [['field' => 'condition']];

        yield 'a field with an unknown choice' => [['category' => 'games', 'field' => ['condition' => 'broken']]];

        yield 'a field that is no number' => [['category' => 'games', 'field' => ['players' => '6-2']]];

        yield 'mail that is neither yes nor no' => [['mail' => 'no']];

        yield 'an event that is no identifier' => [['event' => 'the spring fair']];

        yield 'a long area' => [['area' => str_repeat('a', 500)]];

        yield 'too many words' => [['q' => str_repeat('a', 101)]];

        yield 'words with a null byte' => [['q' => "a\0b"]];
    }

    public function testAQueryBuiltByTheApplication(): void
    {
        $query = AdQuery::of('games', [PriceKind::Free, PriceKind::Swap, PriceKind::Free], fields: [Criterion::flag(AdQuery::fieldName('complete'), true)], area: ' Montréal ', byMail: false, event: 'spring', words: 'Big big BOX');

        self::assertSame(['games', [PriceKind::Free, PriceKind::Swap], 'Montréal', false, 'spring', ['big', 'box']], [$query->category, $query->prices, $query->area, $query->byMail, $query->event, $query->words]);
        self::assertSame('montréal', $query->areaKey());
        self::assertEquals(
            [Criterion::choice('category', ['games']), Criterion::choice('price', ['free', 'swap']), Criterion::choice('event', ['spring']), Criterion::flag('field.complete', true)],
            [$query->criteria->get('category'), $query->criteria->get('price'), $query->criteria->get('event'), $query->criteria->get('field.complete')],
        );
        self::assertNull(AdQuery::of()->areaKey());
        self::assertSame([], AdQuery::of(words: '  ')->words);
        self::assertSame([], AdQuery::of()->words);
        self::assertSame(100, mb_strlen(implode(' ', AdQuery::of(words: str_repeat('é', 100))->words)));

        self::assertEquals(Criterion::range('amount.cad', 100, Price::MAX_MINOR_UNITS), AdQuery::of(from: World::dollars('1.00'))->criteria->get('amount.cad'));
        self::assertEquals(Criterion::range('amount.cad', 0, 200), AdQuery::of(upTo: World::dollars('2.00'))->criteria->get('amount.cad'));
        self::assertEquals(Criterion::range('amount.usd', 100, 200), AdQuery::of(from: World::dollars('1.00', 'USD'), upTo: World::dollars('2.00', 'USD'))->criteria->get('amount.usd'));
        self::assertThrows(InvalidQuery::class, static fn (): AdQuery => AdQuery::of(from: World::dollars('1.00'), upTo: World::dollars('2.00', 'USD')));
    }

    public function testTheFirstCurrencyIsThatOfASearchThatNamesNone(): void
    {
        $world = new World();

        self::assertNotNull($world->board->read(['min' => '1.00'])->criteria->get('amount.cad'));
        $board = new AdBoard($world->repository, $world->answers, $world->categories, $world->policy->kind, $world->community, $world->clock, []);
        self::assertThrows(InvalidQuery::class, static fn (): AdQuery => $board->read([]));
    }

    public function testASearchLeavesOutBlockedAndSuspendedMembers(): void
    {
        $world = new World();
        $world->ad('of-ada');
        $world->ad('of-dan', 'dan');
        $world->community->blocks = [['bob', 'dan']];

        $search = static fn (?string $viewer): array => World::ids($world->board->search(AdQuery::of(), null === $viewer ? null : World::member($viewer))->ads);

        self::assertSame([['of-ada'], ['of-ada', 'of-dan'], ['of-ada', 'of-dan']], array_map($search, ['bob', null, 'dan']));
        $world->community->suspended = ['ada'];
        self::assertSame([['of-dan'], ['of-dan']], array_map($search, [null, 'ada']));
        $board = new AdBoard($world->repository, $world->answers, $world->categories, $world->policy->kind, $world->community, $world->clock, ['CAD']);
        self::assertCount(2, $board->search(AdQuery::of())->ads);
    }

    public function testASearchShowsWhatIsVisibleOnly(): void
    {
        $world = new World();
        $world->ad('old');
        $world->travel('+29 days');
        $world->ad('new');
        $world->draft('draft');
        $world->ad('sold');
        $world->ads->close(World::id('sold'), World::member('ada'), Outcome::Sold);
        new World($world->entityManager->getConnection(), create: false, kind: 'jobs')->ad('job');

        self::assertSame(['new', 'old'], World::ids($world->board->search(AdQuery::of())->ads));
        $world->travel('+1 day');
        self::assertSame(['new'], World::ids($world->board->search(AdQuery::of())->ads));
    }

    public function testThePagesOfASearch(): void
    {
        $world = $this->market();
        $page = static fn (int $limit, int $offset): array => [World::ids(($found = $world->board->search(AdQuery::of(), null, $limit, $offset))->ads), $found->more, $found->partial];

        self::assertSame([['swap', 'mail'], true, false], $page(2, 0));
        self::assertSame([['free', 'chess'], true, false], $page(2, 2));
        self::assertSame([['dice'], false, false], $page(2, 4));
        self::assertSame([['chess', 'dice'], false, false], $page(2, 3));
        self::assertSame([[], false, false], $page(100, 5));

        foreach ([[0, 0], [101, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrows(InvalidQuery::class, static fn (): array => $page($limit, $offset));
            self::assertThrows(InvalidQuery::class, static fn (): array => $world->board->ofAuthor(World::member('ada'), $limit, $offset));
            self::assertThrows(InvalidQuery::class, static fn (): array => $world->board->awaitingReview($limit, $offset));
        }
    }

    public function testASearchReadsTheThousandNewestAds(): void
    {
        $world = new World();
        $world->ad('found', content: World::content(title: 'The only one'));
        $this->copies($world, 999);
        $rare = AdQuery::of(words: 'only');

        $page = $world->board->search($rare);
        self::assertSame([['found'], false, false], [World::ids($page->ads), $page->more, $page->partial]);

        $this->copies($world, 1, 'z');
        $page = $world->board->search($rare);
        self::assertSame([[], false, true], [World::ids($page->ads), $page->more, $page->partial]);
    }

    public function testTheListsOfAMemberAndOfTheTeam(): void
    {
        $world = new World(moderation: Moderation::BeforePublication);
        $world->ad('ad-1');
        $world->travel('+1 minute');
        $world->ad('ad-2');
        $world->draft('ad-3', 'bob');

        $ada = World::member('ada');

        self::assertSame(['ad-2', 'ad-1'], World::ids($world->board->ofAuthor($ada)));
        self::assertSame(['ad-1'], World::ids($world->board->ofAuthor($ada, 1, 1)));
        self::assertSame(['ad-1', 'ad-2'], World::ids($world->board->awaitingReview()));
        self::assertSame(['ad-2'], World::ids($world->board->awaitingReview(1, 1)));
    }

    /**
     * The sizes of the pages when the application names none.
     */
    public function testThePagesByDefault(): void
    {
        $world = new World();
        $world->ad('found');
        $world->respond('bob', 'found');
        $this->copies($world, 59);
        $connection = $world->entityManager->getConnection();
        $response = $connection->fetchAssociative('SELECT * FROM phil_classifieds_response');
        self::assertIsArray($response);

        foreach (range(1, 59) as $number) {
            $connection->insert('phil_classifieds_response', ['id' => 'r'.$number, 'open_respondent' => null] + $response);
        }

        $ada = World::member('ada');
        self::assertCount(20, $world->board->search(AdQuery::of())->ads);
        self::assertCount(50, $world->board->ofAuthor($ada));
        self::assertCount(50, $world->responses->ofAd(World::id('found'), $ada));
        self::assertCount(50, $world->responses->ofRespondent(World::member('bob')));
        $connection->executeStatement("UPDATE phil_classifieds_ad SET status = 'pending_review'");
        self::assertCount(50, $world->board->awaitingReview());
    }

    /**
     * Five ads, a minute apart.
     */
    private function market(): World
    {
        $world = new World();
        $minutes = 0;

        foreach ([
            'dice' => World::content(title: 'Dice', price: Price::amount(World::dollars('5.00')), event: 'spring', hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')]),
            'chess' => World::content(title: 'Chess set', description: "Hand carved.\nJeu d’échecs.", price: Price::amount(World::dollars('30.00')), location: Location::area('Montréal'), fields: ['condition' => ['new'], 'players' => 2]),
            'free' => World::content(title: 'Blocks', category: 'toys', price: Price::free()),
            'mail' => World::content(title: 'Cards', price: Price::amount(World::dollars('9.00', 'USD')), location: Location::online(), fields: ['condition' => ['new']]),
            'swap' => World::content(title: 'Puzzle', price: Price::swap()),
        ] as $id => $content) {
            $world->travel('+'.$minutes.' minutes');
            $minutes = 1;
            $world->ad($id, content: $content);
        }

        return $world;
    }

    /**
     * Copies of the first ad under another title, published at the same instant, before it by their identifier.
     */
    private function copies(World $world, int $count, string $prefix = 'c'): void
    {
        $connection = $world->entityManager->getConnection();
        $row = $connection->fetchAssociative("SELECT * FROM phil_classifieds_ad WHERE id = 'found'");
        self::assertIsArray($row);
        $connection->transactional(static function () use ($connection, $count, $row, $prefix): void {
            foreach (range(1, $count) as $number) {
                $connection->insert('phil_classifieds_ad', ['id' => $prefix.$number, 'title' => 'Another', 'published_at' => '2027-03-20 12:00:01'] + $row);
            }
        });
    }
}
