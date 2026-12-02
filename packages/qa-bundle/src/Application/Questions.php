<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Event\QuestionAsked;
use Phil\QaBundle\Domain\Event\QuestionClosed;
use Phil\QaBundle\Domain\Event\QuestionDeleted;
use Phil\QaBundle\Domain\Event\QuestionReopened;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\CloseRefused;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Identifier;
use Phil\QaBundle\Domain\Model\Question;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Asking, revising, closing, reopening and deleting questions.
 *
 * The policy decides who asks in a section and who moderates it. The author or a moderator revises a question; a
 * moderator closes and reopens it; the author deletes it while it has no answer, a moderator at any time. Each change
 * is dispatched as a PSR-14 event that carries identifiers only. The service holds no state between calls.
 */
final readonly class Questions
{
    public function __construct(
        private Posts $posts,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @throws ActionNotAllowed when the policy refuses the author a question in the section
     */
    public function ask(string $author, string $section, string $title, string $body): Question
    {
        $author = Identifier::member($author);
        $section = Identifier::section($section);
        $this->posts->allow(QaAction::Ask, $author, $section);
        $now = $this->clock->now();
        $question = new Question(new Ulid()->toBase32(), $section, $author, $title, $body, $now);
        $this->posts->rekey($question, $now);
        $this->posts->repository->save($question);
        $this->events?->dispatch(new QuestionAsked($question->id(), $section, $author));

        return $question;
    }

    /**
     * Changes the title and the body. The author or a moderator.
     */
    public function revise(string $questionId, string $by, string $title, string $body): Question
    {
        $question = $this->posts->question($questionId);
        $this->posts->authorOrModerator($question->author(), Identifier::member($by), $question->section(), 'revises a question');
        $question->revise($title, $body, $this->clock->now());
        $this->posts->repository->save($question);

        return $question;
    }

    /**
     * Closes a question: it takes no more answers. A duplicate names its canonical question — the one that question
     * points to, when it is itself a closed duplicate. A moderator.
     *
     * @throws CloseRefused when the question is closed already, or a duplicate names no other question of the section
     */
    public function close(string $questionId, string $by, CloseReason $reason, ?string $duplicateOf = null): Question
    {
        $question = $this->posts->question($questionId);
        $by = Identifier::member($by);
        $this->posts->moderator($by, $question->section(), 'closes a question');

        if ($question->isClosed()) {
            throw CloseRefused::because('The question is closed already.');
        }

        $canonical = $this->canonical($question, $reason, $duplicateOf);
        $question->close($reason, $by, $this->clock->now(), $canonical);
        $this->posts->repository->save($question);
        $this->events?->dispatch(new QuestionClosed($question->id(), $by, $reason->value, $canonical));

        return $question;
    }

    /**
     * Reopens a closed question. A moderator.
     */
    public function reopen(string $questionId, string $by): Question
    {
        $question = $this->posts->question($questionId);
        $by = Identifier::member($by);
        $this->posts->moderator($by, $question->section(), 'reopens a question');

        if (!$question->isClosed()) {
            throw CloseRefused::because('The question is open.');
        }

        $question->reopen();
        $this->posts->repository->save($question);
        $this->events?->dispatch(new QuestionReopened($question->id(), $by));

        return $question;
    }

    /**
     * Deletes a question with its answers and votes, and withdraws the recognitions they gave. The author while it
     * has no answer, a moderator at any time.
     */
    public function delete(string $questionId, string $by): void
    {
        $question = $this->posts->question($questionId);
        $by = Identifier::member($by);
        $moderates = $this->posts->policy->moderates($by, $question->section());

        if (!$moderates && ($question->author() !== $by || $this->posts->repository->countAnswers($question->id()) > 0)) {
            throw ActionNotAllowed::because('Only its author deletes a question, before it has answers, or a moderator.');
        }

        $answers = $this->posts->repository->answersTo($question->id(), Answers::MAX_PER_QUESTION);

        foreach ($answers as $answer) {
            if ($question->acceptedAnswerId() === $answer->id()) {
                $this->posts->withdrawAcceptance($question, $answer);
            }

            $this->posts->dropVotes(PostKind::Answer, $answer->id(), $answer->author());
        }

        $this->posts->dropVotes(PostKind::Question, $question->id(), $question->author());
        $this->posts->repository->remove($question);
        $this->events?->dispatch(new QuestionDeleted($question->id(), $question->section(), $by));
    }

    private function canonical(Question $question, CloseReason $reason, ?string $duplicateOf): ?string
    {
        if (CloseReason::Duplicate !== $reason) {
            if (null !== $duplicateOf) {
                throw CloseRefused::because('Only a duplicate names another question.');
            }

            return null;
        }

        if (null === $duplicateOf) {
            throw CloseRefused::because('A duplicate names the question it repeats.');
        }

        try {
            $target = $this->posts->question($duplicateOf);
        } catch (QuestionNotFound) {
            throw CloseRefused::because('A duplicate names an existing question.');
        }

        $canonical = $target->duplicateOf() ?? $target->id();

        if ($canonical === $question->id() || $target->section() !== $question->section()) {
            throw CloseRefused::because('A duplicate names another question of its section.');
        }

        return $canonical;
    }
}
