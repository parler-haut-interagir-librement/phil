<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Application;

use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Domain\Exception\ForumNotFound;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ForumBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Board::class)]
final class BoardTest extends TestCase
{
    use AssertsThrown;

    private const string MISSING = '01JKT00000000000000000000Z';

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testWhatIsMissingIsNamed(): void
    {
        self::assertThrown(ForumNotFound::class, 'No forum "nowhere"', fn (): Forum => $this->world->board->forum('nowhere'));
        self::assertThrown(ThreadNotFound::class, 'No thread "'.self::MISSING.'"', fn (): Thread => $this->world->board->thread(self::MISSING));
        self::assertThrown(PostNotFound::class, 'No post "'.self::MISSING.'"', fn (): Post => $this->world->board->post(self::MISSING));
    }

    public function testThePathStopsAtTheDeepestLevel(): void
    {
        $this->chain(8);

        self::assertSame(['c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7', 'c8'], $this->world->board->path('c8'));

        $this->chain(9);

        self::assertThrown(InvalidForum::class, 'at most 8 levels deep, without cycles', fn (): array => $this->world->board->path('c9'));
    }

    public function testACycleIsFoundWithoutWalkingItAgain(): void
    {
        $this->world->repository->saveForum(new Forum('ca', 'A', 'cb'));
        $this->world->repository->saveForum(new Forum('cb', 'B', 'ca'));
        $this->world->store->forget();

        self::assertThrown(InvalidForum::class, 'without cycles', fn (): array => $this->world->board->path('ca'));
        self::assertSame([['ca'], ['cb']], $this->world->store->argumentsOf('findForum'));
    }

    public function testAForumWhoseParentIsGoneStillHasAPath(): void
    {
        $this->world->repository->saveForum(new Forum('lost', 'Lost', 'ghost'));

        self::assertSame(['ghost', 'lost'], $this->world->board->path('lost'));
    }

    public function testRecountingReadsTheRepliesTheVotesAndTheKey(): void
    {
        $thread = $this->world->thread();
        $later = $this->world->clock->now()->modify('+1 hour');
        $this->world->repository->savePost(new Post('01JKP00000000000000000000A', $thread->id(), 'bob', 'One.', null, $later->modify('-10 minutes')));
        $this->world->repository->savePost(new Post('01JKP00000000000000000000B', $thread->id(), 'cy', 'Two.', null, $later));
        $this->world->repository->saveVote(new Vote($thread->id(), $thread->id(), 'bob', $later));

        $counted = $this->world->fresh($thread);
        $this->world->board->recount($counted, $later);

        self::assertSame([2, 1], [$counted->replyCount(), $counted->upvotes()]);
        self::assertEquals($later, $counted->lastActivityAt());
        self::assertEquals($later, $counted->keyRefreshedAt());
    }

    private function chain(int $levels): void
    {
        for ($i = 1; $i <= $levels; ++$i) {
            $this->world->repository->saveForum(new Forum('c'.$i, 'Level '.$i, 1 === $i ? null : 'c'.($i - 1)));
        }
    }
}
