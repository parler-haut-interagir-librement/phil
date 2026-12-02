<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Event\QuestionAsked;
use Phil\QaBundle\Domain\Event\QuestionClosed;
use Phil\QaBundle\Domain\Event\QuestionDeleted;
use Phil\QaBundle\Domain\Event\QuestionReopened;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\CloseRefused;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Questions::class)]
#[CoversClass(Posts::class)]
final class QuestionsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    private function ask(string $author = 'ana', string $section = 'course-1', string $title = 'How do I read a stack trace?'): Question
    {
        return $this->world->questions->ask($author, $section, $title, 'The body of the question.');
    }

    public function testAskingKeepsTheQuestionWithAHotKey(): void
    {
        $question = $this->ask();

        self::assertSame($question, $this->world->repository->find($question->id()));
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $question->id());
        self::assertSame('course-1', $question->section());
        self::assertSame('ana', $question->author());
        self::assertSame('2026-12-02 10:00:00', $question->createdAt()->format('Y-m-d H:i:s'));
        self::assertGreaterThan(0.0, $question->hotKey());
        self::assertSame('2026-12-02 10:00:00', $question->keyRefreshedAt()->format('Y-m-d H:i:s'));
        self::assertGreaterThan($question->keyRefreshedAt(), $question->keyRefreshUntil());
        $events = $this->world->events->all();
        self::assertEquals([new QuestionAsked($question->id(), 'course-1', 'ana')], $events);
    }

    public function testThePolicyRefusesAQuestion(): void
    {
        self::assertThrown(ActionNotAllowed::class, 'The section takes no questions.', fn (): Question => $this->ask(section: 'locked'));
        self::assertThrown(ActionNotAllowed::class, 'The member is muted: no ask.', fn (): Question => $this->ask(author: 'muted'));
        self::assertSame([], $this->world->events->all());
    }

    public function testTheValuesAreCheckedBeforeThePolicy(): void
    {
        self::assertThrown(InvalidQa::class, 'A member', fn (): Question => $this->ask(author: 'ana@example.com'));
        self::assertThrown(InvalidQa::class, 'A section', fn (): Question => $this->ask(section: ' course'));
        self::assertThrown(InvalidQa::class, 'A title', fn (): Question => $this->ask(title: 'Too short'));
    }

    public function testTheAuthorOrAModeratorRevises(): void
    {
        $question = $this->ask();
        $this->world->clock->modify('+1 hour');

        $this->world->questions->revise($question->id(), 'ana', 'How do I read a long stack trace?', 'More details.');
        self::assertSame('How do I read a long stack trace?', $question->title());
        self::assertSame('More details.', $question->body());
        self::assertSame('2026-12-02 11:00:00', $question->editedAt()?->format('Y-m-d H:i:s'));

        $this->world->questions->revise($question->id(), 'mod', 'A title the moderator chose', 'Moderated.');
        self::assertSame('Moderated.', $this->world->repository->find($question->id())?->body());

        self::assertThrown(ActionNotAllowed::class, 'Only its author or a moderator revises a question.', fn (): Question => $this->world->questions->revise($question->id(), 'bob', 'A title from someone else', 'No.'));
    }

    public function testAnUnknownQuestion(): void
    {
        self::assertThrown(QuestionNotFound::class, 'No question goes by "01JKQ0000000000000000000ZZ".', fn (): Question => $this->world->questions->revise('01JKQ0000000000000000000ZZ', 'ana', 'A title long enough', 'Body.'));
        self::assertThrown(InvalidQa::class, 'The question identifier is a ULID', fn (): Question => $this->world->questions->revise('nope', 'ana', 'A title long enough', 'Body.'));
    }

    public function testAModeratorClosesAndReopens(): void
    {
        $question = $this->ask();
        $this->world->events->clear();
        $this->world->clock->modify('+2 hours');

        $closed = $this->world->questions->close($question->id(), 'mod', CloseReason::OffTopic);

        self::assertSame($question, $closed);
        self::assertTrue($question->isClosed());
        self::assertSame(CloseReason::OffTopic, $question->closeReason());
        self::assertSame('mod', $question->closedBy());
        self::assertSame('2026-12-02 12:00:00', $question->closedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($question->duplicateOf());
        self::assertTrue($this->world->repository->find($question->id())?->isClosed());
        self::assertEquals([new QuestionClosed($question->id(), 'mod', 'off_topic', null)], $this->world->events->all());
        self::assertThrown(CloseRefused::class, 'The question is closed already.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::OpinionBased));
    }

    public function testReopening(): void
    {
        $question = $this->ask();
        $this->world->questions->close($question->id(), 'mod', CloseReason::NeedsDetails);
        $this->world->events->clear();

        $reopened = $this->world->questions->reopen($question->id(), 'mod');

        self::assertSame($question, $reopened);
        self::assertFalse($question->isClosed());
        self::assertNull($question->closeReason());
        self::assertNull($question->closedBy());
        self::assertNull($question->closedAt());
        self::assertFalse($this->world->repository->find($question->id())?->isClosed());
        self::assertEquals([new QuestionReopened($question->id(), 'mod')], $this->world->events->all());
        self::assertThrown(CloseRefused::class, 'The question is open.', fn (): Question => $this->world->questions->reopen($question->id(), 'mod'));
    }

    public function testOnlyAModeratorClosesOrReopens(): void
    {
        $question = $this->ask();

        self::assertThrown(ActionNotAllowed::class, 'Only a moderator closes a question.', fn (): Question => $this->world->questions->close($question->id(), 'ana', CloseReason::OffTopic));
        $this->world->questions->close($question->id(), 'mod', CloseReason::OffTopic);
        self::assertThrown(ActionNotAllowed::class, 'Only a moderator reopens a question.', fn (): Question => $this->world->questions->reopen($question->id(), 'ana'));
    }

    public function testADuplicatePointsToTheCanonicalQuestion(): void
    {
        $canonical = $this->ask();
        $first = $this->ask('bob');
        $second = $this->ask('cy');

        $this->world->questions->close($first->id(), 'mod', CloseReason::Duplicate, $canonical->id());
        $this->world->questions->close($second->id(), 'mod', CloseReason::Duplicate, $first->id());

        self::assertSame($canonical->id(), $first->duplicateOf());
        self::assertSame($canonical->id(), $second->duplicateOf(), 'A duplicate of a duplicate points to the canonical question.');
        self::assertEquals(new QuestionClosed($second->id(), 'mod', 'duplicate', $canonical->id()), $this->world->events->all()[4]);

        $this->world->questions->reopen($first->id(), 'mod');
        self::assertNull($first->duplicateOf());
    }

    public function testADuplicateNamesAnotherQuestionOfItsSection(): void
    {
        $question = $this->ask();
        $other = $this->ask('bob', 'course-2');
        $looping = $this->ask('cy');
        $this->world->questions->close($looping->id(), 'mod', CloseReason::Duplicate, $question->id());

        self::assertThrown(CloseRefused::class, 'A duplicate names the question it repeats.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::Duplicate));
        self::assertThrown(CloseRefused::class, 'A duplicate names an existing question.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::Duplicate, '01JKQ0000000000000000000ZZ'));
        self::assertThrown(CloseRefused::class, 'A duplicate names another question of its section.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::Duplicate, $question->id()));
        self::assertThrown(CloseRefused::class, 'A duplicate names another question of its section.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::Duplicate, $looping->id()));
        self::assertThrown(CloseRefused::class, 'A duplicate names another question of its section.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::Duplicate, $other->id()));
        self::assertThrown(CloseRefused::class, 'Only a duplicate names another question.', fn (): Question => $this->world->questions->close($question->id(), 'mod', CloseReason::OffTopic, $other->id()));
        self::assertFalse($question->isClosed());
    }

    public function testTheAuthorDeletesAQuestionWithoutAnswers(): void
    {
        $question = $this->ask();
        $this->world->votes->vote($question->id(), 'bob');
        $this->world->events->clear();

        $this->world->questions->delete($question->id(), 'ana');

        self::assertNull($this->world->repository->find($question->id()));
        self::assertNull($this->world->repository->vote($question->id(), 'bob'));
        self::assertSame('-question_upvoted bob>ana qa:question:'.$question->id(), $this->world->recognitions->log[1]);
        self::assertEquals([new QuestionDeleted($question->id(), 'course-1', 'ana')], $this->world->events->all());
    }

    public function testTheAuthorNoLongerDeletesOnceAnswered(): void
    {
        $question = $this->ask();
        $this->world->answers->answer($question->id(), 'bob', 'An answer.');

        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes a question, before it has answers, or a moderator.', fn () => $this->world->questions->delete($question->id(), 'ana'));
        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes a question', fn () => $this->world->questions->delete($question->id(), 'bob'));
        self::assertNotNull($this->world->repository->find($question->id()));
    }

    public function testSomeoneElseNeverDeletesAQuestionWithoutAnswers(): void
    {
        $question = $this->ask();

        self::assertThrown(ActionNotAllowed::class, 'Only its author deletes a question', fn () => $this->world->questions->delete($question->id(), 'bob'));
    }

    public function testAModeratorDeletesEverythingAndWithdrawsTheRecognitions(): void
    {
        $question = $this->ask();
        $first = $this->world->answers->answer($question->id(), 'bob', 'First answer.');
        $second = $this->world->answers->answer($question->id(), 'cy', 'Second answer.');
        $this->world->votes->vote($first->id(), 'cy');
        $this->world->votes->vote($second->id(), 'bob');
        $this->world->votes->vote($question->id(), 'bob');
        $this->world->answers->accept($first->id(), 'ana');
        $this->world->recognitions->clear();

        $this->world->questions->delete($question->id(), 'mod');

        self::assertSame([
            '-answer_accepted ana>bob qa:answer:'.$first->id(),
            '-answer_upvoted cy>bob qa:answer:'.$first->id(),
            '-answer_upvoted bob>cy qa:answer:'.$second->id(),
            '-question_upvoted bob>ana qa:question:'.$question->id(),
        ], $this->world->recognitions->log);
        self::assertNull($this->world->repository->find($question->id()));
        self::assertNull($this->world->repository->findAnswer($first->id()));
        self::assertSame(0, $this->world->repository->countVotes($second->id()));
    }

    public function testDeletingAnAuthorsOwnAcceptedAnswerWithdrawsNothing(): void
    {
        $question = $this->ask();
        $own = $this->world->answers->answer($question->id(), 'ana', 'I found it myself.');
        $this->world->answers->accept($own->id(), 'ana');

        $this->world->questions->delete($question->id(), 'mod');

        self::assertSame([], $this->world->recognitions->log);
    }

    public function testManyVotesGoInBatches(): void
    {
        $question = $this->ask();

        for ($voter = 0; $voter < Posts::VOTE_BATCH + 3; ++$voter) {
            $this->world->votes->vote($question->id(), 'voter-'.$voter);
        }

        $this->world->recognitions->clear();
        $this->world->questions->delete($question->id(), 'ana');

        self::assertCount(Posts::VOTE_BATCH + 3, $this->world->recognitions->log);
        self::assertSame([], $this->world->repository->votesBy('voter-502', 10));
    }
}
