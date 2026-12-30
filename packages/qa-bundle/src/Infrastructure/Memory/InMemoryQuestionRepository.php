<?php

declare(strict_types=1);

namespace Phil\QaBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\QaBundle\Domain\Contract\AuthoredPostsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;

/**
 * The questions, answers and votes in memory, for tests and scripts; nothing outlives the process.
 */
final class InMemoryQuestionRepository implements QuestionRepositoryInterface, AuthoredPostsInterface
{
    /** @var array<string, Question> */
    private array $questions = [];

    /** @var array<string, Answer> */
    private array $answers = [];

    /** @var array<string, Vote> by post and voter */
    private array $votes = [];

    #[Override]
    public function find(string $id): ?Question
    {
        return $this->questions[$id] ?? null;
    }

    #[Override]
    public function save(Question $question): void
    {
        $this->questions[$question->id()] = $question;
    }

    #[Override]
    public function remove(Question $question): void
    {
        foreach ($this->answers as $id => $answer) {
            if ($answer->questionId() === $question->id()) {
                unset($this->answers[$id]);
            }
        }

        foreach ($this->votes as $key => $vote) {
            if ($vote->questionId() === $question->id()) {
                unset($this->votes[$key]);
            }
        }

        unset($this->questions[$question->id()]);
    }

    #[Override]
    public function list(string $section, QuestionSort $sort, int $limit, int $offset): array
    {
        $questions = array_filter(
            $this->questions,
            static fn (Question $question): bool => $question->section() === $section && (QuestionSort::Unanswered !== $sort || 0 === $question->answerCount()),
        );
        usort($questions, static fn (Question $a, Question $b): int => [self::first($sort, $b), $b->createdAt(), $b->id()] <=> [self::first($sort, $a), $a->createdAt(), $a->id()]);

        return \array_slice($questions, $offset, $limit);
    }

    #[Override]
    public function awaitingAcceptance(DateTimeImmutable $before, int $limit): array
    {
        $questions = array_filter(
            $this->questions,
            static fn (Question $question): bool => !$question->isClosed()
                && null === $question->acceptedAnswerId()
                && !$question->remindedAt() instanceof DateTimeImmutable
                && $question->answerCount() > 0
                && $question->createdAt() <= $before,
        );
        usort($questions, static fn (Question $a, Question $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return \array_slice($questions, 0, $limit);
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        $questions = array_filter($this->questions, static fn (Question $question): bool => $question->keyRefreshedAt() < $question->keyRefreshUntil());
        usort($questions, static fn (Question $a, Question $b): int => [$a->keyRefreshedAt(), $a->id()] <=> [$b->keyRefreshedAt(), $b->id()]);

        return \array_slice($questions, 0, $limit);
    }

    #[Override]
    public function findAnswer(string $id): ?Answer
    {
        return $this->answers[$id] ?? null;
    }

    #[Override]
    public function saveAnswer(Answer $answer): void
    {
        $this->answers[$answer->id()] = $answer;
    }

    #[Override]
    public function removeAnswer(Answer $answer): void
    {
        foreach ($this->votes as $key => $vote) {
            if ($vote->postId() === $answer->id()) {
                unset($this->votes[$key]);
            }
        }

        unset($this->answers[$answer->id()]);
    }

    #[Override]
    public function answersTo(string $questionId, int $limit): array
    {
        $answers = array_filter($this->answers, static fn (Answer $answer): bool => $answer->questionId() === $questionId);
        usort($answers, static fn (Answer $a, Answer $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return \array_slice($answers, 0, $limit);
    }

    #[Override]
    public function answerBy(string $questionId, string $author): ?Answer
    {
        foreach ($this->answers as $answer) {
            if ($answer->questionId() === $questionId && $answer->author() === $author) {
                return $answer;
            }
        }

        return null;
    }

    #[Override]
    public function countAnswers(string $questionId): int
    {
        return \count(array_filter($this->answers, static fn (Answer $answer): bool => $answer->questionId() === $questionId));
    }

    #[Override]
    public function vote(string $postId, string $voter): ?Vote
    {
        return $this->votes[$this->key($postId, $voter)] ?? null;
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->votes[$this->key($vote->postId(), $vote->voter())] = $vote;
    }

    #[Override]
    public function removeVotes(array $votes): void
    {
        foreach ($votes as $vote) {
            unset($this->votes[$this->key($vote->postId(), $vote->voter())]);
        }
    }

    #[Override]
    public function countVotes(string $postId): int
    {
        return \count(array_filter($this->votes, static fn (Vote $vote): bool => $vote->postId() === $postId));
    }

    #[Override]
    public function votesOn(string $postId, int $limit): array
    {
        return $this->sorted(static fn (Vote $vote): bool => $vote->postId() === $postId, $limit);
    }

    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        return $this->sorted(static fn (Vote $vote): bool => $vote->voter() === $voter, $limit);
    }

    #[Override]
    public function votedAmong(string $voter, array $postIds): array
    {
        return array_values(array_filter($postIds, fn (string $postId): bool => isset($this->votes[$this->key($postId, $voter)])));
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        $changed = 0;

        foreach ($this->questions as $question) {
            $changed += (int) $question->forget($author, $replacement);
        }

        foreach ($this->answers as $answer) {
            if ($answer->author() === $author) {
                $answer->forgetAuthor($replacement);
                ++$changed;
            }
        }

        return $changed;
    }

    #[Override]
    public function questionsBy(string $author): array
    {
        return $this->postsBy($this->questions, $author);
    }

    #[Override]
    public function answersBy(string $author): array
    {
        return $this->postsBy($this->answers, $author);
    }

    /**
     * @template T of Question|Answer
     *
     * @param array<string, T> $posts
     *
     * @return list<T>
     */
    private function postsBy(array $posts, string $author): array
    {
        $posts = array_filter($posts, static fn (Question|Answer $post): bool => $post->author() === $author);
        usort($posts, static fn (Question|Answer $a, Question|Answer $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return $posts;
    }

    private function key(string $postId, string $voter): string
    {
        return $postId."\0".$voter;
    }

    private static function first(QuestionSort $sort, Question $question): DateTimeImmutable|float|int
    {
        return match ($sort) {
            QuestionSort::Newest, QuestionSort::Unanswered => $question->createdAt(),
            QuestionSort::Active => $question->lastActivityAt(),
            QuestionSort::Top => $question->upvotes(),
            QuestionSort::Hot => $question->hotKey(),
        };
    }

    /**
     * @param callable(Vote): bool $keep
     *
     * @return list<Vote>
     */
    private function sorted(callable $keep, int $limit): array
    {
        $votes = array_filter($this->votes, $keep);
        usort($votes, static fn (Vote $a, Vote $b): int => [$a->createdAt(), $a->postId(), $a->voter()] <=> [$b->createdAt(), $b->postId(), $b->voter()]);

        return \array_slice($votes, 0, $limit);
    }
}
