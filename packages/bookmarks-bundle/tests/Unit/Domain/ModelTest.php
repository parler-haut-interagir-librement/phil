<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\BookmarksBundle\Domain\Event\BookmarkAdded;
use Phil\BookmarksBundle\Domain\Event\BookmarkReminderDue;
use Phil\BookmarksBundle\Domain\Event\BookmarkRemoved;
use Phil\BookmarksBundle\Domain\Exception\BookmarkNotFound;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Exception\ListNameTaken;
use Phil\BookmarksBundle\Domain\Exception\ListNotFound;
use Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Target::class)]
#[CoversClass(Bookmark::class)]
#[CoversClass(BookmarkList::class)]
#[CoversClass(BookmarkAdded::class)]
#[CoversClass(BookmarkRemoved::class)]
#[CoversClass(BookmarkReminderDue::class)]
#[CoversClass(InvalidBookmark::class)]
#[CoversClass(BookmarkNotFound::class)]
#[CoversClass(ListNotFound::class)]
#[CoversClass(LimitReached::class)]
#[CoversClass(ListNameTaken::class)]
#[CoversClass(TargetNotAllowed::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string ID = '01JKB00000000000000000000A';

    private const string LIST = '01JKM00000000000000000000A';

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    private function bookmark(): Bookmark
    {
        return new Bookmark(self::ID, 'ana', new Target('lesson', '12'), ' Vectors ', self::at('2026-12-02 10:00'));
    }

    public function testATarget(): void
    {
        $target = new Target('forum.thread', 'a:b');

        self::assertSame('forum.thread', $target->type);
        self::assertSame('a:b', $target->id);
        self::assertSame('forum.thread:a:b', $target->key());
        self::assertThrown(InvalidBookmark::class, 'A target type', static fn (): Target => new Target('a:b', '1'));
        self::assertThrown(InvalidBookmark::class, 'A target identifier', static fn (): Target => new Target('a', ''));
    }

    public function testABookmark(): void
    {
        $bookmark = $this->bookmark();

        self::assertSame(self::ID, $bookmark->id());
        self::assertSame('ana', $bookmark->member());
        self::assertEquals(new Target('lesson', '12'), $bookmark->target());
        self::assertSame('Vectors', $bookmark->label());
        self::assertSame('', $bookmark->note());
        self::assertNull($bookmark->listId());
        self::assertNull($bookmark->remindAt());
        self::assertNull($bookmark->remindedAt());
        self::assertNull($bookmark->targetRemovedAt());
        self::assertFalse($bookmark->isTargetRemoved());
        self::assertEquals(self::at('2026-12-02 10:00'), $bookmark->createdAt());
    }

    public function testABookmarkChecksItsValues(): void
    {
        $target = new Target('lesson', '1');
        $at = self::at('2026-12-02 10:00');

        self::assertThrown(InvalidBookmark::class, 'The bookmark identifier', static fn (): Bookmark => new Bookmark('x', 'ana', $target, 'L', $at));
        self::assertThrown(InvalidBookmark::class, 'A member', static fn (): Bookmark => new Bookmark(self::ID, '', $target, 'L', $at));
        self::assertThrown(InvalidBookmark::class, 'A label', static fn (): Bookmark => new Bookmark(self::ID, 'ana', $target, '', $at));
    }

    public function testABookmarkChanges(): void
    {
        $bookmark = $this->bookmark();
        $bookmark->annotate(' Note ');
        $bookmark->file(self::LIST);
        $bookmark->relabel(' Vectors 2 ');

        self::assertSame('Note', $bookmark->note());
        self::assertSame(self::LIST, $bookmark->listId());
        self::assertSame('Vectors 2', $bookmark->label());
        self::assertThrown(InvalidBookmark::class, 'A note', static fn () => $bookmark->annotate(str_repeat('a', 1_001)));
        self::assertThrown(InvalidBookmark::class, 'The list identifier', static fn () => $bookmark->file('x'));
        self::assertThrown(InvalidBookmark::class, 'A label', static fn () => $bookmark->relabel(''));

        $bookmark->file(null);
        self::assertNull($bookmark->listId());
    }

    public function testAReminderIsInTheFutureTenYearsAheadAtMost(): void
    {
        $bookmark = $this->bookmark();
        $now = self::at('2026-12-02 10:00');

        $bookmark->remind(self::at('2026-12-02 10:00:01'), $now);
        self::assertEquals(self::at('2026-12-02 10:00:01'), $bookmark->remindAt());
        $bookmark->remind(self::at('2036-12-02 10:00'), $now);
        self::assertEquals(self::at('2036-12-02 10:00'), $bookmark->remindAt());

        foreach ([$now, self::at('2026-12-01'), self::at('2036-12-02 10:00:01')] as $at) {
            self::assertThrown(InvalidBookmark::class, 'A reminder is set in the future, ten years ahead at most.', static fn () => $bookmark->remind($at, $now));
        }

        $bookmark->reminded(self::at('2026-12-03 10:00'));
        self::assertNull($bookmark->remindAt());
        self::assertEquals(self::at('2026-12-03 10:00'), $bookmark->remindedAt());

        $bookmark->remind(self::at('2026-12-05'), $now);
        $bookmark->remind(null, $now);
        self::assertNull($bookmark->remindAt());
    }

    public function testARemovedTargetKeepsItsFirstDate(): void
    {
        $bookmark = $this->bookmark();
        $bookmark->targetRemoved(self::at('2026-12-03'));
        $bookmark->targetRemoved(self::at('2026-12-04'));

        self::assertTrue($bookmark->isTargetRemoved());
        self::assertEquals(self::at('2026-12-03'), $bookmark->targetRemovedAt());
    }

    public function testAList(): void
    {
        $list = new BookmarkList(self::LIST, 'ana', ' ÉXAM ', self::at('2026-12-02 10:00'));

        self::assertSame(self::LIST, $list->id());
        self::assertSame('ana', $list->member());
        self::assertSame('ÉXAM', $list->name());
        self::assertSame('éxam', $list->nameKey());
        self::assertEquals(self::at('2026-12-02 10:00'), $list->createdAt());
        self::assertFalse($list->isShared());
        self::assertNull($list->shareHash());
        self::assertNull($list->sharedAt());

        $list->rename('Later');
        self::assertSame('Later', $list->name());
        self::assertSame('later', $list->nameKey());

        $hash = hash('sha256', 'x');
        $list->share($hash, self::at('2026-12-03'));
        self::assertTrue($list->isShared());
        self::assertSame($hash, $list->shareHash());
        self::assertEquals(self::at('2026-12-03'), $list->sharedAt());

        foreach (['', strtoupper($hash), $hash.'0', substr($hash, 1), $hash."\n"] as $other) {
            self::assertThrown(InvalidBookmark::class, 'A shared link is kept as its SHA-256, in 64 lowercase hexadecimal digits.', static fn () => $list->share($other, self::at('2026-12-04')));
        }

        $list->unshare();
        self::assertFalse($list->isShared());
        self::assertNull($list->sharedAt());
    }

    public function testAListChecksItsValues(): void
    {
        $at = self::at('2026-12-02 10:00');

        self::assertThrown(InvalidBookmark::class, 'The list identifier', static fn (): BookmarkList => new BookmarkList('x', 'ana', 'Exam', $at));
        self::assertThrown(InvalidBookmark::class, 'A member', static fn (): BookmarkList => new BookmarkList(self::LIST, '', 'Exam', $at));
        self::assertThrown(InvalidBookmark::class, 'A list name', static fn (): BookmarkList => new BookmarkList(self::LIST, 'ana', '', $at));
    }

    public function testTheEventsCarryIdentifiersOnly(): void
    {
        foreach ([BookmarkAdded::class, BookmarkRemoved::class, BookmarkReminderDue::class] as $class) {
            $event = new $class(self::ID, 'ana', 'lesson', '12');
            self::assertSame([self::ID, 'ana', 'lesson', '12'], [$event->bookmarkId, $event->member, $event->targetType, $event->targetId]);
        }
    }

    public function testTheMessages(): void
    {
        self::assertSame('A member keeps at most 3 bookmarks.', LimitReached::bookmarks(3)->getMessage());
        self::assertSame('A member keeps at most 4 lists.', LimitReached::lists(4)->getMessage());
        self::assertSame('A list is already named "Exam".', ListNameTaken::of('Exam')->getMessage());
        self::assertSame('No list is shared by this link.', ListNotFound::shared()->getMessage());
        self::assertSame('No list goes by "'.str_repeat('a', 40).'".', ListNotFound::of(str_repeat('a', 50))->getMessage());
        self::assertSame('No bookmark goes by "'.str_repeat('a', 40).'".', BookmarkNotFound::of(str_repeat('a', 50))->getMessage());
        self::assertSame('No bookmark goes by "?".', BookmarkNotFound::of("\xFF")->getMessage());
        self::assertSame('No bookmark goes by "'.str_repeat('é', 40).'".', BookmarkNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No list goes by "'.str_repeat('é', 40).'".', ListNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('The member may not bookmark "'.str_repeat('é', 80).'".', TargetNotAllowed::of(str_repeat('é', 90))->getMessage());
        self::assertSame('No list goes by "?".', ListNotFound::of("\xFF")->getMessage());
        self::assertSame('The targets of type "x" are not bookmarked.', TargetNotAllowed::type('x')->getMessage());
        self::assertSame('The member may not bookmark "'.str_repeat('a', 80).'".', TargetNotAllowed::of(str_repeat('a', 90))->getMessage());
        self::assertSame('The member may not bookmark "?".', TargetNotAllowed::of("\xFF")->getMessage());
        self::assertSame('Bad.', InvalidBookmark::because('Bad.')->getMessage());
    }
}
