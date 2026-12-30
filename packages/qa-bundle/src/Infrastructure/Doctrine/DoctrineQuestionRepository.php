<?php

declare(strict_types=1);

namespace Phil\QaBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\QaBundle\Domain\Contract\AuthoredPostsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;

/**
 * The questions, answers and votes in Doctrine: each write is flushed before the method returns, and the listings
 * sort in SQL on the indexed columns. A member is compared with the length of the identifier too: `utf8mb4_bin` ignores
 * final spaces, which PHP does not.
 */
final readonly class DoctrineQuestionRepository implements QuestionRepositoryInterface, AuthoredPostsInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Question
    {
        return $this->entityManager->find(Question::class, $id);
    }

    #[Override]
    public function save(Question $question): void
    {
        $this->entityManager->persist($question);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Question $question): void
    {
        $this->entityManager->wrapInTransaction(function () use ($question): void {
            $this->deleteWhere(Vote::class, 'questionId', $question->id());
            $this->deleteWhere(Answer::class, 'questionId', $question->id());
            $this->entityManager->remove($question);
        });
    }

    #[Override]
    public function list(string $section, QuestionSort $sort, int $limit, int $offset): array
    {
        $query = $this->questions()
            ->where('q.section = :section')
            ->setParameter('section', $section);

        if (QuestionSort::Unanswered === $sort) {
            $query->andWhere('q.answerCount = 0');
        }

        $column = match ($sort) {
            QuestionSort::Newest, QuestionSort::Unanswered => null,
            QuestionSort::Active => 'q.lastActivityAt',
            QuestionSort::Top => 'q.upvotes',
            QuestionSort::Hot => 'q.hotKey',
        };

        if (null !== $column) {
            $query->orderBy($column, 'DESC');
        }

        /** @var list<Question> */
        return $query
            ->addOrderBy('q.createdAt', 'DESC')
            ->addOrderBy('q.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function awaitingAcceptance(DateTimeImmutable $before, int $limit): array
    {
        /** @var list<Question> */
        return $this->questions()
            ->where('q.closeReason IS NULL')
            ->andWhere('q.acceptedAnswerId IS NULL')
            ->andWhere('q.remindedAt IS NULL')
            ->andWhere('q.answerCount > 0')
            ->andWhere('q.createdAt <= :before')
            ->setParameter('before', $before, 'datetime_immutable')
            ->orderBy('q.createdAt')
            ->addOrderBy('q.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        /** @var list<Question> */
        return $this->questions()
            ->where('q.keyRefreshedAt < q.keyRefreshUntil')
            ->orderBy('q.keyRefreshedAt')
            ->addOrderBy('q.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function findAnswer(string $id): ?Answer
    {
        return $this->entityManager->find(Answer::class, $id);
    }

    #[Override]
    public function saveAnswer(Answer $answer): void
    {
        $this->entityManager->persist($answer);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeAnswer(Answer $answer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($answer): void {
            $this->deleteWhere(Vote::class, 'postId', $answer->id());
            $this->entityManager->remove($answer);
        });
    }

    #[Override]
    public function answersTo(string $questionId, int $limit): array
    {
        /** @var list<Answer> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Answer::class, 'a')
            ->where('a.questionId = :question')
            ->setParameter('question', $questionId)
            ->orderBy('a.createdAt')
            ->addOrderBy('a.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function answerBy(string $questionId, string $author): ?Answer
    {
        /** @var ?Answer */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Answer::class, 'a')
            ->where('a.questionId = :question')
            ->andWhere('a.author = :author AND LENGTH(a.author) = LENGTH(:author)')
            ->setParameter('question', $questionId)
            ->setParameter('author', $author)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    #[Override]
    public function countAnswers(string $questionId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(Answer::class, 'a')
            ->where('a.questionId = :question')
            ->setParameter('question', $questionId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function vote(string $postId, string $voter): ?Vote
    {
        $vote = $this->entityManager->find(Vote::class, ['postId' => $postId, 'voter' => $voter]);

        return $vote?->voter() === $voter ? $vote : null;
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->entityManager->persist($vote);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeVotes(array $votes): void
    {
        foreach ($votes as $vote) {
            $this->entityManager->remove($vote);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function countVotes(string $postId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(v.voter)')
            ->from(Vote::class, 'v')
            ->where('v.postId = :post')
            ->setParameter('post', $postId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function votesOn(string $postId, int $limit): array
    {
        return $this->votes('v.postId', $postId, $limit);
    }

    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        return $this->votes('v.voter', $voter, $limit);
    }

    #[Override]
    public function votedAmong(string $voter, array $postIds): array
    {
        if ([] === $postIds) {
            return [];
        }

        /** @var list<string> $voted */
        $voted = $this->entityManager->createQueryBuilder()
            ->select('v.postId')
            ->from(Vote::class, 'v')
            ->where('v.voter = :voter AND LENGTH(v.voter) = LENGTH(:voter)')
            ->andWhere('v.postId IN (:posts)')
            ->setParameter('voter', $voter)
            ->setParameter('posts', $postIds)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_intersect($postIds, $voted));
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($author, $replacement): int {
            $this->entityManager->flush();
            $changed = $this->update(Question::class, 'author', $author, $replacement)
                + $this->update(Answer::class, 'author', $author, $replacement);
            $this->update(Question::class, 'acceptedBy', $author, $replacement);
            $this->update(Question::class, 'closedBy', $author, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    #[Override]
    public function questionsBy(string $author): array
    {
        return $this->postsBy(Question::class, $author);
    }

    #[Override]
    public function answersBy(string $author): array
    {
        return $this->postsBy(Answer::class, $author);
    }

    /**
     * @template T of Question|Answer
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function postsBy(string $class, string $author): array
    {
        /** @var list<T> */
        return $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from($class, 'p')
            ->where('p.author = :author AND LENGTH(p.author) = LENGTH(:author)')
            ->orderBy('p.createdAt')
            ->addOrderBy('p.id')
            ->setParameter('author', $author)
            ->getQuery()
            ->getResult();
    }

    private function questions(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('q')->from(Question::class, 'q');
    }

    /**
     * @return list<Vote>
     */
    private function votes(string $column, string $value, int $limit): array
    {
        /** @var list<Vote> */
        return $this->entityManager->createQueryBuilder()
            ->select('v')
            ->from(Vote::class, 'v')
            ->where(\sprintf('%1$s = :value AND LENGTH(%1$s) = LENGTH(:value)', $column))
            ->setParameter('value', $value)
            ->orderBy('v.createdAt')
            ->addOrderBy('v.postId')
            ->addOrderBy('v.voter')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param class-string $class
     */
    private function deleteWhere(string $class, string $field, string $value): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete($class, 'x')
            ->where(\sprintf('x.%s = :value', $field))
            ->setParameter('value', $value)
            ->getQuery()
            ->execute();
    }

    /**
     * @param class-string $class
     */
    private function update(string $class, string $field, string $from, string $to): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update($class, 'x')
            ->set(\sprintf('x.%s', $field), ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $to)
            ->setParameter('from', $from)
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
