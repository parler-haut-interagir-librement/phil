<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Reminders;
use Phil\BookmarksBundle\Domain\Event\BookmarkReminderDue;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Reminders::class)]
final class RemindersTest extends TestCase
{
    use AssertsThrown;

    public function testTheRemindersDueAreSentOnceTheEarliestFirst(): void
    {
        $world = new World();
        $late = $world->add('ana', World::lesson('1'));
        $early = $world->add('bob', World::lesson('2'));
        $future = $world->add('cy', World::lesson('3'));
        $world->bookmarks->remind('ana', $late->id(), new DateTimeImmutable('2026-12-03 09:00 UTC'));
        $world->bookmarks->remind('bob', $early->id(), new DateTimeImmutable('2026-12-03 08:00 UTC'));
        $world->bookmarks->remind('cy', $future->id(), new DateTimeImmutable('2026-12-04 08:00 UTC'));
        $world->clock->modify('2026-12-03 09:00 UTC');

        self::assertSame(1, $world->reminders->sendDue(1));
        self::assertEquals([new BookmarkReminderDue($early->id(), 'bob', 'lesson', '2')], $world->events->take());
        self::assertNull($early->remindAt());
        self::assertEquals(new DateTimeImmutable('2026-12-03 09:00 UTC'), $early->remindedAt());

        self::assertSame(1, $world->reminders->sendDue());
        self::assertEquals([new BookmarkReminderDue($late->id(), 'ana', 'lesson', '1')], $world->events->take());
        self::assertSame(0, $world->reminders->sendDue());
        self::assertSame([], $world->events->take());
        self::assertNotNull($future->remindAt());
    }

    public function testTheBatchIsBounded(): void
    {
        $reminders = new Reminders(new InMemoryBookmarkRepository(), new MockClock());

        self::assertSame(0, $reminders->sendDue(Reminders::MAX_LIMIT));
        self::assertSame(0, $reminders->sendDue(1));
        self::assertThrown(InvalidBookmark::class, 'A batch sends 1 to 1000 reminders.', static fn (): int => $reminders->sendDue(0));
        self::assertThrown(InvalidBookmark::class, 'A batch sends 1 to 1000 reminders.', static fn (): int => $reminders->sendDue(Reminders::MAX_LIMIT + 1));
    }

    public function testWithoutDispatcherTheRemindersAreStillSaved(): void
    {
        $world = new World();
        $bookmark = $world->add();
        $world->bookmarks->remind('ana', $bookmark->id(), new DateTimeImmutable('2026-12-02 11:00 UTC'));
        $world->clock->modify('+2 hours');

        self::assertSame(1, new Reminders($world->repository, $world->clock)->sendDue());
        self::assertNull($bookmark->remindAt());
    }

    public function testABatchSendsEveryReminderDueAndSavesEach(): void
    {
        $world = new World();
        $ana = $world->add('ana');
        $bob = $world->add('bob');
        $world->bookmarks->remind('ana', $ana->id(), new DateTimeImmutable('2026-12-02 11:00 UTC'));
        $world->bookmarks->remind('bob', $bob->id(), new DateTimeImmutable('2026-12-02 11:00 UTC'));
        $world->repository->takeSaved();
        $world->clock->modify('+2 hours');

        self::assertSame(2, $world->reminders->sendDue());
        self::assertCount(2, $world->events->take());
        self::assertEqualsCanonicalizing([$ana->id(), $bob->id()], $world->repository->takeSaved());
    }
}
