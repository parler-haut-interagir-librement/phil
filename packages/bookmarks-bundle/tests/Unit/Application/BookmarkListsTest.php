<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\BookmarkLists;
use Phil\BookmarksBundle\Application\SharedBookmark;
use Phil\BookmarksBundle\Application\SharedList;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Exception\ListNameTaken;
use Phil\BookmarksBundle\Domain\Exception\ListNotFound;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(BookmarkLists::class)]
#[CoversClass(SharedList::class)]
#[CoversClass(SharedBookmark::class)]
final class BookmarkListsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testCreatingAndListingByName(): void
    {
        $exam = $this->world->lists->create('ana', ' Exam ');
        $later = $this->world->lists->create('ana', 'later');
        $this->world->lists->create('bob', 'Zeta');

        self::assertSame('Exam', $exam->name());
        self::assertSame('ana', $exam->member());
        self::assertEquals(new DateTimeImmutable('2026-12-02 10:00 UTC'), $exam->createdAt());
        self::assertSame([$exam, $later], $this->world->lists->lists('ana'));
        self::assertSame($exam, $this->world->lists->get('ana', $exam->id()));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): array => $this->world->lists->lists(''));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): BookmarkList => $this->world->lists->create('', 'x'));
    }

    public function testTheNamesAreUniqueWhateverTheirCase(): void
    {
        $this->world->lists->create('ana', 'Exam');

        self::assertThrown(ListNameTaken::class, 'A list is already named "EXAM".', fn (): BookmarkList => $this->world->lists->create('ana', 'EXAM'));
        self::assertSame('EXAM', $this->world->lists->create('bob', 'EXAM')->name());
        self::assertCount(1, $this->world->lists->lists('ana'));
    }

    public function testTheListsOfAMemberAreBounded(): void
    {
        $world = new World(maxLists: 1);
        $world->lists->create('ana', 'One');
        $world->lists->create('bob', 'One');

        self::assertThrown(LimitReached::class, 'A member keeps at most 1 lists.', static fn (): BookmarkList => $world->lists->create('ana', 'Two'));
        self::assertSame(1, $world->lists->limit());
        self::assertSame(BookmarkLists::DEFAULT_MAX_LISTS, $this->world->lists->limit());

        $repository = new InMemoryBookmarkRepository();
        self::assertSame([], new BookmarkLists($repository, new RulesPolicy(), new MockClock(), BookmarkLists::MAX_LISTS)->lists('ana'));
        self::assertThrown(InvalidBookmark::class, 'A member keeps 1 to 1000 lists at most.', static fn (): BookmarkLists => new BookmarkLists($repository, new RulesPolicy(), new MockClock(), 0));
        self::assertThrown(InvalidBookmark::class, 'A member keeps 1 to 1000 lists at most.', static fn (): BookmarkLists => new BookmarkLists($repository, new RulesPolicy(), new MockClock(), BookmarkLists::MAX_LISTS + 1));
    }

    public function testRenaming(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $this->world->lists->create('ana', 'Later');

        self::assertSame('EXAM', $this->world->lists->rename('ana', $exam->id(), 'EXAM')->name());
        self::assertSame('exam', $exam->nameKey());
        self::assertThrown(ListNameTaken::class, 'A list is already named "later".', fn (): BookmarkList => $this->world->lists->rename('ana', $exam->id(), 'later'));
        self::assertSame('EXAM', $exam->name());
        self::assertThrown(InvalidBookmark::class, 'A list name', fn (): BookmarkList => $this->world->lists->rename('ana', $exam->id(), ''));
        self::assertThrown(ListNotFound::class, 'No list', fn (): BookmarkList => $this->world->lists->rename('bob', $exam->id(), 'Mine'));
    }

    public function testDeletingKeepsTheBookmarks(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $bookmark = $this->world->add();
        $this->world->bookmarks->file('ana', $bookmark->id(), $exam->id());

        self::assertThrown(ListNotFound::class, 'No list', fn () => $this->world->lists->delete('bob', $exam->id()));
        $this->world->lists->delete('ana', $exam->id());

        self::assertSame([], $this->world->lists->lists('ana'));
        self::assertNull($this->world->bookmarks->get('ana', $bookmark->id())->listId());
    }

    public function testTheListOfAnotherMemberAnswersAsAnUnknownOne(): void
    {
        $list = $this->world->lists->create('bob', 'Exam');

        self::assertThrown(ListNotFound::class, \sprintf('No list goes by "%s".', $list->id()), fn (): BookmarkList => $this->world->lists->get('ana', $list->id()));
        self::assertThrown(ListNotFound::class, 'No list', fn (): BookmarkList => $this->world->lists->get('ana', '01JKM0000000000000000000ZZ'));
        self::assertThrown(InvalidBookmark::class, 'The list identifier', fn (): BookmarkList => $this->world->lists->get('ana', 'x'));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): BookmarkList => $this->world->lists->get('', $list->id()));
    }

    public function testSharingByASecretLink(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $old = $this->world->add('ana', World::lesson('1'), 'Vectors');
        $this->world->bookmarks->annotate('ana', $old->id(), 'private note');
        $this->world->clock->modify('+1 minute');

        $new = $this->world->add('ana', World::lesson('2'), 'Matrices');
        $this->world->add('ana', World::lesson('3'), 'Not filed');
        $this->world->bookmarks->file('ana', $old->id(), $exam->id());
        $this->world->bookmarks->file('ana', $new->id(), $exam->id());

        $token = $this->world->lists->share('ana', $exam->id());

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $token);
        self::assertSame(hash('sha256', $token), $exam->shareHash());
        self::assertTrue($exam->isShared());

        $shared = $this->world->lists->shared($token);

        self::assertSame('Exam', $shared->name);
        self::assertEquals([
            new SharedBookmark(World::lesson('2'), 'Matrices', new DateTimeImmutable('2026-12-02 10:01 UTC')),
            new SharedBookmark(World::lesson('1'), 'Vectors', new DateTimeImmutable('2026-12-02 10:00 UTC')),
        ], $shared->bookmarks);
        self::assertEquals([new SharedBookmark(World::lesson('1'), 'Vectors', new DateTimeImmutable('2026-12-02 10:00 UTC'))], $this->world->lists->shared($token, 'bob', 1, 1)->bookmarks);
        self::assertThrown(InvalidBookmark::class, 'A listing', fn (): SharedList => $this->world->lists->shared($token, null, 0));
    }

    public function testASharedListHidesWhatItsReaderMayNotSee(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $removed = $this->world->add('ana', World::lesson('1'));
        $hidden = $this->world->add('ana', new Target('wiki.page', 'staff'));
        $this->world->bookmarks->file('ana', $removed->id(), $exam->id());
        $this->world->bookmarks->file('ana', $hidden->id(), $exam->id());
        $this->world->maintenance->targetRemoved(World::lesson('1'));
        $this->world->policy->private['wiki.page:staff'] = ['ana', 'bob'];
        $token = $this->world->lists->share('ana', $exam->id());

        self::assertSame([], $this->world->lists->shared($token)->bookmarks);
        self::assertSame([], $this->world->lists->shared($token, 'cy')->bookmarks);
        self::assertSame('staff', $this->world->lists->shared($token, 'bob')->bookmarks[0]->target->id);
    }

    public function testSharingAgainReplacesTheLink(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $first = $this->world->lists->share('ana', $exam->id());
        $second = $this->world->lists->share('ana', $exam->id());

        self::assertNotSame($first, $second);
        self::assertThrown(ListNotFound::class, 'No list is shared by this link.', fn (): SharedList => $this->world->lists->shared($first));
        self::assertSame('Exam', $this->world->lists->shared($second)->name);
        self::assertThrown(ListNotFound::class, 'No list', fn (): string => $this->world->lists->share('bob', $exam->id()));
    }

    public function testUnsharing(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $token = $this->world->lists->share('ana', $exam->id());

        self::assertThrown(ListNotFound::class, 'No list', fn () => $this->world->lists->unshare('bob', $exam->id()));
        $this->world->lists->unshare('ana', $exam->id());

        self::assertFalse($exam->isShared());
        self::assertNull($exam->sharedAt());
        self::assertThrown(ListNotFound::class, 'No list is shared by this link.', fn (): SharedList => $this->world->lists->shared($token));
    }

    public function testALinkOfAnotherShapeIsUnknown(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $token = $this->world->lists->share('ana', $exam->id());

        foreach ([substr($token, 1), $token.'A', '', str_repeat('=', 43), ' '.substr($token, 1), substr($token, 1)."\n"] as $link) {
            self::assertThrown(ListNotFound::class, 'No list is shared by this link.', fn (): SharedList => $this->world->lists->shared($link));
        }
    }

    public function testEveryChangeIsSaved(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        self::assertSame([$exam->id()], $this->world->repository->takeSaved());
        $this->world->lists->rename('ana', $exam->id(), 'Later');
        self::assertSame([$exam->id()], $this->world->repository->takeSaved());
        $this->world->lists->share('ana', $exam->id());
        self::assertSame([$exam->id()], $this->world->repository->takeSaved());
        $this->world->lists->unshare('ana', $exam->id());
        self::assertSame([$exam->id()], $this->world->repository->takeSaved());
    }

    public function testALinkOfAnotherShapeIsNeverLookedFor(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $token = $this->world->lists->share('ana', $exam->id());

        foreach ([$token.'A', 'A'.$token, $token."\n", substr($token, 1).'=', ''] as $link) {
            self::assertThrown(ListNotFound::class, 'No list is shared by this link.', fn (): SharedList => $this->world->lists->shared($link));
        }

        self::assertSame([], $this->world->repository->hashes);
        $this->world->lists->shared($token);
        self::assertSame([hash('sha256', $token)], $this->world->repository->hashes);
    }

    public function testASharedListHoldsFiftyRowsByDefault(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');

        for ($i = 0; $i < 51; ++$i) {
            $this->world->bookmarks->file('ana', $this->world->add('ana', World::lesson((string) $i))->id(), $exam->id());
        }

        $token = $this->world->lists->share('ana', $exam->id());

        self::assertCount(50, $this->world->lists->shared($token)->bookmarks);
        self::assertCount(1, $this->world->lists->shared($token, offset: 50)->bookmarks);
    }
}
