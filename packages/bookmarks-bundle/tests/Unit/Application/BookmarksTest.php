<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Domain\Event\BookmarkAdded;
use Phil\BookmarksBundle\Domain\Event\BookmarkRemoved;
use Phil\BookmarksBundle\Domain\Exception\BookmarkNotFound;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Exception\ListNotFound;
use Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Bookmarks::class)]
final class BookmarksTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAddingKeepsTheLabelAndTellsTheApplication(): void
    {
        $bookmark = $this->world->bookmarks->add('ana', World::lesson(), '  Vectors  ');

        self::assertSame('ana', $bookmark->member());
        self::assertSame('lesson:1', $bookmark->target()->key());
        self::assertSame('Vectors', $bookmark->label());
        self::assertEquals(new DateTimeImmutable('2026-12-02 10:00:00 UTC'), $bookmark->createdAt());
        self::assertSame($bookmark, $this->world->repository->find($bookmark->id()));
        self::assertEquals([new BookmarkAdded($bookmark->id(), 'ana', 'lesson', '1')], $this->world->events->take());
    }

    public function testABookmarkIsAddedWithItsNoteAndItsListInOneWrite(): void
    {
        $list = $this->world->lists->create('ana', 'Exam');
        $this->world->repository->takeSaved();

        $bookmark = $this->world->bookmarks->add('ana', World::lesson(), 'Vectors', note: 'Read twice.', listId: $list->id());

        self::assertSame('Read twice.', $bookmark->note());
        self::assertSame($list->id(), $bookmark->listId());
        self::assertSame([$bookmark->id()], $this->world->repository->takeSaved());

        $this->world->bookmarks->add('ana', World::lesson(), 'Vectors', note: 'Another.');

        self::assertSame('Read twice.', $bookmark->note(), 'a bookmark kept stays as it is');
        self::assertSame($list->id(), $bookmark->listId());
    }

    public function testABookmarkIsNotAddedToTheListOfAnother(): void
    {
        $list = $this->world->lists->create('bob', 'Exam');

        self::assertThrown(ListNotFound::class, '', fn (): Bookmark => $this->world->bookmarks->add('ana', World::lesson(), 'Vectors', listId: $list->id()));
        self::assertSame(0, $this->world->bookmarks->count('ana'));
    }

    public function testAddingTwiceAnswersTheBookmarkKept(): void
    {
        $kept = $this->world->add();

        self::assertSame($kept, $this->world->bookmarks->add('ana', World::lesson(), 'Other title'));
        self::assertSame('Lesson', $kept->label());
        self::assertSame([], $this->world->events->take());
        self::assertSame(1, $this->world->bookmarks->count('ana'));
    }

    public function testWithoutDispatcherNothingIsDispatched(): void
    {
        $repository = new InMemoryBookmarkRepository();
        $bookmarks = new Bookmarks($repository, new RulesPolicy(), new MockClock());
        $bookmark = $bookmarks->add('ana', World::lesson(), 'Lesson');
        $bookmarks->remove('ana', $bookmark->id());

        self::assertNull($repository->find($bookmark->id()));
    }

    public function testEachMemberKeepsTheirOwn(): void
    {
        $ana = $this->world->add('ana');
        $bob = $this->world->add('bob');

        self::assertNotSame($ana->id(), $bob->id());
        self::assertSame($ana, $this->world->bookmarks->find('ana', World::lesson()));
        self::assertSame($bob, $this->world->bookmarks->find('bob', World::lesson()));
        self::assertNull($this->world->bookmarks->find('cy', World::lesson()));
    }

    public function testTheTypesAreBounded(): void
    {
        $world = new World(['lesson', 'wiki.page']);
        $world->bookmarks->add('ana', new Target('wiki.page', 'p'), 'Page');

        self::assertThrown(TargetNotAllowed::class, 'The targets of type "forum" are not bookmarked.', static fn (): Bookmark => $world->bookmarks->add('ana', new Target('forum', 't'), 'Thread'));
        self::assertThrown(InvalidBookmark::class, 'A target type', static fn (): World => new World(['Lesson']));
    }

    public function testThePolicyDecides(): void
    {
        $this->world->policy->private['lesson:1'] = ['bob'];

        self::assertThrown(TargetNotAllowed::class, 'The member may not bookmark "lesson:1".', fn (): Bookmark => $this->world->bookmarks->add('ana', World::lesson(), 'Lesson'));
        self::assertSame('bob', $this->world->bookmarks->add('bob', World::lesson(), 'Lesson')->member());
    }

    public function testThePolicyIsAskedEvenForATargetKept(): void
    {
        $this->world->add();
        $this->world->policy->private['lesson:1'] = ['bob'];

        self::assertThrown(TargetNotAllowed::class, 'may not bookmark', fn (): Bookmark => $this->world->bookmarks->add('ana', World::lesson(), 'Lesson'));
    }

    public function testTheBookmarksOfAMemberAreBounded(): void
    {
        $world = new World(maxBookmarks: 2);
        $world->add('ana', World::lesson('1'));
        $world->add('ana', World::lesson('2'));
        $world->add('bob', World::lesson('3'));

        self::assertThrown(LimitReached::class, 'A member keeps at most 2 bookmarks.', static fn (): Bookmark => $world->bookmarks->add('ana', World::lesson('4'), 'Lesson'));
        self::assertSame('2', $world->add('ana', World::lesson('2'))->target()->id, 'a target kept is answered at the bound');
        self::assertSame(2, $world->bookmarks->count('ana'));
    }

    public function testTheBoundOfTheBookmarksIsChecked(): void
    {
        $repository = new InMemoryBookmarkRepository();

        self::assertSame('ana', new Bookmarks($repository, new RulesPolicy(), new MockClock(), maxBookmarks: 1)->add('ana', World::lesson(), 'L')->member());
        self::assertSame(1, new Bookmarks($repository, new RulesPolicy(), new MockClock(), maxBookmarks: Bookmarks::MAX_BOOKMARKS)->count('ana'));
        self::assertThrown(InvalidBookmark::class, 'A member keeps 1 to 100000 bookmarks at most.', static fn (): Bookmarks => new Bookmarks($repository, new RulesPolicy(), new MockClock(), maxBookmarks: 0));
        self::assertThrown(InvalidBookmark::class, 'A member keeps 1 to 100000 bookmarks at most.', static fn (): Bookmarks => new Bookmarks($repository, new RulesPolicy(), new MockClock(), maxBookmarks: Bookmarks::MAX_BOOKMARKS + 1));
    }

    public function testTheValuesAreCheckedFirst(): void
    {
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): Bookmark => $this->world->bookmarks->add('ana@example.com', World::lesson(), 'Lesson'));
        self::assertThrown(InvalidBookmark::class, 'A label', fn (): Bookmark => $this->world->bookmarks->add('ana', World::lesson(), ' '));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): ?Bookmark => $this->world->bookmarks->find('', World::lesson()));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): int => $this->world->bookmarks->count(''));
    }

    public function testRemovingTellsTheApplication(): void
    {
        $bookmark = $this->world->add();
        $this->world->bookmarks->remove('ana', $bookmark->id());

        self::assertNull($this->world->bookmarks->find('ana', World::lesson()));
        self::assertEquals([new BookmarkRemoved($bookmark->id(), 'ana', 'lesson', '1')], $this->world->events->take());
    }

    public function testTheBookmarkOfAnotherMemberAnswersAsAnUnknownOne(): void
    {
        $bookmark = $this->world->add('bob');

        self::assertThrown(BookmarkNotFound::class, \sprintf('No bookmark goes by "%s".', $bookmark->id()), fn () => $this->world->bookmarks->remove('ana', $bookmark->id()));
        self::assertThrown(BookmarkNotFound::class, 'No bookmark', fn (): Bookmark => $this->world->bookmarks->get('ana', '01JKB0000000000000000000ZZ'));
        self::assertThrown(InvalidBookmark::class, 'The bookmark identifier', fn (): Bookmark => $this->world->bookmarks->get('ana', 'nope'));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): Bookmark => $this->world->bookmarks->get('', $bookmark->id()));
        self::assertSame($bookmark, $this->world->bookmarks->get('bob', $bookmark->id()));
        self::assertSame([], $this->world->events->take());
    }

    public function testToggling(): void
    {
        $bookmark = $this->world->bookmarks->toggle('ana', World::lesson(), 'Lesson');

        self::assertInstanceOf(Bookmark::class, $bookmark);
        self::assertInstanceOf(BookmarkAdded::class, $this->world->events->take()[0]);
        self::assertNull($this->world->bookmarks->toggle('ana', World::lesson(), 'Lesson'));
        self::assertEquals([new BookmarkRemoved($bookmark->id(), 'ana', 'lesson', '1')], $this->world->events->take());
        self::assertSame(0, $this->world->bookmarks->count('ana'));
    }

    public function testAmongThePageOfTargets(): void
    {
        $one = $this->world->add('ana', World::lesson('1'));
        $page = $this->world->add('ana', new Target('wiki.page', '1'));
        $this->world->add('bob', World::lesson('2'));

        $found = $this->world->bookmarks->among('ana', [World::lesson('1'), World::lesson('2'), new Target('wiki.page', '1'), World::lesson('1'), new Target('forum', '1')]);

        self::assertSame(['lesson:1' => $one, 'wiki.page:1' => $page], $found);
        self::assertSame([], $this->world->bookmarks->among('ana', []));
        self::assertSame([], $this->world->bookmarks->among('cy', [World::lesson('1')]));
    }

    public function testAmongIsBounded(): void
    {
        $targets = array_map(static fn (int $i): Target => World::lesson((string) $i), range(1, 200));

        self::assertSame([], $this->world->bookmarks->among('ana', $targets));
        self::assertThrown(InvalidBookmark::class, "A member's bookmarks are looked for among 200 targets at most.", fn (): array => $this->world->bookmarks->among('ana', [...$targets, World::lesson('x')]));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): array => $this->world->bookmarks->among('', []));
    }

    public function testTheListingTheNewestFirst(): void
    {
        $first = $this->world->add('ana', World::lesson('1'));
        $this->world->clock->modify('+1 minute');
        $second = $this->world->add('ana', World::lesson('2'));
        $this->world->add('bob', World::lesson('3'));

        self::assertSame([$second, $first], $this->world->bookmarks->bookmarks('ana'));
        self::assertSame([$first], $this->world->bookmarks->bookmarks('ana', null, 1, 1));
        self::assertSame([$second], $this->world->bookmarks->bookmarks('ana', limit: 1));
        self::assertThrown(InvalidBookmark::class, 'A listing returns 1 to 200 rows', fn (): array => $this->world->bookmarks->bookmarks('ana', limit: 201));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): array => $this->world->bookmarks->bookmarks(''));
    }

    public function testTheListingOfAList(): void
    {
        $list = $this->world->lists->create('ana', 'Exam');
        $filed = $this->world->add('ana', World::lesson('1'));
        $this->world->add('ana', World::lesson('2'));
        $this->world->bookmarks->file('ana', $filed->id(), $list->id());

        self::assertSame([$filed], $this->world->bookmarks->bookmarks('ana', $list->id()));
        self::assertThrown(ListNotFound::class, 'No list', fn (): array => $this->world->bookmarks->bookmarks('bob', $list->id()));
        self::assertThrown(ListNotFound::class, 'No list', fn (): array => $this->world->bookmarks->bookmarks('ana', '01JKM0000000000000000000ZZ'));
    }

    public function testAnImportKeepsTheDateTheTargetWasKeptElsewhereButNeverALaterOne(): void
    {
        $earlier = new DateTimeImmutable('2020-05-01 08:00 UTC');

        self::assertEquals($earlier, $this->world->bookmarks->add('ana', World::lesson('1'), 'Lesson', $earlier)->createdAt());
        self::assertEquals($this->world->clock->now(), $this->world->bookmarks->add('ana', World::lesson('2'), 'Lesson', new DateTimeImmutable('2030-01-01 UTC'))->createdAt());
        self::assertEquals($this->world->clock->now(), $this->world->bookmarks->add('ana', World::lesson('3'), 'Lesson', $this->world->clock->now())->createdAt());
        self::assertEquals($this->world->clock->now(), $this->world->bookmarks->add('ana', World::lesson('4'), 'Lesson')->createdAt());
    }

    public function testTheLimitAndWhatAMemberMayBookmarkAreAskedWithoutAdding(): void
    {
        $world = new World(['lesson'], 7);
        $world->policy->private['lesson:2'] = ['bob'];

        self::assertSame(7, $world->bookmarks->limit());
        self::assertTrue($world->bookmarks->allows('ana', World::lesson('1')));
        self::assertFalse($world->bookmarks->allows('ana', World::lesson('2')));
        self::assertTrue($world->bookmarks->allows('bob', World::lesson('2')));
        self::assertFalse($world->bookmarks->allows('ana', new Target('forum', '1')));
        self::assertTrue($this->world->bookmarks->allows('ana', new Target('forum', '1')));
        self::assertThrown(InvalidBookmark::class, 'A member', static fn (): bool => $world->bookmarks->allows('ana@example.org', World::lesson('1')));
        self::assertSame(0, $world->bookmarks->count('ana'));
    }

    public function testAnnotating(): void
    {
        $bookmark = $this->world->add();

        self::assertSame("Read twice.\nThen the exercises.", $this->world->bookmarks->annotate('ana', $bookmark->id(), "  Read twice.\r\nThen the exercises. ")->note());
        self::assertSame("First paragraph.\n\nSecond one,\non two lines.", $this->world->bookmarks->annotate('ana', $bookmark->id(), "First paragraph.\r\rSecond one,\ron two lines.")->note());
        self::assertSame('', $this->world->bookmarks->annotate('ana', $bookmark->id(), '')->note());
        self::assertThrown(BookmarkNotFound::class, 'No bookmark', fn (): Bookmark => $this->world->bookmarks->annotate('bob', $bookmark->id(), 'x'));
    }

    public function testReminding(): void
    {
        $bookmark = $this->world->add();
        $at = new DateTimeImmutable('2026-12-09 08:00 UTC');

        self::assertEquals($at, $this->world->bookmarks->remind('ana', $bookmark->id(), $at)->remindAt());
        self::assertNull($this->world->bookmarks->remind('ana', $bookmark->id(), null)->remindAt());
        self::assertThrown(InvalidBookmark::class, 'A reminder is set in the future', fn (): Bookmark => $this->world->bookmarks->remind('ana', $bookmark->id(), new DateTimeImmutable('2026-12-02 10:00 UTC')));
        self::assertThrown(BookmarkNotFound::class, 'No bookmark', fn (): Bookmark => $this->world->bookmarks->remind('bob', $bookmark->id(), $at));
    }

    public function testFiling(): void
    {
        $list = $this->world->lists->create('ana', 'Exam');
        $other = $this->world->lists->create('bob', 'Exam');
        $bookmark = $this->world->add();

        self::assertSame($list->id(), $this->world->bookmarks->file('ana', $bookmark->id(), $list->id())->listId());
        self::assertThrown(ListNotFound::class, 'No list', fn (): Bookmark => $this->world->bookmarks->file('ana', $bookmark->id(), $other->id()));
        self::assertSame($list->id(), $bookmark->listId());
        self::assertNull($this->world->bookmarks->file('ana', $bookmark->id(), null)->listId());
        self::assertThrown(InvalidBookmark::class, 'The list identifier', fn (): Bookmark => $this->world->bookmarks->file('ana', $bookmark->id(), 'x'));
    }

    public function testEveryChangeIsSaved(): void
    {
        $list = $this->world->lists->create('ana', 'Exam');
        $bookmark = $this->world->add();

        $this->world->bookmarks->annotate('ana', $bookmark->id(), 'Note');
        self::assertSame([$bookmark->id()], $this->world->repository->takeSaved());
        $this->world->bookmarks->remind('ana', $bookmark->id(), new DateTimeImmutable('2026-12-09 08:00 UTC'));
        self::assertSame([$bookmark->id()], $this->world->repository->takeSaved());
        $this->world->bookmarks->file('ana', $bookmark->id(), $list->id());
        self::assertSame([$bookmark->id()], $this->world->repository->takeSaved());
    }

    public function testTheListingHoldsFiftyRowsByDefault(): void
    {
        for ($i = 0; $i < 51; ++$i) {
            $this->world->add('ana', World::lesson((string) $i));
        }

        self::assertCount(50, $this->world->bookmarks->bookmarks('ana'));
        self::assertCount(1, $this->world->bookmarks->bookmarks('ana', offset: 50));
    }
}
