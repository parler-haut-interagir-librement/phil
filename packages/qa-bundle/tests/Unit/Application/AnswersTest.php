<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Event\AnswerAccepted;
use Phil\QaBundle\Domain\Event\AnswerDeleted;
use Phil\QaBundle\Domain\Event\AnswerPosted;
use Phil\QaBundle\Domain\Event\AnswerUnaccepted;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\AnswerNotFound;
use Phil\QaBundle\Domain\Exception\AnswerRefused;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Answers::class)]
#[CoversClass(Posts::class)]
final class AnswersTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Question $question;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $this->world->events->clear();
    }

    private function answer(string $author = 'bob'): Answer
    {
        return $this->world->answers->answer($this->question->id(), $author, 'Read it from the bottom.');
    }

    public function testAnsweringCountsAndBumpsTheQuestion(): void
    {
        $keyBefore = $this->question->hotKey();
        $this->world->clock->modify('+3 hours');

        $answer = $this->answer();

        self::assertSame($answer, $this->world->repository->findAnswer($answer->id()));
        self::assertSame($this->question->id(), $answer->questionId());
        self::assertSame('bob', $answer->author());
        self::assertSame('Read it from the bottom.', $answer->body());
        self::assertSame('2026-12-02 13:00:00', $answer->createdAt()->format('Y-m-d H:i:s'));
        self::assertSame(1, $this->question->answerCount());
        self::assertSame('2026-12-02 13:00:00', $this->question->lastActivityAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-02 13:00:00', $this->question->keyRefreshedAt()->format('Y-m-d H:i:s'));
        self::assertLessThan($keyBefore, $this->question->hotKey(), 'The key was computed again three hours later.');
        self::assertSame(1, $this->world->repository->find($this->question->id())?->answerCount());
        self::assertEquals([new AnswerPosted($answer->id(), $this->question->id(), 'bob')], $this->world->events->all());

        $this->answer('cy');
        self::assertSame(2, $this->question->answerCount());
    }

    public function testAClosedQuestionTakesNoAnswer(): void
    {
        $this->world->questions->close($this->question->id(), 'mod', CloseReason::OffTopic);

        self::assertThrown(AnswerRefused::class, 'The question is closed: it takes no more answers.', fn (): Answer => $this->answer());
        self::assertSame(0, $this->question->answerCount());
    }

    public function testAMemberAnswersOnce(): void
    {
        $this->answer();

        self::assertThrown(AnswerRefused::class, 'The member answered the question already: they revise their answer instead.', fn (): Answer => $this->answer());
    }

    public function testSeveralAnswersWhenConfigured(): void
    {
        $world = new World(oneAnswerPerMember: false);
        $question = $world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');

        $world->answers->answer($question->id(), 'bob', 'One.');
        $world->answers->answer($question->id(), 'bob', 'Two.');

        self::assertSame(2, $question->answerCount());
    }

    public function testAQuestionTakesAtMostSoManyAnswers(): void
    {
        $world = new World(oneAnswerPerMember: false);
        $question = $world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');

        for ($i = 0; $i < Answers::MAX_PER_QUESTION; ++$i) {
            $world->repository->saveAnswer(new Answer(\sprintf('01JKA%021d', $i), $question->id(), 'bob', 'Answer.', $world->clock->now()));
        }

        self::assertThrown(AnswerRefused::class, 'A question takes at most 1000 answers.', static fn (): Answer => $world->answers->answer($question->id(), 'cy', 'One too many.'));
    }

    public function testThePolicyRefusesAnAnswer(): void
    {
        self::assertThrown(ActionNotAllowed::class, 'The member is muted: no answer.', fn (): Answer => $this->answer('muted'));
    }

    public function testRevising(): void
    {
        $answer = $this->answer();
        $this->world->clock->modify('+1 day');

        $this->world->answers->revise($answer->id(), 'bob', 'Read it from the top, then the bottom.');
        self::assertSame('Read it from the top, then the bottom.', $answer->body());
        self::assertSame('2026-12-03 10:00:00', $answer->editedAt()?->format('Y-m-d H:i:s'));

        $this->world->answers->revise($answer->id(), 'mod', 'Moderated.');
        self::assertSame('Moderated.', $this->world->repository->findAnswer($answer->id())?->body());

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator revises an answer.', fn (): Answer => $this->world->answers->revise($answer->id(), 'ana', 'No.'));
        self::assertThrown(AnswerNotFound::class, 'No answer goes by "01JKA0000000000000000000ZZ".', fn (): Answer => $this->world->answers->revise('01JKA0000000000000000000ZZ', 'bob', 'No.'));
    }

    public function testTheAuthorDeletesAnAnswerNotAccepted(): void
    {
        $answer = $this->answer();
        $this->answer('cy');
        $this->world->votes->vote($answer->id(), 'cy');
        $this->world->events->clear();
        $this->world->recognitions->clear();
        $this->world->clock->modify('+1 hour');

        $this->world->answers->delete($answer->id(), 'bob');

        self::assertNull($this->world->repository->findAnswer($answer->id()));
        self::assertSame(1, $this->question->answerCount());
        self::assertSame('2026-12-02 11:00:00', $this->question->keyRefreshedAt()->format('Y-m-d H:i:s'));
        self::assertSame(['-answer_upvoted cy>bob qa:answer:'.$answer->id()], $this->world->recognitions->log);
        self::assertEquals([new AnswerDeleted($answer->id(), $this->question->id(), 'bob')], $this->world->events->all());
    }

    public function testAnAcceptedAnswerIsDeletedByAModeratorOnly(): void
    {
        $answer = $this->answer();
        $this->world->answers->accept($answer->id(), 'ana');
        $this->world->events->clear();
        $this->world->recognitions->clear();

        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes an answer, while it is not accepted, or a moderator.', fn () => $this->world->answers->delete($answer->id(), 'bob'));
        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes an answer', fn () => $this->world->answers->delete($answer->id(), 'ana'));

        $this->world->answers->delete($answer->id(), 'mod');

        self::assertNull($this->question->acceptedAnswerId());
        self::assertNull($this->question->acceptedBy());
        self::assertSame(0, $this->question->answerCount());
        self::assertSame(['-answer_accepted ana>bob qa:answer:'.$answer->id()], $this->world->recognitions->log);
        self::assertEquals([new AnswerDeleted($answer->id(), $this->question->id(), 'mod')], $this->world->events->all());
    }

    public function testSomeoneElseNeverDeletesAnAnswer(): void
    {
        $answer = $this->answer();

        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes an answer', fn () => $this->world->answers->delete($answer->id(), 'cy'));
    }

    public function testTheAuthorOfTheQuestionAccepts(): void
    {
        $answer = $this->answer();
        $this->world->events->clear();

        $question = $this->world->answers->accept($answer->id(), 'ana');

        self::assertSame($this->question, $question);
        self::assertSame($answer->id(), $question->acceptedAnswerId());
        self::assertSame('ana', $question->acceptedBy());
        self::assertSame($answer->id(), $this->world->repository->find($question->id())?->acceptedAnswerId());
        self::assertSame(['+answer_accepted ana>bob qa:answer:'.$answer->id()], $this->world->recognitions->log);
        self::assertEquals([new AnswerAccepted($answer->id(), $question->id(), 'ana')], $this->world->events->all());
    }

    public function testAcceptingTwiceChangesNothing(): void
    {
        $answer = $this->answer();
        $this->world->answers->accept($answer->id(), 'ana');
        $this->world->events->clear();

        $this->world->answers->accept($answer->id(), 'mod');

        self::assertSame('ana', $this->question->acceptedBy());
        self::assertCount(1, $this->world->recognitions->log);
        self::assertSame([], $this->world->events->all());
    }

    public function testAcceptingAnotherReplacesIt(): void
    {
        $first = $this->answer();
        $second = $this->answer('cy');
        $this->world->answers->accept($first->id(), 'ana');
        $this->world->events->clear();

        $this->world->answers->accept($second->id(), 'mod');

        self::assertSame($second->id(), $this->question->acceptedAnswerId());
        self::assertSame('mod', $this->question->acceptedBy());
        self::assertSame([
            '+answer_accepted ana>bob qa:answer:'.$first->id(),
            '-answer_accepted ana>bob qa:answer:'.$first->id(),
            '+answer_accepted mod>cy qa:answer:'.$second->id(),
        ], $this->world->recognitions->log);
        self::assertEquals([
            new AnswerUnaccepted($first->id(), $this->question->id(), 'mod'),
            new AnswerAccepted($second->id(), $this->question->id(), 'mod'),
        ], $this->world->events->all());
    }

    public function testOwnAnswerAcceptedWithoutRecognition(): void
    {
        $own = $this->answer('ana');

        $this->world->answers->accept($own->id(), 'ana');
        $this->world->answers->unaccept($this->question->id(), 'ana');

        self::assertSame([], $this->world->recognitions->log);
        self::assertSame(['AnswerPosted', 'AnswerAccepted', 'AnswerUnaccepted'], $this->world->eventNames());
    }

    public function testOnlyTheAuthorOfTheQuestionOrAModeratorAccepts(): void
    {
        $answer = $this->answer();

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator accepts an answer.', fn (): Question => $this->world->answers->accept($answer->id(), 'bob'));
        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator unaccepts an answer.', fn (): Question => $this->world->answers->unaccept($this->question->id(), 'bob'));
    }

    public function testUnaccepting(): void
    {
        $answer = $this->answer();
        $this->world->answers->accept($answer->id(), 'ana');
        $this->world->events->clear();

        $question = $this->world->answers->unaccept($this->question->id(), 'ana');

        self::assertSame($this->question, $question);
        self::assertNull($question->acceptedAnswerId());
        self::assertNull($this->world->repository->find($question->id())?->acceptedAnswerId());
        self::assertSame('-answer_accepted ana>bob qa:answer:'.$answer->id(), $this->world->recognitions->log[1]);
        self::assertEquals([new AnswerUnaccepted($answer->id(), $question->id(), 'ana')], $this->world->events->all());
    }

    public function testUnacceptingWithoutAcceptedAnswerChangesNothing(): void
    {
        $this->world->answers->unaccept($this->question->id(), 'ana');

        self::assertSame([], $this->world->events->all());
        self::assertSame([], $this->world->recognitions->log);
    }

    public function testAnAcceptedAnswerGoneMissingIsReleasedWithoutRecognition(): void
    {
        $this->question->accept('01JKA0000000000000000000ZZ', 'ana');

        $this->world->answers->unaccept($this->question->id(), 'ana');

        self::assertNull($this->question->acceptedAnswerId());
        self::assertSame([], $this->world->recognitions->log);
        self::assertEquals([new AnswerUnaccepted('01JKA0000000000000000000ZZ', $this->question->id(), 'ana')], $this->world->events->all());
    }
}
