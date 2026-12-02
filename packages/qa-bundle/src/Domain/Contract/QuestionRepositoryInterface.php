<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;

/**
 * Where the questions, their answers and the votes are kept. Each write is saved when the method returns.
 */
interface QuestionRepositoryInterface
{
    public function find(string $id): ?Question;

    public function save(Question $question): void;

    /** Removes the question, its answers and every vote on them. */
    public function remove(Question $question): void;

    /**
     * The questions of a section in an order; ties fall to the newest, then to the identifier.
     *
     * @return list<Question>
     */
    public function list(string $section, QuestionSort $sort, int $limit, int $offset): array;

    /**
     * Open questions with at least one answer, none accepted, never reminded, published at or before the instant;
     * the oldest first.
     *
     * @return list<Question>
     */
    public function awaitingAcceptance(DateTimeImmutable $before, int $limit): array;

    /**
     * The questions whose stored Hot key was computed before the instant it settles to zero; the oldest computed
     * first.
     *
     * @return list<Question>
     */
    public function staleKeys(int $limit): array;

    public function findAnswer(string $id): ?Answer;

    public function saveAnswer(Answer $answer): void;

    /** Removes the answer and every vote on it. */
    public function removeAnswer(Answer $answer): void;

    /**
     * The answers to a question, the oldest first, at most so many.
     *
     * @return list<Answer>
     */
    public function answersTo(string $questionId, int $limit): array;

    public function answerBy(string $questionId, string $author): ?Answer;

    public function countAnswers(string $questionId): int;

    public function vote(string $postId, string $voter): ?Vote;

    public function saveVote(Vote $vote): void;

    /**
     * Removes the votes in one write.
     *
     * @param list<Vote> $votes
     */
    public function removeVotes(array $votes): void;

    public function countVotes(string $postId): int;

    /**
     * The votes on a post, the oldest first, at most so many.
     *
     * @return list<Vote>
     */
    public function votesOn(string $postId, int $limit): array;

    /**
     * The votes a member cast, at most so many.
     *
     * @return list<Vote>
     */
    public function votesBy(string $voter, int $limit): array;

    /**
     * Which of the posts the member voted for.
     *
     * @param list<string> $postIds
     *
     * @return list<string>
     */
    public function votedAmong(string $voter, array $postIds): array;

    /**
     * Gives every question and answer of an author to another member, and returns how many changed.
     */
    public function reassign(string $author, string $replacement): int;
}
