<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;

/**
 * Keeps what a service saved, as "question:id" and "answer:id": the in-memory repository hands back the very objects it
 * was given, so a save a service forgot would go unseen without it.
 */
final class RecordingRepository implements QuestionRepositoryInterface
{
    /** @var list<string> */
    public array $saved = [];

    /** Whether the answers of a question come back from the newest to the oldest, as a store with no order of its own would give them. */
    public bool $answersBackwards = false;

    public function __construct(private readonly QuestionRepositoryInterface $inner)
    {
    }

    public function clear(): void
    {
        $this->saved = [];
    }

    #[Override]
    public function find(string $id): ?Question
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function save(Question $question): void
    {
        $this->saved[] = 'question:'.$question->id();
        $this->inner->save($question);
    }

    #[Override]
    public function remove(Question $question): void
    {
        $this->inner->remove($question);
    }

    #[Override]
    public function list(string $section, QuestionSort $sort, int $limit, int $offset): array
    {
        return $this->inner->list($section, $sort, $limit, $offset);
    }

    #[Override]
    public function awaitingAcceptance(DateTimeImmutable $before, int $limit): array
    {
        return $this->inner->awaitingAcceptance($before, $limit);
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        return $this->inner->staleKeys($limit);
    }

    #[Override]
    public function findAnswer(string $id): ?Answer
    {
        return $this->inner->findAnswer($id);
    }

    #[Override]
    public function saveAnswer(Answer $answer): void
    {
        $this->saved[] = 'answer:'.$answer->id();
        $this->inner->saveAnswer($answer);
    }

    #[Override]
    public function removeAnswer(Answer $answer): void
    {
        $this->inner->removeAnswer($answer);
    }

    #[Override]
    public function answersTo(string $questionId, int $limit): array
    {
        $answers = $this->inner->answersTo($questionId, $limit);

        return $this->answersBackwards ? array_reverse($answers) : $answers;
    }

    #[Override]
    public function answerBy(string $questionId, string $author): ?Answer
    {
        return $this->inner->answerBy($questionId, $author);
    }

    #[Override]
    public function countAnswers(string $questionId): int
    {
        return $this->inner->countAnswers($questionId);
    }

    #[Override]
    public function vote(string $postId, string $voter): ?Vote
    {
        return $this->inner->vote($postId, $voter);
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->inner->saveVote($vote);
    }

    #[Override]
    public function removeVotes(array $votes): void
    {
        $this->inner->removeVotes($votes);
    }

    #[Override]
    public function countVotes(string $postId): int
    {
        return $this->inner->countVotes($postId);
    }

    #[Override]
    public function votesOn(string $postId, int $limit): array
    {
        return $this->inner->votesOn($postId, $limit);
    }

    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        return $this->inner->votesBy($voter, $limit);
    }

    #[Override]
    public function votedAmong(string $voter, array $postIds): array
    {
        return $this->inner->votedAmong($voter, $postIds);
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        return $this->inner->reassign($author, $replacement);
    }
}
