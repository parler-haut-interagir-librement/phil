<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ForumBundle\Application\ReadMarks;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadMarks::class)]
final class ReadMarksTest extends TestCase
{
    public function testWhatCameAfterTheMarkIsUnread(): void
    {
        $world = new World();
        $read = $world->thread();
        $never = $world->thread();
        $world->marks->markRead($read->id(), 'bob');

        self::assertSame([$never->id()], $world->marks->unread('bob', [$read, $never]));
        self::assertSame(0, $world->marks->unreadCount($read->id(), 'bob'));
        self::assertNull($world->marks->firstUnread($read->id(), 'bob'));

        $world->clock->modify('+1 minute');
        $first = $world->replies->reply($read->id(), 'cy', 'New.');
        $world->clock->modify('+1 minute');
        $world->replies->reply($read->id(), 'cy', 'Newer.');

        self::assertSame([$read->id(), $never->id()], $world->marks->unread('bob', [$world->fresh($read), $never]));
        self::assertSame(2, $world->marks->unreadCount($read->id(), 'bob'));
        self::assertSame($first->id(), $world->marks->firstUnread($read->id(), 'bob'));
        self::assertSame(0, $world->marks->unreadCount($never->id(), 'bob'));
        self::assertNull($world->marks->firstUnread($never->id(), 'bob'));

        $world->marks->markRead($read->id(), 'bob');
        self::assertSame([$never->id()], $world->marks->unread('bob', [$read, $never]));
        self::assertSame([], $world->marks->unread('bob', []));
    }

    public function testAThreadNeverReadCountsEveryReply(): void
    {
        $world = new World();
        $thread = $world->thread();
        $world->replies->reply($thread->id(), 'cy', 'One.');
        $world->replies->reply($thread->id(), 'cy', 'Two.');

        self::assertSame(2, $world->marks->unreadCount($thread->id(), 'bob'));
    }

    public function testTheMarkMovesForwardOnlyAndNeverPastNow(): void
    {
        $world = new World();
        $thread = $world->thread();
        $world->marks->markRead($thread->id(), 'bob', new DateTimeImmutable('2026-12-02 09:00 UTC'));
        $world->marks->markRead($thread->id(), 'bob', new DateTimeImmutable('2026-12-02 08:00 UTC'));

        self::assertSame('2026-12-02 09:00:00', $world->repository->readMark($thread->id(), 'bob')?->readAt()->format('Y-m-d H:i:s'));

        $world->marks->markRead($thread->id(), 'bob', new DateTimeImmutable('2027-01-01 UTC'));
        $mark = $world->repository->readMark($thread->id(), 'bob');
        self::assertNotNull($mark);
        self::assertSame('2026-12-02 10:01:00', $mark->readAt()->format('Y-m-d H:i:s'));
    }

    public function testAThreadReadUpToItsLastActivityIsRead(): void
    {
        $world = new World();
        $thread = $world->thread();
        $world->marks->markRead($thread->id(), 'bob', $thread->createdAt());

        self::assertSame([], $world->marks->unread('bob', [$world->fresh($thread)]));
    }

    public function testAMarkAtTheCurrentInstantKeepsTheInstantGiven(): void
    {
        $world = new World();
        $thread = $world->thread();
        $world->marks->markRead($thread->id(), 'bob', $world->clock->now()->setTimezone(new DateTimeZone('Asia/Tokyo')));

        self::assertSame('Asia/Tokyo', $world->repository->readMark($thread->id(), 'bob')?->readAt()->getTimezone()->getName());
    }

    public function testHiddenRepliesAreNotUnread(): void
    {
        $world = new World();
        $thread = $world->thread();
        $world->marks->markRead($thread->id(), 'bob');
        $world->clock->modify('+1 minute');

        $hidden = $world->replies->reply($thread->id(), 'cy', 'Rude.');
        $world->replies->show($hidden->id(), 'mod', Visibility::Hidden);

        self::assertSame(0, $world->marks->unreadCount($thread->id(), 'bob'));
        self::assertNull($world->marks->firstUnread($thread->id(), 'bob'));
    }
}
