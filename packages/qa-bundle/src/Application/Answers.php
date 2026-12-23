<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Domain\Event\AnswerAccepted;
use Phil\QaBundle\Domain\Event\AnswerDeleted;
use Phil\QaBundle\Domain\Event\AnswerPosted;
use Phil\QaBundle\Domain\Event\AnswerUnaccepted;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\AnswerRefused;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Answering, revising and deleting answers, and accepting the best one.
 *
 * An open question takes answers, one per member by default, and at most 1,000. The author or a moderator revises an
 * answer; its author deletes it while it is not accepted, a moderator at any time. The author of the question accepts
 * one answer, or a moderator in their stead; accepting another replaces it. The recognitions follow: an accepted
 * answer recognizes its author, never for one's own answer. The service holds no state between calls.
 */
final readonly class Answers
{
    /** The most answers one question takes. */
    public const int MAX_PER_QUESTION = 1000;

    public function __construct(
        private Posts $posts,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private bool $oneAnswerPerMember = true,
    ) {
    }

    /**
     * @throws ActionNotAllowed when the policy refuses the author an answer in the section, or a block stands
     *                          between them and the member who asked
     * @throws AnswerRefused    when the question is closed, full, or the member answered it already
     */
    public function answer(string $questionId, string $author, string $body): Answer
    {
        $question = $this->posts->question($questionId);
        $author = Identifier::member($author);
        $this->posts->allow(QaAction::Answer, $author, $question->section());

        if (!$this->posts->interactions->mayAnswer($author, $question->author())) {
            throw ActionNotAllowed::because('The member may not answer this question.');
        }

        if ($question->isClosed()) {
            throw AnswerRefused::because('The question is closed: it takes no more answers.');
        }

        if ($this->oneAnswerPerMember && $this->posts->repository->answerBy($question->id(), $author) instanceof Answer) {
            throw AnswerRefused::because('The member answered the question already: they revise their answer instead.');
        }

        $count = $this->posts->repository->countAnswers($question->id());

        if ($count >= self::MAX_PER_QUESTION) {
            throw AnswerRefused::because(\sprintf('A question takes at most %d answers.', self::MAX_PER_QUESTION));
        }

        $now = $this->clock->now();
        $answer = new Answer(new Ulid()->toBase32(), $question->id(), $author, $body, $now);
        $this->posts->repository->saveAnswer($answer);
        $question->countAnswers($count + 1, $now);
        $this->posts->rekey($question, $now);
        $this->posts->repository->save($question);
        $this->events?->dispatch(new AnswerPosted($answer->id(), $question->id(), $author));

        return $answer;
    }

    /**
     * Changes the body. The author or a moderator.
     */
    public function revise(string $answerId, string $by, string $body): Answer
    {
        $answer = $this->posts->answer($answerId);
        $question = $this->posts->question($answer->questionId());
        $this->posts->authorOrModerator($answer->author(), Identifier::member($by), $question->section(), 'revises an answer');
        $answer->revise($body, $this->clock->now());
        $this->posts->repository->saveAnswer($answer);

        return $answer;
    }

    /**
     * Deletes an answer with its votes, and withdraws the recognitions it earned. Its author while it is not accepted,
     * a moderator at any time.
     */
    public function delete(string $answerId, string $by): void
    {
        $answer = $this->posts->answer($answerId);
        $question = $this->posts->question($answer->questionId());
        $by = Identifier::member($by);
        $accepted = $question->acceptedAnswerId() === $answer->id();

        if (!$this->posts->policy->moderates($by, $question->section()) && ($answer->author() !== $by || $accepted)) {
            throw ActionNotAllowed::because('Only its author deletes an answer, while it is not accepted, or a moderator.');
        }

        if ($accepted) {
            $this->posts->withdrawAcceptance($question, $answer);
            $question->unaccept();
        }

        $this->posts->dropVotes(PostKind::Answer, $answer->id(), $answer->author());
        $this->posts->repository->removeAnswer($answer);

        $question->countAnswers($this->posts->repository->countAnswers($question->id()));
        $this->posts->rekey($question, $this->clock->now());
        $this->posts->repository->save($question);
        $this->events?->dispatch(new AnswerDeleted($answer->id(), $question->id(), $by));
    }

    /**
     * Accepts an answer as the best of its question, in place of the one accepted before. The author of the question
     * or a moderator.
     */
    public function accept(string $answerId, string $by): Question
    {
        $answer = $this->posts->answer($answerId);
        $question = $this->posts->question($answer->questionId());
        $by = Identifier::member($by);
        $this->posts->authorOrModerator($question->author(), $by, $question->section(), 'accepts an answer');

        if ($question->acceptedAnswerId() === $answer->id()) {
            return $question;
        }

        $this->release($question, $by);
        $question->accept($answer->id(), $by);
        $this->posts->repository->save($question);

        if ($by !== $answer->author()) {
            $this->posts->recognitions->grant(RecognitionReason::AnswerAccepted, $by, $answer->author(), Posts::subject(PostKind::Answer, $answer->id()));
        }

        $this->events?->dispatch(new AnswerAccepted($answer->id(), $question->id(), $by));

        return $question;
    }

    /**
     * Leaves a question without an accepted answer. The author of the question or a moderator.
     */
    public function unaccept(string $questionId, string $by): Question
    {
        $question = $this->posts->question($questionId);
        $by = Identifier::member($by);
        $this->posts->authorOrModerator($question->author(), $by, $question->section(), 'unaccepts an answer');

        if ($this->release($question, $by)) {
            $question->unaccept();
            $this->posts->repository->save($question);
        }

        return $question;
    }

    /**
     * Withdraws the accepted answer's recognition and dispatches its release; false when none was accepted.
     */
    private function release(Question $question, string $by): bool
    {
        $acceptedId = $question->acceptedAnswerId();

        if (null === $acceptedId) {
            return false;
        }

        $accepted = $this->posts->repository->findAnswer($acceptedId);

        if ($accepted instanceof Answer) {
            $this->posts->withdrawAcceptance($question, $accepted);
        }

        $this->events?->dispatch(new AnswerUnaccepted($acceptedId, $question->id(), $by));

        return true;
    }
}
