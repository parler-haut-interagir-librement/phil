<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Tests\Unit\Infrastructure\UserBlocks;

use Override;
use Phil\ReactionsBundle\Application\AllReactions;
use Phil\ReactionsBundle\Application\Contract\ContentAuthors;
use Phil\ReactionsBundle\Application\Exception\ReactionRefused;
use Phil\ReactionsBundle\Application\Reactions;
use Phil\ReactionsBundle\Infrastructure\Memory\InMemoryReactionRepository;
use Phil\ReactionsBundle\Infrastructure\UserBlocks\UserBlocksReactions;
use Phil\ReactionsBundle\Tests\Fixtures\Stage;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserBlocksReactions::class)]
#[CoversClass(AllReactions::class)]
#[CoversClass(Reactions::class)]
final class UserBlocksReactionsTest extends TestCase
{
    private UserBlocks $blocks;

    private InMemoryReactionRepository $repository;

    private Reactions $reactions;

    protected function setUp(): void
    {
        $stage = new Stage();
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), $stage->clock);
        $this->repository = new InMemoryReactionRepository();
        $authors = new class implements ContentAuthors {
            #[Override]
            public function authorOf(ResourceReference $content): ?string
            {
                return 'article' === $content->key ? 'ada' : null;
            }
        };
        $this->reactions = new Reactions($this->repository, $stage->catalog, $stage, $stage, $stage->clock, interactions: new UserBlocksReactions($this->blocks, $authors));
    }

    public function testAMemberDoesNotReactToTheContentOfAMemberWhoBlocksThem(): void
    {
        $this->blocks->block('ada', 'bob');

        $this->assertRefused('bob');
    }

    public function testAMemberDoesNotReactToTheContentOfAMemberTheyBlock(): void
    {
        $this->blocks->block('bob', 'ada');

        $this->assertRefused('bob');
    }

    public function testAMuteOrAnIgnoreLetsTheReactionThrough(): void
    {
        $this->blocks->ignore('ada', 'bob');
        $this->blocks->mute('chloe', 'ada');

        self::assertTrue($this->reactions->react($this->article(), 'bob', 'like'));
        self::assertTrue($this->reactions->react($this->article(), 'chloe', 'like'));
    }

    public function testAContentWithoutAnAuthorTakesEveryReaction(): void
    {
        $this->blocks->block('ada', 'bob');

        self::assertTrue($this->reactions->react(ResourceReference::of('page', '1'), 'bob', 'like'));
    }

    public function testWithoutBlocksTheAccessAloneDecides(): void
    {
        self::assertTrue(new AllReactions()->mayReact('bob', $this->article()));
    }

    private function assertRefused(string $member): void
    {
        try {
            $this->reactions->react($this->article(), $member, 'like');
            self::fail('A block lets the reaction through.');
        } catch (ReactionRefused $reactionRefused) {
            self::assertEquals(ReactionRefused::byAccess('like'), $reactionRefused);
        }

        self::assertSame([], $this->repository->of($this->article(), $member));
    }

    private function article(): ResourceReference
    {
        return ResourceReference::of('article', '1');
    }
}
