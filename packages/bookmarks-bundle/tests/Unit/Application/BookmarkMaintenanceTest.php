<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookmarkMaintenance::class)]
final class BookmarkMaintenanceTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testARemovedTargetIsMarkedOnce(): void
    {
        $ana = $this->world->add('ana');
        $bob = $this->world->add('bob');
        $other = $this->world->add('ana', World::lesson('2'));

        self::assertSame(2, $this->world->maintenance->targetRemoved(World::lesson()));
        $this->world->clock->modify('+1 day');
        self::assertSame(0, $this->world->maintenance->targetRemoved(World::lesson()));

        self::assertEquals(new DateTimeImmutable('2026-12-02 10:00 UTC'), $ana->targetRemovedAt());
        self::assertTrue($bob->isTargetRemoved());
        self::assertFalse($other->isTargetRemoved());
    }

    public function testARelabelledTarget(): void
    {
        $ana = $this->world->add('ana');
        $other = $this->world->add('ana', World::lesson('2'));

        self::assertSame(1, $this->world->maintenance->targetRelabelled(World::lesson(), ' Vectors, revised '));
        self::assertSame(0, $this->world->maintenance->targetRelabelled(World::lesson(), 'Vectors, revised'));
        self::assertSame('Vectors, revised', $ana->label());
        self::assertSame('Lesson', $other->label());
        self::assertThrown(InvalidBookmark::class, 'A label', fn (): int => $this->world->maintenance->targetRelabelled(World::lesson(), ''));
    }

    public function testTheExportHoldsTheListsAndBookmarksWithoutTheLinks(): void
    {
        $exam = $this->world->lists->create('ana', 'Exam');
        $this->world->lists->share('ana', $exam->id());
        $first = $this->world->add('ana', World::lesson('1'), 'Vectors');
        $this->world->clock->modify('+1 minute');
        $this->world->add('ana', World::lesson('2'), 'Matrices');
        $this->world->add('bob', World::lesson('3'), 'Not hers');
        $this->world->bookmarks->file('ana', $first->id(), $exam->id());
        $this->world->bookmarks->annotate('ana', $first->id(), 'Note');
        $this->world->bookmarks->remind('ana', $first->id(), new DateTimeImmutable('2026-12-09 08:00 UTC'));
        $this->world->maintenance->targetRemoved(World::lesson('1'));

        self::assertSame([
            'lists' => [['name' => 'Exam', 'shared_at' => '2026-12-02T10:00:00+00:00', 'created_at' => '2026-12-02T10:00:00+00:00']],
            'bookmarks' => [
                [
                    'target_type' => 'lesson',
                    'target_id' => '1',
                    'label' => 'Vectors',
                    'note' => 'Note',
                    'list' => 'Exam',
                    'remind_at' => '2026-12-09T08:00:00+00:00',
                    'reminded_at' => null,
                    'target_removed_at' => '2026-12-02T10:01:00+00:00',
                    'created_at' => '2026-12-02T10:00:00+00:00',
                ],
                [
                    'target_type' => 'lesson',
                    'target_id' => '2',
                    'label' => 'Matrices',
                    'note' => '',
                    'list' => null,
                    'remind_at' => null,
                    'reminded_at' => null,
                    'target_removed_at' => null,
                    'created_at' => '2026-12-02T10:01:00+00:00',
                ],
            ],
        ], $this->world->maintenance->export('ana'));
        self::assertSame(['lists' => [], 'bookmarks' => []], $this->world->maintenance->export('cy'));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): array => $this->world->maintenance->export(''));
    }

    public function testForgettingErasesTheMembersBookmarksAndLists(): void
    {
        $this->world->lists->create('ana', 'Exam');
        $this->world->add('ana', World::lesson('1'));
        $this->world->add('ana', World::lesson('2'));

        $bob = $this->world->add('bob', World::lesson('1'));
        $this->world->lists->create('bob', 'Exam');

        self::assertSame(2, $this->world->maintenance->forget('ana'));
        self::assertSame(0, $this->world->bookmarks->count('ana'));
        self::assertSame([], $this->world->lists->lists('ana'));
        self::assertSame($bob, $this->world->bookmarks->find('bob', World::lesson('1')));
        self::assertCount(1, $this->world->lists->lists('bob'));
        self::assertSame(0, $this->world->maintenance->forget('ana'));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): int => $this->world->maintenance->forget(''));
    }
}
