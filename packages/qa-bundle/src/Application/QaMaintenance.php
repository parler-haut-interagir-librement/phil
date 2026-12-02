<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Domain\Event\AcceptanceReminderDue;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The work an application schedules: refreshing the stored Hot keys still decaying, reminding the authors of answered
 * questions to accept an answer — once, and only when a delay is configured —, and forgetting an erased member. Each
 * call does a bounded batch; the service holds no state between calls.
 */
final readonly class QaMaintenance
{
    /** The most rows one batch reads. */
    public const int MAX_BATCH = 1000;

    /** The member the posts of an erased account go to by default. */
    public const string STAND_IN = 'deleted-member';

    /** The longest delay before a reminder, in days. */
    public const int MAX_REMINDER_DAYS = 365;

    private string $standIn;

    /**
     * @param ?int   $reminderDays the days after its publication an answered question without an accepted answer
     *                             reminds its author, once; never when null
     * @param string $standIn      the member the posts of an erased account are given to
     */
    public function __construct(
        private Posts $posts,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private ?int $reminderDays = null,
        string $standIn = self::STAND_IN,
    ) {
        if (null !== $reminderDays && ($reminderDays < 1 || $reminderDays > self::MAX_REMINDER_DAYS)) {
            throw InvalidQa::because(\sprintf('A reminder comes 1 to %d days after the question, or never.', self::MAX_REMINDER_DAYS));
        }

        $this->standIn = Identifier::member($standIn);
    }

    /**
     * Computes again the Hot keys stored before they settle to zero, the oldest first, and returns how many.
     */
    public function refreshKeys(int $limit = 500): int
    {
        $this->bound($limit);
        $now = $this->clock->now();
        $questions = $this->posts->repository->staleKeys($limit);

        foreach ($questions as $question) {
            $this->posts->rekey($question, $now);
            $this->posts->repository->save($question);
        }

        return \count($questions);
    }

    /**
     * Marks the answered questions whose delay passed without an accepted answer as reminded, dispatches an
     * `AcceptanceReminderDue` for each, and returns their identifiers. Nothing when no delay is configured.
     *
     * @return list<string>
     */
    public function remindAcceptance(int $limit = 100): array
    {
        $this->bound($limit);

        if (null === $this->reminderDays) {
            return [];
        }

        $now = $this->clock->now();
        $reminded = [];

        foreach ($this->posts->repository->awaitingAcceptance($now->modify(\sprintf('-%d days', $this->reminderDays)), $limit) as $question) {
            $question->remind($now);
            $this->posts->repository->save($question);
            $this->events?->dispatch(new AcceptanceReminderDue($question->id(), $question->author()));
            $reminded[] = $question->id();
        }

        return $reminded;
    }

    /**
     * Forgets an erased member: removes their votes, withdrawing what each gave and counting the posts again, then
     * gives their questions and answers — and the acceptances and closings they made — to the stand-in.
     */
    public function forgetMember(string $member): ForgottenMember
    {
        $member = Identifier::member($member);
        $removed = 0;

        while ([] !== $votes = $this->posts->repository->votesBy($member, Posts::VOTE_BATCH)) {
            $this->posts->repository->removeVotes($votes);
            $removed += \count($votes);

            foreach ($votes as $vote) {
                $this->forgetVote($vote->postKind(), $vote->postId(), $vote->questionId(), $member);
            }
        }

        return new ForgottenMember($removed, $this->posts->repository->reassign($member, $this->standIn));
    }

    private function forgetVote(PostKind $kind, string $postId, string $questionId, string $voter): void
    {
        $question = $this->posts->repository->find($questionId);

        if (!$question instanceof Question) {
            return;
        }

        $count = $this->posts->repository->countVotes($postId);

        if (PostKind::Question === $kind) {
            $question->countVotes($count);
            $this->posts->rekey($question, $this->clock->now());
            $this->posts->repository->save($question);
            $this->posts->recognitions->withdraw(RecognitionReason::QuestionUpvoted, $voter, $question->author(), Posts::subject($kind, $postId));

            return;
        }

        $answer = $this->posts->repository->findAnswer($postId);

        if ($answer instanceof Answer) {
            $answer->countVotes($count);
            $this->posts->repository->saveAnswer($answer);
            $this->posts->recognitions->withdraw(RecognitionReason::AnswerUpvoted, $voter, $answer->author(), Posts::subject($kind, $postId));
        }
    }

    private function bound(int $limit): void
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidQa::because(\sprintf('A batch reads 1 to %d rows.', self::MAX_BATCH));
        }
    }
}
