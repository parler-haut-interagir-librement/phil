<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\ForumNotFound;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Forums::class)]
#[CoversClass(Board::class)]
final class ForumsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testCreatingAndListing(): void
    {
        $forum = $this->world->forums->create('course/week-2', 'Week 2', 'course', 'The second week.');

        self::assertSame(['course/week-2', 'course', 'Week 2', 'The second week.'], [$forum->key(), $forum->parent(), $forum->title(), $forum->description()]);
        self::assertSame(['course', 'general', 'staff'], array_map(static fn (Forum $forum): string => $forum->key(), $this->world->forums->childrenOf()));
        self::assertSame(['course/week-1', 'course/week-2'], array_map(static fn (Forum $forum): string => $forum->key(), $this->world->forums->childrenOf('course')));
        self::assertThrown(InvalidForum::class, 'A forum has the key "course" already.', fn (): Forum => $this->world->forums->create('course', 'Again'));
        self::assertThrown(ForumNotFound::class, 'No forum "nowhere"', fn (): Forum => $this->world->forums->create('lost', 'Lost', 'nowhere'));
    }

    public function testRenamingAndSettingUp(): void
    {
        $forum = $this->world->forums->rename('general', 'Lounge', 'Talk.');
        self::assertSame(['Lounge', 'Talk.'], [$forum->title(), $forum->description()]);
        self::assertSame(['exam'], $this->world->forums->offerTags('course', ['exam'], true)->tags());
        self::assertSame(30, $this->world->forums->slowDown('general', 30)->slowMode());
        self::assertSame(90, $this->world->forums->archiveAfter('general', 90)->archiveAfterDays());
        self::assertNull($this->world->forums->archiveAfter('general', null)->archiveAfterDays());
        self::assertThrown(ForumNotFound::class, 'No forum', fn (): Forum => $this->world->forums->rename('nowhere', 'X', null));
    }

    public function testEveryChangeIsSaved(): void
    {
        $this->world->forums->rename('general', 'Lounge', 'Talk.');
        $this->world->forums->offerTags('general', ['exam'], true);
        $this->world->forums->slowDown('general', 30);
        $this->world->forums->archiveAfter('general', 90);
        $this->world->forums->move('staff', 'general');

        $general = $this->world->repository->findForum('general');
        self::assertInstanceOf(Forum::class, $general);
        self::assertSame(['Lounge', 'Talk.', ['exam'], true, 30, 90], [$general->title(), $general->description(), $general->tags(), $general->requiresTag(), $general->slowMode(), $general->archiveAfterDays()]);
        self::assertSame('general', $this->world->repository->findForum('staff')?->parent());
    }

    public function testDeletingLooksForOneForumUnderIt(): void
    {
        $this->world->store->forget();
        $this->world->forums->delete('staff');

        self::assertSame([['staff', 1]], $this->world->store->argumentsOf('childrenOf'));
    }

    public function testAForumTooDeepIsFoundWithoutWalkingItsWholeSubtree(): void
    {
        for ($i = 1; $i <= 10; ++$i) {
            $this->world->repository->saveForum(new Forum('c'.$i, 'Level '.$i, 1 === $i ? null : 'c'.($i - 1)));
        }

        $this->world->store->forget();

        self::assertThrown(InvalidForum::class, 'at most 8 levels deep', fn (): Forum => $this->world->forums->move('c1', 'general'));
        self::assertSame([['c1', 500], ['c2', 500], ['c3', 500], ['c4', 500], ['c5', 500], ['c6', 500], ['c7', 500], ['c8', 500]], $this->world->store->argumentsOf('childrenOf'));
    }

    public function testMovingWithoutCyclesNorDepth(): void
    {
        self::assertSame('general', $this->world->forums->move('staff', 'general')->parent());
        self::assertNull($this->world->forums->move('staff', null)->parent());
        self::assertThrown(InvalidForum::class, 'neither itself nor a forum under it', fn (): Forum => $this->world->forums->move('course', 'course/week-1'));
        self::assertThrown(InvalidForum::class, 'neither itself', fn (): Forum => $this->world->forums->move('course', 'course'));

        $parent = 'general';

        for ($depth = 2; $depth <= Board::MAX_DEPTH; ++$depth) {
            $this->world->forums->create('level-'.$depth, 'Level '.$depth, $parent);
            $parent = 'level-'.$depth;
        }

        self::assertSame(['general', 'level-2', 'level-3', 'level-4', 'level-5', 'level-6', 'level-7', 'level-8'], $this->world->board->path('level-8'));
        self::assertThrown(InvalidForum::class, 'at most 8 levels deep', fn (): Forum => $this->world->forums->create('level-9', 'Level 9', 'level-8'));
        self::assertThrown(InvalidForum::class, 'at most 8 levels deep', fn (): Forum => $this->world->forums->move('course', 'level-7'));
        self::assertSame('level-6', $this->world->forums->move('course', 'level-6')->parent());
    }

    public function testAPathWithACycleIsRefused(): void
    {
        $this->world->repository->findForum('course')?->moveUnder('course/week-1');

        self::assertThrown(InvalidForum::class, 'without cycles', fn (): array => $this->world->board->path('course/week-1'));
    }

    public function testDeletingAnEmptyForum(): void
    {
        $this->world->thread('ana', 'general');

        self::assertThrown(ActionNotAllowed::class, 'without threads nor forums under it', fn () => $this->world->forums->delete('general'));
        self::assertThrown(ActionNotAllowed::class, 'without threads nor forums under it', fn () => $this->world->forums->delete('course'));
        $this->world->forums->delete('staff');
        self::assertNull($this->world->repository->findForum('staff'));
    }
}
