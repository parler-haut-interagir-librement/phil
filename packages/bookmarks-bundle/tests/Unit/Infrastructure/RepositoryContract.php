<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string B1 = '01JKB00000000000000000000A';

    protected const string B2 = '01JKB00000000000000000000B';

    protected const string B3 = '01JKB00000000000000000000C';

    protected const string B4 = '01JKB00000000000000000000D';

    protected const string L1 = '01JKM00000000000000000000A';

    protected const string L2 = '01JKM00000000000000000000B';

    abstract protected function store(): BookmarkRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function bookmark(string $id, string $member = 'ana', string $type = 'lesson', string $target = '1', string $at = '2026-12-02 10:00', ?string $listId = null): Bookmark
    {
        $bookmark = new Bookmark($id, $member, new Target($type, $target), 'Label '.$target, self::at($at));
        $bookmark->file($listId);
        $this->store()->save($bookmark);

        return $bookmark;
    }

    protected function list(string $id, string $member = 'ana', string $name = 'Exam'): BookmarkList
    {
        $list = new BookmarkList($id, $member, $name, self::at('2026-12-02 10:00'));
        $this->store()->saveList($list);

        return $list;
    }

    /**
     * @param list<Bookmark> $bookmarks
     *
     * @return list<string>
     */
    protected static function ids(array $bookmarks): array
    {
        return array_map(static fn (Bookmark $bookmark): string => $bookmark->id(), $bookmarks);
    }

    public function testABookmarkIsFoundByIdentifierAndTarget(): void
    {
        $this->bookmark(self::B1);
        $this->bookmark(self::B2, 'bob');
        $this->refresh();

        self::assertSame('Label 1', $this->store()->find(self::B1)?->label());
        self::assertNull($this->store()->find(self::B3));
        self::assertSame(self::B1, $this->store()->findByTarget('ana', new Target('lesson', '1'))?->id());
        self::assertSame(self::B2, $this->store()->findByTarget('bob', new Target('lesson', '1'))?->id());
        self::assertNull($this->store()->findByTarget('ana', new Target('lesson', '2')));
        self::assertNull($this->store()->findByTarget('ana', new Target('wiki', '1')));
    }

    public function testEverythingIsKept(): void
    {
        $bookmark = $this->bookmark(self::B1, listId: self::L1);
        $bookmark->annotate("One\nTwo");
        $bookmark->remind(self::at('2026-12-09 08:00'), self::at('2026-12-02 10:00'));
        $bookmark->targetRemoved(self::at('2026-12-03 10:00'));
        $this->store()->save($bookmark);
        $this->refresh();

        $kept = $this->store()->find(self::B1);

        self::assertNotNull($kept);
        self::assertSame('ana', $kept->member());
        self::assertSame('lesson:1', $kept->target()->key());
        self::assertSame("One\nTwo", $kept->note());
        self::assertSame(self::L1, $kept->listId());
        self::assertEquals(self::at('2026-12-09 08:00'), $kept->remindAt());
        self::assertEquals(self::at('2026-12-03 10:00'), $kept->targetRemovedAt());
        self::assertEquals(self::at('2026-12-02 10:00'), $kept->createdAt());
    }

    public function testRemovingAndCounting(): void
    {
        $bookmark = $this->bookmark(self::B1);
        $this->bookmark(self::B2, target: '2');
        $this->bookmark(self::B3, 'bob');

        self::assertSame(2, $this->store()->count('ana'));
        $this->store()->remove($bookmark);
        $this->refresh();

        self::assertNull($this->store()->find(self::B1));
        self::assertSame(1, $this->store()->count('ana'));
        self::assertSame(1, $this->store()->count('bob'));
        self::assertSame(0, $this->store()->count('cy'));
    }

    public function testTheListingTheNewestFirst(): void
    {
        $this->bookmark(self::B1, target: '1', at: '2026-12-02 10:00');
        $this->bookmark(self::B2, target: '2', at: '2026-12-02 11:00', listId: self::L1);
        $this->bookmark(self::B3, target: '3', at: '2026-12-02 11:00', listId: self::L1);
        $this->bookmark(self::B4, 'bob', at: '2026-12-02 12:00');
        $this->refresh();

        self::assertSame([self::B3, self::B2, self::B1], self::ids($this->store()->bookmarks('ana', null, 10, 0)));
        self::assertSame([self::B2], self::ids($this->store()->bookmarks('ana', null, 1, 1)));
        self::assertSame([self::B3, self::B2], self::ids($this->store()->bookmarks('ana', self::L1, 10, 0)));
        self::assertSame([self::B2], self::ids($this->store()->bookmarks('ana', self::L1, 10, 1)));
        self::assertSame([], $this->store()->bookmarks('ana', self::L2, 10, 0));
        self::assertSame([], $this->store()->bookmarks('cy', null, 10, 0));
    }

    public function testAmongTheTargetsByTypeThenIdentifier(): void
    {
        $this->bookmark(self::B2, type: 'lesson', target: '2');
        $this->bookmark(self::B3, type: 'wiki', target: 'a');
        $this->bookmark(self::B1, type: 'wiki', target: 'b');
        $this->bookmark(self::B4, 'bob', type: 'lesson', target: '2');
        $this->refresh();

        self::assertSame([self::B2, self::B3, self::B1], self::ids($this->store()->among('ana', ['wiki' => ['b', 'a', 'c'], 'lesson' => ['2', '9']])));
        self::assertSame([self::B2], self::ids($this->store()->among('ana', ['lesson' => ['2'], 'wiki' => []])));
        self::assertSame([self::B2], self::ids($this->store()->among('ana', ['forum' => [], 'lesson' => ['2']])));
        self::assertSame([], $this->store()->among('ana', ['forum' => ['b']]));
        self::assertSame([], $this->store()->among('ana', []));
        self::assertSame([self::B4], self::ids($this->store()->among('bob', ['lesson' => ['2']])));
    }

    public function testAmongSortsByTypeBeforeIdentifier(): void
    {
        $this->bookmark(self::B1, type: 'wiki', target: 'c');
        $this->bookmark(self::B2, type: 'wiki', target: 'a');
        $this->bookmark(self::B3, type: 'lesson', target: 'z');
        $this->refresh();

        self::assertSame([self::B3, self::B2, self::B1], self::ids($this->store()->among('ana', ['wiki' => ['a', 'c'], 'lesson' => ['z']])));
    }

    public function testTheRemindersDue(): void
    {
        $now = self::at('2026-12-02 10:00');
        $late = $this->bookmark(self::B1, target: '1');
        $early = $this->bookmark(self::B2, 'bob', target: '2');
        $due = $this->bookmark(self::B3, 'cy', target: '3');
        $future = $this->bookmark(self::B4, 'dee', target: '4');
        $this->bookmark('01JKB00000000000000000000E', 'eve', target: '5');

        foreach ([[$late, '2026-12-03 09:00'], [$early, '2026-12-03 08:00'], [$due, '2026-12-03 09:00'], [$future, '2026-12-03 09:00:01']] as [$bookmark, $at]) {
            $bookmark->remind(self::at($at), $now);
            $this->store()->save($bookmark);
        }

        $this->refresh();

        self::assertSame([self::B2, self::B1, self::B3], self::ids($this->store()->due(self::at('2026-12-03 09:00'), 10)));
        self::assertSame([self::B2, self::B1], self::ids($this->store()->due(self::at('2026-12-03 09:00'), 2)));
        self::assertSame([], $this->store()->due(self::at('2026-12-03 07:59'), 10));
    }

    public function testARemovedTarget(): void
    {
        $loaded = $this->bookmark(self::B1);
        $this->bookmark(self::B2, 'bob');
        $this->bookmark(self::B3, target: '2');
        $this->bookmark(self::B4, type: 'wiki');

        self::assertSame(2, $this->store()->markTargetRemoved(new Target('lesson', '1'), self::at('2026-12-03')));
        self::assertEquals(self::at('2026-12-03'), $loaded->targetRemovedAt());
        self::assertSame(0, $this->store()->markTargetRemoved(new Target('lesson', '1'), self::at('2026-12-04')));
        $this->refresh();

        self::assertEquals(self::at('2026-12-03'), $this->store()->find(self::B1)?->targetRemovedAt());
        self::assertEquals(self::at('2026-12-03'), $this->store()->find(self::B2)?->targetRemovedAt());
        self::assertNull($this->store()->find(self::B3)?->targetRemovedAt());
        self::assertNull($this->store()->find(self::B4)?->targetRemovedAt());
    }

    public function testARelabelledTarget(): void
    {
        $loaded = $this->bookmark(self::B1);
        $this->bookmark(self::B2, 'bob');
        $this->bookmark(self::B3, target: '2');
        $this->bookmark(self::B4, type: 'wiki');

        self::assertSame(2, $this->store()->relabelTarget(new Target('lesson', '1'), 'New'));
        self::assertSame('New', $loaded->label());
        self::assertSame(0, $this->store()->relabelTarget(new Target('lesson', '1'), 'New'));
        $this->refresh();

        self::assertSame('New', $this->store()->find(self::B2)?->label());
        self::assertSame('Label 2', $this->store()->find(self::B3)?->label());
        self::assertSame('Label 1', $this->store()->find(self::B4)?->label());
    }

    public function testListsByIdentifierNameAndLink(): void
    {
        $list = $this->list(self::L1);
        $list->share(hash('sha256', 'token'), self::at('2026-12-03'));
        $this->store()->saveList($list);
        $this->list(self::L2, 'bob');
        $this->refresh();

        self::assertSame('Exam', $this->store()->findList(self::L1)?->name());
        self::assertNull($this->store()->findList('01JKM00000000000000000000Z'));
        self::assertSame(self::L1, $this->store()->findListByName('ana', 'exam')?->id());
        self::assertSame(self::L2, $this->store()->findListByName('bob', 'exam')?->id());
        self::assertNull($this->store()->findListByName('ana', 'Exam'));
        self::assertNull($this->store()->findListByName('cy', 'exam'));
        self::assertSame(self::L1, $this->store()->findListByShareHash(hash('sha256', 'token'))?->id());
        self::assertEquals(self::at('2026-12-03'), $this->store()->findList(self::L1)?->sharedAt());
        self::assertNull($this->store()->findListByShareHash(hash('sha256', 'other')));
    }

    public function testTheListsOfAMemberByName(): void
    {
        $this->list(self::L2, name: 'Exam');
        $this->list(self::L1, name: 'later');
        $this->list('01JKM00000000000000000000C', 'bob', 'A');
        $this->refresh();

        self::assertSame([self::L2, self::L1], array_map(static fn (BookmarkList $list): string => $list->id(), $this->store()->lists('ana')));
        self::assertSame(2, $this->store()->countLists('ana'));
        self::assertSame(0, $this->store()->countLists('cy'));
        self::assertSame([], $this->store()->lists('cy'));
    }

    public function testRemovingAListKeepsItsBookmarks(): void
    {
        $list = $this->list(self::L1);
        $this->list(self::L2, name: 'Later');
        $loaded = $this->bookmark(self::B1, listId: self::L1);
        $this->bookmark(self::B2, target: '2', listId: self::L2);

        $this->store()->removeList($list);

        self::assertNull($loaded->listId());
        $this->refresh();

        self::assertNull($this->store()->findList(self::L1));
        self::assertNull($this->store()->find(self::B1)?->listId());
        self::assertSame(self::L2, $this->store()->find(self::B2)?->listId());
    }

    public function testEveryBookmarkOfAMemberTheOldestFirst(): void
    {
        $this->bookmark(self::B2, target: '2', at: '2026-12-02 11:00');
        $this->bookmark(self::B1, target: '1', at: '2026-12-02 11:00');
        $this->bookmark(self::B3, target: '3', at: '2026-12-02 09:00');
        $this->bookmark(self::B4, 'bob');
        $this->refresh();

        self::assertSame([self::B3, self::B1, self::B2], self::ids($this->store()->allOf('ana')));
        self::assertSame([], $this->store()->allOf('cy'));
    }

    public function testForgettingAMember(): void
    {
        $this->list(self::L1);
        $this->list(self::L2, 'bob');
        $this->bookmark(self::B1);
        $this->bookmark(self::B2, target: '2');
        $this->bookmark(self::B3, 'bob');

        self::assertSame(2, $this->store()->forget('ana'));
        $this->refresh();

        self::assertNull($this->store()->find(self::B1));
        self::assertNull($this->store()->findList(self::L1));
        self::assertSame(0, $this->store()->count('ana'));
        self::assertSame(1, $this->store()->count('bob'));
        self::assertNotNull($this->store()->findList(self::L2));
        self::assertSame(0, $this->store()->forget('ana'));
    }

    public function testATransactionAnswersWhatItsWorkAnswers(): void
    {
        self::assertSame('done', $this->store()->transactional(function (): string {
            $this->bookmark(self::B1);

            return 'done';
        }));
        $this->refresh();

        self::assertNotNull($this->store()->find(self::B1));
    }
}
