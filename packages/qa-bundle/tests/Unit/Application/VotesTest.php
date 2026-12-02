<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Exception\PostNotFound;
use Phil\QaBundle\Domain\Exception\VoteRefused;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Votes::class)]
final class VotesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Question $question;

    private Answer $answer;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $this->answer = $this->world->answers->answer($this->question->id(), 'bob', 'From the bottom.');
    }

    public function testAVoteForAQuestionCountsRekeysAndRecognizes(): void
    {
        $key = $this->question->hotKey();
        $this->world->clock->modify('+1 minute');

        self::assertTrue($this->world->votes->vote($this->question->id(), 'cy'));

        self::assertSame(1, $this->question->upvotes());
        self::assertSame(1, $this->world->repository->find($this->question->id())?->upvotes());
        self::assertGreaterThan($key, $this->question->hotKey());
        self::assertSame('2026-12-02 10:01:00', $this->question->keyRefreshedAt()->format('Y-m-d H:i:s'));
        $vote = $this->world->repository->vote($this->question->id(), 'cy');
        self::assertSame(PostKind::Question, $vote?->postKind());
        self::assertSame($this->question->id(), $vote->questionId());
        self::assertSame('2026-12-02 10:01:00', $vote->createdAt()->format('Y-m-d H:i:s'));
        self::assertSame(['+question_upvoted cy>ana qa:question:'.$this->question->id()], $this->world->recognitions->log);
    }

    public function testAVoteForAnAnswer(): void
    {
        $refreshed = $this->question->keyRefreshedAt();
        $this->world->clock->modify('+1 minute');

        self::assertTrue($this->world->votes->vote($this->answer->id(), 'cy'));

        self::assertSame(1, $this->answer->upvotes());
        self::assertSame(1, $this->world->repository->findAnswer($this->answer->id())?->upvotes());
        self::assertSame(0, $this->question->upvotes());
        self::assertEquals($refreshed, $this->question->keyRefreshedAt(), 'A vote for an answer leaves the key of the question.');
        $vote = $this->world->repository->vote($this->answer->id(), 'cy');
        self::assertSame(PostKind::Answer, $vote?->postKind());
        self::assertSame($this->question->id(), $vote->questionId());
        self::assertSame(['+answer_upvoted cy>bob qa:answer:'.$this->answer->id()], $this->world->recognitions->log);
    }

    public function testVotingTwiceChangesNothing(): void
    {
        $this->world->votes->vote($this->answer->id(), 'cy');

        self::assertFalse($this->world->votes->vote($this->answer->id(), 'cy'));
        self::assertSame(1, $this->answer->upvotes());
        self::assertCount(1, $this->world->recognitions->log);
    }

    public function testNeverForOnesOwnPost(): void
    {
        self::assertThrown(VoteRefused::class, 'A member never votes for their own post.', fn (): bool => $this->world->votes->vote($this->question->id(), 'ana'));
        self::assertThrown(VoteRefused::class, 'A member never votes for their own post.', fn (): bool => $this->world->votes->vote($this->answer->id(), 'bob'));
        self::assertTrue($this->world->votes->vote($this->answer->id(), 'ana'), 'The author of the question votes for an answer.');
    }

    public function testThePolicyRefusesAVote(): void
    {
        self::assertThrown(ActionNotAllowed::class, 'The member is muted: no vote.', fn (): bool => $this->world->votes->vote($this->answer->id(), 'muted'));
    }

    public function testUnvotingWithdrawsExactly(): void
    {
        $this->world->votes->vote($this->answer->id(), 'cy');
        $this->world->votes->vote($this->answer->id(), 'dee');
        $this->world->votes->vote($this->question->id(), 'cy');

        self::assertTrue($this->world->votes->unvote($this->answer->id(), 'cy'));
        self::assertTrue($this->world->votes->unvote($this->question->id(), 'cy'));

        self::assertSame(1, $this->answer->upvotes());
        self::assertSame(0, $this->question->upvotes());
        self::assertNull($this->world->repository->vote($this->answer->id(), 'cy'));
        self::assertSame([
            '-answer_upvoted cy>bob qa:answer:'.$this->answer->id(),
            '-question_upvoted cy>ana qa:question:'.$this->question->id(),
        ], \array_slice($this->world->recognitions->log, 3));
    }

    public function testUnvotingWithoutAVoteChangesNothing(): void
    {
        self::assertFalse($this->world->votes->unvote($this->answer->id(), 'cy'));
        self::assertSame([], $this->world->recognitions->log);
    }

    public function testAnUnknownPost(): void
    {
        self::assertThrown(PostNotFound::class, 'No question or answer goes by "01JKP0000000000000000000ZZ".', fn (): bool => $this->world->votes->vote('01JKP0000000000000000000ZZ', 'cy'));
        self::assertThrown(PostNotFound::class, 'No question or answer', fn (): bool => $this->world->votes->unvote('01JKP0000000000000000000ZZ', 'cy'));
        self::assertThrown(InvalidQa::class, 'The post identifier is a ULID', fn (): bool => $this->world->votes->vote('post', 'cy'));
        self::assertThrown(InvalidQa::class, 'A member', fn (): bool => $this->world->votes->vote($this->answer->id(), ''));
    }
}
