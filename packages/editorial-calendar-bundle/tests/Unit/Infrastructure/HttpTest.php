<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\CalendarQuery;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\View\CalendarPage;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedFileController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\PageKit;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Browser;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Names;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the pages answer, whom they answer, and what they give to their templates.
 */
#[CoversClass(BatchController::class)]
#[CoversClass(CalendarController::class)]
#[CoversClass(FeedController::class)]
#[CoversClass(FeedFileController::class)]
#[CoversClass(ItemController::class)]
#[CoversClass(PageKit::class)]
final class HttpTest extends TestCase
{
    private const string NONE = '0197a000-0000-7000-8000-000000000000';

    private World $world;

    private Browser $browser;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->browser = new Browser($this->world);
    }

    /**
     * Nothing of what is not published is told to who may not see the calendar: every page is one that does not exist.
     */
    public function testWhoMayNotSeeTheCalendarFindsNoPage(): void
    {
        $item = $this->world->item('Secret', ItemState::Ready);
        $batch = $this->world->batch('Secret batch', null, $this->world->item('Two', ItemState::Ready));
        $this->world->access->view = false;

        foreach ([
            fn (): Response => $this->browser->calendar(),
            fn (): Response => $this->browser->move(['item' => $item->id, 'revision' => $item->revision(), 'day' => '2026-05-08']),
            fn (): Response => $this->browser->unplaced(),
            fn (): Response => $this->browser->create(),
            fn (): Response => $this->browser->create($this->form()),
            fn (): Response => $this->browser->item($item->id),
            fn (): Response => $this->browser->item($item->id, ['action' => 'remove', 'confirm' => '1', 'revision' => $item->revision()]),
            fn (): Response => $this->browser->batches(),
            fn (): Response => $this->browser->batch($batch->id),
            fn (): Response => $this->browser->batch($batch->id, ['action' => 'publish', 'revision' => $batch->revision()]),
            fn (): Response => $this->browser->feed(),
            fn (): Response => $this->browser->feed(['action' => 'issue']),
        ] as $page) {
            $this->assertFails(NotFoundHttpException::class, $page);
        }

        self::assertSame([], $this->browser->twig->context);
        self::assertSame([ItemState::Ready, [], null], [$this->world->read($item->id)->state(), $this->world->publisher->published, $this->world->feeds->issuedAt('ada')]);
    }

    public function testThePagesAreKeptNowhere(): void
    {
        $this->assertPrivate($this->browser->calendar(), 200);
        self::assertSame('the layout', $this->browser->given('layout'));
        self::assertNull($this->browser->given('refusal'));
        $this->assertPrivate($this->browser->create($this->form()), 303);
        $this->assertPrivate($this->browser->create($this->form(['title' => ''])), 422);
        self::assertSame(['key' => 'refusal.line', 'parameters' => ['%max%' => 500], 'stale' => false], $this->browser->given('refusal'));
    }

    /**
     * @param array<string, mixed>  $asked
     * @param array<string, string> $parameters
     */
    #[DataProvider('queries')]
    public function testWhatTheCalendarIsAskedFor(array $asked, array $parameters): void
    {
        self::assertSame('@PhilEditorialCalendar/calendar.html.twig', $this->browser->calendar($asked)->getContent());
        self::assertSame($parameters, $this->query()->parameters());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function queries(): iterable
    {
        $today = ['view' => 'month', 'date' => '2026-05-06'];
        yield 'nothing' => [[], $today];
        yield 'all' => [['view' => 'week', 'date' => '2026-06-01', 'author' => 'bob', 'section' => 'news', 'state' => 'ready'], ['view' => 'week', 'date' => '2026-06-01', 'author' => 'bob', 'section' => 'news', 'state' => 'ready']];
        yield 'a day' => [['view' => 'day'], ['view' => 'day', 'date' => '2026-05-06']];
        yield 'what means nothing' => [['view' => 'year', 'date' => '2026-02-30', 'section' => 'à la une', 'state' => 'lost'], $today];
        yield 'an author that is an address' => [['author' => 'ada@site.example', 'section' => 'news'], $today];
        yield 'arrays' => [['view' => ['day'], 'date' => ['x'], 'author' => ['a'], 'section' => ['b'], 'state' => ['c']], $today];
        yield 'a null byte' => [['date' => "2026-05\0-1", 'author' => "a\0b"], $today];
    }

    public function testWhatTheCalendarSays(): void
    {
        foreach (['move' => 'move', 'remove' => 'remove', 'other' => null] as $done => $said) {
            $this->browser->calendar(['done' => $done]);
            self::assertSame($said, $this->browser->given('done'));
        }

        self::assertSame([true, true, ItemState::cases(), $this->world->rights], [$this->browser->given('may_plan'), $this->browser->given('feed'), $this->browser->given('states'), $this->browser->given('rights')]);
        $this->world->access->plan = false;
        $this->browser->calendar();
        self::assertFalse($this->browser->given('may_plan'));
    }

    public function testAnItemIsMovedByDragging(): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-07 13:30');
        $form = ['item' => $item->id, 'revision' => (string) $item->revision(), 'day' => '2026-05-09', 'view' => 'week', 'date' => '2026-05-06', 'author' => 'ada'];

        foreach ([['_token' => 'false'], ['_token' => ''], ['revision' => '1'], ['revision' => '0'], ['day' => '2026-02-30'], ['day' => '']] as $wrong) {
            self::assertSame(422, $this->browser->move($wrong + $form)->getStatusCode());
            self::assertSame(['view' => 'week', 'date' => '2026-05-06', 'author' => 'ada'], $this->query()->parameters());
            self::assertNull($this->browser->given('done'));
        }

        self::assertSame('2026-05-07', $this->world->read($item->id)->item()->publishAt?->format('Y-m-d'));
        $moved = $this->browser->move($form);
        $this->assertPrivate($moved, 303);
        self::assertSame('/?view=week&date=2026-05-06&author=ada&done=move', $moved->headers->get('Location'));
        self::assertSame('2026-05-09 13:30', $this->world->read($item->id)->item()->publishAt?->format('Y-m-d H:i'));

        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->move(['item' => self::NONE]));
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->move(['item' => 'x']));
        $this->world->access->publish = false;
        $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->move(['revision' => '6'] + $form));
    }

    public function testTheItemsWithoutADate(): void
    {
        foreach (['A', 'B', 'C'] as $title) {
            $this->world->item($title);
        }

        $browser = new Browser($this->world, perPage: 2);
        $browser->unplaced();
        self::assertSame([3, 1, 2, ['A', 'B'], true], [$browser->given('total'), $browser->given('page'), $browser->given('pages'), $this->titles($browser), $browser->given('may_plan')]);

        foreach ([2 => ['C'], 9 => ['C'], 0 => ['A', 'B'], -3 => ['A', 'B']] as $page => $titles) {
            $browser->unplaced($page);
            self::assertSame([$titles, min(2, max(1, $page))], [$this->titles($browser), $browser->given('page')]);
        }
    }

    public function testTheFormOfANewItem(): void
    {
        $empty = ['title' => '', 'content' => '', 'locale' => 'fr-CA', 'author' => 'ada', 'section' => '', 'publish_at' => ''];
        $browser = new Browser($this->world, new Names(['bob' => 'Bob']));
        self::assertSame('@PhilEditorialCalendar/new.html.twig', $browser->create(locale: 'fr_CA')->getContent());
        self::assertSame([$empty, ['bob' => 'Bob'], 'America/Toronto'], [$browser->given('fields'), $browser->given('authors'), $browser->given('zone')]);

        $browser->create(query: ['title' => 'T', 'content' => 'article:1', 'locale' => 'de', 'author' => 'bob', 'section' => ['x'], 'date' => '2026-05-09', 'publish_at' => 'x']);
        self::assertSame(['title' => 'T', 'content' => 'article:1', 'locale' => 'de', 'author' => 'bob', 'section' => '', 'publish_at' => '2026-05-09T09:00'], $browser->given('fields'));

        foreach (['ada@site.example', null] as $person) {
            $this->world->access->person = $person;
            $browser->create(locale: 'fr_CA');
            self::assertSame(array_replace($empty, ['author' => '']), $browser->given('fields'));
        }

        $this->world->access->plan = false;
        $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->create());
        $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->create($this->form()));
    }

    public function testANewItemIsPlanned(): void
    {
        $made = $this->browser->create($this->form(['publish_at' => '2026-05-09T09:30', 'section' => 'news']));
        $entity = $this->world->calendar->ofAuthor(new AuthorId('ada'), 1)[0];
        self::assertSame('/items/'.$entity->id.'?done=created', $made->headers->get('Location'));
        self::assertSame(['Typed', 'article:9', 'fr', 'news', '2026-05-09 13:30'], [$entity->item()->title, $entity->item()->content->toString(), $entity->item()->locale, $entity->item()->section, $entity->item()->publishAt?->format('Y-m-d H:i')]);

        foreach ([['_token' => 'false'], ['author' => 'ada@site.example'], ['publish_at' => '2026-03-08T02:30'], ['locale' => ['x']]] as $wrong) {
            self::assertSame(422, $this->browser->create($this->form($wrong))->getStatusCode());
            self::assertSame('Typed', ((array) $this->browser->given('fields'))['title']);
        }

        self::assertCount(1, $this->world->calendar->ofAuthor(new AuthorId('ada'), 10));
    }

    public function testThePageOfAnItem(): void
    {
        $item = $this->world->item('One', ItemState::Ready, '2026-05-07 13:30', section: 'news');
        self::assertSame('@PhilEditorialCalendar/item.html.twig', $this->browser->item($item->id)->getContent());
        self::assertSame(['title' => 'One', 'content' => 'article:one', 'locale' => 'en', 'author' => 'ada', 'section' => 'news', 'publish_at' => '2026-05-07T09:30'], $this->browser->given('fields'));
        self::assertEquals($item->item(), $this->browser->given('item'));
        self::assertSame([$item->revision(), $item->revision(), null, [], true, true, false, true, 'America/Toronto', null, []], array_map($this->browser->given(...), ['revision', 'typed_revision', 'batch', 'batches', 'may_change', 'may_leave', 'spent', 'automatic', 'zone', 'done', 'authors']));
        self::assertSame('2026-05-07 13:30', $this->moment());
        self::assertSame(['drafting', 'scheduled', 'published', 'withdrawn'], $this->next());

        foreach (['created' => 'created', 'save' => 'save', 'state' => 'state', 'join' => 'join', 'start' => 'start', 'leave' => 'leave', 'remove' => null, '<b>' => null] as $done => $said) {
            $this->browser->item($item->id, done: $done);
            self::assertSame($said, $this->browser->given('done'));
        }

        $this->browser->item($this->world->item()->id);
        self::assertSame(['title' => 'One', 'content' => '', 'locale' => 'en', 'author' => 'ada', 'section' => '', 'publish_at' => ''], $this->browser->given('fields'));
        self::assertNull($this->browser->given('moment'));
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->item(self::NONE));
    }

    public function testThePageOfAnItemOfABatch(): void
    {
        [$one, $two] = [$this->world->item('One', ItemState::Ready, '2026-05-20'), $this->world->item('Two', ItemState::Scheduled, '2026-05-20')];
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $one, $two);
        $this->browser->item($one->id);
        self::assertSame(['2026-05-10 12:00', $batch, [], true], [$this->moment(), $this->browser->given('batch'), $this->browser->given('batches'), $this->browser->given('may_leave')]);

        $other = $this->world->item('Three', ItemState::Ready);
        $this->browser->item($other->id);
        self::assertSame([$batch], $this->browser->given('batches'));

        $this->world->access->publish = false;
        $this->browser->item($one->id);
        self::assertSame([true, false, ['drafting']], [$this->browser->given('may_change'), $this->browser->given('may_leave'), $this->next()]);
        $this->browser->item($two->id);
        self::assertSame([false, false, []], [$this->browser->given('may_change'), $this->browser->given('may_leave'), $this->next()]);
        $this->world->access->plan = false;
        $this->browser->item($other->id);
        self::assertSame([false, []], [$this->browser->given('may_change'), $this->browser->given('batches')]);
    }

    public function testAPublishedItemIsOfferedNoBatch(): void
    {
        $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $this->browser->item($this->world->item('One', ItemState::Published)->id);
        self::assertSame([], $this->browser->given('batches'));
    }

    /**
     * Each action of the page of an item, then where it leads.
     */
    public function testTheActionsOnAnItem(): void
    {
        $id = $this->world->item()->id;
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $this->world->item('Two', ItemState::Ready))->id;

        $this->does($id, ['action' => 'save'] + $this->form(['publish_at' => '2026-05-09T09:30']));
        self::assertSame(['Typed', '2026-05-09 13:30'], [$this->planned($id)->title, $this->planned($id)->publishAt?->format('Y-m-d H:i')]);
        $this->does($id, ['action' => 'state', 'state' => 'drafting']);
        $this->does($id, ['action' => 'state', 'state' => 'ready']);
        self::assertSame(ItemState::Ready, $this->planned($id)->state);
        $this->does($id, ['action' => 'join', 'batch' => $batch]);
        self::assertSame($batch, $this->world->read($id)->batch());
        $this->does($id, ['action' => 'leave']);
        self::assertNull($this->world->read($id)->batch());
        $this->does($id, ['action' => 'start', 'batch_title' => 'New', 'batch_at' => '2026-05-11T08:00']);
        $new = $this->world->readBatch((string) $this->world->read($id)->batch());
        self::assertSame(['New', '2026-05-11 12:00'], [$new->title(), $new->publishAt()?->format('Y-m-d H:i')]);
        $this->does($id, ['action' => 'leave']);
        $this->does($id, ['action' => 'state', 'state' => 'published']);
        self::assertSame([ItemState::Published, ['Typed']], [$this->planned($id)->state, $this->world->publisher->published]);

        self::assertSame(422, $this->browser->item($id, ['action' => 'remove', 'revision' => $this->world->read($id)->revision()])->getStatusCode());
        self::assertSame('refusal.confirmation', $this->refusal());
        $removed = $this->browser->item($id, ['action' => 'remove', 'confirm' => '1', 'revision' => $this->world->read($id)->revision()]);
        self::assertSame('/?done=remove', $removed->headers->get('Location'));
        self::assertNull($this->world->calendar->item($id));
    }

    /**
     * What was typed comes back with the revision it was typed on: sent again, it is refused again.
     */
    public function testARefusedFormKeepsWhatWasTyped(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $stale = $item->revision() - 1;
        self::assertSame(422, $this->browser->item($item->id, ['action' => 'save', 'revision' => (string) $stale] + $this->form())->getStatusCode());
        self::assertSame(['key' => 'refusal.stale', 'parameters' => [], 'stale' => true], $this->browser->given('refusal'));
        self::assertSame([$item->revision(), $stale, 'Typed'], [$this->browser->given('revision'), $this->browser->given('typed_revision'), ((array) $this->browser->given('fields'))['title']]);

        $this->browser->item($item->id, ['action' => 'save', '_token' => 'false', 'revision' => $item->revision()] + $this->form());
        self::assertSame(['refusal.csrf', 'Typed'], [$this->refusal(), ((array) $this->browser->given('fields'))['title']]);

        $this->browser->item($item->id, ['action' => 'state', 'state' => 'idea', 'revision' => $stale] + $this->form());
        self::assertSame([$item->revision(), 'One'], [$this->browser->given('typed_revision'), ((array) $this->browser->given('fields'))['title']]);
        self::assertSame('One', $this->world->read($item->id)->item()->title);
    }

    public function testAMomentShownTwiceInTheYearIsKept(): void
    {
        // The second 1:30 of the night the clocks go back in Toronto.
        $item = $this->world->item('One', ItemState::Ready, '2026-11-01 06:30');
        $this->does($item->id, ['action' => 'save'] + $this->form(['publish_at' => '2026-11-01T01:30']));
        self::assertSame('2026-11-01 06:30', $this->world->read($item->id)->item()->publishAt?->format('Y-m-d H:i'));
        $batch = $this->world->batch('Batch', '2026-11-01 06:30', $item);
        $this->browser->batch($batch->id, ['action' => 'save', 'title' => 'Other', 'publish_at' => '2026-11-01T01:30', 'revision' => $batch->revision()]);
        self::assertSame(['Other', '2026-11-01 06:30'], [$this->world->readBatch($batch->id)->title(), $this->world->readBatch($batch->id)->publishAt()?->format('Y-m-d H:i')]);
    }

    public function testWhatMeansNothingIsABadRequest(): void
    {
        $item = $this->world->item();
        $batch = $this->world->batch('Batch', null, $this->world->item('Two'));

        foreach ([
            fn (): Response => $this->browser->item($item->id, ['action' => 'other', 'revision' => '1']),
            fn (): Response => $this->browser->item($item->id, ['revision' => '1']),
            fn (): Response => $this->browser->item($item->id, ['action' => 'state', 'state' => 'lost', 'revision' => '1']),
            fn (): Response => $this->browser->batch($batch->id, ['action' => 'other', 'revision' => $batch->revision()]),
            fn (): Response => $this->browser->feed(['action' => 'other']),
        ] as $request) {
            $this->assertFails(BadRequestHttpException::class, $request);
        }

        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->item($item->id, ['action' => 'join', 'batch' => self::NONE, 'revision' => '1']));
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->item($item->id, ['action' => 'join', 'revision' => '1']));
    }

    /**
     * Who sees without planning changes nothing, whatever is posted.
     */
    public function testWhoOnlySeesChangesNothing(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        [$this->world->access->plan, $this->world->access->publish] = [false, false];

        foreach (['save', 'join', 'start', 'leave', 'remove', 'other'] as $action) {
            $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->item($item->id, ['action' => $action, 'confirm' => '1', 'batch' => $batch->id, 'revision' => $item->revision()] + $this->form()));
        }

        foreach (ItemState::cases() as $state) {
            $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->item($item->id, ['action' => 'state', 'state' => $state->value, 'revision' => $item->revision()]));
        }

        foreach (['save', 'publish', 'remove'] as $action) {
            $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->batch($batch->id, ['action' => $action, 'confirm' => '1', 'title' => 'x', 'revision' => $batch->revision()]));
        }

        self::assertSame([$item->revision(), $batch->revision()], [$this->world->read($item->id)->revision(), $this->world->readBatch($batch->id)->revision()]);
        $this->browser->batch($batch->id);
        self::assertSame([false, false], [$this->browser->given('may_change'), $this->browser->given('may_publish')]);
    }

    /**
     * What is scheduled goes out alone: without the right to publish, nothing brings it closer.
     */
    public function testWhoPlansWithoutPublishing(): void
    {
        $draft = $this->world->item('Draft', ItemState::Drafting);
        $scheduled = [$this->world->item('One', ItemState::Scheduled, '2026-05-10'), $this->world->item('Two', ItemState::Scheduled, '2026-05-10')];
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', ...[...$scheduled, $draft])->id;
        $alone = $this->world->item('Alone', ItemState::Ready, '2026-05-10');
        $this->world->access->publish = false;
        $post = fn (EditorialItem $item, array $form): Response => $this->browser->item($item->id, $form + ['revision' => $this->world->read($item->id)->revision(), 'confirm' => '1'] + $this->form());

        foreach ([
            [$draft, ['action' => 'state', 'state' => 'withdrawn']],
            [$draft, ['action' => 'leave']],
            [$draft, ['action' => 'remove']],
            [$scheduled[0], ['action' => 'save']],
            [$scheduled[0], ['action' => 'state', 'state' => 'ready']],
            [$scheduled[0], ['action' => 'leave']],
            [$alone, ['action' => 'state', 'state' => 'scheduled']],
            [$alone, ['action' => 'state', 'state' => 'published']],
            [$alone, ['action' => 'join', 'batch' => $batch]],
        ] as [$item, $form]) {
            $this->assertFails(AccessDeniedHttpException::class, static fn (): Response => $post($item, $form));
        }

        self::assertSame(303, $post($draft, ['action' => 'save'])->getStatusCode());
        self::assertSame(303, $post($draft, ['action' => 'state', 'state' => 'ready'])->getStatusCode());
        self::assertSame(['One' => 'scheduled', 'Two' => 'scheduled', 'Typed' => 'ready'], $this->world->states($batch));
    }

    /**
     * An item scheduled between the page and the form is seen by the rights: the batch changed since.
     */
    public function testARightCheckedOnAnotherRevisionIsNotUsed(): void
    {
        $item = $this->world->item('One', ItemState::Ready, '2026-05-10');
        $seen = $item->revision();
        $this->world->planner->edit($item->id, $seen, World::input('One', 'article:one', '2026-05-11'));

        foreach (['save', 'remove', 'start'] as $action) {
            self::assertSame(422, $this->browser->item($item->id, ['action' => $action, 'confirm' => '1', 'batch_title' => 'x', 'revision' => $seen] + $this->form())->getStatusCode());
            self::assertSame('refusal.stale', $this->refusal());
        }

        self::assertSame(422, $this->browser->item($item->id, ['action' => 'state', 'state' => 'published', 'revision' => $seen])->getStatusCode());
        $batch = $this->world->batch('Batch', null, $item);

        foreach (['save', 'publish', 'remove'] as $action) {
            self::assertSame(422, $this->browser->batch($batch->id, ['action' => $action, 'confirm' => '1', 'title' => 'x', 'revision' => $batch->revision() - 1])->getStatusCode());
            self::assertSame('refusal.stale', $this->refusal());
        }

        self::assertSame([], $this->world->publisher->published);
    }

    /**
     * The rights were read on an item that another person changes before it is locked: the change is refused, though the
     * revision posted is the new one.
     */
    public function testAnItemChangedWhileItsRightsAreRead(): void
    {
        $item = $this->world->item('One', ItemState::Ready, '2026-05-10');
        $connection = $this->world->entityManager->getConnection();
        $this->world->access->meanwhile = static function () use ($connection): void {
            $connection->executeStatement('UPDATE phil_editorial_item SET revision = 9');
        };
        $post = fn (array $form): Response => $this->browser->item($item->id, $form + ['revision' => 9] + $this->form());

        foreach ([['action' => 'state', 'state' => 'drafting'], ['action' => 'save'], ['action' => 'start', 'batch_title' => 'x']] as $form) {
            $connection->executeStatement('UPDATE phil_editorial_item SET revision = 1');
            $this->world->entityManager->clear();
            self::assertSame([422, 'refusal.stale'], [$post($form)->getStatusCode(), $this->refusal()]);
        }

        $connection->executeStatement('UPDATE phil_editorial_item SET revision = 1');
        $this->world->entityManager->clear();
        self::assertSame(422, $this->browser->move(['item' => $item->id, 'revision' => 9, 'day' => '2026-05-12'])->getStatusCode());
        self::assertSame(['One', ItemState::Ready], [$this->world->read($item->id)->item()->title, $this->world->read($item->id)->state()]);
    }

    public function testWhatIsDeletedWhileItsRightsAreReadIsNotFound(): void
    {
        $item = $this->world->item('One', ItemState::Ready, '2026-05-10');
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $connection = $this->world->entityManager->getConnection();
        $this->world->access->meanwhile = static function () use ($connection, $batch): void {
            $connection->executeStatement('DELETE FROM phil_editorial_item WHERE batch_id = ?', [$batch->id]);
            $connection->executeStatement('DELETE FROM phil_editorial_batch');
        };
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->batch($batch->id, ['action' => 'save', 'title' => 'x', 'revision' => $batch->revision()]));
        $this->world->access->meanwhile = static function () use ($connection): void {
            $connection->executeStatement('DELETE FROM phil_editorial_item');
        };
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->move(['item' => $item->id, 'revision' => $item->revision(), 'day' => '2026-05-12']));
    }

    /**
     * To plan a batch is not to publish it.
     */
    public function testABatchIsPublishedByWhoMayPublish(): void
    {
        $batch = $this->world->batch('Batch', null, $this->world->item('One', ItemState::Ready));
        $this->world->access->publish = false;
        $this->assertFails(AccessDeniedHttpException::class, fn (): Response => $this->browser->batch($batch->id, ['action' => 'publish', 'revision' => $batch->revision()]));
        self::assertSame(303, $this->browser->batch($batch->id, ['action' => 'save', 'title' => 'Other', 'revision' => $batch->revision()])->getStatusCode());
    }

    /**
     * What every template needs beside its own subject.
     */
    public function testThePagesAreGivenTheNames(): void
    {
        $item = $this->world->item();
        $batch = $this->world->batch('Batch', null, $this->world->item('Two'));

        foreach ([$this->browser->calendar(...), $this->browser->unplaced(...), fn (): Response => $this->browser->item($item->id), fn (): Response => $this->browser->batch($batch->id)] as $page) {
            $page();
            self::assertInstanceOf(CalendarPages::class, $this->browser->given('names'));
            self::assertIsString($this->browser->given('csrf_token'));
        }
    }

    public function testThePageOfABatch(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $this->world->item('One', ItemState::Ready), $this->world->item('Two', ItemState::Ready));
        self::assertSame('@PhilEditorialCalendar/batch.html.twig', $this->browser->batch($batch->id)->getContent());
        self::assertSame([$batch, ['One', 'Two'], $batch->revision(), $batch->revision(), ['title' => 'Batch', 'publish_at' => '2026-05-10T08:00'], true, true, false, true, 'America/Toronto', null], [$this->browser->given('batch'), $this->titles($this->browser), ...array_map($this->browser->given(...), ['revision', 'typed_revision', 'fields', 'may_change', 'may_publish', 'spent', 'automatic', 'zone', 'done'])]);

        foreach (['save' => 'save', 'publish' => 'publish', 'remove' => null, 'x' => null] as $done => $said) {
            $this->browser->batch($batch->id, done: $done);
            self::assertSame($said, $this->browser->given('done'));
        }

        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->batch(self::NONE));
    }

    public function testTheActionsOnABatch(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $this->world->item('One', ItemState::Ready));
        $revision = $batch->revision();
        $saved = $this->browser->batch($batch->id, ['action' => 'save', 'title' => 'Other', 'publish_at' => '', 'revision' => (string) $revision]);
        self::assertSame('/batches/'.$batch->id.'?done=save', $saved->headers->get('Location'));
        self::assertSame(['Other', null], [$this->world->readBatch($batch->id)->title(), $this->world->readBatch($batch->id)->publishAt()]);

        $this->browser->batch($batch->id, ['action' => 'save', 'title' => '', 'publish_at' => 'x', 'revision' => $revision]);
        self::assertSame(['refusal.stale', ['title' => '', 'publish_at' => 'x'], $revision, $revision + 1], [$this->refusal(), $this->browser->given('fields'), $this->browser->given('typed_revision'), $this->browser->given('revision')]);
        $this->browser->batch($batch->id, ['action' => 'publish', '_token' => 'false', 'revision' => $revision + 1]);
        self::assertSame(['refusal.csrf', ['title' => 'Other', 'publish_at' => ''], $revision + 1], [$this->refusal(), $this->browser->given('fields'), $this->browser->given('typed_revision')]);
        $this->browser->batch($batch->id, ['action' => 'remove', 'revision' => $revision + 1]);
        self::assertSame('refusal.confirmation', $this->refusal());

        $published = $this->browser->batch($batch->id, ['action' => 'publish', 'revision' => $revision + 1]);
        self::assertSame('/batches/'.$batch->id.'?done=publish', $published->headers->get('Location'));
        self::assertSame(['One' => 'published'], $this->world->states($batch->id));
        $this->browser->batch($batch->id);
        self::assertSame([false, false], [$this->browser->given('may_change'), $this->browser->given('may_publish')]);

        $other = $this->world->batch('Two', null, $this->world->item('Two'));
        self::assertSame('/batches?done=remove', $this->browser->batch($other->id, ['action' => 'remove', 'confirm' => '1', 'revision' => $other->revision()])->headers->get('Location'));
        self::assertNull($this->world->calendar->batch($other->id));
    }

    /**
     * The reason of the failure goes to the log, never to the page, even once it closed the entity manager.
     */
    public function testAPublisherThatFailsByHand(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $this->world->publisher->before = function (): never {
            $this->world->entityManager->close();

            throw new RuntimeException('A secret reason.');
        };

        self::assertSame(422, $this->browser->item($item->id, ['action' => 'state', 'state' => 'published', 'revision' => $item->revision()])->getStatusCode());
        self::assertSame(['key' => Refusal::Publisher->translationKey(), 'parameters' => [], 'stale' => false], $this->browser->given('refusal'));
        self::assertSame(422, $this->browser->batch($batch->id, ['action' => 'publish', 'revision' => $batch->revision()])->getStatusCode());
        self::assertCount(2, $this->world->logged);
    }

    public function testTheListOfTheBatches(): void
    {
        foreach (['By hand' => null, 'Second' => '2026-05-11', 'First' => '2026-05-10'] as $title => $at) {
            $this->world->batch($title, $at, $this->world->item('Item', ItemState::Ready));
        }

        $browser = new Browser($this->world, perPage: 2);
        $browser->batches(done: 'remove');
        self::assertSame([3, 1, 2, ['First', 'Second'], true, 'America/Toronto'], [$browser->given('total'), $browser->given('page'), $browser->given('pages'), $this->batches($browser), $browser->given('removed'), $browser->given('zone')]);

        foreach ([2 => ['By hand'], 9 => ['By hand'], 0 => ['First', 'Second']] as $page => $titles) {
            $browser->batches($page);
            self::assertSame([$titles, min(2, max(1, $page)), false], [$this->batches($browser), $browser->given('page'), $browser->given('removed')]);
        }
    }

    public function testTheSecretAddress(): void
    {
        self::assertSame('@PhilEditorialCalendar/feed.html.twig', $this->browser->feed()->getContent());
        self::assertSame([null, null, true, false, 'America/Toronto'], array_map($this->browser->given(...), ['address', 'issued_at', 'followed', 'revoked', 'zone']));

        self::assertSame(422, $this->browser->feed(['action' => 'issue', '_token' => 'false'])->getStatusCode());
        self::assertSame(['refusal.csrf', null, false], [$this->refusal(), $this->browser->given('issued_at'), $this->browser->given('revoked')]);

        $this->assertPrivate($this->browser->feed(['action' => 'issue'], 'revoke'), 200);
        self::assertInstanceOf(DateTimeImmutable::class, $this->browser->given('issued_at'));
        $address = $this->browser->given('address');
        self::assertIsString($address);
        self::assertMatchesRegularExpression('#^http://localhost/feed/[0-9a-f]{64}\.ics$#D', $address);
        self::assertSame([false, '2026-05-06 12:00'], [$this->browser->given('revoked'), $this->world->feeds->issuedAt('ada')?->format('Y-m-d H:i')]);

        self::assertSame('/feed?done=revoke', $this->browser->feed(['action' => 'revoke'])->headers->get('Location'));
        self::assertNull($this->world->feeds->issuedAt('ada'));
        $this->browser->feed(done: 'revoke');
        self::assertTrue($this->browser->given('revoked'));

        $this->world->access->closed = ['ada'];
        $this->browser->feed();
        self::assertFalse($this->browser->given('followed'));
        $this->world->access->person = null;
        $this->assertFails(NotFoundHttpException::class, fn (): Response => $this->browser->feed());
    }

    public function testNoSecretAddressWithoutADomain(): void
    {
        $feeds = new EditorialFeeds($this->world->tokens, $this->world->calendar, $this->world->access, $this->world->clock);
        $this->assertFails(NotFoundHttpException::class, fn (): Response => new FeedController($this->browser->kit, $feeds, $this->world->access, $this->world->time)(new Request()));
    }

    public function testTheStreamOfASecretAddress(): void
    {
        $this->world->item('One', ItemState::Scheduled, '2026-05-10 12:00');
        $secret = $this->world->feeds->issue('ada');
        $controller = new FeedFileController($this->world->feeds, 'My calendar');
        $response = $controller(new Request(), $secret);
        self::assertSame([200, 'text/calendar; charset=utf-8', 'inline; filename=editorial-calendar.ics', 'nosniff', 'noindex, nofollow', 'no-referrer', 'no-cache, private'], [$response->getStatusCode(), ...array_map($response->headers->get(...), ['Content-Type', 'Content-Disposition', 'X-Content-Type-Options', 'X-Robots-Tag', 'Referrer-Policy', 'Cache-Control'])]);
        self::assertStringContainsString('X-WR-CALNAME:My calendar', (string) $response->getContent());
        self::assertStringContainsString('Editorial calendar', (string) new FeedFileController($this->world->feeds)(new Request(), $secret)->getContent());

        $again = new Request(server: ['HTTP_IF_NONE_MATCH' => $response->getEtag()]);
        $this->world->clock->modify('+1 minute');
        self::assertSame(304, $controller($again, $secret)->getStatusCode(), 'only the moment of the writing changed');
        $this->world->item('Two', ItemState::Ready, '2026-05-11 12:00');
        self::assertSame(200, $controller($again, $secret)->getStatusCode());

        foreach ([strrev($secret), 'x', ''] as $wrong) {
            $this->assertFails(NotFoundHttpException::class, static fn (): Response => $controller(new Request(), $wrong));
        }

        $this->world->access->closed = ['ada'];
        $this->assertFails(NotFoundHttpException::class, static fn (): Response => $controller(new Request(), $secret));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return $changes + ['title' => 'Typed', 'content' => 'article:9', 'locale' => 'fr', 'author' => 'ada', 'section' => '', 'publish_at' => ''];
    }

    /**
     * @param array<string, mixed> $form
     */
    private function does(string $id, array $form): void
    {
        $response = $this->browser->item($id, $form + ['revision' => (string) $this->world->read($id)->revision()]);
        self::assertSame([303, '/items/'.$id.'?done='.(\is_string($form['action']) ? $form['action'] : '')], [$response->getStatusCode(), $response->headers->get('Location')], (string) json_encode($this->browser->given('refusal')));
    }

    private function query(): CalendarQuery
    {
        $page = $this->browser->given('calendar');
        self::assertInstanceOf(CalendarPage::class, $page);

        return $page->query;
    }

    private function moment(): string
    {
        $moment = $this->browser->given('moment');
        self::assertInstanceOf(DateTimeImmutable::class, $moment);

        return $moment->format('Y-m-d H:i');
    }

    private function refusal(): mixed
    {
        return ((array) $this->browser->given('refusal'))['key'] ?? null;
    }

    /**
     * @return list<string>
     */
    private function next(): array
    {
        return array_values(array_map(static fn (mixed $state): string => $state instanceof ItemState ? $state->value : '', (array) $this->browser->given('next')));
    }

    /**
     * @return list<string>
     */
    private function titles(Browser $browser): array
    {
        return array_values(array_map(static fn (mixed $item): string => $item instanceof PlannedItem ? $item->title : '', (array) $browser->given('items')));
    }

    /**
     * @return list<string>
     */
    private function batches(Browser $browser): array
    {
        return array_values(array_map(static fn (mixed $batch): string => $batch instanceof EditorialBatch ? $batch->title() : '', (array) $browser->given('batches')));
    }

    private function assertPrivate(Response $response, int $status): void
    {
        self::assertSame([$status, 'no-store, private', 'nosniff', 'noindex', 'same-origin'], [$response->getStatusCode(), ...array_map($response->headers->get(...), ['Cache-Control', 'X-Content-Type-Options', 'X-Robots-Tag', 'Referrer-Policy'])]);
    }

    /**
     * @param class-string<HttpException> $expected
     * @param Closure(): Response         $request
     */
    private function assertFails(string $expected, Closure $request): void
    {
        try {
            $request();
        } catch (HttpException $httpException) {
            self::assertInstanceOf($expected, $httpException);

            return;
        }

        self::fail('The request was answered.');
    }

    /**
     * The item as it is now.
     *
     * @phpstan-impure
     */
    private function planned(string $id): PlannedItem
    {
        return $this->world->read($id)->item();
    }
}
