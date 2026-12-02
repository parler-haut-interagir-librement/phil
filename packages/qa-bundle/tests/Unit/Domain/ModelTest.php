<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Question::class)]
#[CoversClass(Answer::class)]
#[CoversClass(Vote::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string Q = '01JKQ00000000000000000000A';

    private const string A = '01JKA00000000000000000000A';

    private function question(): Question
    {
        return new Question(self::Q, 'course-1', 'ana', '  How do I read a stack trace?  ', " The body.\r\n", new DateTimeImmutable('2026-12-02 10:00 UTC'));
    }

    public function testANewQuestion(): void
    {
        $question = $this->question();

        self::assertSame('How do I read a stack trace?', $question->title());
        self::assertSame('The body.', $question->body());
        self::assertSame(0, $question->upvotes());
        self::assertSame(0, $question->answerCount());
        self::assertNull($question->editedAt());
        self::assertNull($question->acceptedAnswerId());
        self::assertNull($question->acceptedBy());
        self::assertFalse($question->isClosed());
        self::assertNull($question->closeReason());
        self::assertNull($question->remindedAt());
        self::assertSame(0.0, $question->hotKey());
        self::assertEquals($question->createdAt(), $question->lastActivityAt());
        self::assertEquals($question->createdAt(), $question->keyRefreshedAt());
        self::assertEquals($question->createdAt(), $question->keyRefreshUntil());
    }

    public function testTheValuesOfAQuestionAreChecked(): void
    {
        $at = new DateTimeImmutable();

        self::assertThrown(InvalidQa::class, 'The question identifier', static fn (): Question => new Question('q', 'course-1', 'ana', 'A title long enough', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A section', static fn (): Question => new Question(self::Q, '', 'ana', 'A title long enough', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A member', static fn (): Question => new Question(self::Q, 'course-1', '', 'A title long enough', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A title', static fn (): Question => new Question(self::Q, 'course-1', 'ana', 'Short', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A body', static fn (): Question => new Question(self::Q, 'course-1', 'ana', 'A title long enough', '', $at));
        self::assertThrown(InvalidQa::class, 'A title', fn () => $this->question()->revise('Short', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A body', fn () => $this->question()->revise('A title long enough', '', $at));
        self::assertThrown(InvalidQa::class, 'The answer identifier', fn () => $this->question()->accept('a', 'ana'));
        self::assertThrown(InvalidQa::class, 'A member', fn () => $this->question()->accept(self::A, ''));
        self::assertThrown(InvalidQa::class, 'A member', fn () => $this->question()->close(CloseReason::OffTopic, '', $at));
        self::assertThrown(InvalidQa::class, 'The question identifier', fn () => $this->question()->close(CloseReason::Duplicate, 'mod', $at, 'q'));
        self::assertThrown(InvalidQa::class, 'A member', fn (): bool => $this->question()->forget('ana', ''));
    }

    public function testCountsNeverFallUnderZeroAndActivityNeverGoesBack(): void
    {
        $question = $this->question();

        $question->countAnswers(-1);
        $question->countVotes(-1);
        self::assertSame(0, $question->answerCount());
        self::assertSame(0, $question->upvotes());

        $question->countAnswers(2, new DateTimeImmutable('2026-12-02 12:00 UTC'));
        $question->countAnswers(1, new DateTimeImmutable('2026-12-02 11:00 UTC'));
        self::assertSame('2026-12-02 12:00', $question->lastActivityAt()->format('Y-m-d H:i'), 'An older answer is not the latest activity.');
        $kept = $question->lastActivityAt();
        $question->countAnswers(1, new DateTimeImmutable('2026-12-02 12:00 UTC'));
        self::assertSame($kept, $question->lastActivityAt(), 'The same instant changes nothing.');
        self::assertSame(1, $question->answerCount());
        self::assertSame('2026-12-02 12:00', $question->lastActivityAt()->format('Y-m-d H:i'));
        $question->countAnswers(0);
        self::assertSame('2026-12-02 12:00', $question->lastActivityAt()->format('Y-m-d H:i'));
    }

    public function testTheEntryOfAQuestion(): void
    {
        $question = $this->question();
        $question->countVotes(4);
        $question->countAnswers(1, new DateTimeImmutable('2026-12-02 13:00 UTC'));

        $entry = $question->entry();

        self::assertSame(self::Q, $entry->id);
        self::assertSame(4, $entry->upvotes);
        self::assertSame(0, $entry->downvotes);
        self::assertEquals($question->createdAt(), $entry->publishedAt);
        self::assertEquals($question->lastActivityAt(), $entry->lastActivityAt);
    }

    public function testForgettingOnAQuestion(): void
    {
        $question = $this->question();
        $question->accept(self::A, 'bob');
        $question->close(CloseReason::OffTopic, 'cy', new DateTimeImmutable());

        self::assertFalse($question->forget('bob', 'ghost'));
        self::assertSame('ghost', $question->acceptedBy());
        self::assertSame('cy', $question->closedBy());
        self::assertSame('ana', $question->author());
        self::assertFalse($question->forget('cy', 'ghost'));
        self::assertSame('ghost', $question->closedBy());
        self::assertTrue($question->forget('ana', 'ghost'));
        self::assertSame('ghost', $question->author());
        self::assertSame('ghost', $question->acceptedBy());
    }

    public function testAnAnswer(): void
    {
        $answer = new Answer(self::A, self::Q, 'bob', " From the bottom.\r\n", new DateTimeImmutable('2026-12-02 10:00 UTC'));

        self::assertSame('From the bottom.', $answer->body());
        self::assertNull($answer->editedAt());
        self::assertSame(0, $answer->upvotes());
        $answer->countVotes(-2);
        self::assertSame(0, $answer->upvotes());
        $answer->countVotes(2);
        $entry = $answer->entry();
        self::assertSame(self::A, $entry->id);
        self::assertSame(2, $entry->upvotes);
        self::assertSame(0, $entry->downvotes);
        self::assertEquals($answer->createdAt(), $entry->publishedAt);
        self::assertNull($entry->lastActivityAt);
        $answer->forgetAuthor('ghost');
        self::assertSame('ghost', $answer->author());

        $at = new DateTimeImmutable();
        self::assertThrown(InvalidQa::class, 'The answer identifier', static fn (): Answer => new Answer('a', self::Q, 'bob', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'The question identifier', static fn (): Answer => new Answer(self::A, 'q', 'bob', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A member', static fn (): Answer => new Answer(self::A, self::Q, '', 'Body.', $at));
        self::assertThrown(InvalidQa::class, 'A body', static fn (): Answer => new Answer(self::A, self::Q, 'bob', '', $at));
        self::assertThrown(InvalidQa::class, 'A body', static fn () => $answer->revise('', $at));
        self::assertThrown(InvalidQa::class, 'A member', static fn () => $answer->forgetAuthor(''));
    }

    public function testAVote(): void
    {
        $at = new DateTimeImmutable();

        self::assertThrown(InvalidQa::class, 'The answer identifier', static fn (): Vote => new Vote('a', PostKind::Answer, self::Q, 'cy', $at));
        self::assertThrown(InvalidQa::class, 'The question identifier', static fn (): Vote => new Vote('q', PostKind::Question, self::Q, 'cy', $at));
        self::assertThrown(InvalidQa::class, 'The question identifier', static fn (): Vote => new Vote(self::A, PostKind::Answer, 'q', 'cy', $at));
        self::assertThrown(InvalidQa::class, 'A member', static fn (): Vote => new Vote(self::A, PostKind::Answer, self::Q, '', $at));
    }
}
