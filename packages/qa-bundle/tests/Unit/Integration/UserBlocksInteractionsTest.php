<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Integration;

use Override;
use Phil\QaBundle\Application\AllInteractions;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserBlocksInteractions::class)]
#[CoversClass(AllInteractions::class)]
#[CoversClass(Answers::class)]
#[CoversClass(Votes::class)]
final class UserBlocksInteractionsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Question $question;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sides(): iterable
    {
        yield 'the author blocks' => ['ana', 'bob'];
        yield 'the member blocks' => ['bob', 'ana'];
    }

    #[DataProvider('sides')]
    public function testABlockRefusesAnswersAndVotesOnTheQuestion(string $blocker, string $blocked): void
    {
        $this->world->blocks->block($blocker, $blocked);

        self::assertThrown(ActionNotAllowed::class, 'The member may not answer this question.', fn (): Answer => $this->world->answers->answer($this->question->id(), 'bob', 'From the bottom.'));
        self::assertThrown(ActionNotAllowed::class, 'The member may not vote for this post.', fn (): bool => $this->world->votes->vote($this->question->id(), 'bob'));
        self::assertSame(0, $this->question->upvotes());
        self::assertSame([], $this->world->recognitions->log);
        self::assertSame('ana', $this->world->answers->answer($this->question->id(), 'ana', 'I found it.')->author(), 'the author answers their own question');
    }

    public function testAVoteFollowsTheBlocksOfTheAuthorOfTheAnswer(): void
    {
        $answer = $this->world->answers->answer($this->question->id(), 'cy', 'From the bottom.');
        $this->world->blocks->block('cy', 'bob');

        self::assertThrown(ActionNotAllowed::class, 'The member may not vote for this post.', fn (): bool => $this->world->votes->vote($answer->id(), 'bob'));
        self::assertTrue($this->world->votes->vote($this->question->id(), 'bob'));
    }

    public function testAVoteCastBeforeTheBlockIsStillTakenBack(): void
    {
        $this->world->votes->vote($this->question->id(), 'bob');
        $this->world->blocks->block('ana', 'bob');

        self::assertTrue($this->world->votes->unvote($this->question->id(), 'bob'));
        self::assertSame(0, $this->question->upvotes());
    }

    public function testAnIgnoreOrAMuteRefusesNothing(): void
    {
        $this->world->blocks->ignore('ana', 'bob');
        $this->world->blocks->mute('ana', 'cy');

        self::assertTrue($this->world->votes->vote($this->question->id(), 'bob'));
        self::assertSame('cy', $this->world->answers->answer($this->question->id(), 'cy', 'From the bottom.')->author());
    }

    public function testWithoutBlocksEverythingGoesThrough(): void
    {
        $interactions = new AllInteractions();

        self::assertTrue($interactions->mayAnswer('bob', 'ana'));
        self::assertTrue($interactions->mayVote('bob', 'ana'));
    }
}
