<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\QaBundle\Domain\Contract\AuthoredPostsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string Q1 = '01JKQ00000000000000000000A';

    protected const string Q2 = '01JKQ00000000000000000000B';

    protected const string Q3 = '01JKQ00000000000000000000C';

    protected const string A1 = '01JKA00000000000000000000A';

    protected const string A2 = '01JKA00000000000000000000B';

    abstract protected function store(): QuestionRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function question(string $id, string $at, string $section = 'course-1', string $author = 'ana'): Question
    {
        $question = new Question($id, $section, $author, 'A question asked at '.$at, 'Body.', $this->at($at));
        $this->store()->save($question);

        return $question;
    }

    protected function answer(string $id, string $questionId, string $author, string $at): Answer
    {
        $answer = new Answer($id, $questionId, $author, 'An answer.', $this->at($at));
        $this->store()->saveAnswer($answer);

        return $answer;
    }

    protected function vote(string $postId, PostKind $kind, string $questionId, string $voter, string $at): void
    {
        $this->store()->saveVote(new Vote($postId, $kind, $questionId, $voter, $this->at($at)));
    }

    /**
     * @param list<Question|Answer|Vote> $rows
     *
     * @return list<string>
     */
    protected static function ids(array $rows): array
    {
        return array_map(static fn (Question|Answer|Vote $row): string => $row instanceof Vote ? $row->postId().'/'.$row->voter() : $row->id(), $rows);
    }

    public function testAQuestionIsKeptAndFound(): void
    {
        $question = $this->question(self::Q1, '2026-12-01 10:00');
        $question->countVotes(3);
        $question->countAnswers(2, $this->at('2026-12-01 11:00'));
        $question->accept(self::A1, 'ana');
        $question->close(CloseReason::Duplicate, 'mod', $this->at('2026-12-01 12:00'), self::Q2);
        $question->remind($this->at('2026-12-02 09:00'));
        $question->rekey(1.5, $this->at('2026-12-01 13:00'), $this->at('2026-12-05 13:00'));
        $question->revise('A revised question here', 'Revised.', $this->at('2026-12-01 14:00'));
        $this->store()->save($question);
        $this->refresh();

        $found = $this->store()->find(self::Q1);

        self::assertNotNull($found);
        self::assertSame('course-1', $found->section());
        self::assertSame('ana', $found->author());
        self::assertSame('A revised question here', $found->title());
        self::assertSame('Revised.', $found->body());
        self::assertSame('2026-12-01 10:00', $found->createdAt()->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 14:00', $found->editedAt()?->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 11:00', $found->lastActivityAt()->format('Y-m-d H:i'));
        self::assertSame(3, $found->upvotes());
        self::assertSame(2, $found->answerCount());
        self::assertSame(self::A1, $found->acceptedAnswerId());
        self::assertSame('ana', $found->acceptedBy());
        self::assertSame(CloseReason::Duplicate, $found->closeReason());
        self::assertSame('mod', $found->closedBy());
        self::assertSame('2026-12-01 12:00', $found->closedAt()?->format('Y-m-d H:i'));
        self::assertSame(self::Q2, $found->duplicateOf());
        self::assertSame('2026-12-02 09:00', $found->remindedAt()?->format('Y-m-d H:i'));
        self::assertSame(1.5, $found->hotKey());
        self::assertSame('2026-12-01 13:00', $found->keyRefreshedAt()->format('Y-m-d H:i'));
        self::assertSame('2026-12-05 13:00', $found->keyRefreshUntil()->format('Y-m-d H:i'));
        self::assertNull($this->store()->find(self::Q2));
    }

    public function testListingNewestActiveTopHotAndUnanswered(): void
    {
        $q1 = $this->question(self::Q1, '2026-12-01 10:00');
        $q2 = $this->question(self::Q2, '2026-12-01 11:00');
        $q3 = $this->question(self::Q3, '2026-12-01 12:00');
        $this->question('01JKQ00000000000000000000D', '2026-12-01 13:00', 'course-2');
        $q1->countAnswers(1, $this->at('2026-12-01 15:00'));
        $q1->countVotes(5);
        $q1->rekey(1.0, $this->at('2026-12-01 15:00'), $this->at('2026-12-03 15:00'));

        $q2->countVotes(5);
        $q2->rekey(3.0, $this->at('2026-12-01 15:00'), $this->at('2026-12-03 15:00'));

        $q3->rekey(2.0, $this->at('2026-12-01 15:00'), $this->at('2026-12-03 15:00'));
        $this->store()->save($q1);
        $this->store()->save($q2);
        $this->store()->save($q3);
        $this->refresh();

        self::assertSame([self::Q3, self::Q2, self::Q1], self::ids($this->store()->list('course-1', QuestionSort::Newest, 10, 0)));
        self::assertSame([self::Q1, self::Q3, self::Q2], self::ids($this->store()->list('course-1', QuestionSort::Active, 10, 0)));
        self::assertSame([self::Q2, self::Q1, self::Q3], self::ids($this->store()->list('course-1', QuestionSort::Top, 10, 0)));
        self::assertSame([self::Q2, self::Q3, self::Q1], self::ids($this->store()->list('course-1', QuestionSort::Hot, 10, 0)));
        self::assertSame([self::Q3, self::Q2], self::ids($this->store()->list('course-1', QuestionSort::Unanswered, 10, 0)));
        self::assertSame([self::Q2], self::ids($this->store()->list('course-1', QuestionSort::Newest, 1, 1)));
        self::assertSame([], $this->store()->list('course-3', QuestionSort::Newest, 10, 0));
    }

    public function testTiesFallToTheIdentifier(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->question(self::Q2, '2026-12-01 10:00');
        $this->refresh();

        self::assertSame([self::Q2, self::Q1], self::ids($this->store()->list('course-1', QuestionSort::Top, 10, 0)));
    }

    public function testQuestionsAwaitingAcceptance(): void
    {
        $waiting = $this->question(self::Q1, '2026-12-01 10:00');
        $waiting->countAnswers(1);

        $later = $this->question(self::Q2, '2026-12-01 12:00');
        $later->countAnswers(1);

        $older = $this->question(self::Q3, '2026-12-01 09:00');
        $older->countAnswers(1);
        $this->store()->save($waiting);
        $this->store()->save($later);
        $this->store()->save($older);

        $unanswered = $this->question('01JKQ00000000000000000000D', '2026-12-01 08:00');
        $accepted = $this->question('01JKQ00000000000000000000E', '2026-12-01 08:00');
        $accepted->countAnswers(1);
        $accepted->accept(self::A1, 'ana');

        $closed = $this->question('01JKQ00000000000000000000F', '2026-12-01 08:00');
        $closed->countAnswers(1);
        $closed->close(CloseReason::OffTopic, 'mod', $this->at('2026-12-01 08:30'));

        $reminded = $this->question('01JKQ00000000000000000000G', '2026-12-01 08:00');
        $reminded->countAnswers(1);
        $reminded->remind($this->at('2026-12-01 09:00'));

        foreach ([$unanswered, $accepted, $closed, $reminded] as $question) {
            $this->store()->save($question);
        }

        $this->refresh();

        self::assertSame([self::Q3, self::Q1], self::ids($this->store()->awaitingAcceptance($this->at('2026-12-01 10:00'), 10)));
        self::assertSame([self::Q3], self::ids($this->store()->awaitingAcceptance($this->at('2026-12-01 10:00'), 1)));
        self::assertSame([], $this->store()->awaitingAcceptance($this->at('2026-12-01 08:59'), 10));
    }

    public function testStaleKeys(): void
    {
        $stale = $this->question(self::Q1, '2026-12-01 10:00');
        $stale->rekey(1.0, $this->at('2026-12-01 12:00'), $this->at('2026-12-03 10:00'));

        $older = $this->question(self::Q2, '2026-12-01 10:00');
        $older->rekey(1.0, $this->at('2026-12-01 11:00'), $this->at('2026-12-03 10:00'));

        $settled = $this->question(self::Q3, '2026-12-01 10:00');
        $settled->rekey(0.0, $this->at('2026-12-03 10:00'), $this->at('2026-12-03 10:00'));

        foreach ([$stale, $older, $settled] as $question) {
            $this->store()->save($question);
        }

        $this->refresh();

        self::assertSame([self::Q2, self::Q1], self::ids($this->store()->staleKeys(10)));
        self::assertSame([self::Q2], self::ids($this->store()->staleKeys(1)));
    }

    public function testAnAnswerIsFoundForAMemberWhoGaveSeveral(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->answer(self::A1, self::Q1, 'bob', '2026-12-01 11:00');
        $this->answer(self::A2, self::Q1, 'bob', '2026-12-01 12:00');
        $this->refresh();

        self::assertSame('bob', $this->store()->answerBy(self::Q1, 'bob')?->author());
    }

    public function testAnswers(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->question(self::Q2, '2026-12-01 10:00');
        $late = $this->answer(self::A2, self::Q1, 'bob', '2026-12-01 12:00');
        $late->revise('Revised answer.', $this->at('2026-12-01 13:00'));
        $late->countVotes(4);
        $this->store()->saveAnswer($late);
        $this->answer(self::A1, self::Q1, 'cy', '2026-12-01 11:00');
        $this->answer('01JKA00000000000000000000C', self::Q2, 'bob', '2026-12-01 11:00');
        $this->refresh();

        self::assertSame([self::A1, self::A2], self::ids($this->store()->answersTo(self::Q1, 10)));
        self::assertSame([self::A1], self::ids($this->store()->answersTo(self::Q1, 1)));
        self::assertSame(2, $this->store()->countAnswers(self::Q1));
        self::assertSame(0, $this->store()->countAnswers(self::Q3));
        self::assertSame(self::A2, $this->store()->answerBy(self::Q1, 'bob')?->id());
        self::assertNull($this->store()->answerBy(self::Q1, 'ana'));
        $found = $this->store()->findAnswer(self::A2);
        self::assertNotNull($found);
        self::assertSame(self::Q1, $found->questionId());
        self::assertSame('bob', $found->author());
        self::assertSame('Revised answer.', $found->body());
        self::assertSame(4, $found->upvotes());
        self::assertSame('2026-12-01 12:00', $found->createdAt()->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 13:00', $found->editedAt()?->format('Y-m-d H:i'));
        self::assertNull($this->store()->findAnswer('01JKA00000000000000000000Z'));
    }

    public function testVotes(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->answer(self::A1, self::Q1, 'bob', '2026-12-01 11:00');
        $this->vote(self::A1, PostKind::Answer, self::Q1, 'dee', '2026-12-01 12:00');
        $this->vote(self::A1, PostKind::Answer, self::Q1, 'cy', '2026-12-01 12:00');
        $this->vote(self::Q1, PostKind::Question, self::Q1, 'cy', '2026-12-01 11:30');
        $this->refresh();

        $vote = $this->store()->vote(self::A1, 'cy');
        self::assertNotNull($vote);
        self::assertSame(PostKind::Answer, $vote->postKind());
        self::assertSame(self::Q1, $vote->questionId());
        self::assertSame('cy', $vote->voter());
        self::assertSame('2026-12-01 12:00', $vote->createdAt()->format('Y-m-d H:i'));
        self::assertNull($this->store()->vote(self::A1, 'ana'));
        self::assertSame(2, $this->store()->countVotes(self::A1));
        self::assertSame(1, $this->store()->countVotes(self::Q1));
        self::assertSame([self::A1.'/cy', self::A1.'/dee'], self::ids($this->store()->votesOn(self::A1, 10)));
        self::assertSame([self::A1.'/cy'], self::ids($this->store()->votesOn(self::A1, 1)));
        self::assertSame([self::Q1.'/cy', self::A1.'/cy'], self::ids($this->store()->votesBy('cy', 10)));
        self::assertSame([self::Q1.'/cy'], self::ids($this->store()->votesBy('cy', 1)));
        self::assertSame([self::Q1, self::A1], $this->store()->votedAmong('cy', [self::Q1, self::A1, self::A2]));
        self::assertSame([self::A1], $this->store()->votedAmong('dee', [self::Q1, self::A1]));
        self::assertSame([], $this->store()->votedAmong('cy', []));

        $this->store()->removeVotes([$vote]);
        $this->refresh();

        self::assertNull($this->store()->vote(self::A1, 'cy'));
        self::assertSame(1, $this->store()->countVotes(self::A1));
    }

    public function testRemovingAnAnswerRemovesItsVotes(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $answer = $this->answer(self::A1, self::Q1, 'bob', '2026-12-01 11:00');
        $this->answer(self::A2, self::Q1, 'cy', '2026-12-01 11:00');
        $this->vote(self::A1, PostKind::Answer, self::Q1, 'dee', '2026-12-01 12:00');
        $this->vote(self::A2, PostKind::Answer, self::Q1, 'dee', '2026-12-01 12:00');
        $this->vote(self::Q1, PostKind::Question, self::Q1, 'dee', '2026-12-01 12:00');

        $this->store()->removeAnswer($answer);
        $this->refresh();

        self::assertNull($this->store()->findAnswer(self::A1));
        self::assertSame(0, $this->store()->countVotes(self::A1));
        self::assertSame(1, $this->store()->countVotes(self::A2));
        self::assertSame(1, $this->store()->countVotes(self::Q1));
    }

    public function testRemovingAQuestionRemovesItsAnswersAndVotes(): void
    {
        $question = $this->question(self::Q1, '2026-12-01 10:00');
        $this->question(self::Q2, '2026-12-01 10:00');
        $this->answer(self::A1, self::Q1, 'bob', '2026-12-01 11:00');
        $this->answer(self::A2, self::Q2, 'bob', '2026-12-01 11:00');
        $this->vote(self::A1, PostKind::Answer, self::Q1, 'dee', '2026-12-01 12:00');
        $this->vote(self::Q1, PostKind::Question, self::Q1, 'dee', '2026-12-01 12:00');
        $this->vote(self::A2, PostKind::Answer, self::Q2, 'dee', '2026-12-01 12:00');

        $this->store()->remove($question);
        $this->refresh();

        self::assertNull($this->store()->find(self::Q1));
        self::assertNull($this->store()->findAnswer(self::A1));
        self::assertSame(0, $this->store()->countVotes(self::Q1));
        self::assertSame(0, $this->store()->countVotes(self::A1));
        self::assertNotNull($this->store()->find(self::Q2));
        self::assertNotNull($this->store()->findAnswer(self::A2));
        self::assertSame(1, $this->store()->countVotes(self::A2));
    }

    public function testReassigningAnAuthor(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00', author: 'bob');
        $other = $this->question(self::Q2, '2026-12-01 10:00');
        $other->accept(self::A1, 'bob');
        $other->close(CloseReason::OffTopic, 'bob', $this->at('2026-12-01 12:00'));
        $this->store()->save($other);
        $this->question(self::Q3, '2026-12-01 10:00');
        $this->answer(self::A1, self::Q2, 'bob', '2026-12-01 11:00');
        $this->answer(self::A2, self::Q2, 'cy', '2026-12-01 11:00');

        self::assertSame(2, $this->store()->reassign('bob', 'ghost'));
        $this->refresh();

        self::assertSame('ghost', $this->store()->find(self::Q1)?->author());
        $other = $this->store()->find(self::Q2);
        self::assertNotNull($other);
        self::assertSame('ana', $other->author());
        self::assertSame('ghost', $other->acceptedBy());
        self::assertSame('ghost', $other->closedBy());
        self::assertSame('ghost', $this->store()->findAnswer(self::A1)?->author());
        self::assertSame('cy', $this->store()->findAnswer(self::A2)?->author());
        self::assertNull($this->store()->find(self::Q3)?->acceptedBy());
        self::assertSame(0, $this->store()->reassign('nobody', 'ghost'));
    }

    public function testThePostsOfAnAuthor(): void
    {
        $this->question(self::Q3, '2026-12-01 11:00', 'course-2');
        $this->question(self::Q2, '2026-12-01 10:00');
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->question('01JKQ00000000000000000000D', '2026-12-01 09:00', author: 'bob');
        $this->answer(self::A2, self::Q1, 'ana', '2026-12-01 12:00');
        $this->answer(self::A1, self::Q2, 'ana', '2026-12-01 12:00');
        $this->answer('01JKA00000000000000000000C', self::Q3, 'bob', '2026-12-01 11:30');
        $this->refresh();
        $store = $this->store();
        self::assertInstanceOf(AuthoredPostsInterface::class, $store);

        self::assertSame([self::Q1, self::Q2, self::Q3], self::ids($store->questionsBy('ana')));
        self::assertSame([self::A1, self::A2], self::ids($store->answersBy('ana')));
        self::assertSame([[], []], [$store->questionsBy('Ana'), $store->answersBy('Ana')]);
    }

    public function testRowsOfTheSameInstantFallToTheIdentifier(): void
    {
        $letters = ['C', 'A', 'D', 'B'];

        foreach ($letters as $letter) {
            $question = $this->question('01JKQ0000000000000000000'.$letter.'0', '2026-12-01 10:00');
            $question->countAnswers(1);
            $question->rekey(1.0, $this->at('2026-12-01 11:00'), $this->at('2026-12-03 10:00'));
            $this->store()->save($question);
            $this->answer('01JKA0000000000000000000'.$letter.'0', self::Q1, 'bob'.$letter, '2026-12-01 11:00');
            $this->vote(self::A1, PostKind::Answer, self::Q1, 'voter'.$letter, '2026-12-01 12:00');
        }

        $this->refresh();
        $questions = array_map(static fn (string $letter): string => '01JKQ0000000000000000000'.$letter.'0', ['A', 'B', 'C', 'D']);
        $answers = array_map(static fn (string $letter): string => '01JKA0000000000000000000'.$letter.'0', ['A', 'B', 'C', 'D']);

        self::assertSame($questions, self::ids($this->store()->awaitingAcceptance($this->at('2026-12-01 10:00'), 10)));
        self::assertSame($questions, self::ids($this->store()->staleKeys(10)));
        self::assertSame($answers, self::ids($this->store()->answersTo(self::Q1, 10)));
        self::assertSame([self::A1.'/voterA', self::A1.'/voterB', self::A1.'/voterC', self::A1.'/voterD'], self::ids($this->store()->votesOn(self::A1, 10)));
    }

    public function testAnAnswerOfAnotherQuestionIsNotTheMembersAnswerHere(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->question(self::Q2, '2026-12-01 10:00');
        $this->answer(self::A1, self::Q2, 'bob', '2026-12-01 11:00');
        $this->refresh();

        self::assertNull($this->store()->answerBy(self::Q1, 'bob'));
        self::assertSame(self::A1, $this->store()->answerBy(self::Q2, 'bob')?->id());
    }

    public function testAVoteIsFoundByTheWholeOfItsPostAndVoter(): void
    {
        $this->question(self::Q1, '2026-12-01 10:00');
        $this->vote(self::Q1, PostKind::Question, self::Q1, 'x', '2026-12-01 11:00');
        $this->refresh();

        self::assertNotNull($this->store()->vote(self::Q1, 'x'));
        self::assertNull($this->store()->vote(substr(self::Q1, 0, 25), substr(self::Q1, 25).'x'));
        self::assertNull($this->store()->vote(self::Q1.'x', ''));
    }
}
