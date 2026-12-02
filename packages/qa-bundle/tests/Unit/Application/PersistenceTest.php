<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Exception\AnswerRefused;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\RecordingRecognitions;
use Phil\QaBundle\Tests\Unit\Fixture\SectionPolicy;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What each service keeps through the repository, and what it does without a dispatcher or with its defaults.
 */
#[CoversClass(Answers::class)]
#[CoversClass(Questions::class)]
#[CoversClass(Votes::class)]
#[CoversClass(QaMaintenance::class)]
#[CoversClass(Posts::class)]
final class PersistenceTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Question $question;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $this->world->repository->clear();
    }

    private function posts(): Posts
    {
        return new Posts($this->world->repository, new SectionPolicy(), new RecordingRecognitions(), new Ranker());
    }

    public function testEachChangeIsSaved(): void
    {
        $q = 'question:'.$this->question->id();

        $answer = $this->world->answers->answer($this->question->id(), 'bob', 'From the bottom.');
        self::assertSame(['answer:'.$answer->id(), $q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->answers->revise($answer->id(), 'bob', 'From the top.');
        self::assertSame(['answer:'.$answer->id()], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->answers->accept($answer->id(), 'ana');
        self::assertSame([$q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->answers->unaccept($this->question->id(), 'ana');
        self::assertSame([$q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->answers->delete($answer->id(), 'bob');
        self::assertSame([$q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->questions->revise($this->question->id(), 'ana', 'A revised question title', 'Body.');
        self::assertSame([$q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->questions->close($this->question->id(), 'mod', CloseReason::OffTopic);
        self::assertSame([$q], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->questions->reopen($this->question->id(), 'mod');
        self::assertSame([$q], $this->world->repository->saved);
    }

    public function testVotesAreSaved(): void
    {
        $answer = $this->world->answers->answer($this->question->id(), 'bob', 'From the bottom.');
        $this->world->repository->clear();

        $this->world->votes->vote($answer->id(), 'cy');
        self::assertSame(['answer:'.$answer->id()], $this->world->repository->saved);

        $this->world->repository->clear();
        $this->world->votes->vote($this->question->id(), 'cy');
        self::assertSame(['question:'.$this->question->id()], $this->world->repository->saved);
    }

    public function testNothingIsSavedWhenNoAnswerWasAccepted(): void
    {
        $this->world->answers->unaccept($this->question->id(), 'ana');

        self::assertSame([], $this->world->repository->saved);
    }

    public function testTheServicesWorkWithoutADispatcher(): void
    {
        $posts = $this->posts();
        $clock = new MockClock('2026-12-02 10:00:00 UTC');
        $questions = new Questions($posts, $clock);
        $answers = new Answers($posts, $clock);
        $maintenance = new QaMaintenance($posts, $clock, null, 1, 'ghost');

        $asked = $questions->ask('ana', 'course-1', 'A question without events', 'Body.');
        $first = $answers->answer($asked->id(), 'bob', 'One.');
        $second = $answers->answer($asked->id(), 'cy', 'Two.');
        $answers->accept($first->id(), 'ana');
        $answers->accept($second->id(), 'ana');
        $answers->unaccept($asked->id(), 'ana');
        $answers->delete($first->id(), 'bob');

        $questions->close($asked->id(), 'mod', CloseReason::OffTopic);
        $questions->reopen($asked->id(), 'mod');

        $clock->modify('+2 days');

        self::assertSame([$asked->id()], $maintenance->remindAcceptance());
        $questions->delete($asked->id(), 'mod');
        self::assertNull($this->world->repository->find($asked->id()));
    }

    public function testAMemberAnswersOnceByDefault(): void
    {
        $answers = new Answers($this->posts(), new MockClock('2026-12-02 10:00:00 UTC'));
        $answers->answer($this->question->id(), 'bob', 'One.');

        self::assertThrown(AnswerRefused::class, 'answered the question already', fn (): Answer => $answers->answer($this->question->id(), 'bob', 'Two.'));
    }

    public function testTheBatchesOfTheMaintenanceHaveTheirDefaults(): void
    {
        $world = new World();

        for ($i = 0; $i < 501; ++$i) {
            $world->questions->ask('ana', 'course-1', 'Question number '.$i, 'Body.');
        }

        $world->clock->modify('+1 day');

        self::assertSame(500, $world->maintenance->refreshKeys());

        for ($i = 0; $i < 101; ++$i) {
            $question = $world->questions->ask('ana', 'course-2', 'Answered number '.$i, 'Body.');
            $question->countAnswers(1);
            $world->repository->save($question);
        }

        $world->clock->modify('+8 days');
        self::assertCount(100, $world->maintenance->remindAcceptance());
    }

    public function testTheRemindersAreAllReturnedAndSaved(): void
    {
        $ids = [];

        foreach (['A', 'B', 'C'] as $letter) {
            $question = $this->world->questions->ask('ana', 'course-1', 'Question '.$letter.' answered', 'Body.');
            $this->world->answers->answer($question->id(), 'bob'.$letter, 'Answer.');
            $ids[] = $question->id();
            $this->world->clock->modify('+1 minute');
        }

        $this->world->clock->modify('+8 days');
        $this->world->repository->clear();

        self::assertSame($ids, $this->world->maintenance->remindAcceptance());
        self::assertSame(array_map(static fn (string $id): string => 'question:'.$id, $ids), $this->world->repository->saved);
    }

    public function testForgettingAVoteSavesAndRekeysThePost(): void
    {
        $answer = $this->world->answers->answer($this->question->id(), 'bob', 'From the bottom.');
        $this->world->votes->vote($this->question->id(), 'cy');
        $this->world->votes->vote($answer->id(), 'cy');
        $this->world->clock->modify('+1 day');
        $this->world->repository->clear();

        $this->world->maintenance->forgetMember('cy');

        self::assertEqualsCanonicalizing(['question:'.$this->question->id(), 'answer:'.$answer->id()], $this->world->repository->saved);
        self::assertSame('2026-12-03 10:00:00', $this->question->keyRefreshedAt()->format('Y-m-d H:i:s'));
    }

    public function testRefreshingTheKeysSavesThem(): void
    {
        $this->world->clock->modify('+1 day');
        $this->world->repository->clear();

        $this->world->maintenance->refreshKeys();

        self::assertSame(['question:'.$this->question->id()], $this->world->repository->saved);
    }
}
